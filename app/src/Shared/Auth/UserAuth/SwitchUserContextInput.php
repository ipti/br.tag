<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\UserAuth;

use DateTimeImmutable;
use Tag\Shared\Auth\Domain\AcademicYearPolicy;
use Tag\Shared\Exception\ValidationFailedException;

use function is_int;
use function is_string;
use function sprintf;
use function strlen;
use function trim;

/**
 * Entrada validada para `SwitchUserContextService` (`POST /api/v1/auth/context`).
 */
final readonly class SwitchUserContextInput
{
    public function __construct(
        public string $school,
        public int $year,
        public ?string $sessionId,
        public string $issuerHost,
        public string $tenant,
    ) {
    }

    /**
     * @param array<mixed> $body
     *
     * @throws ValidationFailedException quando `school` ou `year` forem ausentes ou inválidos
     */
    public static function fromPayload(
        array $body,
        ?string $sessionId,
        string $issuerHost,
        string $tenant,
        DateTimeImmutable $now,
    ): self {
        $errors = [];

        $rawSchool = $body['school'] ?? null;
        $school = is_string($rawSchool) ? trim($rawSchool) : '';
        if ($school === '' || strlen($school) > 8) {
            $errors['school'] = ['Informe um código INEP de escola válido (1 a 8 caracteres).'];
        }

        $rawYear = $body['year'] ?? null;
        $maxYear = AcademicYearPolicy::maxYear($now);
        $year = is_int($rawYear) ? $rawYear : 0;
        if (!is_int($rawYear) || !AcademicYearPolicy::isValid($year, $now)) {
            $errors['year'] = [sprintf('Ano letivo inválido (esperado inteiro entre %d e %d).', AcademicYearPolicy::MIN_YEAR, $maxYear)];
        }

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados de contexto inválidos.');
        }

        return new self(
            school: $school,
            year: $year,
            sessionId: $sessionId,
            issuerHost: $issuerHost,
            tenant: $tenant,
        );
    }
}
