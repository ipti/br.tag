<?php

declare(strict_types=1);

namespace Tag\Grades\Application;

use Tag\Grades\Domain\FinalMediaInput;
use Tag\Grades\Domain\FinalMediaPolicy;
use Tag\Grades\Domain\GradeResultData;
use Tag\Grades\Domain\GradeRulesData;
use Tag\Grades\Domain\ReleaseStudentGrades;
use Tag\Grades\Domain\Situation;
use Tag\Grades\Domain\SituationPolicy;
use Tag\Grades\Infrastructure\Yii\GradeResultRepository;
use Tag\Grades\Infrastructure\Yii\GradeRulesRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;

use function count;
use function in_array;

use const INF;

/**
 * Service de aplicação responsável pelo lançamento de notas/conceitos do diário
 * (`DefaultController::actionSaveGradesRelease`).
 *
 * Preserva integralmente o comportamento atual (sem transação por lote, consulta legada direta
 * de regra por etapa, ausência de `$gradesStudent` na média final e bug da frequência ignorada)
 * até decisão de produto em R2-GRADES-08.
 */
final class SaveGradesReleaseService
{
    private const array ALLOWED_ENROLLMENT_STATUSES = [
        null,
        '',
        RecalculateFinalMediaService::STATUS_ACTIVE,
        Situation::Approved->value,
        Situation::Disapproved->value,
    ];

    public function __construct(
        private readonly GradeRulesRepository $rulesRepository,
        private readonly GradeResultRepository $resultRepository,
        private readonly FinalMediaPolicy $finalMediaPolicy = new FinalMediaPolicy(),
        private readonly SituationPolicy $situationPolicy = new SituationPolicy(),
    ) {
    }

    public function handle(SaveGradesReleaseInput $input, UserContext $user): SaveGradesReleaseResult
    {
        // Mantém o contrato `handle(Input, UserContext): Result` para uso futuro em auditoria/tenant.
        $_ = $user->userId;

        $classroom = $this->rulesRepository->findClassroomContext($input->classroomId);
        if ($classroom === null) {
            throw new NotFoundException('Turma não encontrada.');
        }

        // Consulta legada própria deste fluxo (coluna direta `grade_rules.edcenso_stage_vs_modality_fk`).
        $ruleData = $this->rulesRepository->forStageDirectLegacy($classroom->classroomStageId);
        if ($ruleData === null) {
            throw new NotFoundException('Regra de avaliação não encontrada para a etapa da turma.');
        }

        // Sem transação de propósito (R2-GRADES-06 Passo 6): preserva gravação aluno a aluno do legado.
        foreach ($input->students as $student) {
            $this->processStudent($student, $input->disciplineId, $input->rule, $ruleData);
        }

        return new SaveGradesReleaseResult(
            classroomId: $classroom->classroomId,
            disciplineId: $input->disciplineId,
            processedStudents: count($input->students),
        );
    }

    private function processStudent(
        ReleaseStudentGrades $student,
        int $disciplineId,
        string $rule,
        GradeRulesData $ruleData,
    ): void {
        $hasAllValues = $this->hasAllSubmittedValues($student);
        $rfUnityId = $ruleData->finalRecovery !== null ? $ruleData->finalRecovery['unityId'] : null;

        $gradeResult = $this->resultRepository->saveReleaseGrades(
            $student->enrollmentId,
            $disciplineId,
            $rule,
            $student,
            $rfUnityId,
        );

        if (!$hasAllValues) {
            $this->resultRepository->clearFinalMediaAndSaveSituation(
                $gradeResult->id,
                RecalculateFinalMediaService::STATUS_ACTIVE,
            );

            return;
        }

        $countUnities = count($student->grades);
        $mediaInput = $this->buildFinalMediaInput($ruleData, $gradeResult, $countUnities);
        $finalMedia = $this->finalMediaPolicy->calculateBaseFinalMedia($mediaInput);
        $this->resultRepository->saveFinalMedia($gradeResult->id, $finalMedia);

        $recFinal = $this->finalMediaPolicy->calculateFinalRecovery($mediaInput, $finalMedia);
        if ($recFinal !== null) {
            $this->resultRepository->saveFinalRecoveryMedia($gradeResult->id, $recFinal);
        }

        $enrollmentInfo = $this->resultRepository->findEnrollmentStatusInfo($student->enrollmentId);
        if ($enrollmentInfo !== null && $enrollmentInfo->isActive) {
            $this->updateSituationForActiveEnrollment(
                $student->enrollmentId,
                $enrollmentInfo->currentStatus,
                $ruleData,
                $gradeResult,
                $countUnities,
                $finalMedia,
                $recFinal,
            );
        }

        if ($student->finalConcept !== null && $student->finalConcept !== '') {
            $this->resultRepository->saveSituation($gradeResult->id, Situation::Approved->value);
        }
    }

