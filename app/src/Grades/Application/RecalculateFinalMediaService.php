<?php

declare(strict_types=1);

namespace Tag\Grades\Application;

use Tag\Grades\Domain\ClassroomStageContext;
use Tag\Grades\Domain\EnrollmentGradeContext;
use Tag\Grades\Domain\FinalMediaInput;
use Tag\Grades\Domain\FinalMediaPolicy;
use Tag\Grades\Domain\GradeResultData;
use Tag\Grades\Domain\GradeRulesData;
use Tag\Grades\Domain\Situation;
use Tag\Grades\Domain\SituationPolicy;
use Tag\Grades\Infrastructure\Yii\GradeResultRepository;
use Tag\Grades\Infrastructure\Yii\GradeRulesRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\NotFoundException;

use function count;
use function in_array;

use const INF;

/**
 * Service de aplicação responsável por recalcular a média final, recuperação final e situação
 * das matrículas ativas de uma turma/disciplina dentro de uma transação atômica.
 *
 * Não engole exceções: falhas de negócio (`NotFoundException`, `BusinessRuleException`) ou
 * erros inesperados (como `DivisionByZeroError` quando pesos da RF somam zero) propagam,
 * desfazem a transação e são traduzidos pelo `ExceptionMapper` na action.
 */
final class RecalculateFinalMediaService
{
    public const string STATUS_ACTIVE = 'MATRICULADO';

    /**
     * Status de matrícula permitidos para recálculo automático de situação na disciplina
     * (equivalente a `ChageStudentStatusByGradeUsecase::isEnrollmentStatusAllowed`, incluindo `''`
     * devolvido por `StudentEnrollment::getCurrentStatus()` quando `status === null`).
     */
    private const array ALLOWED_ENROLLMENT_STATUSES = [
        null,
        '',
        self::STATUS_ACTIVE,
        Situation::Approved->value,
        Situation::Disapproved->value,
    ];

    public function __construct(
        private readonly GradeRulesRepository $rulesRepository,
        private readonly GradeResultRepository $resultRepository,
        private readonly TransactionManager $transactions,
        private readonly FinalMediaPolicy $finalMediaPolicy = new FinalMediaPolicy(),
        private readonly SituationPolicy $situationPolicy = new SituationPolicy(),
    ) {
    }

    public function handle(RecalculateFinalMediaInput $input, UserContext $user): RecalculateFinalMediaResult
    {
        // Mantém o contrato `handle(Input, UserContext): Result` para uso futuro em auditoria/tenant.
        $_ = $user->userId;

        return $this->transactions->transactional(function () use ($input): RecalculateFinalMediaResult {
            $classroom = $this->rulesRepository->findClassroomContext($input->classroomId);
            if ($classroom === null) {
                throw new NotFoundException('Turma não encontrada.');
            }

            $stageId = $input->stageId ?? $classroom->classroomStageId;
            $rule = $this->rulesRepository->forClassroomStage($classroom->classroomId, $stageId);
            if ($rule === null) {
                throw new NotFoundException('Regra de avaliação não encontrada para a turma e etapa informadas.');
            }

            $processed = $this->recalculateForRule(
                $classroom,
                $rule,
                $stageId,
                $input->disciplineId,
                $input->isClassroomStage,
            );

            return new RecalculateFinalMediaResult(
                classroomId: $classroom->classroomId,
                stageId: $stageId,
                disciplineId: $input->disciplineId,
                processedEnrollments: $processed,
            );
        });
    }

    /**
     * Executa o recálculo por matrícula para uma turma/disciplina com a regra já carregada,
     * sem abrir transação própria (reutilizado por `handle()` dentro da transação e por
     * `CloseClassroomService` sem transação).
     */
    public function recalculateForRule(
        ClassroomStageContext $classroom,
        GradeRulesData $rule,
        int $stageId,
        int $disciplineId,
        bool $isClassroomStage = false,
    ): int {
        $filterByStageId = ($classroom->isMultiStage && !$isClassroomStage) ? $stageId : null;
        $enrollments = $this->resultRepository->findActiveEnrollmentsForCalculation(
            $classroom->classroomId,
            $filterByStageId,
            $disciplineId,
            $classroom->isMinorEducation,
        );

        foreach ($enrollments as $enrollment) {
            $this->recalculateForEnrollment($enrollment, $rule, $disciplineId);
        }

        return count($enrollments);
    }

