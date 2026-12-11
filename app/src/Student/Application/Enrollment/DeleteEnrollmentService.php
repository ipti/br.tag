<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Infrastructure\Yii\Enrollment\EnrollmentRepository;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;

final class DeleteEnrollmentService
{
    public function __construct(
        private readonly EnrollmentRepository $repository,
        private readonly StudentAuditLog $auditLog,
    ) {
    }

    public function handle(DeleteEnrollmentInput $input, UserContext $user): DeleteEnrollmentResult
    {
        $enrollment = $this->repository->findScopedEnrollment($input->enrollmentId, $user);
        if ($enrollment === null) {
            throw new NotFoundException('The requested page does not exist.');
        }

        $deleted = $this->repository->deleteById($enrollment->id);
        if ($deleted) {
            $this->auditLog->record(
                'enrollment',
                $enrollment->id,
                'D',
                $enrollment->studentName . '|' . $enrollment->classroomName,
            );
        }

        return new DeleteEnrollmentResult(
            deleted: $deleted,
            enrollment: $enrollment,
        );
    }
}
