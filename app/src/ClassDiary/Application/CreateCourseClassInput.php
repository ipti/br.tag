<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;
use function is_array;
use function is_int;
use function is_string;
use function trim;

use const FILTER_VALIDATE_INT;

/**
 * Entrada validada para criacao de nova aula de plano de curso (`CreateCourseClassService`).
 */
final readonly class CreateCourseClassInput
{
    /**
     * @param list<int> $abilityIds
     */
    public function __construct(
        public int $coursePlanId,
        public string $content,
        public string $methodology,
        public array $abilityIds,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public static function fromRaw(
        mixed $coursePlanId,
        mixed $content,
        mixed $methodology,
        mixed $abilities,
    ): self {
        $errors = [];

        $parsedPlanId = self::parsePositiveInt($coursePlanId, 'coursePlanId', 'Plano de curso invalido.', $errors);
        $parsedContent = is_string($content) ? $content : '';
        $parsedMethodology = is_string($methodology) ? $methodology : '';

        $abilityIds = [];
        if (is_array($abilities)) {
            foreach ($abilities as $ability) {
                $parsed = self::parsePositiveInt($ability, 'abilities', 'Habilidade invalida.', $errors);
                if ($parsed !== null) {
                    $abilityIds[] = $parsed;
                }
            }
        }

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados invalidos para criar aula no plano de curso.');
        }

        /** @var int $parsedPlanId */
        return new self(
            coursePlanId: $parsedPlanId,
            content: $parsedContent,
            methodology: $parsedMethodology,
            abilityIds: $abilityIds,
        );
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private static function parsePositiveInt(mixed $value, string $field, string $message, array &$errors): ?int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed !== '') {
                $filtered = filter_var($trimmed, FILTER_VALIDATE_INT);
                if ($filtered !== false && $filtered > 0) {
                    return $filtered;
                }
            }
        }

        $errors[$field] = [$message];

        return null;
    }
}
