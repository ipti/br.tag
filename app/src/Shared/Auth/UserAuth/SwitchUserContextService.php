<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\UserAuth;

use Tag\Shared\Auth\Application\PasswordAuthenticator;
use Tag\Shared\Auth\AuthAuditLogger;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\Domain\UserScopes;
use Tag\Shared\Auth\Jwt\JwtIssuer;
use Tag\Shared\Auth\RefreshToken\RefreshTokenService;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;

use function trim;

/**
 * Caso de uso de troca de escola e ano letivo da sessão (`POST /api/v1/auth/context`).
 *
 * Valida a escola contra o mesmo conjunto permitido do login (`PasswordAuthenticator::resolveActiveUser`),
 * atualiza `school_fk`/`year` na família ativa de refresh tokens (sem rotacionar nem invalidar) e reemite
 * o access token JWT com o mesmo `sid`.
 */
final class SwitchUserContextService
{
    public function __construct(
        private readonly PasswordAuthenticator $authenticator,
        private readonly RefreshTokenService $refreshTokens,
        private readonly JwtIssuer $jwtIssuer,
        private readonly AuthAuditLogger $auditLogger,
    ) {
    }

    /**
     * @throws AccessDeniedException 403 se for cliente M2M ou escola fora das permitidas; 401 se usuário inativo
     */
    public function handle(SwitchUserContextInput $input, UserContext $actor): SwitchUserContextResult
    {
        if ($actor->isMachine) {
            throw new AccessDeniedException('Endpoint exclusivo para sessões de usuários.', 403);
        }

        if ($actor->userId <= 0) {
            throw new AccessDeniedException('Autenticação obrigatória.', 401);
        }

        $user = $this->authenticator->resolveActiveUser($actor->userId);
        if ($user === null) {
            throw new AccessDeniedException('Usuário inativo ou inexistente.', 401);
        }

        if (!$user->allowsSchool($input->school)) {
            throw new AccessDeniedException('Escola não permitida para este usuário.', 403);
        }

        $sid = $input->sessionId !== null ? trim($input->sessionId) : '';
        if ($sid !== '') {
            $this->refreshTokens->updateSessionContext($user->id, $sid, $input->school, $input->year);
        }

        $scopes = [UserScopes::APP_USER];
        $claims = new Claims(
            subject: 'user:' . $user->id,
            kind: SubjectKind::User,
            scopes: $scopes,
            school: $input->school,
            year: $input->year,
            sessionId: $sid !== '' ? $sid : null,
        );
        $token = $this->jwtIssuer->issue($claims, $input->issuerHost, $input->tenant);

        $this->auditLogger->logTokenIssued(
            clientId: 'user:' . $user->id,
            serviceUserId: $user->id,
            scopes: $scopes,
            jti: $token->jti,
            tenant: $input->tenant,
        );

        return new SwitchUserContextResult(
            accessToken: $token->token,
            expiresIn: $token->expiresIn,
            scope: UserScopes::APP_USER,
            school: $input->school,
            year: $input->year,
        );
    }
}
