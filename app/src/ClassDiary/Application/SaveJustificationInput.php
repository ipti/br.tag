<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use DateTimeImmutable;
use Tag\Shared\Exception\ValidationFailedException;

use function checkdate;
use function filter_var;
use function is_int;
use function is_string;
use function mb_strlen;
use function trim;

use const FILTER_VALIDATE_INT;

/**
 * Entrada validada para o `SaveJustificationService`.
 */
final readonly class SaveJustificationInput
{
    public function __construct(
        public int $classroomId,
        public int $studentId,
        public int $day,
        public int $month,
        public int $year,
        public ?int $schedule,
        public ?int $disciplineId,
        public string $justification,
        public bool $allSchedulesOfDay,
        public bool $filterByYear,
    ) {
    }

    /**
     * Entrada a partir da requisicao de `ClassesController::actionSaveJustification`
     * ou `ClassesController::actionSaveJustifications`.
     *
     * @param array<string, mixed> $post
     * @throws ValidationFailedException
     */
    public static function fromClassesRequest(array $post, bool $allSchedulesOfDay = false): self
    {
        $errors = [];

        $classroomId = self::parsePositiveInt($post['classroomId'] ?? null, 'classroomId', 'Turma invalida.', $errors);
        $studentId = self::parsePositiveInt($post['studentId'] ?? null, 'studentId', 'Aluno invalido.', $errors);
        $day = self::parsePositiveInt($post['day'] ?? null, 'day', 'Dia invalido.', $errors);
        $month = self::parsePositiveInt($post['month'] ?? null, 'month', 'Mes invalido.', $errors);
        $year = self::parsePositiveInt($post['year'] ?? null, 'year', 'Ano invalido.', $errors);

        if ($day !== null && $month !== null && $year !== null && !checkdate($month, $day, $year)) {
            $errors['day'] = ['Data da aula invalida.'];
        }

        $schedule = self::parseOptionalPositiveInt($post['schedule'] ?? null, 'schedule', 'Horario invalido.', $errors);
        $justification = self::parseJustification($post['justification'] ?? '', $errors);

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para salvar justificativa.');
        }

        /** @var int $classroomId */
        /** @var int $studentId */
        /** @var int $day */
        /** @var int $month */
        /** @var int $year */
        return new self(
            classroomId: $classroomId,
            studentId: $studentId,
            day: $day,
            month: $month,
            year: $year,
            schedule: $schedule,
            disciplineId: null,
            justification: $justification,
            allSchedulesOfDay: $allSchedulesOfDay,
            filterByYear: true,
        );
    }

    /**
     * Entrada a partir de `DefaultController::actionStudentClassDiary` / `SaveJustification::exec`.
     * `stageFk` e ignorado como no legado.
     *
     * @param array<string, mixed> $params
     * @throws ValidationFailedException
     */
    public static function fromDiaryRequest(array $params): self
    {
        $errors = [];

        $classroomId = self::parsePositiveInt($params['classroomId'] ?? null, 'classroomId', 'Turma invalida.', $errors);
        $studentId = self::parsePositiveInt($params['studentId'] ?? null, 'studentId', 'Aluno invalido.', $errors);
        $parsedDate = self::parseBrDate($params['date'] ?? null, $errors);
        $schedule = self::parseOptionalPositiveInt($params['schedule'] ?? null, 'schedule', 'Horario invalido.', $errors);
        $disciplineId = self::parseOptionalPositiveInt($params['disciplineFk'] ?? null, 'disciplineFk', 'Disciplina invalida.', $errors);
        $justification = self::parseJustification($params['justification'] ?? '', $errors);

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para salvar justificativa.');
        }

        /** @var int $classroomId */
        /** @var int $studentId */
        /** @var DateTimeImmutable $parsedDate */
        return new self(
            classroomId: $classroomId,
            studentId: $studentId,
            day: (int) $parsedDate->format('j'),
            month: (int) $parsedDate->format('n'),
            year: (int) $parsedDate->format('Y'),
            schedule: $schedule,
            disciplineId: $disciplineId,
            justification: $justification,
            allSchedulesOfDay: false,
            filterByYear: false,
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

    private const int MAX_JUSTIFICATION_LENGTH = 200;

    /**
     * @param array<string, list<string>> $errors
     */
    private static function parseJustification(mixed $value, array &$errors): string
    {
        if ($value === null) {
            return '';
        }
        if (is_string($value)) {
            if (mb_strlen($value, 'UTF-8') > self::MAX_JUSTIFICATION_LENGTH) {
                $errors['justification'] = ['A justificativa deve ter no maximo 200 caracteres.'];
            }

            return $value;
        }

        $errors['justification'] = ['Justificativa invalida.'];

        return '';
    }
}
