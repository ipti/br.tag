<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * Entrada de uma unidade (nota ou conceito, faltas e aulas dadas) no lançamento do diário.
 */
final readonly class ReleaseGradeEntry
{
    public function __construct(
        public float|int|string|null $value,
        public float|int|string|null $faults = null,
        public float|int|string|null $givenClasses = null,
    ) {
    }
}
