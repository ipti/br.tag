<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use function count;

/**
 * Resultado de `BatchUpdateEnrollmentsService::handle()`: as matrículas gravadas, na ordem do POST.
 */
final readonly class BatchUpdateEnrollmentsResult
{
    /**
     * @param list<int> $updatedEnrollmentIds
     */
    public function __construct(public array $updatedEnrollmentIds)
    {
    }

    public function updatedCount(): int
    {
        return count($this->updatedEnrollmentIds);
    }
}
