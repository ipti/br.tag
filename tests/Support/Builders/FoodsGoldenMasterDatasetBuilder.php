<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use PDO;

use function array_keys;
use function array_map;
use function implode;
use function sprintf;

/**
 * Monta (e remove) o dataset sintetico do golden master dos pedidos de alimentos (R3-FOODS-01).
 *
 * Diferente dos demais builders, este grava com COMMIT usando uma conexao PDO propria: o servidor HTTP que executa
 * o controller legado e outro processo, que nao enxerga a transacao desfeita do IntegrationTestCase. Por isso
 * `cleanup()` apaga tudo por id, em ordem de FK, e e chamado antes e depois de cada caso.
 *
 * Dataset: 1 edital, 1 solicitacao com reference_id e 2 itens, 2 alimentos e 2 agricultores com CPF valido fake.
 */
final class FoodsGoldenMasterDatasetBuilder
{
    public const SEED = 20261201;

    /** Status que o actionCreate legado grava ao enviar a solicitacao aos agricultores. */
    public const INITIAL_REQUEST_STATUS = 'Enviada para agricultores';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Alinha o banco de teste com o schema de producao nas duas diferencas que o `tests/_data/schema.sql` ainda
     * nao tem: a tabela `food_request_item_accepted` e `food_request.status` como VARCHAR(100) (migration
     * 2025-28-03_update_food_request_item). Idempotente; vira no-op quando o schema.sql for regenerado.
     */
    public function alignSchemaWithProduction(): void
    {
        $statusType = $this->pdo->query(
            'SELECT DATA_TYPE FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'food_request' AND COLUMN_NAME = 'status'"
        );
        if ($statusType !== false && $statusType->fetchColumn() === 'enum') {
            $this->pdo->exec("ALTER TABLE food_request MODIFY COLUMN status VARCHAR(100) NULL DEFAULT 'Em andamento'");
        }

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS food_request_item_accepted ('
            . ' id INT(11) NOT NULL AUTO_INCREMENT,'
            . ' food_fk INT(11) NULL,'
            . ' farmer_fk INT(11) NULL,'
            . ' food_request_fk INT(11) NULL,'
            . ' amount FLOAT NULL,'
            . " measurementUnit ENUM('g','Kg','l','pacote','unidade') NULL,"
            . ' created_at DATETIME DEFAULT NULL,'
            . ' updated_at DATETIME DEFAULT NULL,'
            . ' date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' CONSTRAINT fk_food_request_item_accepted_food_fk FOREIGN KEY (food_fk) REFERENCES food(id),'
            . ' CONSTRAINT fk_food_request_item_accepted_farmer_fk FOREIGN KEY (farmer_fk) REFERENCES farmer_register(id),'
            . ' CONSTRAINT fk_food_request_item_accepted_food_requestfk FOREIGN KEY (food_request_fk) REFERENCES food_request(id),'
            . ' PRIMARY KEY (id)'
            . ') ENGINE=InnoDB'
        );
    }

    /**
     * Apaga o dataset e tudo que o controller gravou a partir dele, em ordem de FK.
     */
    public function cleanup(): void
    {
        $request = FoodsGoldenMasterDataset::REQUEST_ID;
        $foods = implode(',', [FoodsGoldenMasterDataset::FOOD_A_ID, FoodsGoldenMasterDataset::FOOD_B_ID]);
        $farmers = implode(',', [FoodsGoldenMasterDataset::FARMER_1_ID, FoodsGoldenMasterDataset::FARMER_2_ID]);

        foreach (['food_request_item_accepted', 'food_request_item_received'] as $table) {
            $this->pdo->exec(sprintf(
                'DELETE FROM %s WHERE food_request_fk = %d OR food_fk IN (%s) OR farmer_fk IN (%s)',
                $table,
                $request,
                $foods,
                $farmers
            ));
        }

        $this->pdo->exec(sprintf('DELETE FROM food_request_item WHERE food_request_fk = %d OR food_fk IN (%s)', $request, $foods));
        $this->pdo->exec(sprintf('DELETE FROM food_request_vs_farmer_register WHERE food_request_fk = %d OR farmer_fk IN (%s)', $request, $farmers));
        $this->pdo->exec(sprintf('DELETE FROM food_request WHERE id = %d', $request));
        $this->pdo->exec(sprintf('DELETE FROM farmer_register WHERE id IN (%s)', $farmers));
        $this->pdo->exec(sprintf('DELETE FROM food_notice WHERE id = %d', FoodsGoldenMasterDataset::NOTICE_ID));
        $this->pdo->exec(sprintf('DELETE FROM food WHERE id IN (%s)', $foods));
    }

