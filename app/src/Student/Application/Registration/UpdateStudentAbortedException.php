<?php

declare(strict_types=1);

namespace Tag\Student\Application\Registration;

use RuntimeException;
use Tag\Student\Domain\Registration\StudentUpdatePersistenceResult;

/**
 * Excecao interna usada para sinalizar rollback ao `TransactionManager`
 * quando a atualizacao composta do aluno falha em algum grupo ou na matricula inline.
 */
final class UpdateStudentAbortedException extends RuntimeException
{
    public function __construct(
        public readonly StudentUpdatePersistenceResult $persistenceResult,
    ) {
        parent::__construct('Atualização de aluno abortada por falha de validação/persistência.');
    }
}
