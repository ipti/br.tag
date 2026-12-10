<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

/**
 * Resultado da gravacao de frequencia pelo `SaveFrequencyService`.
 */
final readonly class SaveFrequencyResult
{
    public function __construct(
        public int $classroomId,
        public int $schedulesProcessed,
        public int $faultsCreated,
        public bool $logged,
    ) {
    }
}
