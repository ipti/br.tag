<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

final readonly class CheckEnrollmentDeletionResult
{
    public function __construct(
        public bool $blocked,
        public string $message,
    ) {
    }

    /**
     * @return array{block: bool, message: string}
     */
    public function toLegacyPayload(): array
    {
        return [
            'block' => $this->blocked,
            'message' => $this->message,
        ];
    }
}
