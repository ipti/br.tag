<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Registration;

enum UpdateStudentOutcome: string
{
    case Updated = 'updated';
    case ValidationFailed = 'validation_failed';
    case DuplicateCpf = 'duplicate_cpf';
    case DuplicateCertificate = 'duplicate_certificate';
    case DuplicateEnrollment = 'duplicate_enrollment';
    case EnrollmentFailed = 'enrollment_failed';
}
