<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function ctype_digit;
use function is_scalar;

/**
 * DTO imutável de entrada para `ListStageAndCalendarOptionsService::handle()`: o `id` da etapa de ensino do POST.
 *
 * O `id` precisa ser um inteiro (texto só de dígitos, com zeros à esquerda aceitos: `014` vale 14); ausente, vazio,
 * negativo, decimal ou lista é `ValidationFailedException` (400), como o SEC-1 já exigia.
 */
final readonly class ListStageAndCalendarOptionsInput
{
    public function __construct(public int $stageId)
    {
    }

    /**
     * @param array<array-key, mixed> $post o POST da requisição
     *
     * @throws ValidationFailedException o `id` não é um inteiro
     */
    public static function fromArray(array $post): self
    {
        $stageId = $post['id'] ?? null;
        if (!is_scalar($stageId) || !ctype_digit((string) $stageId)) {
            throw ValidationFailedException::forField('id', 'O identificador da etapa é inválido.');
        }

        return new self((int) $stageId);
    }
}
