<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Fakes;

use Tag\Shared\Db\TransactionManager;
use Throwable;

/**
 * TransactionManager para testes unitários dos services (sem banco e sem Yii).
 *
 * Executa o trabalho na hora e conta o que aconteceu, para o teste afirmar se a operação "confirmou" ou "desfez":
 * `$completed` sobe quando o trabalho termina e `$failed` quando ele lança uma exceção (que é relançada).
 */
final class FakeTransactionManager implements TransactionManager
{
    public int $calls = 0;

    public int $completed = 0;

    public int $failed = 0;

    public function transactional(callable $work): mixed
    {
        ++$this->calls;

        try {
            $result = $work();
        } catch (Throwable $exception) {
            ++$this->failed;

            throw $exception;
        }

        ++$this->completed;

        return $result;
    }
}
