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
 * Entrada validada para o `SaveStudentObservationService`.
 */
final readonly class SaveStudentObservationInput
{
    public function __construct(
        public int $classroomId,
        public int $studentId,
        public int $day,
        public int $month,
        public int $year,
        public ?int $disciplineId,
        public string $observation,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public static function fromDiaryRequest(
        mixed $classroomId,
        mixed $date,
        mixed $disciplineFk,
        mixed $studentId,
        mixed $observation,
    ): self {
        $errors = [];

        $parsedClassroom = self::parsePositiveInt($classroomId, 'classroomId', 'Turma invalida.', $errors);
        $parsedStudent = self::parsePositiveInt($studentId, 'studentId', 'Aluno invalido.', $errors);
        $parsedDate = self::parseBrDate($date, $errors);
        $parsedDiscipline = self::parseOptionalPositiveInt($disciplineFk, 'disciplineFk', 'Disciplina invalida.', $errors);

        $parsedObservation = '';
        if (is_string($observation)) {
            $parsedObservation = $observation;
        } elseif ($observation !== null) {
            $errors['student_observation'] = ['Observacao invalida.'];
        }

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para salvar observacao do aluno.');
        }

        /** @var int $parsedClassroom */
        /** @var int $parsedStudent */
        /** @var DateTimeImmutable $parsedDate */
        return new self(
            classroomId: $parsedClassroom,
            studentId: $parsedStudent,
            day: (int) $parsedDate->format('j'),
            month: (int) $parsedDate->format('n'),
            year: (int) $parsedDate->format('Y'),
            disciplineId: $parsedDiscipline,
            observation: $parsedObservation,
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
