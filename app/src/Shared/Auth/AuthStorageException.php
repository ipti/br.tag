<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

use RuntimeException;

/**
 * Erro de integridade ao ler ou gravar registros de autenticação no banco.
 *
 * Estende `RuntimeException` para que o `ApiExceptionMapper` converta em HTTP 500 e reporte ao Sentry.
 */
final class AuthStorageException extends RuntimeException
{
}
