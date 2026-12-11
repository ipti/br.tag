<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Enrollment;

use DateTimeImmutable;

/**
 * Representa a transicao de status durante a alteracao de uma matricula
 * (`EnrollmentController::actionUpdate`).
 *
 * Preserva deliberadamente a decisao legada de gravacao do historico de status
 * (`shouldRecordHistoryLegacy`): no legado, a atribuicao em massa dos dados do formulario
 * sobrescreve `status` no model antes da comparacao com o `status` enviado no POST,
 * fazendo com que o historico nunca seja gravado quando `status` vem no POST
 * (pergunta 5 do epico / issue #1481, coberta pelo golden master R4-STUDENT-06).
 */
final readonly class EnrollmentStatusChange
{
    public function __construct(
        public ?string $previousStatus,
        public ?string $assignedStatus,
        public ?string $postedStatus,
    ) {
    }

    /**
     * Regra legada preservada: compara o status do model ja apos atribuicao em massa
     * com o status recebido no POST (tratando `null` e `''` como equivalentes, como no `!=` do legado).
     */
    public function shouldRecordHistoryLegacy(): bool
    {
        return ($this->assignedStatus ?? '') !== ($this->postedStatus ?? '');
    }

    /**
     * Indica se houve mudanca real de status em relacao ao valor persistido antes da edicao.
     * Mantido disponivel para futura decisao de produto (pergunta 5 / issue #1481).
     */
    public function hasRealStatusChange(): bool
    {
        return ($this->previousStatus ?? '') !== ($this->postedStatus ?? '');
    }

    /**
     * Converte `enrollment_date` armazenada (`Y-m-d`) para o formato de formulario (`d/m/Y`),
     * caindo na data atual quando vazia, `0000-00-00` ou invalida (como no legado).
     */
    public static function formatDateForForm(?string $rawDate, ?DateTimeImmutable $now = null): string
    {
        $reference = $now ?? new DateTimeImmutable();
        if ($rawDate === null || $rawDate === '' || $rawDate === '0000-00-00') {
            return $reference->format('d/m/Y');
        }

        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $rawDate);

        return ($parsed !== false ? $parsed : $reference)->format('d/m/Y');
    }
}
