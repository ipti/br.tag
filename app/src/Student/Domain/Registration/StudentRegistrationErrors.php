<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Registration;

final readonly class StudentRegistrationErrors
{
    /**
     * @param array<string, list<string>> $identification
     * @param array<string, list<string>> $documentsAndAddress
     * @param array<string, list<string>> $restrictions
     * @param array<string, list<string>> $disorder
     * @param array<string, list<string>> $enrollment
     */
    public function __construct(
        public array $identification = [],
        public array $documentsAndAddress = [],
        public array $restrictions = [],
        public array $disorder = [],
        public array $enrollment = [],
    ) {
    }

    public static function empty(): self
    {
        return new self();
    }

    public function hasAny(): bool
    {
        return $this->identification !== []
            || $this->documentsAndAddress !== []
            || $this->restrictions !== []
            || $this->disorder !== []
            || $this->enrollment !== [];
    }
}
