<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

/**
 * Resultado da gravacao de justificativa de falta (`SaveJustificationService`).
 */
final readonly class SaveJustificationResult
{
    public function __construct(
        public int $schedulesProcessed,
        public int $savedCount,
        public bool $logged,
    ) {
    }
}
