<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Shared\Auth\UserContext;
use Tag\Student\Infrastructure\Yii\Health\StudentHealthRepository;

final class DeleteStudentImcService
{
    public function __construct(
        private readonly StudentHealthRepository $repository,
    ) {
    }

    public function handle(DeleteStudentImcInput $input, UserContext $user): DeleteStudentImcResult
    {
        $studentId = $this->repository->deleteImc($input->imcId, $user);

        return new DeleteStudentImcResult(
            imcId: $input->imcId,
            studentId: $studentId,
        );
    }
}
