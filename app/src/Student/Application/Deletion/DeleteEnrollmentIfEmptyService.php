<?php

declare(strict_types=1);

namespace Tag\Student\Application\Deletion;

use Tag\Shared\Auth\UserContext;
use Tag\Student\Domain\Enrollment\EnrollmentDeletionPolicy;
use Tag\Student\Infrastructure\Yii\Deletion\StudentDeletionRepository;

final class DeleteEnrollmentIfEmptyService
{
    public function __construct(
        private readonly StudentDeletionRepository $repository,
        private readonly EnrollmentDeletionPolicy $policy,
    ) {
    }

    public function handle(DeleteEnrollmentIfEmptyInput $input, UserContext $user): DeleteEnrollmentIfEmptyResult
    {
        $counts = $this->repository->countStudentFileEnrollmentDependencies($input->enrollmentId, $user);
        $verdict = $this->policy->evaluateStudentFileCheck(
            $counts->faults,
            $counts->nonZeroGrades,
            $counts->gradeResults,
        );

        if (!$verdict->blocked) {
            $this->repository->deleteEnrollmentWithHistory($counts->enrollmentId);
        }

        return new DeleteEnrollmentIfEmptyResult(
            deleted: !$verdict->blocked,
            message: $verdict->message,
        );
    }
}
