<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use function is_string;
use function strtolower;
use function trim;

/**
 * Como o `TagHttpRequest` age quando uma requisição de escrita chega sem token CSRF válido.
 *
 * Vem da variável de ambiente `CSRF_MODE`. O padrão é `Log`: o valor ausente, vazio ou inválido nunca liga o bloqueio
 * por engano.
 */
enum CsrfMode: string
{
    /** Só registra (categoria `security.csrf`); a requisição segue como antes. */
    case Log = 'log';

    /** Bloqueia com `CHttpException(400)`, como o `CHttpRequest` do Yii. */
    case Enforce = 'enforce';

    /**
     * @param mixed $value valor de `getenv('CSRF_MODE')` (string, `false` ou nulo)
     */
    public static function fromEnv(mixed $value): self
    {
        if (!is_string($value)) {
            return self::Log;
        }

        return self::tryFrom(strtolower(trim($value))) ?? self::Log;
    }
}
