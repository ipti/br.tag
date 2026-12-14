<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use function ctype_digit;
use function is_array;
use function is_scalar;

/**
 * DTO imutável de entrada para `ListComplementaryActivitiesService::handle()`: as atividades complementares já escolhidas
 * no formulário (`Classroom[complementary_activity_type_1..6]`).
 *
 * Só entram os valores que são inteiros (texto só de dígitos); o resto (vazio, texto, negativo, tentativa de SQL) é
 * ignorado, como no legado (R0-SQL-08). `Classroom` ausente vale como nenhuma escolha.
 */
final readonly class ListComplementaryActivitiesInput
{
    private const int SLOTS = 6;

    /**
     * @param list<int> $selectedIds as atividades escolhidas, na ordem das colunas
     */
    public function __construct(public array $selectedIds)
    {
    }

    /**
     * @param array<array-key, mixed> $post o POST da requisição
     */
    public static function fromArray(array $post): self
    {
        $classroom = $post['Classroom'] ?? null;
        $attributes = is_array($classroom) ? $classroom : [];

        $selectedIds = [];
        for ($slot = 1; $slot <= self::SLOTS; ++$slot) {
            $selected = $attributes['complementary_activity_type_' . $slot] ?? null;
            if (is_scalar($selected) && ctype_digit((string) $selected)) {
                $selectedIds[] = (int) $selected;
            }
        }

        return new self($selectedIds);
    }
}
