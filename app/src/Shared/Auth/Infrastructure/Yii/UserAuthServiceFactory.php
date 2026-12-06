<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Infrastructure\Yii;

use Psr\Clock\ClockInterface;
use Tag\Shared\Auth\Application\PasswordAuthenticator;
use Tag\Shared\Auth\Jwt\JwtIssuer;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Auth\RateLimit\AuthRateLimiter;
use Tag\Shared\Auth\RateLimit\Infrastructure\Yii\YiiAuthAttemptRepository;
use Tag\Shared\Auth\RefreshToken\Infrastructure\Yii\YiiRefreshTokenRepository;
use Tag\Shared\Auth\RefreshToken\RefreshTokenService;
use Tag\Shared\Auth\SystemUtcClock;
use Tag\Shared\Auth\UserAuth\LoginWithPasswordService;
use Tag\Shared\Auth\UserAuth\LogoutSessionService;
use Tag\Shared\Auth\UserAuth\RefreshUserTokenService;
use Tag\Shared\Auth\UserAuth\SwitchUserContextService;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;

use function getenv;

/**
 * Monta os casos de uso de autenticação de pessoa da API v1 (R4-API-01) com as implementações Yii.
 *
 * O `ContainerFactory` da plataforma não registra o `KeyRing` nem o relógio, então o controller (como o
 * `OauthController` do R3-API-04) obtém tudo por aqui, a partir de `JWT_KEYS` e `JWT_ACTIVE_KID`.
 */
final class UserAuthServiceFactory
{
    private readonly ClockInterface $clock;

    private readonly PasswordAuthenticator $authenticator;

    private readonly RefreshTokenService $refreshTokens;

    private readonly JwtIssuer $jwtIssuer;

    private readonly AuthRateLimiter $rateLimiter;

    private readonly YiiTLogAuthAuditLogger $auditLogger;

    public function __construct()
    {
        $this->clock = new SystemUtcClock();
        $keyRing = KeyRing::fromEnv(getenv('JWT_KEYS'), getenv('JWT_ACTIVE_KID'));
        $this->authenticator = new PasswordAuthenticator(new YiiUserAccountRepository());
        $this->refreshTokens = new RefreshTokenService(
            new YiiRefreshTokenRepository(),
            new YiiTransactionManager(),
            $keyRing,
            $this->clock,
        );
        $this->jwtIssuer = new JwtIssuer($keyRing, $this->clock);
        $this->rateLimiter = new AuthRateLimiter(new YiiAuthAttemptRepository(), $this->clock);
        $this->auditLogger = new YiiTLogAuthAuditLogger();
    }

    public function clock(): ClockInterface
    {
        return $this->clock;
    }

    public function login(): LoginWithPasswordService
    {
        return new LoginWithPasswordService(
            $this->authenticator,
            $this->rateLimiter,
            $this->refreshTokens,
            $this->jwtIssuer,
            $this->auditLogger,
        );
    }

    public function refresh(): RefreshUserTokenService
    {
        return new RefreshUserTokenService(
            $this->refreshTokens,
            $this->authenticator,
            $this->rateLimiter,
            $this->jwtIssuer,
            $this->auditLogger,
        );
    }

    public function logout(): LogoutSessionService
    {
        return new LogoutSessionService($this->refreshTokens);
    }

    public function switchContext(): SwitchUserContextService
    {
        return new SwitchUserContextService(
            $this->authenticator,
            $this->refreshTokens,
            $this->jwtIssuer,
            $this->auditLogger,
        );
    }
}
