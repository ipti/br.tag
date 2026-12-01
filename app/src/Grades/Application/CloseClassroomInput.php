<?php

declare(strict_types=1);

namespace Tag\Grades\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function array_key_exists;
use function is_bool;
use function is_int;
use function is_string;
use function preg_match;
use function trim;

/**
 * DTO imutável de entrada para `CloseClassroomService::handle()`.
 *
 * `classroomId === null` representa o modo em lote (até 10 turmas abertas não-AEE
 * da escola e ano da sessão, equivalente a `classroomId = ''` ou `'0'` no legado).
 */
final readonly class CloseClassroomInput
{
    public function __construct(
        public ?int $classroomId = null,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws ValidationFailedException
     */
    public static function fromArray(array $data): self
    {
        if (!array_key_exists('classroomId', $data)) {
            return new self(null);
        }

        $raw = $data['classroomId'];
        if ($raw === null || $raw === '' || $raw === 0 || $raw === '0') {
            return new self(null);
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '' || $trimmed === '0') {
                return new self(null);
            }
            if (preg_match('/^[1-9]\d*$/', $trimmed) === 1) {
                return new self((int) $trimmed);
            }
        } elseif (!is_bool($raw) && is_int($raw) && $raw > 0) {
            return new self($raw);
        }

        throw ValidationFailedException::forField(
            'classroomId',
            'O identificador da turma informado é inválido.',
        );
    }
}
