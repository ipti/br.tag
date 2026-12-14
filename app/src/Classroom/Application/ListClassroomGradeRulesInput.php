<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function ctype_digit;
use function is_scalar;

/**
 * DTO imutável de entrada para `ListClassroomGradeRulesService::handle()`: o `classroom_id` do POST do formulário da turma.
 *
 * `classroom_id` ausente ou vazio é válido (turma nova: nada selecionado). Preenchido, precisa ser um inteiro (só dígitos):
 * senão, `ValidationFailedException` (400), como o `loadClassroomOfSession` do SEC-1.
 */
final readonly class ListClassroomGradeRulesInput
{
    public function __construct(public ?int $classroomId)
    {
    }

    /**
     * @param array<array-key, mixed> $post o POST da requisição
     *
     * @throws ValidationFailedException o `classroom_id` não é um inteiro
     */
    public static function fromArray(array $post): self
    {
        $classroomId = $post['classroom_id'] ?? null;
        if ($classroomId === null || $classroomId === '') {
            return new self(null);
        }
        if (!is_scalar($classroomId) || !ctype_digit((string) $classroomId)) {
            throw ValidationFailedException::forField('classroom_id', 'O identificador da turma é inválido.');
        }

        return new self((int) $classroomId);
    }
}
