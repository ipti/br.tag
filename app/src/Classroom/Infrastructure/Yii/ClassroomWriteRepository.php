<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use Classroom;
use Yii;

use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function str_starts_with;

/**
 * Valida e grava a turma (`Classroom`, ActiveRecord legado). Nenhum ActiveRecord sai desta classe.
 *
 * Não é `final` para o teste unitário do service poder substituí-la por um dublê.
 */
class ClassroomWriteRepository
{
    private const array WEEK_DAY_COLUMNS = [
        'week_days_sunday',
        'week_days_monday',
        'week_days_tuesday',
        'week_days_wednesday',
        'week_days_thursday',
        'week_days_friday',
        'week_days_saturday',
    ];

    /**
     * Atributos que nunca devem vir por mass assignment do formulário (`$_POST['Classroom']`), pois são controlados
     * pelo sistema ou calculados separadamente (#1558).
     */
    private const array PROTECTED_FORM_ATTRIBUTES = [
        'id',
        'register_type',
        'school_inep_fk',
        'inep_id',
        'assistance_type',
        'calendar_fk',
        'hash',
        'create_date',
        'updated_at',
        'fkid',
    ];

    /**
     * Valida a turma sem gravar.
     *
     * @param array<string, mixed> $formAttributes     o que veio do formulário (atribuição em massa: só atributos seguros)
     * @param array<string, mixed> $computedAttributes colunas definidas pelo cadastro (atribuídas uma a uma)
     *
     * @return array<string, list<string>> erros por campo (vazio se válida)
     */
    public function validate(array $formAttributes, array $computedAttributes): array
    {
        $classroom = $this->build($formAttributes, $computedAttributes);
        $classroom->validate();

        return self::errorsOf($classroom);
    }

    /**
     * Valida e grava a turma. Devolve o id, ou `null` se a validação ou a gravação falhar.
     *
     * @param array<string, mixed> $formAttributes
     * @param array<string, mixed> $computedAttributes
     */
    public function create(array $formAttributes, array $computedAttributes): ?int
    {
        $classroom = $this->build($formAttributes, $computedAttributes);

        if (!$classroom->validate() || !$classroom->save()) {
            return null;
        }

        $id = $classroom->getPrimaryKey();

        return is_int($id) ? $id : (is_string($id) ? (int) $id : null);
    }

