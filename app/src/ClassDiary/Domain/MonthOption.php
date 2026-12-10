<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

/**
 * Opcao de mes do calendario escolar no formato esperado pela navegacao do diario.
 */
final readonly class MonthOption
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }
}
