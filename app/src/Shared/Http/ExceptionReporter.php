<?php

declare(strict_types=1);

namespace Tag\Shared\Http;

use Throwable;

/**
 * Destino dos erros inesperados (os que viram HTTP 500). Em produção é o Sentry; nos testes, um espião.
 */
interface ExceptionReporter
{
    public function report(Throwable $exception): void;
}
