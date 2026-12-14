<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

use Tag\Shared\Auth\UserContext;
use Tag\Student\Infrastructure\Yii\Enrollment\EnrollmentRepository;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;

final class ChangeEnrollmentService
{
    public const FLASH_TYPE_SUCCESS = 'success';
    public const FLASH_MESSAGE_SUCCESS = 'Matrícula alterada com sucesso!';

    public function __construct(
        private readonly EnrollmentRepository $enrollments,
        private readonly StudentAuditLog $auditLog,
    ) {
    }

    public function handle(ChangeEnrollmentInput $input, UserContext $user): ChangeEnrollmentResult
    {
        $outcome = $this->enrollments->update($input->enrollmentId, $input->attributes, $user);

        if ($outcome->saved && $outcome->enrollment !== null) {
            $this->auditLog->record(
                'enrollment',
                $outcome->enrollment->id,
                'U',
                $outcome->enrollment->studentName . '|' . $outcome->enrollment->classroomName,
            );

            return new ChangeEnrollmentResult(
                saved: true,
                enrollment: $outcome->enrollment,
                displayEnrollmentDate: $outcome->displayEnrollmentDate,
                historyRecorded: $outcome->historyRecorded,
                errors: [],
                flashType: self::FLASH_TYPE_SUCCESS,
                flashMessage: self::FLASH_MESSAGE_SUCCESS,
            );
        }

        return new ChangeEnrollmentResult(
            saved: false,
            enrollment: $outcome->enrollment,
            displayEnrollmentDate: $outcome->displayEnrollmentDate,
            historyRecorded: $outcome->historyRecorded,
            errors: $outcome->errors,
            flashType: null,
            flashMessage: null,
        );
    }
}
