<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;
use function is_string;

use const FILTER_VALIDATE_INT;

final readonly class RecordStudentImcInput
{
    /**
     * @param array<string, mixed> $imcAttributes
     * @param array<string, mixed> $disorderAttributes
     * @param array<string, mixed> $identificationAttributes
     * @param list<string>         $foodAllergyTypes
     */
    public function __construct(
        public int $studentId,
        public array $imcAttributes,
        public array $disorderAttributes,
        public array $identificationAttributes,
        public array $foodAllergyTypes,
        public string $foodAllergyOther,
        public string $today,
    ) {
    }

    /**
     * @param array<string, mixed> $imcAttributes
     * @param array<string, mixed> $disorderAttributes
     * @param array<string, mixed> $identificationAttributes
     * @param array<mixed>         $rawAllergyTypes
     */
    public static function fromRaw(
        mixed $rawStudentId,
        array $imcAttributes,
        array $disorderAttributes,
        array $identificationAttributes,
        array $rawAllergyTypes,
        string $foodAllergyOther,
        string $today,
    ): self {
        $studentId = filter_var($rawStudentId, FILTER_VALIDATE_INT);
        if ($studentId === false || $studentId <= 0) {
            throw new ValidationFailedException(['studentId' => ['Estudante inválido.']], 'Estudante inválido.');
        }

        $allergyTypes = [];
        foreach ($rawAllergyTypes as $type) {
            if (is_string($type)) {
                $allergyTypes[] = $type;
            }
        }

        return new self(
            studentId: $studentId,
            imcAttributes: $imcAttributes,
            disorderAttributes: $disorderAttributes,
            identificationAttributes: $identificationAttributes,
            foodAllergyTypes: $allergyTypes,
            foodAllergyOther: $foodAllergyOther,
            today: $today,
        );
    }
}
