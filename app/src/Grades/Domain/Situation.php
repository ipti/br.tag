<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * Situações possíveis calculadas por `SituationPolicy` para uma disciplina.
 */
enum Situation: string
{
    case Approved = 'APROVADO';
    case Disapproved = 'REPROVADO';
    case Recovery = 'RECUPERAÇÃO';
}
