<?php

declare(strict_types=1);

namespace Tag\Shared\Db;

/**
 * Executa um trecho de trabalho dentro de uma transação.
 *
 * Os services dependem desta interface e não do Yii, então os testes unitários usam uma implementação falsa.
 */
interface TransactionManager
{
    /**
     * Roda `$work` numa transação. Se já houver uma transação ativa, reaproveita-a: o Yii 1 não aninha transações,
     * então quem abriu a transação é quem confirma ou desfaz. Se não houver, abre uma, confirma ao terminar e
     * desfaz se `$work` lançar uma exceção (que é relançada).
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;
}
