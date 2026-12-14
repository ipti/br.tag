<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Registration;

enum RegistrationOutcome: string
{
    case Created = 'created';
    case ValidationFailed = 'validation_failed';
    case DuplicateCpf = 'duplicate_cpf';
    case DuplicateCertificate = 'duplicate_certificate';
}
