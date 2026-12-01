<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Foods\GoldenMaster;

use PDO;
use Tag\Tests\Support\Builders\FoodsGoldenMasterDataset;

use function array_values;
use function sprintf;

/**
 * Le o estado das tabelas afetadas pelas actions legadas e o normaliza para o snapshot:
 * linhas ordenadas por id, ids gerados pelo banco viram ordinais (#1, #2...), chaves do dataset viram rotulos
 * e datas escritas com NOW() viram "<datetime>" (null continua null, o que registra se o codigo tocou a coluna).
 */
final class FoodsStateReader
{
    private const MASKED_DATETIME = '<datetime>';

    public function __construct(private readonly PDO $pdo, private readonly FoodsGoldenMasterDataset $dataset)
    {
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function read(): array
    {
        return [
            'food_request' => $this->requests(),
            'food_request_item_accepted' => $this->items('food_request_item_accepted'),
            'food_request_item_received' => $this->items('food_request_item_received'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function requests(): array
    {
        $rows = $this->fetch(sprintf('SELECT * FROM food_request WHERE id = %d ORDER BY id', FoodsGoldenMasterDataset::REQUEST_ID));

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'id' => $this->dataset->symbolForId((int) $row['id'], 'request'),
                'status' => $row['status'],
                'notice' => $this->dataset->symbolForId($this->intOrNull($row['notice_fk']), 'notice'),
                'reference_id' => $row['reference_id'] === null ? null : $this->dataset->symbolize((string) $row['reference_id']),
                'date' => $row['date'],
                'created_at' => $this->maskDatetime($row['created_at']),
                'updated_at' => $this->maskDatetime($row['updated_at']),
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(string $table): array
    {
        $rows = $this->fetch(sprintf(
            'SELECT * FROM %s WHERE food_request_fk = %d ORDER BY id',
            $table,
            FoodsGoldenMasterDataset::REQUEST_ID
        ));

        $result = [];
        foreach (array_values($rows) as $index => $row) {
            $result[] = [
                'id' => '#' . ($index + 1),
                'food' => $this->dataset->symbolForId($this->intOrNull($row['food_fk']), 'food'),
                'farmer' => $this->dataset->symbolForId($this->intOrNull($row['farmer_fk']), 'farmer'),
                'request' => $this->dataset->symbolForId($this->intOrNull($row['food_request_fk']), 'request'),
                'amount' => $row['amount'] === null ? null : (float) $row['amount'],
                'measurementUnit' => $row['measurementUnit'],
                'created_at' => $this->maskDatetime($row['created_at']),
                'updated_at' => $this->maskDatetime($row['updated_at']),
                'date' => $this->maskDatetime($row['date']),
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetch(string $sql): array
    {
        $statement = $this->pdo->query($sql);

        return $statement === false ? [] : $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function intOrNull(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function maskDatetime(mixed $value): ?string
    {
        return $value === null ? null : self::MASKED_DATETIME;
    }
}
