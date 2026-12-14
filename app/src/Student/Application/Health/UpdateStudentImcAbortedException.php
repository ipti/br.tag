<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use RuntimeException;
use Tag\Student\Domain\Health\StudentHealthPersistenceResult;

final class UpdateStudentImcAbortedException extends RuntimeException
{
    public function __construct(
        public readonly StudentHealthPersistenceResult $persistenceResult,
    ) {
        parent::__construct('Atualização de IMC abortada por falha de validação/persistência.');
    }
}
