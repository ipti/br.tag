<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Health;

final readonly class StudentImcSummary
{
    public function __construct(
        public ?float $highest,
        public ?float $lowest,
        public ?string $variationRate,
    ) {
    }
}
