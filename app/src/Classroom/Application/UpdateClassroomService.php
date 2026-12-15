<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Domain\AssistanceType;
use Tag\Classroom\Domain\ClassroomChangeAudit;
use Tag\Classroom\Domain\ComplementaryActivitySlots;
use Tag\Classroom\Domain\DisciplineColumns;
use Tag\Classroom\Infrastructure\Yii\ClassroomGradeRulesRepository;
use Tag\Classroom\Infrastructure\Yii\ClassroomWriteRepository;
use Tag\Classroom\Infrastructure\Yii\TeachingDataWriteRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;

use function is_array;
use function is_int;
use function is_numeric;
use function is_string;

/**
 * Atualização de turma (`classroom/default/update`), extraída de `DefaultController::actionUpdate` (R4-CLASSROOM-11).
 *
 * Preserva o comportamento do legado, com a única mudança decidida pelo usuário em 2026-12-11 (pergunta 3 do épico
 * R4-CLASSROOM): TUDO é validado antes de qualquer escrita (a turma, o dia da semana e os vínculos de professor) e a
 * gravação (turma, regra de nota, logs e vínculos de professor) roda numa transação, tudo ou nada. Antes, os vínculos de
 * professor eram apagados antes de validar e a turma podia ficar gravada sem professores (issues #1426 e #1445).
 *
 * Preservado de propósito, mesmo parecendo defeito (não corrigido aqui):
 * - a comparação frouxa (`!=`) que decide o log da regra de nota e só olha a primeira regra gravada (issue #1446,
 *   `ClassroomChangeAudit`);
 * - componente curricular sem matriz na etapa: leitura de `->id` sobre nulo, vínculo gravado sem a linha de matriz
 *   (issue #1447, no repositório);
 * - sem nenhuma marcação de atendimento, `assistance_type` vai nulo.
 *
 * Mudança de comportamento que a decisão acima traz de brinde: os modelos antigos de professor, que o legado
 * regravava depois de apagados (e emitiam o aviso de `foreach` sobre nulo, issue #1448), deixam de existir.
 */
final class UpdateClassroomService
{
    public function __construct(
        private readonly ClassroomWriteRepository $classrooms,
        private readonly TeachingDataWriteRepository $teaching,
        private readonly ClassroomGradeRulesRepository $gradeRules,
        private readonly TransactionManager $transactions,
        private readonly ClassroomAuditLog $auditLog,
    ) {
    }

    /**
     * @throws NotFoundException a turma não existe ou não é da escola da sessão
     */
    public function handle(UpdateClassroomInput $input, UserContext $user): UpdateClassroomResult
    {
        $form = $this->formAttributes($input);

        $state = $this->classrooms->stateForUpdate($input->classroomId, $form);
        if ($state === null || (string) $state['school'] !== (string) $user->school) {
            // A resposta não revela que a turma de outra escola existe (SEC-2).
            throw new NotFoundException('Turma não encontrada.');
        }

        $type = AssistanceType::fromFlags($state['aee'], $state['complementaryActivity'], $state['schooling']);
        $computed = DisciplineColumns::resolve($input->disciplines, $type, self::stageId($state['stageFk'])) + [
            'calendar_fk' => $input->calendarFk,
            'assistance_type' => $type?->value,
        ];

        if (!$state['hasWeekDay']) {
            return UpdateClassroomResult::rejected($this->classrooms->weekDaysRequiredErrors(), [], $form, $computed);
        }

        if ($type === null) {
            return UpdateClassroomResult::rejected($this->classrooms->assistanceTypeRequiredErrors(), [], $form, $computed);
        }

        $errors = $this->classrooms->validateUpdate($input->classroomId, $form, $computed);
        if ($errors !== []) {
            return UpdateClassroomResult::rejected($errors, [], $form, $computed);
        }

        $teachingErrors = $this->teaching->validateForUpdate($input->classroomId, $state['school'], $input->teachingData);
        foreach ($teachingErrors as $assignmentErrors) {
            if ($assignmentErrors !== []) {
                return UpdateClassroomResult::rejected([], $teachingErrors, $form, $computed);
            }
        }

        $matrixErrors = $this->teaching->validateCurricularMatrices($state['stageFk'], $user->year, $input->teachingData);
        foreach ($matrixErrors as $assignmentErrors) {
            if ($assignmentErrors !== []) {
                return UpdateClassroomResult::rejected([], $matrixErrors, $form, $computed);
            }
        }

        $oldGradeRules = $this->gradeRules->allRulesOf($input->classroomId);
        $newGradeRules = $this->gradeRules->plannedRulesFor($input->classroomId, $state['stageFk'], $input->gradeRule, $input->stageGradeRules);
        $calendarChanged = ClassroomChangeAudit::calendarChanged($state['calendarFk'], $input->calendarFk);
        $gradeRuleChanged = ClassroomChangeAudit::gradeRulesChanged($oldGradeRules, $newGradeRules);

        try {
            $this->transactions->transactional(
                function () use ($input, $user, $form, $computed, $state, $calendarChanged, $gradeRuleChanged): void {
                    if (!$this->classrooms->update($input->classroomId, $form, $computed)) {
                        throw new BusinessRuleException('A turma não pôde ser gravada.');
                    }

                    $this->gradeRules->replace($input->classroomId, $state['stageFk'], $input->gradeRule, $input->stageGradeRules);

                    if ($calendarChanged) {
                        $this->auditLog->calendarChanged($input->classroomId, $state['name']);
                    }
                    if ($gradeRuleChanged) {
                        $this->auditLog->gradeRuleChanged($input->classroomId, $state['name']);
                    }

                    if (!$this->teaching->replaceAll($input->classroomId, $state['school'], $state['stageFk'], $user->year, $input->teachingData)) {
                        throw new BusinessRuleException('Os vínculos de professor não puderam ser gravados.');
                    }

                    $this->auditLog->updated($input->classroomId, $state['name']);
                },
            );
        } catch (BusinessRuleException) {
            // A transação foi desfeita: nada ficou gravado. A tela reaparece como no legado, sem mensagem.
            return UpdateClassroomResult::rejected([], [], $form, $computed);
        }

        return UpdateClassroomResult::updated($form, $computed);
    }

    /**
     * Os atributos do formulário com as seis colunas de atividade complementar distribuídas a partir da lista
     * postada em `complementary_activity_type_1` (as colunas 2 a 6 postadas são descartadas, como no legado).
     *
     * @return array<string, mixed>
     */
    private function formAttributes(UpdateClassroomInput $input): array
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
     * A etapa como inteiro para a regra de nulificar as colunas de disciplina (o legado a comparava com `==`): texto
     * numérico inteiro vale o número, qualquer outra coisa (vazio, texto, decimal) não casa com nenhuma etapa.
     */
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
