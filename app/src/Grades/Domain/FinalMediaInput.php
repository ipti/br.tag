<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * DTO puro de entrada para `FinalMediaPolicy::calculate()`.
 *
 * @phpstan-type UnitSpec array{
 *     semester: ?int,
 *     weight: float|int|string|null,
 *     partialRecoveryOrder: ?int
 * }
 * @phpstan-type FinalRecoverySpec array{
 *     calculationKind: CalculationKind,
 *     formula: GradeFormula,
 *     averageFormula: ?string,
 *     weightFinalRecovery: float|int|string|null,
 *     weightFinalMedia: float|int|string|null,
 *     grade: float|int|string|null
 * }
 */
final readonly class FinalMediaInput
{
    /**
     * @param list<float|int|string|null> $unitGrades Notas `grade_1..N` em ordem das unidades.
     * @param ?list<UnitSpec> $unitSpecs Metadados das unidades (`null` quando chamador omite `$gradesStudent`).
     * @param list<float|int|string|null> $ruleUnitWeights Pesos de `grade_unity` da regra (usados em `Weighted`).
     * @param array<int, float|int|string|null> $partialRecoveryGrades Mapa `order => rec_partial_<order>`.
     * @param ?FinalRecoverySpec $finalRecovery Configuração da unidade `RF` (`null` se não houver unidade `RF`).
     */
    public function __construct(
        public CalculationKind $calculationKind,
        public GradeFormula $formula,
        public array $unitGrades,
        public ?array $unitSpecs,
        public array $ruleUnitWeights,
        public array $partialRecoveryGrades,
        public float|int|string|null $semAverage1,
        public float|int|string|null $semAverage2,
        public float|int|string|null $semRecPartial1,
        public float|int|string|null $semRecPartial2,
        public float $approvationMedia,
        public bool $hasFinalRecovery,
        public ?array $finalRecovery = null
    ) {
    }

    /**
     * @param ?FinalRecoverySpec $finalRecovery
     */
    public function withFinalRecovery(?array $finalRecovery): self
    {
        return new self(
            calculationKind: $this->calculationKind,
            formula: $this->formula,
            unitGrades: $this->unitGrades,
            unitSpecs: $this->unitSpecs,
            ruleUnitWeights: $this->ruleUnitWeights,
            partialRecoveryGrades: $this->partialRecoveryGrades,
            semAverage1: $this->semAverage1,
            semAverage2: $this->semAverage2,
            semRecPartial1: $this->semRecPartial1,
            semRecPartial2: $this->semRecPartial2,
            approvationMedia: $this->approvationMedia,
            hasFinalRecovery: $this->hasFinalRecovery,
            finalRecovery: $finalRecovery,
        );
    }
}
