<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Deletion;

enum StudentDeletionOutcome: string
{
    case Deleted = 'deleted';
    case NotDeletable = 'not_deletable';
}
