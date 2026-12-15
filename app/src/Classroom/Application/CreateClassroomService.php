<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Domain\AssistanceType;
use Tag\Classroom\Domain\ClassroomSchoolPolicy;
use Tag\Classroom\Domain\ComplementaryActivitySlots;
use Tag\Classroom\Domain\DisciplineColumns;
use Tag\Classroom\Infrastructure\Yii\ClassroomGradeRulesRepository;
use Tag\Classroom\Infrastructure\Yii\ClassroomWriteRepository;
use Tag\Classroom\Infrastructure\Yii\TeachingDataWriteRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\BusinessRuleException;

use function is_array;
use function is_int;
use function is_numeric;
use function is_string;

/**
 * Cadastro de turma (`classroom/default/create`), extraído de `DefaultController::actionCreate` (R4-CLASSROOM-10).
 *
 * Preserva o comportamento do legado, com a única mudança decidida pelo usuário em 2026-12-11 (pergunta 3 do épico
 * R4-CLASSROOM): a turma, os vínculos de regra de nota e os vínculos de professor são gravados dentro de uma
 * transação (tudo ou nada). Antes, um vínculo de professor inválido deixava a turma gravada sem professores.
 *
 * Preservado de propósito, mesmo parecendo defeito (issues #1438 `discipline_*`, #1441 `assistance_type` e #1440 `->id` sobre nulo, não corrigidos aqui):
 * - as colunas `discipline_*` nunca ficam nulas no cadastro: o legado as calculava antes de a etapa e o tipo de
 *   atendimento existirem no model, então a regra de nulificar (etapas 1, 2, 3 e 65, AEE e atividade complementar)
 *   nunca valia (a edição, sim);
 * - sem nenhuma marcação de atendimento, `assistance_type` vai nulo (o banco decide: 0 ou erro conforme o `sql_mode`);
 * - componente curricular sem matriz na etapa: leitura de `->id` sobre nulo, vínculo gravado sem a linha de matriz.
 */
final class CreateClassroomService
{
    public function __construct(
        private readonly ClassroomWriteRepository $classrooms,
        private readonly TeachingDataWriteRepository $teaching,
        private readonly ClassroomGradeRulesRepository $gradeRules,
        private readonly TransactionManager $transactions,
        private readonly ClassroomAuditLog $auditLog,
    ) {
    }

    public function handle(CreateClassroomInput $input, UserContext $user): CreateClassroomResult
    {
        $school = ClassroomSchoolPolicy::forCreation($user->school, $input->postedSchool);
        $type = AssistanceType::fromFlags(
            (bool) ($input->classroom['aee'] ?? null),
            (bool) ($input->classroom['complementary_activity'] ?? null),
            (bool) ($input->classroom['schooling'] ?? null),
        );

        $form = $this->formAttributes($input);
        $stage = $form['edcenso_stage_vs_modality_fk'] ?? null;
        $stageFk = is_string($stage) || is_int($stage) ? $stage : null;

        $computed = DisciplineColumns::resolve($input->disciplines, $type, self::stageId($stageFk)) + [
            'school_inep_fk' => $school,
            'calendar_fk' => $input->calendarFk,
            'assistance_type' => $type?->value,
        ];

        if (!$this->hasWeekDay($form)) {
            return CreateClassroomResult::rejected($this->classrooms->weekDaysRequiredErrors(), [], $form, $computed);
        }

        if ($type === null) {
            return CreateClassroomResult::rejected($this->classrooms->assistanceTypeRequiredErrors(), [], $form, $computed);
        }

        $errors = $this->classrooms->validate($form, $computed);
        if ($errors !== []) {
            return CreateClassroomResult::rejected($errors, [], $form, $computed);
        }

        $teachingErrors = $this->teaching->validate($school, $input->teachingData);
        foreach ($teachingErrors as $assignmentErrors) {
            if ($assignmentErrors !== []) {
                return CreateClassroomResult::rejected([], $teachingErrors, $form, $computed);
            }
        }

        $matrixErrors = $this->teaching->validateCurricularMatrices($stageFk, $user->year, $input->teachingData);
        foreach ($matrixErrors as $assignmentErrors) {
            if ($assignmentErrors !== []) {
                return CreateClassroomResult::rejected([], $matrixErrors, $form, $computed);
            }
        }

        $name = $form['name'] ?? null;

        try {
            $classroomId = $this->transactions->transactional(
                function () use ($input, $user, $form, $computed, $school, $stageFk, $name): int {
                    $classroomId = $this->classrooms->create($form, $computed);
                    if ($classroomId === null) {
                        throw new BusinessRuleException('A turma não pôde ser gravada.');
                    }

                    $this->gradeRules->replace($classroomId, $stageFk, $input->gradeRule, $input->stageGradeRules);

                    if (!$this->teaching->saveAll($classroomId, $school, $stageFk, $user->year, $input->teachingData)) {
                        throw new BusinessRuleException('Os vínculos de professor não puderam ser gravados.');
                    }

                    $this->auditLog->created($classroomId, is_string($name) ? $name : null);

                    return $classroomId;
                },
            );
        } catch (BusinessRuleException) {
            // A transação foi desfeita: nada ficou gravado. A tela reaparece como no legado, sem mensagem.
            return CreateClassroomResult::rejected([], [], $form, $computed);
        }

        return CreateClassroomResult::created($classroomId, $form, $computed);
    }

    /**
     * Os atributos do formulário com as seis colunas de atividade complementar distribuídas a partir da lista
     * postada em `complementary_activity_type_1` (as colunas 2 a 6 postadas são descartadas, como no legado).
     *
     * @return array<string, mixed>
     */
    private function formAttributes(CreateClassroomInput $input): array
    {
        $posted = $input->classroom['complementary_activity_type_1'] ?? null;
        $slots = ComplementaryActivitySlots::distribute(is_array($posted) ? $posted : []);

        $form = $input->classroom;
        foreach ($slots as $slot => $value) {
            $form['complementary_activity_type_' . $slot] = $value;
        }

        return $form;
    }

    /**
     * @param array<string, mixed> $form
     */
    private function hasWeekDay(array $form): bool
    {
        foreach (['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'] as $day) {
            if ((bool) ($form['week_days_' . $day] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private static function stageId(int|string|null $stage): ?int
    {
        if (is_int($stage)) {
            return $stage;
        }
        if (is_string($stage) && is_numeric($stage) && (float) $stage === (float) (int) $stage) {
            return (int) $stage;
        }

        return null;
    }
}
