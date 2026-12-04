<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;
use function is_int;
use function is_numeric;
use function is_string;

use const FILTER_VALIDATE_INT;

/**
 * Entrada de `AuthorizeClassroomAccessService`.
 *
 * As actions legadas leem o id da turma de `$_POST` com nomes diferentes (`classroom`, `classroomId`,
 * `classroomFk`, `classroom_id`). O Input recebe o valor já escolhido pela action.
 */
final readonly class AuthorizeClassroomAccessInput
{
    public function __construct(
        public int $classroomId,
    ) {
    }

    /**
     * Aceita inteiro ou texto numérico positivo; qualquer outra coisa lança ValidationFailedException.
     */
    public static function fromMixed(mixed $classroomId): self
    {
        if (is_int($classroomId) && $classroomId > 0) {
            return new self($classroomId);
        }

        if (is_string($classroomId) && is_numeric($classroomId)) {
            $id = filter_var($classroomId, FILTER_VALIDATE_INT);
            if ($id !== false && $id > 0) {
                return new self($id);
            }
        }

        throw ValidationFailedException::forField('classroom', 'O id da turma é inválido.');
    }
}
