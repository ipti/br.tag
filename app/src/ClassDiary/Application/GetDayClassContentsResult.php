<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

/**
 * Resultado da consulta diaria de conteudos ministrados (`GetDayClassContentsService`).
 *
 * Para usuarios sem papel `instructor`, `$courseClasses` e explicitamente `null`
 * (preservando o JSON legado sem emitir o aviso de variavel indefinida - issue #1398).
 */
final readonly class GetDayClassContentsResult
{
    /**
     * @param list<array<string, mixed>>|null $courseClasses
     * @param list<int>                       $classContents
     */
    public function __construct(
        public bool $valid,
        public ?array $courseClasses = null,
        public array $classContents = [],
        public ?string $error = null,
    ) {
    }

    /**
     * @param list<array<string, mixed>>|null $courseClasses
     * @param list<int>                       $classContents
     */
    public static function ok(?array $courseClasses, array $classContents): self
    {
        return new self(
            valid: true,
            courseClasses: $courseClasses,
            classContents: $classContents,
            error: null,
        );
    }

    public static function error(string $message): self
    {
        return new self(valid: false, error: $message);
    }
}
