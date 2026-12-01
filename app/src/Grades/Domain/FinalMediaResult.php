<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * Resultado puro do cálculo de média final e eventual média após recuperação final.
 */
final readonly class FinalMediaResult
{
    public function __construct(
        public float $finalMedia,
        public ?float $recFinal = null
    ) {
    }
}
