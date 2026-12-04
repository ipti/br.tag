<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

/**
 * Fatos sobre uma turma para decisão de acesso.
 *
 * O repositório monta este DTO com os dados da `classroom` e o vínculo do professor (quando aplicável).
 * A política pura recebe este DTO e o UserContext para decidir.
 */
final readonly class ClassroomAccessFacts
{
    public function __construct(
        public string $schoolInep,
        public int $year,
        public bool $userTeachesInClassroom,
    ) {
    }
}
