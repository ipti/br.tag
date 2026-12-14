<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Shared\Auth\UserContext;
use Tag\Student\Infrastructure\Yii\Health\StudentHealthRepository;

final class GetStudentImcSummaryService
{
    public function __construct(
        private readonly StudentHealthRepository $repository,
    ) {
    }

    public function handle(GetStudentImcSummaryInput $input, UserContext $user): GetStudentImcSummaryResult
    {
        $summary = $this->repository->getImcSummary($input->studentId, $user);

        return new GetStudentImcSummaryResult(
            studentId: $input->studentId,
            summary: $summary,
        );
    }
}
