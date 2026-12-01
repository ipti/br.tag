<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\ConflictException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\TagException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Http\ApiExceptionMapper;
use Tag\Shared\Http\ExceptionMapper;
use Tag\Shared\Http\ExceptionReporter;
use Tag\Tests\Support\Fakes\SpyExceptionReporter;
use Throwable;
use TypeError;

final class ApiExceptionMapperTest extends TestCase
{
    /**
     * @return iterable<string, array{TagException, int, string}>
     */
    public static function domainExceptions(): iterable
    {
        yield 'not found' => [new NotFoundException('Solicitação não encontrada.'), 404, 'Not Found'];
        yield 'access denied 403' => [new AccessDeniedException('Sem permissão.'), 403, 'Forbidden'];
        yield 'access denied 401' => [new AccessDeniedException('Token ausente.', 401), 401, 'Unauthorized'];
        yield 'conflict' => [new ConflictException('Item já aceito.'), 409, 'Conflict'];
        yield 'business rule' => [new BusinessRuleException('Status inválido.'), 422, 'Unprocessable Entity'];
    }

    #[DataProvider('domainExceptions')]
    public function testMapsDomainExceptionsWithoutReporting(TagException $exception, int $status, string $title): void
    {
        $reporter = new SpyExceptionReporter();
        $mapper = new ApiExceptionMapper($reporter);

        $problem = $mapper->map($exception, '/api/v1/food-requests/10');

        self::assertSame($status, $problem->status);
        self::assertSame($title, $problem->title);
        self::assertSame($exception->getMessage(), $problem->detail);
        self::assertSame('/api/v1/food-requests/10', $problem->instance);
        self::assertSame([], $reporter->reported);
    }

    public function testMapsValidationFailedExceptionWithFieldErrors(): void
    {
        $reporter = new SpyExceptionReporter();
        $mapper = new ApiExceptionMapper($reporter);
        $exception = new ValidationFailedException(
            ['amount' => ['Obrigatório.']],
            'Dados inválidos.',
        );

        $problem = $mapper->map($exception, '/api/v1/items');

        self::assertSame(422, $problem->status);
        self::assertSame('Dados inválidos.', $problem->detail);
        self::assertSame(['amount' => ['Obrigatório.']], $problem->errors);
        self::assertSame([], $reporter->reported);
    }

    public function testUnexpectedThrowableReturnsGeneric500AndReports(): void
    {
        $reporter = new SpyExceptionReporter();
        $mapper = new ApiExceptionMapper($reporter);
        $secret = new RuntimeException('SQLSTATE[42S02]: table secret_users missing at /app/app/models/Users.php:42');

        $problem = $mapper->map($secret, '/api/v1/ping');

        self::assertSame(500, $problem->status);
        self::assertSame('Internal Server Error', $problem->title);
        self::assertSame(ExceptionMapper::INTERNAL_ERROR_MESSAGE, $problem->detail);
        self::assertStringNotContainsString('SQLSTATE', $problem->toJson());
        self::assertStringNotContainsString('/app/app/models', $problem->toJson());
        self::assertSame([$secret], $reporter->reported);
    }

    public function testTypeErrorBecomesGeneric500AndReporterFailureIsSwallowed(): void
    {
        $failingReporter = new class () implements ExceptionReporter {
            public function report(Throwable $exception): void
            {
                throw new RuntimeException('Sentry indisponível');
            }
        };

        $mapper = new ApiExceptionMapper($failingReporter);
        $problem = $mapper->map(new TypeError('Argument #1 must be of type int'));

        self::assertSame(500, $problem->status);
        self::assertSame(ExceptionMapper::INTERNAL_ERROR_MESSAGE, $problem->detail);
        self::assertStringNotContainsString('Argument #1', $problem->toJson());
    }
}
