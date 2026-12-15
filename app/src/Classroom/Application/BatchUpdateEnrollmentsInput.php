<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Domain\EnrollmentBatchKind;
use Tag\Shared\Exception\ValidationFailedException;

use function is_array;
use function is_int;

/**
 * DTO imutável de entrada para `BatchUpdateEnrollmentsService::handle()`: o POST de uma das telas de lote da turma.
 *
 * `fromArray()` mantém chaves inteiras positivas com payload array e ignora chaves escalares de infraestrutura (como
 * `YII_CSRF_TOKEN`), mas rejeita chaves malformadas que carregam payload de matrícula ou chaves inteiras com valor
 * não-array (#1560).
 */
final readonly class BatchUpdateEnrollmentsInput
{
    /**
     * @param array<int, array<array-key, mixed>> $fieldsByEnrollment campos postados de cada matrícula (chave = id)
     */
    public function __construct(
        public EnrollmentBatchKind $kind,
        public int $classroomId,
        public array $fieldsByEnrollment,
    ) {
    }

    /**
     * @param array<array-key, mixed> $post
     *
     * @throws ValidationFailedException quando alguma chave de matrícula está malformada
     */
    public static function fromArray(EnrollmentBatchKind $kind, int $classroomId, array $post): self
    {
        $fieldsByEnrollment = [];
        foreach ($post as $key => $fields) {
            if (is_int($key) && $key > 0) {
                if (!is_array($fields)) {
                    throw ValidationFailedException::forField((string) $key, 'Dados da matrícula inválidos.');
                }
                $fieldsByEnrollment[$key] = $fields;
                continue;
            }

            if (is_array($fields) || is_int($key)) {
                throw ValidationFailedException::forField((string) $key, 'Identificador de matrícula inválido.');
            }
        }

        return new self($kind, $classroomId, $fieldsByEnrollment);
    }
}
