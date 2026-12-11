<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use DateTimeImmutable;
use Tag\Shared\Exception\ValidationFailedException;

use function checkdate;
use function filter_var;
use function is_int;
use function is_string;
use function trim;

use const FILTER_VALIDATE_INT;

/**
 * Entrada validada para o `SaveFrequencyService`.
 *
 * Sem `$_POST`, sem sessao e sem `Yii::app()`.
 */
final readonly class SaveFrequencyInput
{
    public function __construct(
        public int $classroomId,
        public int $day,
        public int $month,
        public int $year,
        public ?int $schedule,
        public ?int $studentId,
        public bool $fault,
        public bool $allSchedulesOfDay,
        public bool $batchWhenStudentMissing,
        public bool $logWhenScheduleMissing,
        public ?int $disciplineId = null,
    ) {
    }

    /**
     * Constroi a entrada a partir do POST de `ClassesController::actionSaveFrequency`
     * ou `ClassesController::actionSaveFrequencies`.
     *
     * @param array<string, mixed> $post
     * @throws ValidationFailedException
     */
    public static function fromClassesRequest(array $post, bool $allSchedulesOfDay = false): self
    {
        $errors = [];

        $classroomId = self::parsePositiveInt($post['classroomId'] ?? null, 'classroomId', 'Turma invalida.', $errors);
        $day = self::parsePositiveInt($post['day'] ?? null, 'day', 'Dia invalido.', $errors);
        $month = self::parsePositiveInt($post['month'] ?? null, 'month', 'Mes invalido.', $errors);
        $year = self::parsePositiveInt($post['year'] ?? null, 'year', 'Ano invalido.', $errors);

        if ($day !== null && $month !== null && $year !== null && !checkdate($month, $day, $year)) {
            $errors['day'] = ['Data da aula invalida.'];
        }

        $schedule = self::parseOptionalPositiveInt($post['schedule'] ?? null, 'schedule', 'Horario invalido.', $errors);
        $studentId = self::parseOptionalPositiveInt($post['studentId'] ?? null, 'studentId', 'Aluno invalido.', $errors);
        $disciplineId = self::parseOptionalPositiveInt($post['discipline'] ?? null, 'discipline', 'Disciplina invalida.', $errors);

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para salvar frequencia.');
        }

        /** @var int $classroomId */
        /** @var int $day */
        /** @var int $month */
        /** @var int $year */
        return new self(
            classroomId: $classroomId,
            day: $day,
            month: $month,
            year: $year,
            schedule: $schedule,
            studentId: $studentId,
            fault: self::parseFaultFlag($post['fault'] ?? null),
            allSchedulesOfDay: $allSchedulesOfDay,
            batchWhenStudentMissing: true,
            logWhenScheduleMissing: false,
            disciplineId: $disciplineId,
        );
    }

    /**
     * Constroi a entrada a partir do POST de `DefaultController::actionSaveFresquency`.
     * Ignora `stageFk`, que hoje nao e utilizado na gravacao.
     *
     * @param array<string, mixed> $post
     * @throws ValidationFailedException
     */
    public static function fromDiaryRequest(array $post): self
    {
        $errors = [];

        $classroomId = self::parsePositiveInt($post['classroom_id'] ?? null, 'classroom_id', 'Turma invalida.', $errors);
        $parsedDate = self::parseBrDate($post['date'] ?? null, $errors);
        $schedule = self::parseOptionalPositiveInt($post['schedule'] ?? null, 'schedule', 'Horario invalido.', $errors);
        $studentId = self::parseOptionalPositiveInt($post['studentId'] ?? null, 'studentId', 'Aluno invalido.', $errors);

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para salvar frequencia.');
        }

        /** @var int $classroomId */
        /** @var DateTimeImmutable $parsedDate */
        return new self(
            classroomId: $classroomId,
            day: (int) $parsedDate->format('j'),
            month: (int) $parsedDate->format('n'),
            year: (int) $parsedDate->format('Y'),
            schedule: $schedule,
            studentId: $studentId,
            fault: self::parseFaultFlag($post['fault'] ?? null),
            allSchedulesOfDay: false,
            batchWhenStudentMissing: false,
            logWhenScheduleMissing: true,
        );
    }

    public function classDate(): DateTimeImmutable
    {
        return (new DateTimeImmutable())->setDate($this->year, $this->month, $this->day)->setTime(0, 0);
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private static function parsePositiveInt(mixed $raw, string $field, string $message, array &$errors): ?int
    {
        $parsed = self::toPositiveInt($raw);
        if ($parsed === null) {
            $errors[$field] = [$message];
        }

        return $parsed;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private static function parseOptionalPositiveInt(mixed $raw, string $field, string $message, array &$errors): ?int
    {
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return null;
        }

        $parsed = self::toPositiveInt($raw);
        if ($parsed === null) {
            $errors[$field] = [$message];
        }

        return $parsed;
    }

    private static function toPositiveInt(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : null;
        }

        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        $filtered = filter_var(trim($raw), FILTER_VALIDATE_INT);

        return ($filtered !== false && $filtered > 0) ? $filtered : null;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private static function parseBrDate(mixed $raw, array &$errors): ?DateTimeImmutable
    {
        if (!is_string($raw) || trim($raw) === '') {
            $errors['date'] = ['Data da aula obrigatoria (dd/mm/aaaa).'];

            return null;
        }

        $trimmed = trim($raw);
        $parsed = DateTimeImmutable::createFromFormat('!d/m/Y', $trimmed);
        if ($parsed === false || $parsed->format('d/m/Y') !== $trimmed) {
            $errors['date'] = ['Data da aula invalida (use dd/mm/aaaa).'];

            return null;
        }

        return $parsed;
    }

    private static function parseFaultFlag(mixed $raw): bool
    {
        if (is_int($raw)) {
            return $raw === 1;
        }

        if (is_string($raw)) {
            return trim($raw) === '1';
        }

        return $raw === true;
    }
}
