<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

/**
 * Descritor imutavel do dataset sintetico do golden master dos pedidos de alimentos (R3-FOODS-01).
 *
 * Os ids sao fixos (faixa alta, sem colisao com dados de teste) e os textos vem do Faker com semente fixa.
 * `symbolize()` e `symbolForId()` traduzem valores reais para rotulos estaveis, de modo que os snapshots nao
 * carregam CPF, UUID nem ids gerados pelo banco.
 */
final class FoodsGoldenMasterDataset
{
    public const NOTICE_ID = 990001;
    public const REQUEST_ID = 990001;
    public const FOOD_A_ID = 990001;
    public const FOOD_B_ID = 990002;
    public const FARMER_1_ID = 990001;
    public const FARMER_2_ID = 990002;
    public const ITEM_A_ID = 990001;
    public const ITEM_B_ID = 990002;

    public const ITEM_A_AMOUNT = 10.0;
    public const ITEM_A_UNIT = 'Kg';
    public const ITEM_B_AMOUNT = 5.0;
    public const ITEM_B_UNIT = 'unidade';

    public function __construct(
        public readonly string $requestReferenceId,
        public readonly string $unknownReferenceId,
        public readonly string $farmer1Cpf,
        public readonly string $farmer2Cpf,
        public readonly string $unknownCpf,
    ) {
    }

    /**
     * Rotulo estavel para um valor de dominio (CPF ou reference_id) usado em requisicoes.
     */
    public function symbolize(string $value): string
    {
        return match ($value) {
            $this->requestReferenceId => '{request.reference_id}',
            $this->unknownReferenceId => '{reference_id.unknown}',
            $this->farmer1Cpf => '{farmer.1.cpf}',
            $this->farmer2Cpf => '{farmer.2.cpf}',
            $this->unknownCpf => '{cpf.unknown}',
            default => $value,
        };
    }

    /**
     * Rotulo estavel para um id do dataset (food, farmer, request, notice). Ids desconhecidos viram "unmapped".
     */
    public function symbolForId(?int $id, string $kind): ?string
    {
        if ($id === null) {
            return null;
        }

        $map = match ($kind) {
            'food' => [self::FOOD_A_ID => 'food.A', self::FOOD_B_ID => 'food.B'],
            'farmer' => [self::FARMER_1_ID => 'farmer.1', self::FARMER_2_ID => 'farmer.2'],
            'request' => [self::REQUEST_ID => 'request'],
            'notice' => [self::NOTICE_ID => 'notice'],
            default => [],
        };

        return $map[$id] ?? 'unmapped';
    }
}
