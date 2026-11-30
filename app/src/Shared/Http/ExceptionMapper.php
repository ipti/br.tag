<?php

declare(strict_types=1);

namespace Tag\Shared\Http;

use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\ConflictException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\TagException;
use Tag\Shared\Exception\ValidationFailedException;
use Throwable;

/**
 * Traduz uma exceção no status HTTP e no corpo da resposta.
 *
 *   NotFoundException         404 not_found
 *   ValidationFailedException 422 validation_failed (com `errors` por campo)
 *   AccessDeniedException     403 access_denied
 *   ConflictException         409 conflict
 *   BusinessRuleException     422 business_rule
 *   qualquer outra            500 internal_error, sem a mensagem original, e vai para o ExceptionReporter
 *
 * O corpo é `{"code": "...", "message": "..."}`. A mensagem das exceções de negócio é escrita para o usuário;
 * a das demais pode conter SQL, caminhos ou dados e nunca sai daqui.
 */
final class ExceptionMapper
{
    public const string INTERNAL_ERROR_MESSAGE = 'Erro interno do servidor.';

    public function __construct(private readonly ExceptionReporter $reporter)
    {
    }

    public function map(Throwable $exception): ErrorResponse
    {
        return match (true) {
            $exception instanceof NotFoundException => $this->businessError(404, 'not_found', $exception),
            $exception instanceof ValidationFailedException => new ErrorResponse(422, [
                'code' => 'validation_failed',
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ]),
            $exception instanceof AccessDeniedException => $this->businessError(403, 'access_denied', $exception),
            $exception instanceof ConflictException => $this->businessError(409, 'conflict', $exception),
            $exception instanceof BusinessRuleException => $this->businessError(422, 'business_rule', $exception),
            default => $this->internalError($exception),
        };
    }

    private function businessError(int $status, string $code, TagException $exception): ErrorResponse
    {
        return new ErrorResponse($status, [
            'code' => $code,
            'message' => $exception->getMessage(),
        ]);
    }

    private function internalError(Throwable $exception): ErrorResponse
    {
        try {
            $this->reporter->report($exception);
        } catch (Throwable) {
            // Se o relatório falhar (Sentry fora do ar, por exemplo), a resposta ao usuário segue igual.
        }

        return new ErrorResponse(500, [
            'code' => 'internal_error',
            'message' => self::INTERNAL_ERROR_MESSAGE,
        ]);
    }
}
