<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use CDbConnection;
use Tag\Shared\Db\TransactionManager;
use Throwable;
use Yii;

/**
 * Transações sobre a conexão do Yii (`Yii::app()->db`).
 *
 * O Yii 1 não aninha transações: um segundo `beginTransaction()` com outra ativa lança exceção. Por isso, quando já
 * existe uma transação ativa (aberta por outro service, por código legado ou pelo teste de integração), este
 * gerenciador roda o trabalho dentro dela e deixa o commit e o rollback para quem a abriu.
 */
final class YiiTransactionManager implements TransactionManager
{
    /**
     * @param CDbConnection|null $connection conexão a usar; sem ela, usa `Yii::app()->db` no momento da chamada
     */
    public function __construct(private readonly ?CDbConnection $connection = null)
    {
    }

    public function transactional(callable $work): mixed
    {
        $connection = $this->connection ?? Yii::app()->getDb();

        if ($this->hasActiveTransaction($connection)) {
            return $work();
        }

        $transaction = $connection->beginTransaction();

        try {
            $result = $work();
            $transaction->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($transaction->getActive()) {
                try {
                    $transaction->rollback();
                } catch (Throwable) {
                    // Se o próprio rollback falhar, a exceção que importa é a original, que segue abaixo.
                }
            }

            throw $exception;
        }
    }

    /**
     * O PHPDoc do Yii diz que `getCurrentTransaction()` devolve sempre uma transação, mas o código devolve null
     * quando não há nenhuma ativa. Passar o valor por um parâmetro `mixed` impede o PHPStan de tratá-lo como
     * sempre presente.
     */
    private function hasActiveTransaction(CDbConnection $connection): bool
    {
        return $this->isNotNull($connection->getCurrentTransaction());
    }

    private function isNotNull(mixed $value): bool
    {
        return $value !== null;
    }
}
