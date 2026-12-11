<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

use DateTimeImmutable;

/**
 * Politica pura e unificada de elegibilidade de uma matricula para receber falta em determinada data.
 *
 * Regras de negocio unificadas entre tela web (`ClassesController`) e diario do professor (`StudentService`):
 * - Status 1 (matriculado, #1387): elegivel se `enrollment_date` ausente ou `classDate >= enrollment_date`.
 * - Status 2 (transferido): elegivel apenas quando `transfer_date` existe e `classDate <= transfer_date`.
 * - Status 11 (falecido): nunca elegivel.
 * - Status 13 (saiu e retornou, #1389): elegivel fora do periodo de ausencia
 *   (`classDate < class_transfer_date` ou `classDate >= school_readmission_date`), com tratamento explicito de datas nulas.
 * - Qualquer outro status (ou ausente): elegivel.
 */
final class FaultEligibilityPolicy
{
    public function isEligible(
        EnrollmentWindow $window,
        DateTimeImmutable $classDate,
        bool $considerEnrollmentDate = true,
    ): bool {
        $normalizedClassDate = $classDate->setTime(0, 0);

        return match ($window->status) {
            '1' => $window->enrollmentDate === null
                || $normalizedClassDate >= $window->enrollmentDate->setTime(0, 0),
            '2' => $window->transferDate !== null
                && $normalizedClassDate <= $window->transferDate->setTime(0, 0),
            '11' => false,
            '13' => $this->isStatus13Eligible($window, $normalizedClassDate),
            default => true,
        };
    }

    private function isStatus13Eligible(EnrollmentWindow $window, DateTimeImmutable $classDate): bool
    {
        $transfer = $window->classTransferDate?->setTime(0, 0);
        $readmission = $window->schoolReadmissionDate?->setTime(0, 0);

        if ($transfer !== null && $readmission !== null) {
            return $classDate < $transfer || $classDate >= $readmission;
        }
        if ($readmission !== null) {
            return $classDate >= $readmission;
        }
        if ($transfer !== null) {
            return $classDate < $transfer;
        }

        return true;
    }
}