    /**
     * A turma gravada, com o formulário já atribuído em memória (nada é gravado), como o legado a lia depois do
     * `->attributes = $_POST['Classroom']`: os marcadores de atendimento, a etapa e os dias da semana valem os do
     * formulário quando postados e os gravados quando não. `calendarFk` e `name` são os gravados antes da mudança e os
     * efetivos, respectivamente (o calendário antigo serve para o log de troca). Devolve `null` se a turma não existe.
     *
     * @param array<string, mixed> $formAttributes o que veio do formulário (atribuição em massa: só atributos seguros)
     *
     * @return array{school: string|null, name: string|null, calendarFk: int|string|null, aee: bool, complementaryActivity: bool, schooling: bool, stageFk: int|string|null, hasWeekDay: bool}|null
     */
    public function stateForUpdate(int $classroomId, array $formAttributes): ?array
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return null;
        }

        $storedCalendar = self::scalarOrNull($classroom->getAttribute('calendar_fk'));
        $classroom->setAttributes(self::filterFormAttributes($formAttributes));

        $hasWeekDay = false;
        foreach (self::WEEK_DAY_COLUMNS as $column) {
            $hasWeekDay = $hasWeekDay || (bool) $classroom->getAttribute($column);
        }

        $name = $classroom->getAttribute('name');
        $school = self::scalarOrNull($classroom->getAttribute('school_inep_fk'));

        return [
            'school' => $school === null ? null : (string) $school,
            'name' => is_string($name) ? $name : null,
            'calendarFk' => $storedCalendar,
            'aee' => (bool) $classroom->getAttribute('aee'),
            'complementaryActivity' => (bool) $classroom->getAttribute('complementary_activity'),
            'schooling' => (bool) $classroom->getAttribute('schooling'),
            'stageFk' => self::scalarOrNull($classroom->getAttribute('edcenso_stage_vs_modality_fk')),
            'hasWeekDay' => $hasWeekDay,
        ];
    }

    /**
     * Valida a turma gravada com o formulário atribuído, sem gravar.
     *
     * @param array<string, mixed> $formAttributes
     * @param array<string, mixed> $computedAttributes
     *
     * @return array<string, list<string>> erros por campo (vazio se válida)
     */
    public function validateUpdate(int $classroomId, array $formAttributes, array $computedAttributes): array
    {
        $classroom = $this->buildForUpdate($classroomId, $formAttributes, $computedAttributes);
        if ($classroom === null) {
            return [];
        }
        $classroom->validate();

        return self::errorsOf($classroom);
    }

    /**
     * Valida e grava a turma com o formulário atribuído. `false` se a turma não existe ou a validação ou a gravação
     * falha.
     *
     * @param array<string, mixed> $formAttributes
     * @param array<string, mixed> $computedAttributes
     */
    public function update(int $classroomId, array $formAttributes, array $computedAttributes): bool
    {
        $classroom = $this->buildForUpdate($classroomId, $formAttributes, $computedAttributes);

        return $classroom !== null && $classroom->validate() && $classroom->save();
    }

    /**
     * Erro de "dia da semana obrigatório" (`week_days_sunday`), com o texto traduzido como o legado.
     *
     * @return array<string, list<string>>
     */
    public function weekDaysRequiredErrors(): array
    {
        return [
            'week_days_sunday' => [Yii::t('default', 'Week Days') . ' ' . Yii::t('default', 'cannot be blank')],
        ];
    }

    /**
     * Erro de "tipo de atendimento obrigatório" (`assistance_type`) quando nenhum tipo está marcado (#1441).
     *
     * @return array<string, list<string>>
     */
    public function assistanceTypeRequiredErrors(): array
    {
        return [
            'assistance_type' => [Yii::t('default', 'Assistance Type') . ' ' . Yii::t('default', 'cannot be blank')],
        ];
    }

    /**
     * @param array<string, mixed> $formAttributes
     * @param array<string, mixed> $computedAttributes
     */
    private function build(array $formAttributes, array $computedAttributes): Classroom
    {
        $classroom = new Classroom();
        $classroom->setAttributes(self::filterFormAttributes($formAttributes));
        foreach ($computedAttributes as $name => $value) {
            $classroom->setAttribute($name, $value);
        }

        return $classroom;
    }

    /**
     * @param array<string, mixed> $formAttributes
     * @param array<string, mixed> $computedAttributes
     */
    private function buildForUpdate(int $classroomId, array $formAttributes, array $computedAttributes): ?Classroom
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return null;
        }
        $classroom->setAttributes(self::filterFormAttributes($formAttributes));
        foreach ($computedAttributes as $name => $value) {
            $classroom->setAttribute($name, $value);
        }

        return $classroom;
    }

    /**
     * Remove atributos protegidos e colunas `discipline_*` do payload de mass assignment (#1558).
     *
     * @param array<string, mixed> $formAttributes
     *
     * @return array<string, mixed>
     */
    private static function filterFormAttributes(array $formAttributes): array
    {
        $filtered = [];
        foreach ($formAttributes as $name => $value) {
            if (in_array($name, self::PROTECTED_FORM_ATTRIBUTES, true) || str_starts_with($name, 'discipline_')) {
                continue;
            }
            $filtered[$name] = $value;
        }

        return $filtered;
    }

    private static function scalarOrNull(mixed $value): int|string|null
    {
        return is_int($value) || is_string($value) ? $value : null;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function errorsOf(Classroom $classroom): array
    {
        $errors = [];
        foreach ($classroom->getErrors() as $attribute => $messages) {
            $list = [];
            if (is_array($messages)) {
                foreach ($messages as $message) {
                    if (is_string($message)) {
                        $list[] = $message;
                    }
                }
            }
            $errors[(string) $attribute] = $list;
        }

        return $errors;
    }
}
