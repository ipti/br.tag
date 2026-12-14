<?php

declare(strict_types=1);

namespace Tag\Student\Application\Transfer;

use Tag\Student\Domain\Transfer\TransferClassroomOption;

final readonly class ListTransferClassroomsResult
{
    /**
     * @param list<TransferClassroomOption> $options
     */
    public function __construct(
        public array $options,
    ) {
    }
}
