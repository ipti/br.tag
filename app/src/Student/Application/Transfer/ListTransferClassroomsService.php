<?php

declare(strict_types=1);

namespace Tag\Student\Application\Transfer;

use Tag\Shared\Auth\UserContext;
use Tag\Student\Infrastructure\Yii\Transfer\TransferRepository;

final class ListTransferClassroomsService
{
    public function __construct(
        private readonly TransferRepository $repository,
    ) {
    }

    public function handle(ListTransferClassroomsInput $input, UserContext $user): ListTransferClassroomsResult
    {
        $year = $user->year ?? 0;

        return new ListTransferClassroomsResult(
            options: $this->repository->listAvailableClassrooms($input->schoolInepId, $year),
        );
    }
}
