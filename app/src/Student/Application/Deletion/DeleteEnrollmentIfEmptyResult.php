<?php

declare(strict_types=1);

namespace Tag\Student\Application\Deletion;

final readonly class DeleteEnrollmentIfEmptyResult
{
    public function __construct(
        public bool $deleted,
        public string $message,
    ) {
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function toPayload(): array
    {
        return [
            'success' => $this->deleted,
            'message' => $this->message,
        ];
    }
}
