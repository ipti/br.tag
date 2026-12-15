<?php

declare(strict_types=1);

namespace Tag\Student\Application\Registration;

use Tag\Shared\Exception\ValidationFailedException;

use function array_key_exists;
use function filter_var;
use function is_int;
use function is_scalar;
use function is_string;

use const FILTER_VALIDATE_INT;

final readonly class UpdateStudentInput
{
    /**
     * @param array<string, mixed>      $identification
     * @param array<string, mixed>      $documentsAndAddress
     * @param array<string, mixed>      $restrictions
     * @param array<string, mixed>      $disorder
     * @param array<string, mixed>|null $enrollment
     * @param list<int|string>          $vaccineIds
     */
    public function __construct(
        public int $studentId,
        public array $identification,
        public array $documentsAndAddress,
        public array $restrictions,
        public array $disorder,
        public ?array $enrollment,
        public array $vaccineIds,
        public string $today,
        public string $lastChange,
    ) {
    }

    /**
     * @param array<string, mixed>      $identification
     * @param array<string, mixed>      $documentsAndAddress
     * @param array<string, mixed>      $restrictions
     * @param array<string, mixed>      $disorder
     * @param array<string, mixed>|null $enrollment
     * @param array<mixed>              $rawVaccineIds
     */
    public static function fromArray(
        mixed $rawStudentId,
        array $identification,
        array $documentsAndAddress,
        array $restrictions,
        array $disorder,
        ?array $enrollment,
        array $rawVaccineIds,
        string $today,
        string $lastChange,
    ): self {
        $parsedId = filter_var($rawStudentId, FILTER_VALIDATE_INT);
        if ($parsedId === false || $parsedId <= 0) {
            throw new ValidationFailedException(['id' => ['Aluno inválido.']], 'Aluno inválido.');
        }

        $vaccineIds = [];
        foreach ($rawVaccineIds as $vaccineId) {
            if (is_int($vaccineId) || is_string($vaccineId)) {
                $vaccineIds[] = $vaccineId;
            }
        }

        return new self(
            studentId: $parsedId,
            identification: $identification,
            documentsAndAddress: $documentsAndAddress,
            restrictions: $restrictions,
            disorder: $disorder,
            enrollment: $enrollment,
            vaccineIds: $vaccineIds,
            today: $today,
            lastChange: $lastChange,
        );
    }

    public function newCpf(): string
    {
        if (!array_key_exists('cpf', $this->documentsAndAddress) || !is_scalar($this->documentsAndAddress['cpf'])) {
            return '';
        }

        return (string) $this->documentsAndAddress['cpf'];
    }

    public function newCertificateTermNumber(): string
    {
        if (
            !array_key_exists('civil_certification_term_number', $this->documentsAndAddress)
            || !is_scalar($this->documentsAndAddress['civil_certification_term_number'])
        ) {
            return '';
        }

        return (string) $this->documentsAndAddress['civil_certification_term_number'];
    }
}
