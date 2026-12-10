<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;
use function is_int;
use function is_string;
use function trim;

use const FILTER_VALIDATE_INT;

/**
 * Entrada validada para consulta mensal de conteudos ministrados (`GetMonthClassContentsService`).
 */
final readonly class GetMonthClassContentsInput
{
    public function __construct(
        public int $classroomId,
        public int $month,
        public int $year,
        public ?int $disciplineId,
    ) {
    }

    /**
     * @param array<string, mixed> $post
     * @throws ValidationFailedException
     */
    public static function fromArray(array $post): self
    {
        $errors = [];

        $classroomId = self::parsePositiveInt($post['classroom'] ?? null, 'classroom', 'Turma invalida.', $errors);
        $month = self::parsePositiveInt($post['month'] ?? null, 'month', 'Mes invalido.', $errors);
        if ($month !== null && ($month < 1 || $month > 12)) {
            $errors['month'] = ['Mes invalido.'];
        }
        $year = self::parsePositiveInt($post['year'] ?? null, 'year', 'Ano invalido.', $errors);
        $disciplineId = self::parseOptionalPositiveInt($post['discipline'] ?? null, 'discipline', 'Disciplina invalida.', $errors);

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para consultar conteudos ministrados.');
        }

        /** @var int $classroomId */
        /** @var int $month */
        /** @var int $year */
        return new self(
            classroomId: $classroomId,
            month: $month,
            year: $year,
            disciplineId: $disciplineId,
        );
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private static function parsePositiveInt(mixed $value, string $field, string $message, array &$errors): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed !== '') {
                $filtered = filter_var($trimmed, FILTER_VALIDATE_INT);
                if ($filtered !== false && $filtered > 0) {
                    return $filtered;
                }
            }
        }

        $errors[$field] = [$message];

        return null;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private static function parseOptionalPositiveInt(mixed $value, string $field, string $message, array &$errors): ?int
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value) && trim($value) === '') {
            return null;
        }

        return self::parsePositiveInt($value, $field, $message, $errors);
    }
}
