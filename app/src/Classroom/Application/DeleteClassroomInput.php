<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Pedido de exclusão de turma (`classroom/default/delete`): só o id da turma.
 */
final readonly class DeleteClassroomInput
{
    public function __construct(public int $classroomId)
    {
    }
}