    private function buildFinalMediaInput(
        GradeRulesData $ruleData,
        GradeResultData $gradeResult,
        int $countUnities,
    ): FinalMediaInput {
        $unitGrades = [];
        for ($i = 0; $i < $countUnities; $i++) {
            $unitGrades[] = $gradeResult->unitGrades[$i] ?? null;
        }

        $finalRecovery = null;
        if ($ruleData->finalRecovery !== null) {
            $finalRecovery = [
                'calculationKind' => $ruleData->finalRecovery['calculationKind'],
                'formula' => $ruleData->finalRecovery['formula'],
                'averageFormula' => $ruleData->finalRecovery['averageFormula'],
                'weightFinalRecovery' => $ruleData->finalRecovery['weightFinalRecovery'],
                'weightFinalMedia' => $ruleData->finalRecovery['weightFinalMedia'],
                'grade' => $gradeResult->finalRecoveryGrade,
            ];
        }

        return new FinalMediaInput(
            calculationKind: $ruleData->calculationKind,
            formula: $ruleData->formula,
            unitGrades: $unitGrades,
            // BUG PRESERVADO: $gradesStudent não é passado neste fluxo, então a recuperação parcial por unidade é ignorada. Ver R2-GRADES-08.
            unitSpecs: null,
            ruleUnitWeights: $ruleData->ruleUnitWeights,
            partialRecoveryGrades: $gradeResult->partialRecoveryGrades,
            semAverage1: $gradeResult->semAverage1,
            semAverage2: $gradeResult->semAverage2,
            semRecPartial1: $gradeResult->semRecPartial1,
            semRecPartial2: $gradeResult->semRecPartial2,
            approvationMedia: $ruleData->approvationMedia ?? 0.0,
            hasFinalRecovery: $ruleData->hasFinalRecovery,
            finalRecovery: $finalRecovery,
        );
    }

    private function updateSituationForActiveEnrollment(
        int $enrollmentId,
        ?string $currentStatus,
        GradeRulesData $ruleData,
        GradeResultData $gradeResult,
        int $countUnities,
        float $finalMedia,
        ?float $recFinal,
    ): void {
        if (!in_array($currentStatus, self::ALLOWED_ENROLLMENT_STATUSES, true)) {
            $this->resultRepository->saveSituation($gradeResult->id, (string) $currentStatus);

            return;
        }

        if (!$this->hasAllNumericGrades($gradeResult, $countUnities)) {
            $this->resultRepository->saveSituation($gradeResult->id, RecalculateFinalMediaService::STATUS_ACTIVE);

            return;
        }

        $effectiveRecFinal = $recFinal;
        if ($effectiveRecFinal === null && $gradeResult->recFinal !== null && $gradeResult->recFinal !== '') {
            $effectiveRecFinal = (float) $gradeResult->recFinal;
        }

        // BUG PRESERVADO: a frequência não entra no cálculo deste fluxo. Ver R2-GRADES-08.
        $situation = $this->situationPolicy->decide(
            finalMedia: $finalMedia,
            approvationMedia: $ruleData->approvationMedia ?? -INF,
            frequency: null,
            hasFinalRecovery: $ruleData->hasFinalRecovery,
            recFinal: $effectiveRecFinal,
            finalRecoverMedia: $ruleData->finalRecoverMedia ?? -INF,
        )->value;

        if ($this->resultRepository->saveSituation($gradeResult->id, $situation)) {
            $this->resultRepository->syncEnrollmentStatus($enrollmentId);
        }
    }

    private function hasAllSubmittedValues(ReleaseStudentGrades $student): bool
    {
        foreach ($student->grades as $entry) {
            if ($entry->value === null || $entry->value === '') {
                return false;
            }
        }

        return true;
    }

    private function hasAllNumericGrades(GradeResultData $gradeResult, int $countUnities): bool
    {
        for ($i = 0; $i < $countUnities; $i++) {
            $grade = $gradeResult->unitGrades[$i] ?? null;
            if ($grade === null || $grade === '') {
                return false;
            }
        }

        return true;
    }
}
