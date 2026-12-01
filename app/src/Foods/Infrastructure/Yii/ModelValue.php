<?php

declare(strict_types=1);

namespace Tag\Foods\Infrastructure\Yii;

use function is_numeric;
use function is_string;

/**
 * Converte o que o ActiveRecord devolve (o PDO entrega texto mesmo em coluna numérica, e o PHPDoc dos models diz
 * `integer`) para o tipo que os DTOs declaram. Valor ausente ou não numérico vira 0 / 0,0 / texto vazio, como o
 * PHP faria no cast que o código legado fazia.
 */
final class ModelValue
{
    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    public static function float(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    public static function string(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        return is_numeric($value) ? (string) $value : '';
    }
}
