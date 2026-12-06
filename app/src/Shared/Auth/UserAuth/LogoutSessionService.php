<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\UserAuth;

use Tag\Shared\Auth\RefreshToken\RefreshTokenService;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;

use function trim;

/**
 * Caso de uso de encerramento de sessão (`POST /api/v1/auth/logout`).
 *
 * Revoga toda a família de refresh tokens associada ao `sid` da sessão autenticada (idempotente).
 */
final class LogoutSessionService
{
    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
    ) {
    }

    /**
     * @throws AccessDeniedException quando chamado por cliente M2M (403) ou sem usuário válido (401)
     */
    public function handle(LogoutSessionInput $input, UserContext $actor): LogoutSessionResult
    {
        if ($actor->isMachine) {
            throw new AccessDeniedException('Endpoint exclusivo para sessões de usuários.', 403);
        }

        if ($actor->userId <= 0) {
            throw new AccessDeniedException('Autenticação obrigatória.', 401);
        }

        $sid = $input->sessionId !== null ? trim($input->sessionId) : '';
        if ($sid !== '') {
            $this->refreshTokens->revokeSession($actor->userId, $sid);
        }

        return new LogoutSessionResult($sid !== '');
    }
}
