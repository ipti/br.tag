<?php

declare(strict_types=1);

namespace Tag\Foods\Domain;

use function array_key_exists;

/**
 * Decide se uma solicitação de alimentos foi recebida por inteiro.
 *
 * Regra decidida no R3-FOODS-03 (substitui o `&&` do `checkItemsReceived` do legado, que finalizava a solicitação
 * com recebimento parcial): para cada alimento pedido, **em cada unidade de medida**, a soma recebida precisa
 * alcançar a quantidade pedida.
 *
 * - Receber a mais não bloqueia.
 * - Unidade diferente não soma com outra: 5 `unidade` recebidas não cobrem 5 `Kg` pedidos.
 * - Alimento recebido que não foi pedido é ignorado.
 * - Sem nenhum item pedido, nunca está completa.
 * - A soma tem tolerância de `TOLERANCE`: as quantidades são `FLOAT` no banco e somas como 0,1 + 0,7 dão
 *   0,7999999999999999 em ponto flutuante.
 */
final class ReceivedItemsCompletionPolicy
{
    public const float TOLERANCE = 0.000001;

    /**
     * @param list<FoodQuantity> $requested itens pedidos (`food_request_item`)
     * @param list<FoodQuantity> $received  itens recebidos (`food_request_item_received`), de qualquer agricultor
     */
    public function isComplete(array $requested, array $received): bool
    {
        if ($requested === []) {
            return false;
        }

        $required = $this->totalsByFoodAndUnit($requested);
        $delivered = $this->totalsByFoodAndUnit($received);

        foreach ($required as $key => $amount) {
            $total = array_key_exists($key, $delivered) ? $delivered[$key] : 0.0;
            if ($total + self::TOLERANCE < $amount) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<FoodQuantity> $items
     *
     * @return array<string, float> soma por chave `<alimento>|<unidade>`
     */
    private function totalsByFoodAndUnit(array $items): array
    {
        $totals = [];
        foreach ($items as $item) {
            $key = $item->foodId . '|' . $item->measurementUnit;
            $totals[$key] = ($totals[$key] ?? 0.0) + $item->amount;
        }

        return $totals;
    }
}
