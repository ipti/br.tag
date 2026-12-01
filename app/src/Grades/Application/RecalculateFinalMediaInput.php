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
 * DTO imutável de entrada para `RecalculateFinalMediaService::handle()`.
 */
final readonly class RecalculateFinalMediaInput
{
    public function __construct(
        public int $classroomId,
        public ?int $stageId,
        public int $disciplineId,
        public bool $isClassroomStage = false,
    ) {
    }

    /**
     * Valida e converte o payload da requisição (`$_POST`) em DTO tipado.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws ValidationFailedException
     */
    public static function fromArray(array $data): self
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];

        $classroomId = self::parseRequiredPositiveInt($data, 'classroom', 'A turma é obrigatória e deve ser um identificador válido.', $errors);
        $disciplineId = self::parseRequiredPositiveInt($data, 'discipline', 'A disciplina é obrigatória e deve ser um identificador válido.', $errors);
        $stageId = self::parseOptionalPositiveInt($data, 'stage', 'A etapa informada é inválida.', $errors);
        $isClassroomStage = self::parseOptionalBool($data, 'isClassroomStage', 'O indicador de etapa da turma é inválido.', $errors);

        if ($errors !== []) {
            throw new ValidationFailedException($errors);
        }

        return new self(
            classroomId: $classroomId,
            stageId: $stageId,
            disciplineId: $disciplineId,
            isClassroomStage: $isClassroomStage,
        );
    }

    /**
     * @param array<array-key, mixed>     $data
     * @param array<string, list<string>> $errors
     */
    private static function parseRequiredPositiveInt(
        array $data,
        string $field,
        string $message,
        array &$errors,
    ): int {
        $parsed = self::extractPositiveInt($data[$field] ?? null);
        if ($parsed === null) {
            $errors[$field][] = $message;

            return 0;
        }

        return $parsed;
    }

    /**
     * @param array<array-key, mixed>     $data
     * @param array<string, list<string>> $errors
     */
    private static function parseOptionalPositiveInt(
        array $data,
        string $field,
        string $message,
        array &$errors,
    ): ?int {
        if (!array_key_exists($field, $data)) {
            return null;
        }

        $raw = $data[$field];
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return null;
        }

        $parsed = self::extractPositiveInt($raw);
        if ($parsed === null) {
            $errors[$field][] = $message;

            return null;
        }

        return $parsed;
    }

    /**
     * @param array<array-key, mixed>     $data
     * @param array<string, list<string>> $errors
     */
    private static function parseOptionalBool(
        array $data,
        string $field,
        string $message,
        array &$errors,
    ): bool {
        if (!array_key_exists($field, $data)) {
            return false;
        }

        $raw = $data[$field];
        if ($raw === null || $raw === '' || $raw === false || $raw === 0 || $raw === '0') {
            return false;
        }

        if ($raw === true || $raw === 1 || $raw === '1') {
            return true;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '' || $trimmed === '0') {
                return false;
            }
            if ($trimmed === '1') {
                return true;
            }
        }

        $errors[$field][] = $message;

        return false;
    }

    private static function extractPositiveInt(mixed $value): ?int
    {
        if (is_bool($value)) {
            return null;
        }

        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '' || preg_match('/^[1-9]\d*$/', $trimmed) !== 1) {
                return null;
            }

            return (int) $trimmed;
        }

        return null;
    }
}
