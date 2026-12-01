<?php

declare(strict_types=1);

namespace Tag\Foods\Infrastructure\Yii;

use FoodRequestItem;
use FoodRequestItemAccepted;
use FoodRequestItemReceived;
use Tag\Foods\Domain\FoodQuantity;

/**
 * Repositório Yii dos itens de uma solicitação: o que foi pedido (`food_request_item`), o que os agricultores
 * aceitaram (`food_request_item_accepted`) e o que entregaram (`food_request_item_received`).
 *
 * Não é `final` para os testes unitários substituírem por uma versão em memória.
 */
class FoodRequestItemRepository
{
    /**
     * @return list<FoodQuantity> os itens pedidos pela solicitação
     */
    public function findRequested(int $requestId): array
    {
        FoodsModels::load();
        $quantities = [];
        foreach (FoodRequestItem::model()->findAllByAttributes(['food_request_fk' => $requestId], ['order' => 'id ASC']) as $item) {
            $quantities[] = new FoodQuantity(ModelValue::int($item->getAttribute('food_fk')), ModelValue::string($item->getAttribute('measurementUnit')), ModelValue::float($item->getAttribute('amount')));
        }

        return $quantities;
    }

    /**
     * @return list<FoodQuantity> os itens já recebidos, de todos os agricultores
     */
    public function findReceived(int $requestId): array
    {
        FoodsModels::load();
        $quantities = [];
        foreach (FoodRequestItemReceived::model()->findAllByAttributes(['food_request_fk' => $requestId], ['order' => 'id ASC']) as $item) {
            $quantities[] = new FoodQuantity(ModelValue::int($item->getAttribute('food_fk')), ModelValue::string($item->getAttribute('measurementUnit')), ModelValue::float($item->getAttribute('amount')));
        }

        return $quantities;
    }

    /**
     * Esse agricultor já aceitou esse alimento nessa solicitação?
     */
    public function acceptedExists(int $requestId, int $foodId, int $farmerId): bool
    {
        FoodsModels::load();

        return FoodRequestItemAccepted::model()->exists(
            'food_request_fk = :request AND food_fk = :food AND farmer_fk = :farmer',
            [':request' => $requestId, ':food' => $foodId, ':farmer' => $farmerId],
        );
    }

    /**
     * @return bool true se gravou
     */
    public function saveAccepted(int $requestId, int $foodId, int $farmerId, float $amount, string $measurementUnit): bool
    {
        FoodsModels::load();
        $item = new FoodRequestItemAccepted();
        $item->food_fk = $foodId;
        $item->farmer_fk = $farmerId;
        $item->food_request_fk = $requestId;
        $item->amount = $amount;
        $item->measurementUnit = $measurementUnit;

        return $item->save();
    }

    /**
     * @return bool true se gravou
     */
    public function saveReceived(int $requestId, int $foodId, int $farmerId, float $amount, string $measurementUnit): bool
    {
        FoodsModels::load();
        $item = new FoodRequestItemReceived();
        $item->food_fk = $foodId;
        $item->farmer_fk = $farmerId;
        $item->food_request_fk = $requestId;
        $item->amount = $amount;
        $item->measurementUnit = $measurementUnit;

        return $item->save();
    }
}
