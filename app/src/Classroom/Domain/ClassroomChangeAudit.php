<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

use function array_unique;
use function array_values;
use function is_int;
use function is_numeric;
use function is_string;
use function sort;
use function trim;

use const SORT_REGULAR;

/**
 * Quando a atualização da turma registra no log a troca do calendário (`classroom_calendar`) e da regra de nota
 * (`classroom_grade_rules`).
 *
 * Compara os valores normalizados de forma estrita (`!==`), incluindo o conjunto completo de regras por etapa em turmas
 * multietapa (#1446).
 */
final class ClassroomChangeAudit
{
    public static function calendarChanged(int|string|null $stored, int|string|null $posted): bool
    {
        return self::normalizeId($stored) !== self::normalizeId($posted);
    }

    public static function gradeRuleChanged(int|string|null $storedMainRule, int|string|null $postedRule): bool
    {
        return self::normalizeId($storedMainRule) !== self::normalizeId($postedRule);
    }

    /**
     * Compara o conjunto completo de regras de avaliação (principal e por etapa em turmas multietapa) de forma estrita.
     *
     * @param list<int|string|null> $storedRules
     * @param list<int|string|null> $postedRules
     */
    public static function gradeRulesChanged(array $storedRules, array $postedRules): bool
    {
        return self::normalizeRuleSet($storedRules) !== self::normalizeRuleSet($postedRules);
    }

    private static function normalizeId(int|string|null $value): int|string|null
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (is_numeric($trimmed) && (float) $trimmed === (float) (int) $trimmed) {
            return (int) $trimmed;
        }

        return $trimmed;
    }

    /**
     * @param list<int|string|null> $rules
     *
     * @return list<int|string>
     */
    private static function normalizeRuleSet(array $rules): array
    {
        $normalized = [];
        foreach ($rules as $rule) {
            $id = self::normalizeId($rule);
            if ($id !== null) {
                $normalized[] = $id;
            }
        }
        $unique = array_values(array_unique($normalized, SORT_REGULAR));
        sort($unique);

        return $unique;
    }
}
