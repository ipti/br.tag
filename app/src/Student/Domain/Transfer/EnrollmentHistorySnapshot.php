<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Transfer;

/**
 * Snapshot imutavel para gravacao de `StudentEnrollmentHistory`.
 *
 * Centraliza a regra de quais datas sao copiadas conforme o status atual da matricula:
 * - status `2` (transferido): inclui `transfer_date`;
 * - status `13` (remanejado/readmitido): inclui `class_transfer_date` e `school_readmission_date`;
 * - demais status (ex.: `1`): apenas `status` e `enrollment_date`.
 */
final readonly class EnrollmentHistorySnapshot
{
    public function __construct(
        public int $studentEnrollmentId,
        public ?int $status,
        public ?string $enrollmentDate,
        public ?string $transferDate,
        public ?string $classTransferDate,
        public ?string $schoolReadmissionDate,
    ) {
    }

    public static function fromEnrollment(
        int $enrollmentId,
        ?int $status,
        ?string $enrollmentDate,
        ?string $transferDate,
        ?string $classTransferDate,
        ?string $schoolReadmissionDate,
    ): self {
        return new self(
            studentEnrollmentId: $enrollmentId,
            status: $status,
            enrollmentDate: $enrollmentDate,
            transferDate: $status === 2 ? $transferDate : null,
            classTransferDate: $status === 13 ? $classTransferDate : null,
            schoolReadmissionDate: $status === 13 ? $schoolReadmissionDate : null,
        );
    }
}
