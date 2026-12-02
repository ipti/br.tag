<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods\Support;

use Tag\Foods\Domain\FoodQuantity;
use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestStatus;

/**
 * O "banco" em memória dos testes unitários dos services de pedidos de alimentos.
 *
 * Guarda o que os repositórios de verdade gravariam e permite injetar falhas de gravação. `snapshot()` e `restore()`
 * deixam `FoodsStoreTransactionManager` desfazer tudo, como um rollback.
 */
final class FoodsStore
{
    public const int REQUEST_ID = 10;
    public const string REFERENCE_ID = 'ref-0001';
    public const string CPF_1 = '11111111111';
    public const int FARMER_1 = 1;
    public const string CPF_2 = '22222222222';
    public const int FARMER_2 = 2;
    public const int FOOD_A = 101;
    public const int FOOD_B = 102;

    /** @var array<string, FoodRequestData> pela referência do br-nham */
    public array $requests = [];

    /** @var array<string, int> id do agricultor pelo CPF */
    public array $farmers = [];

    /** @var list<int> ids dos alimentos cadastrados */
    public array $foods = [];

    /** @var array<int, list<string>> escolas vinculadas por id da solicitação */
    public array $requestSchools = [];

    /** @var array<int, list<FoodQuantity>> itens pedidos, por id da solicitação */
    public array $requested = [];

    /** @var list<array{request: int, food: int, farmer: int, amount: float, unit: string}> */
    public array $accepted = [];

    /** @var list<array{request: int, food: int, farmer: int, amount: float, unit: string}> */
    public array $received = [];

    public bool $failAcceptedSave = false;

    public bool $failReceivedSave = false;

    /** @var array<string, list<string>> erros que a gravação do status devolve (vazio = grava) */
    public array $statusErrors = [];

    /** @var list<string> */
    public array $log = [];

    /**
     * Uma solicitação em `Enviada para agricultores` com o item A (10 Kg) e o B (5 unidade), e os dois agricultores.
     */
    public static function withRequest(): self
    {
        $store = new self();
        $store->requests[self::REFERENCE_ID] = new FoodRequestData(self::REQUEST_ID, self::REFERENCE_ID, FoodRequestStatus::Sent->value);
        $store->farmers = [self::CPF_1 => self::FARMER_1, self::CPF_2 => self::FARMER_2];
        $store->foods = [self::FOOD_A, self::FOOD_B];
        $store->requested[self::REQUEST_ID] = [
            new FoodQuantity(self::FOOD_A, 'Kg', 10.0),
            new FoodQuantity(self::FOOD_B, 'unidade', 5.0),
        ];

        return $store;
    }

    public function status(): string
    {
        return $this->requests[self::REFERENCE_ID]->status;
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'requests' => $this->requests,
            'accepted' => $this->accepted,
            'received' => $this->received,
        ];
    }

    /**
     * @param array<string, mixed> $snapshot
     */
    public function restore(array $snapshot): void
    {
        /** @var array<string, FoodRequestData> $requests */
        $requests = $snapshot['requests'];
        /** @var list<array{request: int, food: int, farmer: int, amount: float, unit: string}> $accepted */
        $accepted = $snapshot['accepted'];
        /** @var list<array{request: int, food: int, farmer: int, amount: float, unit: string}> $received */
        $received = $snapshot['received'];

        $this->requests = $requests;
        $this->accepted = $accepted;
        $this->received = $received;
    }
}
