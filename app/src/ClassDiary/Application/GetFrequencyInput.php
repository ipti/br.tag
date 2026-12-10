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
 * Entrada validada para o `GetFrequencyService`.
 *
 * Sem superglobais, sem sessao e sem acoplamento ao Yii.
 */
final readonly class GetFrequencyInput
{
    public const string MODE_MONTH = 'month';
    public const string MODE_DAY = 'day';

    public const string GRANULARITY_EXACT_DATE = 'exact_date';
    public const string GRANULARITY_MONTH_ONLY = 'month_only';

    /**
     * @param self::MODE_*        $mode
     * @param self::GRANULARITY_* $availabilityGranularity
     */
    public function __construct(
        public int $classroomId,
        public int $year,
        public int $month,
        public ?int $day,
        public ?int $disciplineId,
        public string $mode,
        public string $availabilityGranularity,
        public bool $considerEnrollmentDate,
    ) {
    }

    /**
     * Constroi a entrada da grade mensal (`ClassesController::actionGetFrequency`).
     *
     * @param array<string, mixed> $post
     * @throws ValidationFailedException
     */
    public static function forMonth(array $post): self
    {
        $errors = [];

        $classroomId = self::parsePositiveInt($post['classroom'] ?? null, 'classroom', 'Turma invalida.', $errors);
        $year = self::parsePositiveInt($post['year'] ?? null, 'year', 'Ano invalido.', $errors);
        $month = self::parsePositiveInt($post['month'] ?? null, 'month', 'Mes invalido.', $errors);
        if ($month !== null && ($month < 1 || $month > 12)) {
            $errors['month'] = ['Mes invalido.'];
        }
        $disciplineId = self::parseOptionalPositiveInt($post['discipline'] ?? null, 'discipline', 'Disciplina invalida.', $errors);

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para consultar frequencia.');
        }

        /** @var int $classroomId */
        /** @var int $year */
        /** @var int $month */
        return new self(
            classroomId: $classroomId,
            year: $year,
            month: $month,
            day: null,
            disciplineId: $disciplineId,
            mode: self::MODE_MONTH,
            availabilityGranularity: self::GRANULARITY_EXACT_DATE,
            considerEnrollmentDate: true,
        );
    }

    /**
     * Constroi a entrada da tela do dia do professor (`GetFrequency::exec` / `DefaultController`).
     *
     * @throws ValidationFailedException
     */
    public static function forDay(mixed $classroomFk, mixed $date, mixed $disciplineFk = null): self
    {
        $errors = [];

        $classroomId = self::parsePositiveInt($classroomFk, 'classroomFk', 'Turma invalida.', $errors);
        $parsedDate = self::parseBrDate($date, $errors);
        $disciplineId = self::parseOptionalPositiveInt($disciplineFk, 'disciplineFk', 'Disciplina invalida.', $errors);

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para consultar frequencia.');
        }

        /** @var int $classroomId */
        /** @var DateTimeImmutable $parsedDate */
        return new self(
            classroomId: $classroomId,
            year: (int) $parsedDate->format('Y'),
            month: (int) $parsedDate->format('n'),
            day: (int) $parsedDate->format('j'),
            disciplineId: $disciplineId,
            mode: self::MODE_DAY,
            availabilityGranularity: self::GRANULARITY_MONTH_ONLY,
            considerEnrollmentDate: false,
        );
    }

    public function isMonthMode(): bool
    {
        return $this->mode === self::MODE_MONTH;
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
