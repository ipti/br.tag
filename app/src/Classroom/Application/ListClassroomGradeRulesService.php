<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Infrastructure\Yii\ClassroomLookupQuery;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;

use function in_array;

/**
 * Regras de avaliação da turma para o formulário, extraídas de `DefaultController::actionGetGradesRulesClassroom`
 * (R4-CLASSROOM-16).
 *
 * Com `classroom_id`, a turma precisa ser da escola da sessão (SEC-1): inexistente ou de outra escola é 404, sem revelar
 * que a turma existe. Sem `classroom_id`, `selected` fica vazio e `available` traz todas as regras do ano da sessão.
 * Quando `year` na sessão é nulo, `available` devolve vazio (alinhado a `ListStageAndCalendarOptionsService`, evitando
 * expor regras órfãs `school_year IS NULL`, #1527).
 */
final class ListClassroomGradeRulesService
{
    public function __construct(private readonly ClassroomLookupQuery $query)
    {
    }

    /**
     * @throws NotFoundException a turma não existe ou não é da escola da sessão
     */
    public function handle(ListClassroomGradeRulesInput $input, UserContext $user): ListClassroomGradeRulesResult
    {
        $selected = [];
        if ($input->classroomId !== null) {
            $school = $this->query->schoolOfClassroom($input->classroomId);
            if ($school === null || $school !== (string) $user->school) {
                throw new NotFoundException('Turma não encontrada.');
            }
            $selected = $this->query->gradeRulesOfClassroom($input->classroomId);
        }

        $selectedIds = [];
        foreach ($selected as $rule) {
            $selectedIds[] = $rule['id'];
        }

        $available = [];
        if ($user->year !== null) {
            foreach ($this->query->gradeRulesOfYear($user->year) as $rule) {
                if (!in_array($rule['id'], $selectedIds, true)) {
                    $available[] = $rule;
                }
            }
        }

        return new ListClassroomGradeRulesResult($selected, $available);
    }
}
