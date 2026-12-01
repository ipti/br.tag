<?php

declare(strict_types=1);

namespace Tag\Foods\Infrastructure\Yii;

use Food;

/**
 * Repositório Yii do catálogo de alimentos (`food`).
 *
 * Não é `final` para os testes unitários substituírem por uma versão em memória.
 */
class FoodCatalogRepository
{
    /**
     * Existe um alimento com esse id? (Os itens aceitos e recebidos têm FK para `food`: sem esta checagem, um id
     * inexistente fazia o banco lançar uma exceção.)
     */
    public function exists(int $foodId): bool
    {
        FoodsModels::load();

        return Food::model()->exists('id = :id', [':id' => $foodId]);
    }
}
