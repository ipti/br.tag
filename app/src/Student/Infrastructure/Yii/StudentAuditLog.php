<?php

declare(strict_types=1);

namespace Tag\Student\Infrastructure\Yii;

use Log;

/**
 * Fachada concreta (nao final, para duble em testes) sobre `Log::saveAction()`.
 */
class StudentAuditLog
{
    public function record(string $reference, int|string $referenceIds, string $crud, ?string $additionalInfo = null): void
    {
        Log::saveAction($reference, $referenceIds, $crud, $additionalInfo);
    }
}
