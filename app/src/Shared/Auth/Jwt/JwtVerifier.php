<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Jwt;

use DateInterval;
use InvalidArgumentException;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Constraint\StrictValidAt;
use Lcobucci\JWT\Validation\Validator;
use Psr\Clock\ClockInterface;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Exception\AccessDeniedException;
use Throwable;

use function explode;
use function is_int;
use function is_string;
use function str_starts_with;
use function substr;
use function trim;

/**
 * Valida JWTs HS256 por tenant (`INSTANCE`).
 *
 * Exige `alg === 'HS256'` (rejeita `none` e qualquer outro algoritmo), `kid` conhecido no `KeyRing`,
 * assinatura válida com a chave derivada para o tenant, `iss` igual ao host esperado, `aud` igual ao
 * tenant e `iat`/`nbf`/`exp` válidos em UTC com tolerância de 30 segundos.
 */
final class JwtVerifier
{
    public const int DEFAULT_LEEWAY_SECONDS = 30;

    private readonly Parser $parser;

    private readonly Validator $validator;

    public function __construct(
        private readonly KeyRing $keyRing,
        private readonly ClockInterface $clock,
        private readonly int $leewaySeconds = self::DEFAULT_LEEWAY_SECONDS,
    ) {
        if ($leewaySeconds < 0) {
            throw new InvalidArgumentException('A tolerância de relógio (leeway) não pode ser negativa.');
        }

        $this->parser = new Parser(new JoseEncoder());
        $this->validator = new Validator();
    }

    /**
     * @throws AccessDeniedException com código 401 quando o token é inválido, expirado ou de outro tenant
     * @throws KeyRingException      quando o tenant ou o chaveiro estão mal configurados (500)
     */
    public function verify(string $jwt, string $expectedIssuerHost, string $tenant): Claims
    {
        $rawToken = trim($jwt);
        if ($rawToken === '') {
            throw new AccessDeniedException('Token ausente ou inválido.', 401);
        }

        $issuer = trim($expectedIssuerHost);
        if ($issuer === '') {
            throw new InvalidArgumentException('O host emissor esperado (iss) não pode ser vazio.');
        }

        $normalizedTenant = trim($tenant);
        if ($normalizedTenant === '') {
            throw new KeyRingException('Tenant (INSTANCE) vazio na validação do JWT.');
        }

        try {
            $parsed = $this->parser->parse($rawToken);
        } catch (Throwable) {
            throw new AccessDeniedException('Token malformado.', 401);
        }

        if (!$parsed instanceof UnencryptedToken) {
            throw new AccessDeniedException('Formato de token não suportado.', 401);
        }

        $alg = $parsed->headers()->get('alg');
        if ($alg !== 'HS256') {
            throw new AccessDeniedException('Algoritmo de token não permitido.', 401);
        }

        $kid = $parsed->headers()->get('kid');
        if (!is_string($kid) || trim($kid) === '' || !$this->keyRing->hasKid($kid)) {
            throw new AccessDeniedException('Chave do token desconhecida.', 401);
        }

        $derivedKey = $this->keyRing->deriveKeyForTenant($kid, $normalizedTenant);
        $leeway = new DateInterval('PT' . $this->leewaySeconds . 'S');

        $isValid = $this->validator->validate(
            $parsed,
            new SignedWith(new Sha256(), InMemory::plainText($derivedKey)),
            new IssuedBy($issuer),
            new PermittedFor($normalizedTenant),
            new StrictValidAt($this->clock, $leeway),
        );

        if (!$isValid) {
            throw new AccessDeniedException('Token inválido ou expirado.', 401);
        }

        return $this->extractClaims($parsed);
    }

    private function extractClaims(UnencryptedToken $token): Claims
    {
        $data = $token->claims();

        $subject = $data->get('sub');
        if (!is_string($subject) || trim($subject) === '') {
            throw new AccessDeniedException('Subject do token ausente.', 401);
        }

        $kind = $this->parseKindFromSubject($subject);
        $scopes = $this->parseScopes($data->get('scope'));

        $sidRaw = $data->get('sid');
        $sessionId = is_string($sidRaw) && trim($sidRaw) !== '' ? $sidRaw : null;

        $school = null;
        $year = null;
        if ($kind === SubjectKind::User) {
            $schoolRaw = $data->get('school');
            if (is_string($schoolRaw) && trim($schoolRaw) !== '') {
                $school = $schoolRaw;
            }
            $yearRaw = $data->get('year');
            if (is_int($yearRaw) && $yearRaw > 0) {
                $year = $yearRaw;
            }
        }

        try {
            return new Claims(
                subject: $subject,
                kind: $kind,
                scopes: $scopes,
                school: $school,
                year: $year,
                sessionId: $sessionId,
            );
        } catch (InvalidArgumentException) {
            throw new AccessDeniedException('Claims do token inválidas.', 401);
        }
    }

    private function parseKindFromSubject(string $subject): SubjectKind
    {
        if (str_starts_with($subject, 'user:') && trim(substr($subject, 5)) !== '') {
            return SubjectKind::User;
        }

        if (str_starts_with($subject, 'client:') && trim(substr($subject, 7)) !== '') {
            return SubjectKind::Client;
        }

        throw new AccessDeniedException('Subject do token em formato inválido.', 401);
    }

    /**
     * @return list<string>
     */
    private function parseScopes(mixed $scopeClaim): array
    {
        if (!is_string($scopeClaim) || trim($scopeClaim) === '') {
            return [];
        }

        $scopes = [];
        foreach (explode(' ', trim($scopeClaim)) as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '') {
                $scopes[] = $trimmed;
            }
        }

        return $scopes;
    }
}
