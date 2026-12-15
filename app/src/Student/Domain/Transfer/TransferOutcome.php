<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Transfer;

enum TransferOutcome: string
{
    case Transferred = 'transferred';
    case OriginNotSelected = 'origin_not_selected';
    case ValidationFailed = 'validation_failed';
}
