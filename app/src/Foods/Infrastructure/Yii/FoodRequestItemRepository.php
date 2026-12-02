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
        return $this->findAcceptedId($requestId, $foodId, $farmerId) !== null;
    }

    /**
     * Devolve o `id` do aceite já registrado para `(request, food, farmer)`, ou `null` se não existir.
     */
    public function findAcceptedId(int $requestId, int $foodId, int $farmerId): ?int
    {
        FoodsModels::load();
        $record = FoodRequestItemAccepted::model()->find(
            'food_request_fk = :request AND food_fk = :food AND farmer_fk = :farmer',
            [':request' => $requestId, ':food' => $foodId, ':farmer' => $farmerId],
        );

        return $record instanceof FoodRequestItemAccepted
            ? ModelValue::int($record->getAttribute('id'))
            : null;
    }

    /**
     * @return bool true se gravou
     */
    public function saveAccepted(int $requestId, int $foodId, int $farmerId, float $amount, string $measurementUnit): bool
    {
        return $this->saveAcceptedReturningId($requestId, $foodId, $farmerId, $amount, $measurementUnit) !== null;
    }

    /**
     * Grava o aceite e devolve o `id` gerado (ou `null` se falhar).
     */
    public function saveAcceptedReturningId(int $requestId, int $foodId, int $farmerId, float $amount, string $measurementUnit): ?int
    {
        FoodsModels::load();
        $item = new FoodRequestItemAccepted();
        $item->food_fk = $foodId;
        $item->farmer_fk = $farmerId;
        $item->food_request_fk = $requestId;
        $item->amount = $amount;
        $item->measurementUnit = $measurementUnit;

        return $item->save() ? ModelValue::int($item->getAttribute('id')) : null;
    }

    /**
     * @return bool true se gravou
     */
    public function saveReceived(int $requestId, int $foodId, int $farmerId, float $amount, string $measurementUnit): bool
    {
        return $this->saveReceivedReturningId($requestId, $foodId, $farmerId, $amount, $measurementUnit) !== null;
    }

    /**
     * Grava o recebimento e devolve o `id` gerado (ou `null` se falhar).
     */
    public function saveReceivedReturningId(int $requestId, int $foodId, int $farmerId, float $amount, string $measurementUnit): ?int
    {
        FoodsModels::load();
        $item = new FoodRequestItemReceived();
        $item->food_fk = $foodId;
        $item->farmer_fk = $farmerId;
        $item->food_request_fk = $requestId;
        $item->amount = $amount;
        $item->measurementUnit = $measurementUnit;

        return $item->save() ? ModelValue::int($item->getAttribute('id')) : null;
    }
}
