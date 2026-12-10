<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

use DateTimeImmutable;

/**
 * Politica pura de elegibilidade de uma matricula para receber falta em determinada data.
 *
 * Preserva fielmente as duas variantes legadas caracterizadas no golden master (R4-CLASSDIARY-07):
 * - `$considerEnrollmentDate = true` (`ClassesController`): status 1 exige `classDate > enrollment_date`.
 * - `$considerEnrollmentDate = false` (`StudentService`): status 1 sempre elegivel.
 * - Status 2 (transferido): elegivel apenas quando `transfer_date` existe e `classDate <= transfer_date`.
 * - Status 11 (falecido): nunca elegivel.
 * - Status 13 (saiu e retornou): elegivel quando `school_readmission_date` existe,
 *   `classDate < school_readmission_date` e (`class_transfer_date` ausente ou `classDate > class_transfer_date`).
 * - Qualquer outro status (ou ausente): elegivel.
 */
final class FaultEligibilityPolicy
{
    public function isEligible(
        EnrollmentWindow $window,
        DateTimeImmutable $classDate,
        bool $considerEnrollmentDate,
    ): bool {
        $normalizedClassDate = $classDate->setTime(0, 0);

        return match ($window->status) {
            '1' => !$considerEnrollmentDate
                || $window->enrollmentDate === null
                || $normalizedClassDate > $window->enrollmentDate->setTime(0, 0),
            '2' => $window->transferDate !== null
                && $normalizedClassDate <= $window->transferDate->setTime(0, 0),
            '11' => false,
            '13' => $window->schoolReadmissionDate !== null
                && $normalizedClassDate < $window->schoolReadmissionDate->setTime(0, 0)
                && ($window->classTransferDate === null || $normalizedClassDate > $window->classTransferDate->setTime(0, 0)),
            default => true,
        };
    }
}
