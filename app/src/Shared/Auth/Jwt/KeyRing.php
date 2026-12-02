<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Jwt;

use JsonException;

use function base64_decode;
use function count;
use function explode;
use function hash_equals;
use function hash_hkdf;
use function hash_hmac;
use function is_array;
use function is_string;
use function json_decode;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

use const JSON_THROW_ON_ERROR;

/**
 * Chaveiro JWT com rotação por `kid` e derivação HKDF por tenant (`INSTANCE`).
 *
 * Sem chave configurada ou com segredo mestre menor que 32 bytes (256 bits), falha fechada com
 * `KeyRingException` (HTTP 500), nunca recorrendo a chave embutida.
 */
final class KeyRing
{
    public const int MIN_SECRET_BYTES = 32;

    /**
     * @param array<string, string> $masterKeys mapa `kid => segredo mestre` (cada segredo com >= 32 bytes)
     */
    public function __construct(
        private readonly array $masterKeys,
        private readonly string $activeKid,
    ) {
        if ($masterKeys === []) {
            throw new KeyRingException('Nenhuma chave JWT configurada em JWT_KEYS.');
        }

        foreach ($masterKeys as $kid => $secret) {
            if (trim($kid) === '') {
                throw new KeyRingException('O identificador kid de JWT_KEYS não pode ser vazio.');
            }
            if (strlen($secret) < self::MIN_SECRET_BYTES) {
                throw new KeyRingException('Segredo mestre JWT abaixo do mínimo de 32 bytes.');
            }
        }

        if (trim($activeKid) === '' || !isset($masterKeys[$activeKid])) {
            throw new KeyRingException('JWT_ACTIVE_KID ausente ou não encontrado em JWT_KEYS.');
        }
    }

    /**
     * Carrega o chaveiro a partir das variáveis de ambiente `JWT_KEYS` e `JWT_ACTIVE_KID`.
     *
     * `JWT_KEYS` aceita objeto JSON (`{"k1":"...","k2":"..."}`) ou pares separados por vírgula (`k1:segredo1,k2:segredo2`).
     * Valores com prefixo `base64:` são decodificados estritamente antes de validar os 32 bytes mínimos.
     */
    public static function fromEnv(string|false|null $keysEnv, string|false|null $activeKidEnv): self
    {
        if (!is_string($keysEnv) || trim($keysEnv) === '') {
            throw new KeyRingException('Variável de ambiente JWT_KEYS ausente ou vazia.');
        }

        if (!is_string($activeKidEnv) || trim($activeKidEnv) === '') {
            throw new KeyRingException('Variável de ambiente JWT_ACTIVE_KID ausente ou vazia.');
        }

        $raw = trim($keysEnv);
        $parsed = str_starts_with($raw, '{')
            ? self::parseJsonKeys($raw)
            : self::parsePairsKeys($raw);

        return new self($parsed, trim($activeKidEnv));
    }

    public function activeKid(): string
    {
        return $this->activeKid;
    }

    public function hasKid(string $kid): bool
    {
        return isset($this->masterKeys[$kid]);
    }

    /**
     * Deriva uma chave HS256 de 32 bytes específica para o tenant (`INSTANCE`).
     *
     * @return non-empty-string
     */
    public function deriveKeyForTenant(string $kid, string $tenant): string
    {
        $normalizedTenant = trim($tenant);
        if ($normalizedTenant === '') {
            throw new KeyRingException('Tenant (INSTANCE) vazio na derivação da chave JWT.');
        }

        if (!isset($this->masterKeys[$kid])) {
            throw new KeyRingException('kid não encontrado no chaveiro JWT.');
        }

        return hash_hkdf('sha256', $this->masterKeys[$kid], 32, 'tag-jwt:' . $normalizedTenant);
    }

    /**
     * @return non-empty-string
     */
    public function activeKeyForTenant(string $tenant): string
    {
        return $this->deriveKeyForTenant($this->activeKid, $tenant);
    }

    /**
     * Calcula o HMAC-SHA256 do hash da senha do usuário usando a chave derivada do tenant (para invalidar refresh em troca de senha).
     */
    public function credentialFingerprint(string $passwordHash, string $tenant, ?string $kid = null): string
    {
        $targetKid = $kid ?? $this->activeKid;
        $key = $this->deriveKeyForTenant($targetKid, $tenant);

        return hash_hmac('sha256', $passwordHash, $key);
    }

    /**
     * Compara o fingerprint gravado contra todas as chaves do chaveiro (mantendo compatibilidade durante rotação de `kid`).
     */
    public function verifyCredentialFingerprint(string $expectedHex, string $passwordHash, string $tenant): bool
    {
        if ($expectedHex === '') {
            return false;
        }

        foreach ($this->masterKeys as $kid => $_secret) {
            $candidate = $this->credentialFingerprint($passwordHash, $tenant, $kid);
            if (hash_equals($candidate, $expectedHex)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private static function parseJsonKeys(string $raw): array
    {
        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new KeyRingException('JWT_KEYS em formato JSON inválido.');
        }

        if (!is_array($decoded) || $decoded === []) {
            throw new KeyRingException('JWT_KEYS precisa ser um mapa não vazio de kid para segredo.');
        }

        $keys = [];
        foreach ($decoded as $kid => $secret) {
            if (!is_string($kid) || !is_string($secret)) {
                throw new KeyRingException('JWT_KEYS aceita apenas pares string => string.');
            }
            $keys[trim($kid)] = self::decodeSecret($secret);
        }

        return $keys;
    }

    /**
     * @return array<string, string>
     */
    private static function parsePairsKeys(string $raw): array
    {
        $keys = [];
        foreach (explode(',', $raw) as $entry) {
            $trimmed = trim($entry);
            if ($trimmed === '') {
                continue;
            }
            $parts = explode(':', $trimmed, 2);
            if (count($parts) !== 2) {
                throw new KeyRingException('Entrada inválida em JWT_KEYS; use JSON ou kid:segredo.');
            }
            $keys[trim($parts[0])] = self::decodeSecret(trim($parts[1]));
        }

        return $keys;
    }

    private static function decodeSecret(string $secret): string
    {
        if (!str_starts_with($secret, 'base64:')) {
            return $secret;
        }

        $decoded = base64_decode(substr($secret, 7), true);
        if ($decoded === false) {
            throw new KeyRingException('Segredo base64 inválido em JWT_KEYS.');
        }

        return $decoded;
    }
}