    /**
     * Limpa e recria o dataset (commitado) com semente fixa.
     */
    public function seed(): FoodsGoldenMasterDataset
    {
        $this->cleanup();

        $faker = FakerFactory::create(self::SEED);

        $farmer1Cpf = (string) $faker->cpf(false);
        $farmer2Cpf = $farmer1Cpf;
        while ($farmer2Cpf === $farmer1Cpf) {
            $farmer2Cpf = (string) $faker->cpf(false);
        }
        $unknownCpf = $farmer1Cpf;
        while ($unknownCpf === $farmer1Cpf || $unknownCpf === $farmer2Cpf) {
            $unknownCpf = (string) $faker->cpf(false);
        }

        $dataset = new FoodsGoldenMasterDataset(
            (string) $faker->uuid(),
            (string) $faker->uuid(),
            $farmer1Cpf,
            $farmer2Cpf,
            $unknownCpf
        );

        $this->insert('food', [
            'id' => FoodsGoldenMasterDataset::FOOD_A_ID,
            'description' => 'Alimento A ' . $faker->word(),
            'category' => 'Categoria Teste',
            'measurementUnit' => 'g',
        ]);
        $this->insert('food', [
            'id' => FoodsGoldenMasterDataset::FOOD_B_ID,
            'description' => 'Alimento B ' . $faker->word(),
            'category' => 'Categoria Teste',
            'measurementUnit' => 'u',
        ]);

        $this->insert('food_notice', [
            'id' => FoodsGoldenMasterDataset::NOTICE_ID,
            'name' => 'Edital ' . $faker->words(2, true),
            'date' => '2026-01-15',
            'status' => 'Ativo',
        ]);

        $this->insert('farmer_register', [
            'id' => FoodsGoldenMasterDataset::FARMER_1_ID,
            'name' => $faker->name(),
            'cpf' => $dataset->farmer1Cpf,
            'group_type' => 'Fornecedor Individual',
            'status' => 'Ativo',
        ]);
        $this->insert('farmer_register', [
            'id' => FoodsGoldenMasterDataset::FARMER_2_ID,
            'name' => $faker->name(),
            'cpf' => $dataset->farmer2Cpf,
            'group_type' => 'Fornecedor Individual',
            'status' => 'Ativo',
        ]);

        $this->insert('food_request', [
            'id' => FoodsGoldenMasterDataset::REQUEST_ID,
            'date' => '2026-01-15 08:00:00',
            'status' => self::INITIAL_REQUEST_STATUS,
            'notice_fk' => FoodsGoldenMasterDataset::NOTICE_ID,
            'reference_id' => $dataset->requestReferenceId,
        ]);

        $this->insert('food_request_item', [
            'id' => FoodsGoldenMasterDataset::ITEM_A_ID,
            'food_fk' => FoodsGoldenMasterDataset::FOOD_A_ID,
            'amount' => FoodsGoldenMasterDataset::ITEM_A_AMOUNT,
            'measurementUnit' => FoodsGoldenMasterDataset::ITEM_A_UNIT,
            'food_request_fk' => FoodsGoldenMasterDataset::REQUEST_ID,
        ]);
        $this->insert('food_request_item', [
            'id' => FoodsGoldenMasterDataset::ITEM_B_ID,
            'food_fk' => FoodsGoldenMasterDataset::FOOD_B_ID,
            'amount' => FoodsGoldenMasterDataset::ITEM_B_AMOUNT,
            'measurementUnit' => FoodsGoldenMasterDataset::ITEM_B_UNIT,
            'food_request_fk' => FoodsGoldenMasterDataset::REQUEST_ID,
        ]);

        return $dataset;
    }

    /**
     * Pre-condicao de um caso: um recebimento ja registrado para a solicitacao do dataset.
     */
    public function insertReceived(int $foodId, int $farmerId, float $amount, string $unit): void
    {
        $this->insert('food_request_item_received', [
            'food_fk' => $foodId,
            'farmer_fk' => $farmerId,
            'food_request_fk' => FoodsGoldenMasterDataset::REQUEST_ID,
            'amount' => $amount,
            'measurementUnit' => $unit,
        ]);
    }

    /**
     * @param array<string, int|float|string|null> $values
     */
    private function insert(string $table, array $values): void
    {
        $columns = implode(', ', array_keys($values));
        $placeholders = implode(', ', array_map(static fn (string $column): string => ':' . $column, array_keys($values)));

        $statement = $this->pdo->prepare(sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, $columns, $placeholders));
        $statement->execute($values);
    }
}
