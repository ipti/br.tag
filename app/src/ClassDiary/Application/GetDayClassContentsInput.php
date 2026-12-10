<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use DateTimeImmutable;
use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;
use function is_int;
use function is_string;
use function trim;

use const FILTER_VALIDATE_INT;

/**
 * Entrada validada para consulta diaria de conteudos ministrados (`GetDayClassContentsService`).
 * `stageFk` e ignorado como no legado.
 */
final readonly class GetDayClassContentsInput
{
    public function __construct(
        public int $classroomId,
        public int $day,
        public int $month,
        public int $year,
        public ?int $disciplineId,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public static function fromArray(mixed $classroomFk, mixed $date, mixed $disciplineFk = null): self
    {
        $errors = [];

        $classroomId = self::parsePositiveInt($classroomFk, 'classroomFk', 'Turma invalida.', $errors);
        $parsedDate = self::parseBrDate($date, $errors);
        $disciplineId = self::parseOptionalPositiveInt($disciplineFk, 'disciplineFk', 'Disciplina invalida.', $errors);

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para consultar conteudos ministrados do dia.');
        }

        /** @var int $classroomId */
        /** @var DateTimeImmutable $parsedDate */
        return new self(
            classroomId: $classroomId,
            day: (int) $parsedDate->format('j'),
            month: (int) $parsedDate->format('n'),
            year: (int) $parsedDate->format('Y'),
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

    /**
     * @param array<string, list<string>> $errors
     */
    private static function parseBrDate(mixed $value, array &$errors): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            $errors['date'] = ['Data invalida.'];

            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            $errors['date'] = ['Data invalida.'];

            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!d/m/Y', $trimmed);
        $lastErrors = DateTimeImmutable::getLastErrors();
        if (
            $parsed === false
            || ($lastErrors !== false && ($lastErrors['warning_count'] > 0 || $lastErrors['error_count'] > 0))
        ) {
            $errors['date'] = ['Data invalida.'];

            return null;
        }

        return $parsed;
    }
}
