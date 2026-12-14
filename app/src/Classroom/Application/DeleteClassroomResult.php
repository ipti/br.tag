<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Resultado de `DeleteClassroomService::handle()`: o par `valid` e `message` que a tela de turmas lê (`afterDelete`).
 */
final readonly class DeleteClassroomResult
{
    public const string MESSAGE_DELETED = 'Turma excluída com sucesso!';

    public function __construct(
        public bool $valid,
        public string $message,
    ) {
    }

    public static function deleted(): self
    {
        return new self(true, self::MESSAGE_DELETED);
    }

    /**
     * Exclusão recusada ou falha: nada ficou gravado (a transação foi desfeita).
     */
    public static function failed(string $message): self
    {
        return new self(false, $message);
    }
}
