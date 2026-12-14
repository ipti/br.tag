<?php

declare(strict_types=1);

namespace Tag\Student\Application\Registration;

use function array_key_exists;
use function is_array;
use function is_int;
use function is_scalar;
use function is_string;

final readonly class RegisterStudentInput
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
        array $identification,
        array $documentsAndAddress,
        array $restrictions,
        array $disorder,
        ?array $enrollment,
        array $rawVaccineIds,
        string $today,
        string $lastChange,
    ): self {
        $vaccineIds = [];
        foreach ($rawVaccineIds as $vaccineId) {
            if (is_int($vaccineId) || is_string($vaccineId)) {
                $vaccineIds[] = $vaccineId;
            }
        }

        return new self(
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

    public function cpf(): ?string
    {
        if (!array_key_exists('cpf', $this->documentsAndAddress) || !is_scalar($this->documentsAndAddress['cpf'])) {
            return null;
        }

        $value = (string) $this->documentsAndAddress['cpf'];

        return $value !== '' ? $value : null;
    }

    public function certificateTermNumber(): ?string
    {
        if (
            !array_key_exists('civil_certification_term_number', $this->documentsAndAddress)
            || !is_scalar($this->documentsAndAddress['civil_certification_term_number'])
        ) {
            return null;
        }

        $value = (string) $this->documentsAndAddress['civil_certification_term_number'];

        return $value !== '' ? $value : null;
    }

    /**
     * Extrai os ids de vacina do grupo `Vaccine` enviado no formulario.
     *
     * @param array<string, mixed>|null $vaccineGroup
     *
     * @return list<int|string>
     */
    public static function extractVaccineIds(?array $vaccineGroup): array
    {
        if ($vaccineGroup === null || !array_key_exists('vaccine_id', $vaccineGroup) || !is_array($vaccineGroup['vaccine_id'])) {
            return [];
        }

        $ids = [];
        foreach ($vaccineGroup['vaccine_id'] as $id) {
            if (is_int($id) || is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
