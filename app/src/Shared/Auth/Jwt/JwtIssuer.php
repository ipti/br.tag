<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Jwt;

use DateTimeZone;
use InvalidArgumentException;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\SubjectKind;

use function implode;
use function preg_match;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * Emite JWTs HS256 assinados com a chave derivada por tenant (`INSTANCE`).
 *
 * Claims emitidas: `iss` (host), `aud` (`INSTANCE`), `sub` (`user:<id>` ou `client:<id>`),
 * `jti` (UUID v4), `iat`, `nbf`, `exp` (15 min por padrão), `scope`, `sid` (quando houver) e
 * `school`/`year` apenas para tokens de pessoa (`SubjectKind::User`). Papéis nunca entram no token.
 */
final class JwtIssuer
{
    public const int DEFAULT_TTL_SECONDS = 900;

    public function __construct(
        private readonly KeyRing $keyRing,
        private readonly ClockInterface $clock,
        private readonly int $ttlSeconds = self::DEFAULT_TTL_SECONDS,
    ) {
        if ($ttlSeconds <= 0) {
            throw new InvalidArgumentException('O TTL do JWT precisa ser positivo.');
        }
    }

    public function issue(Claims $claims, string $issuerHost, string $tenant): AccessToken
    {
        $issuer = trim($issuerHost);
        if ($issuer === '') {
            throw new InvalidArgumentException('O host emissor (iss) do JWT não pode ser vazio.');
        }

        $normalizedTenant = trim($tenant);
        if ($normalizedTenant === '') {
            throw new KeyRingException('Tenant (INSTANCE) vazio na emissão do JWT.');
        }

        $subject = trim($claims->subject);
        $expectedPrefix = $claims->kind->value . ':';
        if (!str_starts_with($subject, $expectedPrefix) || trim(substr($subject, strlen($expectedPrefix))) === '') {
            throw new InvalidArgumentException("O subject (sub) do JWT deve começar com '{$expectedPrefix}' seguido de identificador não vazio.");
        }

        $cleanScopes = [];
        foreach ($claims->scopes as $scope) {
            $trimmedScope = trim($scope);
            if ($trimmedScope === '' || preg_match('/\s/', $trimmedScope) === 1) {
                throw new InvalidArgumentException('Escopo de JWT inválido: não pode ser vazio nem conter espaços.');
            }
            $cleanScopes[] = $trimmedScope;
        }

        $kid = $this->keyRing->activeKid();
        $derivedKey = $this->keyRing->deriveKeyForTenant($kid, $normalizedTenant);
        $config = Configuration::forSymmetricSigner(new Sha256(), InMemory::plainText($derivedKey));

        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $expiresAt = $now->modify('+' . $this->ttlSeconds . ' seconds');
        $jti = Uuid::uuid4()->toString();

        $builder = $config->builder()
            ->withHeader('kid', $kid)
            ->issuedBy($issuer)
            ->permittedFor($normalizedTenant)
            ->relatedTo($subject)
            ->identifiedBy($jti)
            ->issuedAt($now)
            ->canOnlyBeUsedAfter($now)
            ->expiresAt($expiresAt)
            ->withClaim('scope', implode(' ', $cleanScopes));

        if ($claims->sessionId !== null) {
            $builder = $builder->withClaim('sid', $claims->sessionId);
        }

        if ($claims->kind === SubjectKind::User) {
            if ($claims->school !== null) {
                $builder = $builder->withClaim('school', $claims->school);
            }
            if ($claims->year !== null) {
                $builder = $builder->withClaim('year', $claims->year);
            }
        }

        $token = $builder->getToken($config->signer(), $config->signingKey());

        return new AccessToken(
            token: $token->toString(),
            jti: $jti,
            kid: $kid,
            issuedAt: $now,
            expiresAt: $expiresAt,
            expiresIn: $this->ttlSeconds,
        );
    }
}
