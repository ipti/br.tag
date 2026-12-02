<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RefreshToken\Infrastructure;

use PDO;
use PDOException;
use Tag\Shared\Db\TransactionManager;
use Throwable;

/**
 * `TransactionManager` sobre `PDO`, reutilizável na API, nos comandos de console e nos testes de integração.
 */
final class PdoTransactionManager implements TransactionManager
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function transactional(callable $operation): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $operation();
        }

        $this->pdo->beginTransaction();
        try {
            $result = $operation();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            try {
                $this->pdo->rollBack();
            } catch (PDOException) {
                // Transação já pode ter sido encerrada implicitamente pelo banco.
            }

            throw $exception;
        }
    }
}
