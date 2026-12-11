<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

use Tag\Shared\Auth\UserContext;
use Tag\Student\Infrastructure\Yii\Enrollment\EnrollmentRepository;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;

final class RegisterEnrollmentService
{
    public function __construct(
        private readonly EnrollmentRepository $repository,
        private readonly StudentAuditLog $auditLog,
    ) {
    }

    public function handle(RegisterEnrollmentInput $input, UserContext $user): RegisterEnrollmentResult
    {
        $persisted = $this->repository->create($input->attributes, $user);

        if ($persisted->saved && $persisted->enrollment !== null) {
            $enrollment = $persisted->enrollment;
            $this->auditLog->record(
                'enrollment',
                $enrollment->id,
                'C',
                $enrollment->studentName . '|' . $enrollment->classroomName,
            );

            return new RegisterEnrollmentResult(
                created: true,
                enrollment: $enrollment,
                errors: [],
            );
        }

        return new RegisterEnrollmentResult(
            created: false,
            enrollment: null,
            errors: $persisted->errors,
        );
    }
}
