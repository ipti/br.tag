<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Sentry;

use Tag\Shared\Http\ExceptionReporter;
use Throwable;

use function Sentry\captureException;

/**
 * Envia os erros inesperados ao Sentry (o SDK já é configurado pelo componente `sentry` do main.php).
 */
final class SentryExceptionReporter implements ExceptionReporter
{
    public function report(Throwable $exception): void
    {
        captureException($exception);
    }
}
