<?php

declare(strict_types=1);

namespace Tag\Student\Application\Transfer;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;
use function is_scalar;

use const FILTER_VALIDATE_INT;

final readonly class TransferStudentInput
{
    public function __construct(
        public int $studentId,
        public ?int $originEnrollmentId,
        public string $targetSchoolInep,
        public int $targetClassroomId,
        public string $transferDate,
        public string $observation,
        public string $today,
    ) {
    }

    /**
     * @param array<string, mixed> $enrollmentPayload
     */
    public static function fromRaw(
        mixed $rawStudentId,
        mixed $rawOriginEnrollmentId,
        array $enrollmentPayload,
        string $today,
    ): self {
        $studentId = filter_var($rawStudentId, FILTER_VALIDATE_INT);
        if ($studentId === false || $studentId <= 0) {
            throw new ValidationFailedException(['id' => ['Aluno inválido.']], 'Aluno inválido.');
        }

        $targetSchoolInep = isset($enrollmentPayload['school_inep_id_fk']) && is_scalar($enrollmentPayload['school_inep_id_fk'])
            ? (string) $enrollmentPayload['school_inep_id_fk']
            : '';
        $targetClassroomId = filter_var($enrollmentPayload['classroom_fk'] ?? null, FILTER_VALIDATE_INT);
        if ($targetSchoolInep === '' || $targetClassroomId === false || $targetClassroomId <= 0) {
            throw new ValidationFailedException(
                ['classroom_fk' => ['Escola ou turma de destino inválida.']],
                'Escola ou turma de destino inválida.',
            );
        }

        $parsedOrigin = filter_var($rawOriginEnrollmentId, FILTER_VALIDATE_INT);
        $originEnrollmentId = ($parsedOrigin !== false && $parsedOrigin > 0) ? $parsedOrigin : null;

        $transferDate = isset($enrollmentPayload['transfer_date']) && is_scalar($enrollmentPayload['transfer_date'])
            ? (string) $enrollmentPayload['transfer_date']
            : '';
        $observation = isset($enrollmentPayload['observation']) && is_scalar($enrollmentPayload['observation'])
            ? (string) $enrollmentPayload['observation']
            : '';

        return new self(
            studentId: $studentId,
            originEnrollmentId: $originEnrollmentId,
            targetSchoolInep: $targetSchoolInep,
            targetClassroomId: $targetClassroomId,
            transferDate: $transferDate,
            observation: $observation,
            today: $today,
        );
    }
}
