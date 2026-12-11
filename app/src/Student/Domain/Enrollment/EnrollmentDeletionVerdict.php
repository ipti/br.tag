<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Enrollment;

final readonly class EnrollmentDeletionVerdict
{
    public function __construct(
        public bool $blocked,
        public string $message,
    ) {
    }

    /**
     * @return array{block: bool, message: string}
     */
    public function toEnrollmentCheckPayload(): array
    {
        return [
            'block' => $this->blocked,
            'message' => $this->message,
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function toStudentFilePayload(): array
    {
        return [
            'success' => !$this->blocked,
            'message' => $this->message,
        ];
    }
}
