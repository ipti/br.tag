<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\UserAuth;

use DateTimeImmutable;
use Tag\Shared\Auth\Domain\AcademicYearPolicy;
use Tag\Shared\Exception\ValidationFailedException;

use function is_int;
use function is_string;
use function sprintf;
use function trim;

/**
 * Entrada validada para `LoginWithPasswordService` (`POST /api/v1/auth/login`).
 */
final readonly class LoginWithPasswordInput
{
    public function __construct(
        public string $username,
        public string $password,
        public int $year,
        public string $clientIp,
        public string $issuerHost,
        public string $tenant,
    ) {
    }

    /**
     * @param array<mixed> $body
     *
     * @throws ValidationFailedException quando `username`, `password` ou `year` forem ausentes ou inválidos
     */
    public static function fromPayload(
        array $body,
        string $clientIp,
        string $issuerHost,
        string $tenant,
        DateTimeImmutable $now,
    ): self {
        $errors = [];

        $rawUsername = $body['username'] ?? null;
        $username = is_string($rawUsername) ? trim($rawUsername) : '';
        if ($username === '') {
            $errors['username'] = ['Informe o nome de usuário.'];
        }

        $rawPassword = $body['password'] ?? null;
        $password = is_string($rawPassword) ? $rawPassword : '';
        if ($password === '') {
            $errors['password'] = ['Informe a senha.'];
        }

        $rawYear = $body['year'] ?? null;
        $maxYear = AcademicYearPolicy::maxYear($now);
        $year = is_int($rawYear) ? $rawYear : 0;
        if (!is_int($rawYear) || !AcademicYearPolicy::isValid($year, $now)) {
            $errors['year'] = [sprintf('Ano letivo inválido (esperado inteiro entre %d e %d).', AcademicYearPolicy::MIN_YEAR, $maxYear)];
        }

        if ($errors !== []) {
            throw new ValidationFailedException($errors, 'Dados de login inválidos.');
        }

        return new self(
            username: $username,
            password: $password,
            year: $year,
            clientIp: $clientIp,
            issuerHost: $issuerHost,
            tenant: $tenant,
        );
    }
}
