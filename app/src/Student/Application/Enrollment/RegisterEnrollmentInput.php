<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

use function is_string;

final readonly class RegisterEnrollmentInput
{
    /**
     * @param array<string, mixed> $attributes mapa de atributos do formulario de matricula
     */
    public function __construct(
        public array $attributes,
    ) {
    }

    /**
     * @param array<mixed, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $attributes = [];
        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $attributes[$key] = $value;
            }
        }

        return new self($attributes);
    }
}
