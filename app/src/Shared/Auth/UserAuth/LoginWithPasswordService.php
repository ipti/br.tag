<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\UserAuth;

use Tag\Shared\Auth\Application\PasswordAuthenticator;
use Tag\Shared\Auth\AuthAuditLogger;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\Domain\UserScopes;
use Tag\Shared\Auth\Jwt\JwtIssuer;
use Tag\Shared\Auth\RateLimit\AuthRateLimiter;
use Tag\Shared\Auth\RateLimitExceededException;
use Tag\Shared\Auth\RefreshToken\RefreshTokenService;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;

use function strtolower;

/**
 * Caso de uso de login por senha (`POST /api/v1/auth/login`).
 *
 * Aplica rate limit (`api_auth_attempt`), autentica via `PasswordAuthenticator` (com upgrade transparente
 * MD5 → bcrypt para usuários ativos), emite refresh token opaco + JWT HS256 de 15 minutos (`scope=app:user`,
 * sem papéis RBAC) e registra auditoria sem expor credenciais.
 */
final class LoginWithPasswordService
{
    public function __construct(
        private readonly PasswordAuthenticator $authenticator,
        private readonly AuthRateLimiter $rateLimiter,
        private readonly RefreshTokenService $refreshTokens,
        private readonly JwtIssuer $jwtIssuer,
        private readonly AuthAuditLogger $auditLogger,
    ) {
    }

    /**
     * @throws RateLimitExceededException quando o limite por IP ou `(IP, username)` é excedido (429)
     * @throws AccessDeniedException      quando as credenciais são inválidas ou o usuário está inativo (401)
     */
    public function handle(LoginWithPasswordInput $input, UserContext $actor): LoginWithPasswordResult
    {
        if ($actor->isMachine) {
            throw new AccessDeniedException('Fluxo de login por senha é exclusivo para usuários.', 403);
        }

        $decision = $this->rateLimiter->consume($input->clientIp, 'user:' . strtolower($input->username));
        if (!$decision->allowed) {
            throw new RateLimitExceededException($decision->retryAfterSeconds);
        }

        $user = $this->authenticator->authenticate($input->username, $input->password);
        if ($user === null) {
            throw new AccessDeniedException('Usuário ou senha inválidos.', 401);
        }

        $refresh = $this->refreshTokens->issue(
            userId: $user->id,
            passwordHash: $user->passwordHash,
            tenant: $input->tenant,
            school: $user->initialSchool,
            year: $input->year,
        );

        $scopes = [UserScopes::APP_USER];
        $claims = new Claims(
            subject: 'user:' . $user->id,
            kind: SubjectKind::User,
            scopes: $scopes,
            school: $user->initialSchool,
            year: $input->year,
            sessionId: $refresh->record->sessionId,
        );
        $token = $this->jwtIssuer->issue($claims, $input->issuerHost, $input->tenant);

        $this->auditLogger->logTokenIssued(
            clientId: 'user:' . $user->id,
            serviceUserId: $user->id,
            scopes: $scopes,
            jti: $token->jti,
            tenant: $input->tenant,
        );

        return new LoginWithPasswordResult(
            accessToken: $token->token,
            expiresIn: $token->expiresIn,
            scope: UserScopes::APP_USER,
            refreshToken: $refresh->rawToken,
            school: $user->initialSchool,
            year: $input->year,
        );
    }
}
