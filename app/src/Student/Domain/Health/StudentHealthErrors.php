<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Health;

final readonly class StudentHealthErrors
{
    /**
     * @param array<string, list<string>> $imc
     * @param array<string, list<string>> $disorder
     * @param array<string, list<string>> $identification
     * @param array<string, list<string>> $disorderHistory
     */
    public function __construct(
        public array $imc = [],
        public array $disorder = [],
        public array $identification = [],
        public array $disorderHistory = [],
    ) {
    }

    public static function empty(): self
    {
        return new self();
    }
}
