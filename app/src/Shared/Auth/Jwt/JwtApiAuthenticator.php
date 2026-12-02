<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Jwt;

use Psr\Clock\ClockInterface;
use Tag\Shared\Auth\ApiAuthenticator;
use Tag\Shared\Auth\AuthenticatedPrincipal;
use Tag\Shared\Auth\PrincipalResolver;
use Tag\Shared\Auth\SystemUtcClock;
use Tag\Shared\Exception\AccessDeniedException;

use function constant;
use function defined;
use function getenv;
use function is_string;
use function stripos;
use function substr;
use function trim;

/**
 * Implementação real de `ApiAuthenticator` via Bearer JWT derivado por tenant (`KeyRing` + `JwtVerifier`).
 *
 * Sem cabeçalho `Authorization`, devolve `null` (sem ler `JWT_KEYS`) para o `ApiController` responder 401.
 * Com cabeçalho `Authorization`, exige `Bearer <jwt>`, valida assinatura/tenant/claims e confere se o
 * cliente ou usuário ainda está ativo no banco. Se `JWT_KEYS` estiver ausente ou inválido, falha fechado (500).
 */
final class JwtApiAuthenticator implements ApiAuthenticator
{
    private readonly ClockInterface $clock;

    public function __construct(
        private readonly PrincipalResolver $principalResolver,
        private readonly ?KeyRing $keyRing = null,
        ?ClockInterface $clock = null,
        private readonly ?string $expectedIssuer = null,
        private readonly ?string $expectedTenant = null,
    ) {
        $this->clock = $clock ?? new SystemUtcClock();
    }

    public function authenticate(?string $authorizationHeader): ?AuthenticatedPrincipal
    {
        if ($authorizationHeader === null || trim($authorizationHeader) === '') {
            return null;
        }

        $trimmed = trim($authorizationHeader);
        if (stripos($trimmed, 'Bearer ') !== 0) {
            throw new AccessDeniedException('Esquema de autenticação inválido; esperado Bearer.', 401);
        }

        $rawToken = trim(substr($trimmed, 7));
        if ($rawToken === '') {
            throw new AccessDeniedException('Token Bearer ausente.', 401);
        }

        $keyRing = $this->keyRing ?? KeyRing::fromEnv(getenv('JWT_KEYS'), getenv('JWT_ACTIVE_KID'));
        $verifier = new JwtVerifier($keyRing, $this->clock);
        $claims = $verifier->verify($rawToken, $this->resolveIssuer(), $this->resolveTenant());

        $principal = $this->principalResolver->resolve($claims);
        if ($principal === null) {
            throw new AccessDeniedException('Credencial revogada ou inativa.', 401);
        }

        return $principal;
    }

    private function resolveIssuer(): string
    {
        if ($this->expectedIssuer !== null && trim($this->expectedIssuer) !== '') {
            return trim($this->expectedIssuer);
        }

        $host = $_SERVER['HTTP_HOST'] ?? '';

        return is_string($host) ? trim($host) : '';
    }

    private function resolveTenant(): string
    {
        if ($this->expectedTenant !== null && trim($this->expectedTenant) !== '') {
            return trim($this->expectedTenant);
        }

        if (defined('INSTANCE')) {
            /** @var mixed $instance */
            $instance = constant('INSTANCE');
            if (is_string($instance)) {
                return trim($instance);
            }
        }

        return '';
    }
}
