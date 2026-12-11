<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Domain\Enrollment\EnrollmentDeletionPolicy;
use Tag\Student\Infrastructure\Yii\Enrollment\EnrollmentRepository;

final class CheckEnrollmentDeletionService
{
    public function __construct(
        private readonly EnrollmentRepository $repository,
        private readonly EnrollmentDeletionPolicy $policy,
    ) {
    }

    public function handle(CheckEnrollmentDeletionInput $input, UserContext $user): CheckEnrollmentDeletionResult
    {
        $enrollment = $this->repository->findScopedEnrollment($input->enrollmentId, $user);
        if ($enrollment === null) {
            throw new NotFoundException('The requested page does not exist.');
        }

        $counts = $this->repository->countEnrollmentCheckDependencies($enrollment->id);
        $verdict = $this->policy->evaluateEnrollmentCheck(
            $counts->faults,
            $counts->grades,
            $counts->gradeResults,
        );

        return new CheckEnrollmentDeletionResult(
            blocked: $verdict->blocked,
            message: $verdict->message,
        );
    }
}
