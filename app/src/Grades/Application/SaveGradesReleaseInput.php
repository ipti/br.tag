<?php

declare(strict_types=1);

namespace Tag\Grades\Application;

use Tag\Grades\Domain\ReleaseGradeEntry;
use Tag\Grades\Domain\ReleaseStudentGrades;
use Tag\Shared\Exception\ValidationFailedException;

use function array_values;
use function count;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function preg_match;
use function trim;

/**
 * DTO imutável de entrada para `SaveGradesReleaseService::handle()`.
 */
final readonly class SaveGradesReleaseInput
{
    public const int MAX_UNITIES = 8;

    /**
     * @param list<ReleaseStudentGrades> $students
     */
    public function __construct(
        public int $classroomId,
        public int $disciplineId,
        public string $rule,
        public array $students,
    ) {
    }

    /**
     * Valida e converte o payload HTTP da action `saveGradesRelease`.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws ValidationFailedException
     */
    public static function fromArray(array $data): self
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];

        $classroomId = self::parsePositiveInt($data['classroom'] ?? null);
        if ($classroomId === null) {
            $errors['classroom'][] = 'A turma é obrigatória e deve ser um identificador válido.';
        }

        $disciplineId = self::parsePositiveInt($data['discipline'] ?? null);
        if ($disciplineId === null) {
            $errors['discipline'][] = 'A disciplina é obrigatória e deve ser um identificador válido.';
        }

        $rule = self::parseRule($data['rule'] ?? null, $errors);
        $students = self::parseStudents($data['students'] ?? null, $errors);

        if ($errors !== []) {
            throw new ValidationFailedException($errors);
        }

        return new self(
            classroomId: $classroomId ?? 0,
            disciplineId: $disciplineId ?? 0,
            rule: $rule,
            students: $students,
        );
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private static function parseRule(mixed $raw, array &$errors): string
    {
        if ($raw === null) {
            return '';
        }

        if (!is_string($raw)) {
            $errors['rule'][] = 'O tipo de regra informado é inválido.';

            return '';
        }

        return trim($raw);
    }

    /**
     * @param array<string, list<string>> $errors
     *
     * @return list<ReleaseStudentGrades>
     */
    private static function parseStudents(mixed $raw, array &$errors): array
    {
        if (!is_array($raw)) {
            $errors['students'][] = 'A lista de estudantes é obrigatória.';

            return [];
        }

        $students = [];
        foreach (array_values($raw) as $index => $item) {
            $prefix = 'students.' . $index;
            if (!is_array($item)) {
                $errors[$prefix][] = 'Os dados do estudante devem ser um objeto.';
                continue;
            }

            $enrollmentId = self::parsePositiveInt($item['enrollmentId'] ?? null);
            if ($enrollmentId === null) {
                $errors[$prefix . '.enrollmentId'][] = 'A matrícula do estudante é obrigatória e deve ser um identificador válido.';
            }

            $recFinal = self::parseScalarOrNull($item['recFinal'] ?? null, $prefix . '.recFinal', $errors);
            $finalConcept = self::parseScalarOrNull($item['finalConcept'] ?? null, $prefix . '.finalConcept', $errors);
            $grades = self::parseGrades($item['grades'] ?? [], $prefix . '.grades', $errors);

            if ($enrollmentId !== null) {
                $students[] = new ReleaseStudentGrades(
                    enrollmentId: $enrollmentId,
                    grades: $grades,
                    recFinal: $recFinal,
                    finalConcept: $finalConcept,
                );
            }
        }

        return $students;
    }

    /**
     * @param array<string, list<string>> $errors
     *
     * @return list<ReleaseGradeEntry>
     */
    private static function parseGrades(mixed $raw, string $field, array &$errors): array
    {
        if (!is_array($raw)) {
            $errors[$field][] = 'As notas das unidades devem ser uma lista.';

            return [];
        }

        $values = array_values($raw);
        if (count($values) > self::MAX_UNITIES) {
            $errors[$field][] = 'Número de unidades excede o máximo suportado (8).';

            return [];
        }

        $grades = [];
        foreach ($values as $gradeIndex => $entry) {
            $entryPrefix = $field . '.' . $gradeIndex;
            if (!is_array($entry)) {
                $errors[$entryPrefix][] = 'Cada nota de unidade deve ser um objeto.';
                continue;
            }

            $grades[] = new ReleaseGradeEntry(
                value: self::parseScalarOrNull($entry['value'] ?? null, $entryPrefix . '.value', $errors),
                faults: self::parseScalarOrNull($entry['faults'] ?? null, $entryPrefix . '.faults', $errors),
                givenClasses: self::parseScalarOrNull($entry['givenClasses'] ?? null, $entryPrefix . '.givenClasses', $errors),
            );
        }

        return $grades;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private static function parseScalarOrNull(mixed $raw, string $field, array &$errors): float|int|string|null
    {
        if ($raw === null || is_string($raw) || is_int($raw) || is_float($raw)) {
            return $raw;
        }

        $errors[$field][] = 'O valor informado deve ser escalar ou vazio.';

        return null;
    }

    private static function parsePositiveInt(mixed $value): ?int
    {
        if (is_bool($value)) {
            return null;
        }

        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '' || preg_match('/^[1-9]\d*$/', $trimmed) !== 1) {
                return null;
            }

            return (int) $trimmed;
        }

        return null;
    }
}
