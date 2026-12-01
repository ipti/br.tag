<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * Política pura de decisão da situação do aluno em uma disciplina.
 *
 * Trata `$frequency === null` como "sem frequência registrada" (não reprova por falta)
 * e não conhece o quirk legado de `0`/`0.0 == null` (isolado na fachada até decisão
 * de produto em R2-GRADES-08).
 */
final class SituationPolicy
{
    public const float MINIMUM_FREQUENCY = 75.0;

    public function decide(
        float $finalMedia,
        float $approvationMedia,
        ?float $frequency,
        bool $hasFinalRecovery,
        ?float $recFinal,
        float $finalRecoverMedia
    ): Situation {
        if ($frequency !== null && $frequency < self::MINIMUM_FREQUENCY) {
            return Situation::Disapproved;
        }

        if ($finalMedia >= $approvationMedia) {
            return Situation::Approved;
        }

        if (!$hasFinalRecovery) {
            return Situation::Disapproved;
        }

        if ($recFinal === null) {
            return Situation::Recovery;
        }

        if ($recFinal >= $finalRecoverMedia) {
            return Situation::Approved;
        }

        return Situation::Disapproved;
    }
}
