<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Fakes;

use Tag\Shared\Http\ExceptionReporter;
use Throwable;

/**
 * ExceptionReporter que só guarda o que recebeu, para o teste conferir o que iria para o Sentry.
 */
final class SpyExceptionReporter implements ExceptionReporter
{
    /** @var list<Throwable> */
    public array $reported = [];

    public function report(Throwable $exception): void
    {
        $this->reported[] = $exception;
    }
}
