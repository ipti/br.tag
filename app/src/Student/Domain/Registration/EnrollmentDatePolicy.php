<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Registration;

use DateTimeImmutable;

/**
 * Politica de data da matricula inline do cadastro de aluno (`StudentController::actionCreate`).
 *
 * - Status `'1'` (matriculado): sempre devolve `$today`.
 * - Qualquer outro status: interpreta `$postedDate` em `d/m/Y` e devolve `Y-m-d`,
 *   caindo em `$today` quando vazia ou invalida.
 */
final class EnrollmentDatePolicy
{
    public static function resolve(string $status, ?string $postedDate, string $today): string
    {
        if ($status === '1') {
            return $today;
        }

        if ($postedDate === null || $postedDate === '') {
            return $today;
        }

        $parsed = DateTimeImmutable::createFromFormat('d/m/Y', $postedDate);

        return $parsed !== false ? $parsed->format('Y-m-d') : $today;
    }
}
