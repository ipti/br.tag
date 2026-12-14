<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;
use function is_string;

use const FILTER_VALIDATE_INT;

final readonly class UpdateStudentImcInput
{
    /**
     * @param array<string, mixed>      $imcAttributes
     * @param array<string, mixed>|null $disorderHistoryAttributes
     * @param array<string, mixed>|null $identificationAttributes
     * @param list<string>              $foodAllergyTypes
     */
    public function __construct(
        public int $imcId,
        public array $imcAttributes,
        public ?array $disorderHistoryAttributes,
        public ?array $identificationAttributes,
        public array $foodAllergyTypes,
        public string $foodAllergyOther,
        public string $today,
    ) {
    }

    /**
     * @param array<string, mixed>      $imcAttributes
     * @param array<string, mixed>|null $disorderHistoryAttributes
     * @param array<string, mixed>|null $identificationAttributes
     * @param array<mixed>              $rawAllergyTypes
     */
    public static function fromRaw(
        mixed $rawImcId,
        array $imcAttributes,
        ?array $disorderHistoryAttributes,
        ?array $identificationAttributes,
        array $rawAllergyTypes,
        string $foodAllergyOther,
        string $today,
    ): self {
        $imcId = filter_var($rawImcId, FILTER_VALIDATE_INT);
        if ($imcId === false || $imcId <= 0) {
            throw new ValidationFailedException(['id' => ['Registro inválido.']], 'Registro inválido.');
        }

        $allergyTypes = [];
        foreach ($rawAllergyTypes as $type) {
            if (is_string($type)) {
                $allergyTypes[] = $type;
            }
        }

        return new self(
            imcId: $imcId,
            imcAttributes: $imcAttributes,
            disorderHistoryAttributes: $disorderHistoryAttributes,
            identificationAttributes: $identificationAttributes,
            foodAllergyTypes: $allergyTypes,
            foodAllergyOther: $foodAllergyOther,
            today: $today,
        );
    }
}
