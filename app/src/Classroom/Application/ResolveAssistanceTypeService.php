<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Domain\AssistanceTypeOptions;
use Tag\Classroom\Domain\StageFilterByAssistance;
use Tag\Classroom\Infrastructure\Yii\ClassroomLookupQuery;
use Tag\Shared\Auth\UserContext;

/**
 * As duas consultas do formulário da turma que dependem do tipo de atendimento, extraídas de
 * `DefaultController::actionGetAssistanceType` e `actionUpdateAssistanceTypeDependencies` (R4-CLASSROOM-16). Só lêem.
 *
 * - `TYPE_OPTIONS`: as opções de tipo que a estrutura da escola da sessão oferece (`AssistanceTypeOptions`);
 * - `DEPENDENCIES`: a marca `MaisEdu`, a marca `AeeActivity`, as modalidades e as etapas do tipo (`StageFilterByAssistance`).
 *
 * Preserva o legado: as modalidades saem para qualquer tipo (`AssistanceTypeOptions::showsModality()`), e um tipo ausente
 * conta como 0.
 */
final class ResolveAssistanceTypeService
{
    public function __construct(private readonly ClassroomLookupQuery $query)
    {
    }

    public function handle(ResolveAssistanceTypeInput $input, UserContext $user): ResolveAssistanceTypeResult
    {
        if ($input->kind === ResolveAssistanceTypeInput::TYPE_OPTIONS) {
            return $this->typeOptions($input, $user);
        }

        return $this->dependencies($input);
    }

    private function typeOptions(ResolveAssistanceTypeInput $input, UserContext $user): ResolveAssistanceTypeResult
    {
        $structure = $user->school === null ? null : $this->query->schoolStructureOf($user->school);
        $options = $structure === null
            ? []
            : AssistanceTypeOptions::forSchool($input->assistanceType, $structure['complementaryActivities'], $structure['aee']);

        return new ResolveAssistanceTypeResult($input->assistanceType, $options, false, false, [], [], false);
    }

    private function dependencies(ResolveAssistanceTypeInput $input): ResolveAssistanceTypeResult
    {
        $assistanceType = $input->assistanceType;
        $modalities = AssistanceTypeOptions::showsModality($assistanceType)
            ? AssistanceTypeOptions::modalities($input->modality)
            : [];

        $filter = StageFilterByAssistance::forPosted($assistanceType);
        $stages = [];
        if (!$filter->isEmpty()) {
            foreach ($this->query->stages() as $stage) {
                if ($filter->allows($stage['id'])) {
                    $stages[] = [
                        'id' => $stage['id'],
                        'name' => $stage['name'],
                        'selected' => AssistanceTypeOptions::isPosted($input->stage, $stage['id']),
                    ];
                }
            }
        }

        return new ResolveAssistanceTypeResult(
            $assistanceType,
            [],
            AssistanceTypeOptions::maisEducacao($assistanceType),
            AssistanceTypeOptions::aeeActivity($assistanceType),
            $modalities,
            $stages,
            $filter->isEmpty(),
        );
    }
}
