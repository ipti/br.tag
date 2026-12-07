<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\UserAuth;

/**
 * Saída de `LoginWithPasswordService`: par access token JWT + refresh token opaco e contexto inicial.
 */
final readonly class LoginWithPasswordResult
{
    public function __construct(
        public string $accessToken,
        public int $expiresIn,
        public string $scope,
        public string $refreshToken,
        public ?string $school,
        public int $year,
    ) {
    }

    /**
     * @return array{
     *     access_token: string,
     *     token_type: string,
     *     expires_in: int,
     *     scope: string,
     *     refresh_token: string,
     *     context: array{school: ?string, year: int}
     * }
     */
    public function toArray(): array
    {
        return [
            'access_token' => $this->accessToken,
            'token_type' => 'Bearer',
            'expires_in' => $this->expiresIn,
            'scope' => $this->scope,
            'refresh_token' => $this->refreshToken,
            'context' => [
                'school' => $this->school,
                'year' => $this->year,
            ],
        ];
    }
}
