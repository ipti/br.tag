<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function ctype_digit;
use function in_array;
use function is_array;
use function is_scalar;

/**
 * DTO imutável de entrada para `ReorderEnrollmentsService::handle()`: a lista `list` do POST da aba "Ordem diária".
 *
 * `fromArray()` confere o formato (SEC-4, R4-CLASSROOM-04): a lista precisa ser um array e cada item, um inteiro positivo
 * (texto só de dígitos, maior que zero); senão, `ValidationFailedException` (400). A lista vazia vale (não grava nada).
 * Ids repetidos são mantidos como vieram; quem decide o que fazer com eles é a política.
 */
final readonly class ReorderEnrollmentsInput
{
    /** Ordem alfabética pelo nome do aluno (`actionUpdateDailyOrder`). */
    public const string ALPHABETICAL = 'alphabetical';

    /** Ordem escolhida na tela, a da lista postada (`actionChangeEnrollments`). */
    public const string EXPLICIT = 'explicit';

    /**
     * @param string    $mode `ALPHABETICAL` ou `EXPLICIT`
     * @param list<int> $ids  ids das matrículas, na ordem postada
     */
    public function __construct(
        public string $mode,
        public array $ids,
    ) {
    }

    /**
     * @param string $mode `ALPHABETICAL` ou `EXPLICIT`
     * @param mixed  $list o `list` do POST (ausente = `null`)
     *
     * @throws ValidationFailedException a lista não é um array ou algum item não é um inteiro positivo
     */
    public static function fromArray(string $mode, mixed $list): self
    {
        if (!in_array($mode, [self::ALPHABETICAL, self::EXPLICIT], true)) {
            throw ValidationFailedException::forField('mode', 'Modo de ordenação desconhecido.');
        }
        if (!is_array($list)) {
            throw ValidationFailedException::forField('list', 'A lista de matrículas é obrigatória.');
        }

        $ids = [];
        foreach ($list as $item) {
            if (!is_scalar($item) || !ctype_digit((string) $item) || (int) $item < 1) {
                throw ValidationFailedException::forField('list', 'Cada item da lista precisa ser um id de matrícula.');
            }
            $ids[] = (int) $item;
        }

        return new self($mode, $ids);
    }
}
