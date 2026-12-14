<?php

declare(strict_types=1);

namespace Tag\Student\Application\Deletion;

use RuntimeException;

/**
 * Excecao interna usada para sinalizar rollback ao `TransactionManager`
 * quando alguma matricula nao pode ser apagada durante a exclusao do aluno.
 */
final class DeleteStudentAbortedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Exclusão de aluno abortada.');
    }
}
