<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function ctype_digit;
use function get_object_vars;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;

/**
 * Um vínculo de professor da turma, como a tela envia em `teachingData` (`Instructor`, `Role`, `ContractType`,
 * `RegentTeacher` e `Disciplines`; a edição também envia `Inep`, o INEP do professor que só ela grava).
 *
 * Os campos escalares seguem crus (`int|string|null`): quem decide se `Role` ou `Instructor` faltando é erro é a
 * validação do model `InstructorTeachingData`, como no legado.
 */
final readonly class TeachingAssignmentInput
{
    /**
     * @param list<int>        $disciplines ids de `edcenso_discipline` lecionados (viram `teaching_matrixes`)
     * @param int|string|null $inep        `instructor_inep_id`: só a atualização da turma o grava (a criação o ignora)
     */
    public function __construct(
        public int|string|null $instructor,
        public int|string|null $role,
        public int|string|null $contractType,
        public int|string|null $regent,
        public array $disciplines,
        public int|string|null $inep = null,
    ) {
    }

    /**
     * @param object $raw um elemento do JSON de `teachingData` decodificado como objeto
     *
     * @throws ValidationFailedException
     */
    public static function fromObject(object $raw): self
    {
        $fields = get_object_vars($raw);

        return new self(
            instructor: self::scalar($fields['Instructor'] ?? null),
            role: self::scalar($fields['Role'] ?? null),
            contractType: self::scalar($fields['ContractType'] ?? null),
            regent: self::scalar($fields['RegentTeacher'] ?? null),
            disciplines: self::disciplineIds($fields['Disciplines'] ?? null),
            inep: self::optionalText($fields['Inep'] ?? null),
        );
    }

    /**
     * O `Inep` é opcional e só a atualização o usa: um valor que não é texto nem inteiro vira `null` em vez de recusar o
     * formulário (a criação sempre o ignorou).
     */
    private static function optionalText(mixed $value): int|string|null
    {
        return is_int($value) || is_string($value) ? $value : null;
    }

    /**
     * @throws ValidationFailedException
     */
    private static function scalar(mixed $value): int|string|null
    {
        if ($value === null || is_int($value) || is_string($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        throw ValidationFailedException::forField('teachingData', 'Dados da turma inválidos.');
    }

    /**
     * @return list<int>
     *
     * @throws ValidationFailedException
     */
    private static function disciplineIds(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw ValidationFailedException::forField('teachingData', 'Dados da turma inválidos.');
        }

        $ids = [];
        foreach ($value as $id) {
            if (is_int($id)) {
                $ids[] = $id;
            } elseif (is_string($id) && $id !== '' && ctype_digit($id)) {
                $ids[] = (int) $id;
            } else {
                throw ValidationFailedException::forField('teachingData', 'Dados da turma inválidos.');
            }
        }

        return $ids;
    }
}
