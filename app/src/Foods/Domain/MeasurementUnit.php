<?php

declare(strict_types=1);

namespace Tag\Foods\Domain;

use function strtolower;
use function trim;

/**
 * As unidades de medida que as tabelas de itens aceitam: o `ENUM('g','Kg','l','pacote','unidade')` de
 * `food_request_item`, `food_request_item_accepted` e `food_request_item_received`.
 *
 * O MySQL compara o ENUM sem diferenciar maiúsculas de minúsculas (`kg` é gravado como `Kg`); por isso a entrada é
 * aceita em qualquer caixa e normalizada para a grafia do banco, que é a que a soma recebida compara.
 */
enum MeasurementUnit: string
{
    case Gram = 'g';
    case Kilogram = 'Kg';
    case Liter = 'l';
    case Package = 'pacote';
    case Unit = 'unidade';

    /**
     * A unidade que o texto representa (sem diferenciar caixa nem espaços nas pontas), ou null se não existir.
     */
    public static function fromInput(string $text): ?self
    {
        $wanted = strtolower(trim($text));
        foreach (self::cases() as $unit) {
            if (strtolower($unit->value) === $wanted) {
                return $unit;
            }
        }

        return null;
    }

    /**
     * @return list<string> as grafias aceitas, para a mensagem de erro
     */
    public static function values(): array
    {
        $values = [];
        foreach (self::cases() as $unit) {
            $values[] = $unit->value;
        }

        return $values;
    }
}
