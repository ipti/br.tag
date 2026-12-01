<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods\Support;

use Tag\Shared\Db\TransactionManager;
use Throwable;

/**
 * Transação sobre o `FoodsStore`: se o trabalho lança uma exceção, devolve o "banco" ao estado de antes e relança.
 * Assim o teste prova que o service só é "tudo ou nada" porque usa `transactional()`.
 */
final class FoodsStoreTransactionManager implements TransactionManager
{
    public int $calls = 0;

    public int $rolledBack = 0;

    public function __construct(private readonly FoodsStore $store)
    {
    }

    public function transactional(callable $work): mixed
    {
        ++$this->calls;
        $snapshot = $this->store->snapshot();

        try {
            return $work();
        } catch (Throwable $exception) {
            $this->store->restore($snapshot);
            ++$this->rolledBack;

            throw $exception;
        }
    }
}
