<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use DateTimeImmutable;
use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;
use function is_array;
use function is_int;
use function is_string;
use function sprintf;
use function trim;

use const FILTER_VALIDATE_INT;

/**
 * Entrada validada para o `SaveClassContentsService` (tela mensal e tela do dia do professor).
 */
final readonly class SaveClassContentsInput
{
    public const string MODE_MONTH = 'month';
    public const string MODE_DAY = 'day';

    /**
     * @param self::MODE_* $mode
     * @param list<array{
     *     day: int,
     *     diary: string,
     *     contents: list<int>,
     *     students: list<array{id: int, diary: string}>
     * }> $entries
     */
    public function __construct(
        public int $classroomId,
        public int $month,
        public int $year,
        public ?int $day,
        public ?string $dateBr,
        public ?int $disciplineId,
        public string $mode,
        public bool $skipAlreadyLinked,
        public bool $updateDiaries,
        public array $entries,
        public bool $hasNewClassContent,
        public ?CreateCourseClassInput $newCourseClass,
    ) {
    }

    /**
     * Entrada a partir da tela mensal (`ClassesController::actionSaveClassContents`).
     *
     * @param array<string, mixed> $post
     * @throws ValidationFailedException
     */
    public static function fromMonthRequest(array $post): self
    {
        $errors = [];

        $classroomId = self::parsePositiveInt($post['classroom'] ?? null, 'classroom', 'Turma invalida.', $errors);
        $month = self::parsePositiveInt($post['month'] ?? null, 'month', 'Mes invalido.', $errors);
        if ($month !== null && ($month < 1 || $month > 12)) {
            $errors['month'] = ['Mes invalido.'];
        }
        $year = self::parsePositiveInt($post['year'] ?? null, 'year', 'Ano invalido.', $errors);
        $disciplineId = self::parseOptionalPositiveInt($post['discipline'] ?? null, 'discipline', 'Disciplina invalida.', $errors);

        $rawEntries = $post['classContents'] ?? null;
        $entries = [];
        if (!is_array($rawEntries)) {
            $errors['classContents'] = ['Lista de conteudos invalida.'];
        } else {
            foreach ($rawEntries as $rawEntry) {
                if (!is_array($rawEntry)) {
                    continue;
                }
                $day = self::parsePositiveInt($rawEntry['day'] ?? null, 'classContents', 'Dia invalido.', $errors);
                if ($day === null) {
                    continue;
                }

                $diary = is_string($rawEntry['diary'] ?? null) ? $rawEntry['diary'] : '';

                $contents = [];
                if (is_array($rawEntry['contents'] ?? null)) {
                    foreach ($rawEntry['contents'] as $contentId) {
                        $parsedId = self::parsePositiveInt($contentId, 'contents', 'Conteudo invalido.', $errors);
                        if ($parsedId !== null) {
                            $contents[] = $parsedId;
                        }
                    }
                }

                $students = [];
                if (is_array($rawEntry['students'] ?? null)) {
                    foreach ($rawEntry['students'] as $rawStudent) {
                        if (!is_array($rawStudent)) {
                            continue;
                        }
                        $studentId = self::parsePositiveInt($rawStudent['id'] ?? null, 'students', 'Aluno invalido.', $errors);
                        if ($studentId !== null) {
                            $students[] = [
                                'id' => $studentId,
                                'diary' => is_string($rawStudent['diary'] ?? null) ? $rawStudent['diary'] : '',
                            ];
                        }
                    }
                }

                $entries[] = [
                    'day' => $day,
                    'diary' => $diary,
                    'contents' => $contents,
                    'students' => $students,
                ];
            }
        }

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para salvar conteudos ministrados.');
        }

        /** @var int $classroomId */
        /** @var int $month */
        /** @var int $year */
        return new self(
            classroomId: $classroomId,
            month: $month,
            year: $year,
            day: null,
            dateBr: null,
            disciplineId: $disciplineId,
            mode: self::MODE_MONTH,
            skipAlreadyLinked: true,
            updateDiaries: true,
            entries: $entries,
            hasNewClassContent: false,
            newCourseClass: null,
        );
    }

    /**
     * Entrada a partir da tela do dia do professor (`DefaultController::actionSaveClassContents`
     * ou `SaveClassContents::exec`). `stageFk` e ignorado como no legado.
     *
     * @param array<string, mixed> $post
     * @throws ValidationFailedException
     */
    public static function fromDayRequest(array $post): self
    {
        $errors = [];

        $classroomId = self::parsePositiveInt($post['classroomFk'] ?? null, 'classroomFk', 'Turma invalida.', $errors);
        $parsedDate = self::parseBrDate($post['date'] ?? null, $errors);
        $disciplineId = self::parseOptionalPositiveInt($post['disciplineFk'] ?? null, 'disciplineFk', 'Disciplina invalida.', $errors);

        $contents = [];
        $rawContents = $post['classContent'] ?? null;
        if (is_array($rawContents)) {
            foreach ($rawContents as $contentId) {
                $parsedId = self::parsePositiveInt($contentId, 'classContent', 'Conteudo invalido.', $errors);
                if ($parsedId !== null) {
                    $contents[] = $parsedId;
                }
            }
        }

        // BUG PRESERVADO (#1397): jQuery serializa hasNewClassContent=false como string "false",
        // que e truthy no PHP ((bool) "false" === true). Preservar ate decisao da pergunta 10.
        $hasNew = (bool) ($post['hasNewClassContent'] ?? false);
        $newCourseClass = null;
        if ($hasNew) {
            try {
                $newCourseClass = CreateCourseClassInput::fromRaw(
                    $post['coursePlanId'] ?? null,
                    $post['content'] ?? '',
                    $post['methodology'] ?? '',
                    $post['abilities'] ?? null,
                );
            } catch (ValidationFailedException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $errors[$field] = $messages;
                }
            }
        }

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para salvar conteudos ministrados.');
        }

        /** @var int $classroomId */
        /** @var DateTimeImmutable $parsedDate */
        $day = (int) $parsedDate->format('j');
        $month = (int) $parsedDate->format('n');
        $year = (int) $parsedDate->format('Y');
        $dateBr = sprintf('%02d/%02d/%04d', $day, $month, $year);

        return new self(
            classroomId: $classroomId,
            month: $month,
            year: $year,
            day: $day,
            dateBr: $dateBr,
            disciplineId: $disciplineId,
            mode: self::MODE_DAY,
            skipAlreadyLinked: false,
            updateDiaries: false,
            entries: [
                [
                    'day' => $day,
                    'diary' => '',
                    'contents' => $contents,
                    'students' => [],
                ],
            ],
            hasNewClassContent: $hasNew,
            newCourseClass: $newCourseClass,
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
