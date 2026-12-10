<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

/**
 * Resultado da gravacao de conteudos ministrados (`SaveClassContentsService`).
 */
final readonly class SaveClassContentsResult
{
    public function __construct(
        public int $daysProcessed,
        public int $contentsDeleted,
        public int $contentsInserted,
        public ?int $createdCourseClassId,
        public bool $logged,
    ) {
    }
}
