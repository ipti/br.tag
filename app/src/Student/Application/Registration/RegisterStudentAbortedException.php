<?php

declare(strict_types=1);

namespace Tag\Student\Application\Registration;

use RuntimeException;
use Tag\Student\Domain\Registration\StudentRegistrationPersistenceResult;

/**
 * Excecao interna usada para sinalizar rollback ao `TransactionManager`
 * quando a persistencia composta do cadastro falha em algum grupo.
 */
final class RegisterStudentAbortedException extends RuntimeException
{
    public function __construct(
        public readonly StudentRegistrationPersistenceResult $persistenceResult,
    ) {
        parent::__construct('Cadastro de aluno abortado por falha de validação/persistência.');
    }
}
