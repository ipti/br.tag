<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Entrada de `ListMyClassroomsService` (`GET /api/v1/me/classrooms`).
 */
final readonly class ListMyClassroomsInput
{
    /**
     * @param list<string> $roles papéis RBAC consultados em tempo real no `authManager`
     */
    public function __construct(
        public int $userId,
        public array $roles,
        public string $schoolInep,
        public int $year,
    ) {
    }
}
