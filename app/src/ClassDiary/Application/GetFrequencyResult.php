<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Domain\FrequencyTable;

/**
 * Resultado da consulta de frequencia (`GetFrequencyService`).
 */
final readonly class GetFrequencyResult
{
    public function __construct(
        public bool $valid,
        public ?FrequencyTable $table = null,
        public ?string $error = null,
    ) {
    }

    public static function ok(FrequencyTable $table): self
    {
        return new self(valid: true, table: $table, error: null);
    }

    public static function error(string $message): self
    {
        return new self(valid: false, table: null, error: $message);
    }
}
