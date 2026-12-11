<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

/**
 * Distribui a lista de atividades complementares do formulário nas seis colunas `complementary_activity_type_1..6`.
 *
 * Reproduz o trecho de `DefaultController::actionCreate` que lê `$compActs[0..5]`: posição ausente (ou nula) vira
 * `null`, e o que passar de seis itens é descartado. Os valores seguem crus: a validação numérica é do model.
 */
final class ComplementaryActivitySlots
{
    public const int SLOTS = 6;

    /**
     * @param array<array-key, mixed> $activities
     *
     * @return array<int, mixed> coluna (1 a 6) => valor ou `null`
     */
    public static function distribute(array $activities): array
    {
        $slots = [];
        for ($slot = 1; $slot <= self::SLOTS; ++$slot) {
            $slots[$slot] = $activities[$slot - 1] ?? null;
        }

        return $slots;
    }
}