    private function recalculateForEnrollment(
        EnrollmentGradeContext $enrollment,
        GradeRulesData $rule,
        int $disciplineId,
    ): void {
        $rfUnityId = $rule->finalRecovery !== null ? $rule->finalRecovery['unityId'] : null;
        $gradeResult = $this->resultRepository->findOrCreateForEnrollmentDiscipline(
            $enrollment->enrollmentId,
            $disciplineId,
            $rfUnityId,
        );

        $mediaInput = $this->buildFinalMediaInput($rule, $gradeResult);
        $finalMedia = $this->finalMediaPolicy->calculateBaseFinalMedia($mediaInput);
        $this->resultRepository->saveFinalMedia($gradeResult->id, $finalMedia);

        $recFinal = $this->finalMediaPolicy->calculateFinalRecovery($mediaInput, $finalMedia);
        if ($recFinal !== null) {
            $this->resultRepository->saveFinalRecoveryMedia($gradeResult->id, $recFinal);
        }

        if ($rule->ruleType !== 'N') {
            return;
        }

        $this->updateSituation($enrollment, $rule, $gradeResult, $finalMedia, $recFinal);
    }

    private function buildFinalMediaInput(GradeRulesData $rule, GradeResultData $gradeResult): FinalMediaInput
    {
        $unitGrades = [];
        for ($i = 0; $i < $rule->countUnities; $i++) {
            $unitGrades[] = $gradeResult->unitGrades[$i] ?? null;
        }

        $finalRecovery = null;
        if ($rule->finalRecovery !== null) {
            $finalRecovery = [
                'calculationKind' => $rule->finalRecovery['calculationKind'],
                'formula' => $rule->finalRecovery['formula'],
                'averageFormula' => $rule->finalRecovery['averageFormula'],
                'weightFinalRecovery' => $rule->finalRecovery['weightFinalRecovery'],
                'weightFinalMedia' => $rule->finalRecovery['weightFinalMedia'],
                'grade' => $gradeResult->finalRecoveryGrade,
            ];
        }

        return new FinalMediaInput(
            calculationKind: $rule->calculationKind,
            formula: $rule->formula,
            unitGrades: $unitGrades,
            unitSpecs: $rule->unitSpecs,
            ruleUnitWeights: $rule->ruleUnitWeights,
            partialRecoveryGrades: $gradeResult->partialRecoveryGrades,
            semAverage1: $gradeResult->semAverage1,
            semAverage2: $gradeResult->semAverage2,
            semRecPartial1: $gradeResult->semRecPartial1,
            semRecPartial2: $gradeResult->semRecPartial2,
            approvationMedia: $rule->approvationMedia ?? 0.0,
            hasFinalRecovery: $rule->hasFinalRecovery,
            finalRecovery: $finalRecovery,
        );
    }

    private function updateSituation(
        EnrollmentGradeContext $enrollment,
        GradeRulesData $rule,
        GradeResultData $gradeResult,
        float $finalMedia,
        ?float $recFinal,
    ): void {
        if (!in_array($enrollment->currentStatus, self::ALLOWED_ENROLLMENT_STATUSES, true)) {
            $this->resultRepository->saveSituation($gradeResult->id, (string) $enrollment->currentStatus);

            return;
        }

        if (!$this->hasAllGrades($gradeResult, $rule->countUnities)) {
            $this->resultRepository->saveSituation($gradeResult->id, self::STATUS_ACTIVE);

            return;
        }

        $effectiveRecFinal = $recFinal;
        if ($effectiveRecFinal === null && $gradeResult->recFinal !== null && $gradeResult->recFinal !== '') {
            $effectiveRecFinal = (float) $gradeResult->recFinal;
        }

        $situation = $this->situationPolicy->decide(
            finalMedia: $finalMedia,
            approvationMedia: $rule->approvationMedia ?? -INF,
            frequency: $this->normalizeLegacyFrequency($enrollment->frequency),
            hasFinalRecovery: $rule->hasFinalRecovery,
            recFinal: $effectiveRecFinal,
            finalRecoverMedia: $rule->finalRecoverMedia ?? -INF,
        )->value;

        if ($this->resultRepository->saveSituation($gradeResult->id, $situation)) {
            $this->resultRepository->syncEnrollmentStatus($enrollment->enrollmentId);
        }
    }

    private function hasAllGrades(GradeResultData $gradeResult, int $countUnities): bool
    {
        for ($i = 0; $i < $countUnities; $i++) {
            $grade = $gradeResult->unitGrades[$i] ?? null;
            if ($grade === null || $grade === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Preserva a semântica legada `$frequency == null` (`null`, `0`, `0.0` e `''` viram `null` =
     * "sem frequência"; `'0'` vira `0.0`) até decisão de produto em R2-GRADES-08.
     */
    private function normalizeLegacyFrequency(float|int|string|null $frequency): ?float
    {
        if ($frequency === null || $frequency === 0 || $frequency === 0.0 || $frequency === '') {
            return null;
        }

        return (float) $frequency;
    }
}
