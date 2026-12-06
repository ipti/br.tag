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

/**
 * Caso de uso de renovação de sessão (`POST /api/v1/auth/refresh`).
 *
 * Rotaciona o refresh token a cada uso (reuso revoga toda a família e responde 401), confirma que o
 * usuário continua ativo e autorizado para a escola da sessão, e emite novo JWT HS256 de 15 minutos.
 */
final class RefreshUserTokenService
{
    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
        private readonly PasswordAuthenticator $authenticator,
        private readonly AuthRateLimiter $rateLimiter,
        private readonly JwtIssuer $jwtIssuer,
        private readonly AuthAuditLogger $auditLogger,
    ) {
    }

    /**
     * @throws RateLimitExceededException quando o limite por IP é excedido (429)
     * @throws AccessDeniedException      401 para token inválido/reutilizado/expirado/revogado ou 403 se a escola não for mais permitida
     */
    public function handle(RefreshUserTokenInput $input, UserContext $actor): RefreshUserTokenResult
    {
        if ($actor->isMachine) {
            throw new AccessDeniedException('Fluxo de refresh é exclusivo para usuários.', 403);
        }

        $decision = $this->rateLimiter->consume($input->clientIp);
        if (!$decision->allowed) {
            throw new RateLimitExceededException($decision->retryAfterSeconds);
        }

        $rotated = $this->refreshTokens->rotate($input->refreshToken, $input->tenant);
        $record = $rotated->record;

        $user = $this->authenticator->resolveActiveUser($record->userId);
        if ($user === null) {
            $this->refreshTokens->revokeFamily($record->familyId);

            throw new AccessDeniedException('Usuário inativo ou inexistente.', 401);
        }

        if ($record->school !== null && !$user->allowsSchool($record->school)) {
            $this->refreshTokens->revokeFamily($record->familyId);

            throw new AccessDeniedException('Escola da sessão não é mais permitida para este usuário.', 403);
        }

        $scopes = [UserScopes::APP_USER];
        $claims = new Claims(
            subject: 'user:' . $record->userId,
            kind: SubjectKind::User,
            scopes: $scopes,
            school: $record->school,
            year: $record->year,
            sessionId: $record->sessionId,
        );
        $token = $this->jwtIssuer->issue($claims, $input->issuerHost, $input->tenant);

        $this->auditLogger->logTokenIssued(
            clientId: 'user:' . $record->userId,
            serviceUserId: $record->userId,
            scopes: $scopes,
            jti: $token->jti,
            tenant: $input->tenant,
        );

        return new RefreshUserTokenResult(
            accessToken: $token->token,
            expiresIn: $token->expiresIn,
            scope: UserScopes::APP_USER,
            refreshToken: $rotated->rawToken,
            school: $record->school,
            year: $record->year,
        );
    }
}
