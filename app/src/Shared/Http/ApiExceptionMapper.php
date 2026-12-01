<?php

declare(strict_types=1);

namespace Tag\Shared\Http;

use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\ConflictException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Throwable;

/**
 * Traduz exceções de domínio ou inesperadas em `ProblemDetails` (RFC 9457).
 *
 * Exceções de negócio (`TagException`) expõem sua mensagem em `detail`; qualquer outra
 * vira 500 com mensagem genérica, nunca vaza stack trace ou SQL, e é enviada ao `ExceptionReporter`.
 */
final class ApiExceptionMapper
{
    public function __construct(private readonly ExceptionReporter $reporter)
    {
    }

    public function map(Throwable $exception, ?string $instance = null): ProblemDetails
    {
        return match (true) {
            $exception instanceof NotFoundException => ProblemDetails::fromStatus(
                status: 404,
                detail: $this->detailOf($exception),
                instance: $instance,
            ),
            $exception instanceof ValidationFailedException => ProblemDetails::fromStatus(
                status: 422,
                detail: $this->detailOf($exception),
                instance: $instance,
                errors: $exception->errors(),
            ),
            $exception instanceof AccessDeniedException => ProblemDetails::fromStatus(
                status: $exception->getCode() === 401 ? 401 : 403,
                detail: $this->detailOf($exception),
                instance: $instance,
            ),
            $exception instanceof ConflictException => ProblemDetails::fromStatus(
                status: 409,
                detail: $this->detailOf($exception),
                instance: $instance,
            ),
            $exception instanceof BusinessRuleException => ProblemDetails::fromStatus(
                status: 422,
                detail: $this->detailOf($exception),
                instance: $instance,
            ),
            default => $this->internalError($exception, $instance),
        };
    }

    public function reportUnexpected(Throwable $exception): void
    {
        try {
            $this->reporter->report($exception);
        } catch (Throwable) {
            // Se o destino de erro (ex.: Sentry) falhar, a resposta HTTP 500 ainda precisa sair intacta.
        }
    }

    private function detailOf(Throwable $exception): ?string
    {
        $message = $exception->getMessage();

        return $message !== '' ? $message : null;
    }

    private function internalError(Throwable $exception, ?string $instance): ProblemDetails
    {
        $this->reportUnexpected($exception);

        return ProblemDetails::fromStatus(
            status: 500,
            detail: ExceptionMapper::INTERNAL_ERROR_MESSAGE,
            instance: $instance,
        );
    }
}
