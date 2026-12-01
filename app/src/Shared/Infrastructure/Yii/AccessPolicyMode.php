<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use function is_string;
use function strtolower;
use function trim;

/**
 * Como a `AccessPolicy` age quando decide `RequireLogin`.
 *
 * Vem da variável de ambiente `ACCESS_POLICY_MODE`. O padrão é `Log`: o valor ausente, vazio ou inválido nunca liga
 * o bloqueio por engano.
 */
enum AccessPolicyMode: string
{
    /** Só registra (categoria `security.access`); a resposta não muda. */
    case Log = 'log';

    /** Bloqueia: AJAX recebe 401 JSON e o resto é levado ao login. */
    case Enforce = 'enforce';

    /**
     * @param mixed $value valor de `getenv('ACCESS_POLICY_MODE')` (string, `false` ou nulo)
     */
    public static function fromEnv(mixed $value): self
    {
        if (!is_string($value)) {
            return self::Log;
        }

        return self::tryFrom(strtolower(trim($value))) ?? self::Log;
    }
}
