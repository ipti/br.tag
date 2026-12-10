<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

/**
 * Resultado da consulta mensal de conteudos ministrados (`GetMonthClassContentsService`).
 */
final readonly class GetMonthClassContentsResult
{
    /**
     * @param array<int, array{
     *     available: bool,
     *     diary: string,
     *     students: list<list<array{id: int, name: string, diary: string}>>,
     *     contents?: list<int>
     * }> $classContents
     * @param list<array<string, mixed>> $courseClasses
     */
    public function __construct(
        public bool $valid,
        public array $classContents = [],
        public array $courseClasses = [],
        public bool $isMinorEducation = false,
        public int $totalClasses = 0,
        public int $totalClassContents = 0,
        public ?string $error = null,
    ) {
    }

    /**
     * @param array<int, array{
     *     available: bool,
     *     diary: string,
     *     students: list<list<array{id: int, name: string, diary: string}>>,
     *     contents?: list<int>
     * }> $classContents
     * @param list<array<string, mixed>> $courseClasses
     */
    public static function ok(
        array $classContents,
        array $courseClasses,
        bool $isMinorEducation,
        int $totalClasses,
        int $totalClassContents,
    ): self {
        return new self(
            valid: true,
            classContents: $classContents,
            courseClasses: $courseClasses,
            isMinorEducation: $isMinorEducation,
            totalClasses: $totalClasses,
            totalClassContents: $totalClassContents,
            error: null,
        );
    }

    public static function error(string $message): self
    {
        return new self(valid: false, error: $message);
    }
}
