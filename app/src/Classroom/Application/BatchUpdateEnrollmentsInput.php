<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Domain\EnrollmentBatchKind;

use function is_array;
use function is_int;

/**
 * DTO imutável de entrada para `BatchUpdateEnrollmentsService::handle()`: o POST de uma das telas de lote da turma.
 *
 * `fromArray()` só confere o formato: fica com as chaves inteiras positivas cujo valor é um array (cada uma é o id de uma
 * matrícula e o valor, os campos dela) e descarta o resto, como `YII_CSRF_TOKEN`, que o formulário envia no mesmo POST.
 * As regras (matrícula existe, é da turma, valor dentro das opções) são do service e da `EnrollmentBatchPolicy`.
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
     */
    public static function fromArray(EnrollmentBatchKind $kind, int $classroomId, array $post): self
    {
        $fieldsByEnrollment = [];
        foreach ($post as $key => $fields) {
            if (is_array($fields) && is_int($key) && $key > 0) {
                $fieldsByEnrollment[$key] = $fields;
            }
        }

        return new self($kind, $classroomId, $fieldsByEnrollment);
    }
}
