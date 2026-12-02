<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Jwt;

use RuntimeException;

/**
 * Erro de configuração das chaves JWT (`JWT_KEYS`/`JWT_ACTIVE_KID` ausentes, curtas ou inválidas).
 *
 * Não estende `TagException`: falha fechada em HTTP 500 (reportada ao Sentry) e nunca vaza detalhes ao cliente.
 */
final class KeyRingException extends RuntimeException
{
}
