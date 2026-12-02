<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RateLimit\Infrastructure\Yii;

use CDbConnection;
use DateTimeImmutable;
use Tag\Shared\Auth\RateLimit\AuthAttemptRepository;
use Tag\Shared\Auth\SqlRowMapper;
use Yii;

/**
 * Repositório Yii (`CDbConnection`) de `api_auth_attempt` com upsert atômico por `(bucket, window_start)`.
 */
final class YiiAuthAttemptRepository implements AuthAttemptRepository
{
    public function __construct(private readonly ?CDbConnection $connection = null)
    {
    }

    public function incrementBucket(string $bucketHash, DateTimeImmutable $windowStart): int
    {
        $db = $this->db();
        $formattedWindow = SqlRowMapper::formatUtc($windowStart);

        $db->createCommand(
            'INSERT INTO api_auth_attempt (bucket, window_start, attempts) '
            . 'VALUES (:bucket, :window_start, 1) '
            . 'ON DUPLICATE KEY UPDATE attempts = attempts + 1',
        )->execute([
            ':bucket' => $bucketHash,
            ':window_start' => $formattedWindow,
        ]);

        $attempts = $db->createCommand(
            'SELECT attempts FROM api_auth_attempt WHERE bucket = :bucket AND window_start = :window_start',
        )->queryScalar([
            ':bucket' => $bucketHash,
            ':window_start' => $formattedWindow,
        ]);

        return SqlRowMapper::asInt($attempts);
    }

    public function pruneOlderThan(DateTimeImmutable $cutoff): int
    {
        return $this->db()->createCommand()->delete(
            'api_auth_attempt',
            'window_start < :cutoff',
            [':cutoff' => SqlRowMapper::formatUtc($cutoff)],
        );
    }

    private function db(): CDbConnection
    {
        return $this->connection ?? Yii::app()->getDb();
    }
}
