<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * DTO puro de regra de avaliação e suas unidades, devolvido por `GradeRulesRepository`.
 *
 * @phpstan-type UnitSpec array{
 *     semester: ?int,
 *     weight: float|int|string|null,
 *     partialRecoveryOrder: ?int
 * }
 * @phpstan-type FinalRecoveryConfig array{
 *     unityId: int,
 *     calculationKind: CalculationKind,
 *     formula: GradeFormula,
 *     averageFormula: ?string,
 *     weightFinalRecovery: float|int|string|null,
 *     weightFinalMedia: float|int|string|null
 * }
 */
final readonly class GradeRulesData
{
    /**
     * @param list<float|int|string|null> $ruleUnitWeights Pesos de `grade_unity` da regra (para `Weighted`).
     * @param list<UnitSpec>              $unitSpecs       Metadados das unidades (`U`, `UC`, `UR`) em ordem.
     * @param ?FinalRecoveryConfig        $finalRecovery   Configuração da unidade `RF`, ou null se ausente.
     */
    public function __construct(
        public int $id,
        public string $ruleType,
        public CalculationKind $calculationKind,
        public GradeFormula $formula,
        public ?float $approvationMedia,
        public ?float $finalRecoverMedia,
        public bool $hasFinalRecovery,
        public array $ruleUnitWeights,
        public array $unitSpecs,
        public int $countUnities,
        public ?array $finalRecovery = null,
    ) {
    }
}
