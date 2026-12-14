<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

use function array_keys;
use function in_array;
use function is_scalar;

/**
 * Quando um lote de matrículas pode ser gravado (SEC-4, R4-CLASSROOM-04, extraído no R4-CLASSROOM-14).
 *
 * Tudo ou nada, nesta ordem: id inexistente (404), matrícula de outra turma (403) e valor fora das opções da tela (400).
 * Só a primeira recusa vale: com um id inexistente e uma matrícula de outra turma juntos, é o 404. Nada é lido nem
 * gravado aqui; a política só decide.
 */
final class EnrollmentBatchPolicy
{
    /**
     * @param array<int, array<array-key, mixed>> $fieldsByEnrollment  campos postados de cada matrícula (chave = id)
     * @param array<int, int>                     $classroomByEnrollment turma de cada matrícula que EXISTE (chave = id)
     *
     * @throws NotFoundException         alguma matrícula não existe
     * @throws AccessDeniedException     alguma matrícula não é da turma
     * @throws ValidationFailedException algum valor está fora das opções do lote
     */
    public static function verify(EnrollmentBatchKind $kind, int $classroomId, array $fieldsByEnrollment, array $classroomByEnrollment): void
    {
        self::assertAllExist(array_keys($fieldsByEnrollment), $classroomByEnrollment);
        self::assertAllInClassroom($classroomId, $classroomByEnrollment);
        self::assertValuesAreOffered($kind, $fieldsByEnrollment);
    }

    /**
     * @param list<int>        $requestedIds
     * @param array<int, int>  $classroomByEnrollment
     *
     * @throws NotFoundException
     */
    public static function assertAllExist(array $requestedIds, array $classroomByEnrollment): void
    {
        foreach ($requestedIds as $enrollmentId) {
            if (!isset($classroomByEnrollment[$enrollmentId])) {
                throw new NotFoundException('Matrícula não encontrada.');
            }
        }
    }

    /**
     * @param array<int, int> $classroomByEnrollment
     *
     * @throws AccessDeniedException
     */
    public static function assertAllInClassroom(int $classroomId, array $classroomByEnrollment): void
    {
        foreach ($classroomByEnrollment as $enrollmentClassroom) {
            if ($enrollmentClassroom !== $classroomId) {
                throw new AccessDeniedException('Matrícula de outra turma.');
            }
        }
    }

    /**
     * Cada campo com lista de opções precisa trazer um valor escalar dessa lista (comparado como texto). Os campos de
     * marca (transporte e rematrícula) não têm lista: qualquer valor vale.
     *
     * @param array<int, array<array-key, mixed>> $fieldsByEnrollment
     *
     * @throws ValidationFailedException
     */
    public static function assertValuesAreOffered(EnrollmentBatchKind $kind, array $fieldsByEnrollment): void
    {
        foreach ($fieldsByEnrollment as $fields) {
            foreach ($kind->acceptedValues() as $field => $accepted) {
                $value = $fields[$field] ?? null;
                if (!is_scalar($value) || !in_array((string) $value, $accepted, true)) {
                    throw ValidationFailedException::forField($field, 'Valor fora das opções da tela.');
                }
            }
        }
    }
}
