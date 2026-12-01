<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * Classifica a estratégia de cálculo da média final e da recuperação final
 * a partir do nome da fórmula em `grade_calculation.name`.
 *
 * Dívida registrada: o legado decide pelo nome textual da fórmula em vez de
 * um código estável no banco. Todo o mapeamento por nome fica centralizado aqui.
 */
enum CalculationKind: string
{
    case SemesterAverage = 'Média Semestral';
    case Weighted = 'Peso';
    case Other = 'other';

    public static function fromName(?string $name): self
    {
        return match ($name) {
            self::SemesterAverage->value => self::SemesterAverage,
            self::Weighted->value => self::Weighted,
            default => self::Other,
        };
    }
}
