<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\ConflictException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\TagException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Http\ExceptionMapper;
use Tag\Shared\Http\ExceptionReporter;
use Tag\Tests\Support\Fakes\SpyExceptionReporter;
use Throwable;
use TypeError;

final class ExceptionMapperTest extends TestCase
{
    /**
     * @return iterable<string, array{TagException, int, string}>
     */
    public static function businessExceptions(): iterable
    {
        yield 'not found' => [new NotFoundException('Aluno não encontrado.'), 404, 'not_found'];
        yield 'access denied' => [new AccessDeniedException('Sem permissão.'), 403, 'access_denied'];
        yield 'conflict' => [new ConflictException('Já existe uma matrícula.'), 409, 'conflict'];
        yield 'business rule' => [new BusinessRuleException('A turma tem notas abertas.'), 422, 'business_rule'];
    }

    #[DataProvider('businessExceptions')]
    public function testMapsBusinessExceptionsToStatusAndMessage(TagException $exception, int $status, string $code): void
    {
        $reporter = new SpyExceptionReporter();

        $response = (new ExceptionMapper($reporter))->map($exception);

        self::assertSame($status, $response->status);
        self::assertSame(['code' => $code, 'message' => $exception->getMessage()], $response->body);
        self::assertSame([], $reporter->reported, 'Exceção de negócio não é erro inesperado e não vai para o Sentry.');
    }

    public function testValidationFailedCarriesErrorsByField(): void
    {
        $exception = new ValidationFailedException(
            ['name' => ['Informe o nome.'], 'birthday' => ['Data inválida.', 'Data no futuro.']],
            'Corrija os campos.',
        );
        $reporter = new SpyExceptionReporter();

        $response = (new ExceptionMapper($reporter))->map($exception);

        self::assertSame(422, $response->status);
        self::assertSame([
            'code' => 'validation_failed',
            'message' => 'Corrija os campos.',
            'errors' => ['name' => ['Informe o nome.'], 'birthday' => ['Data inválida.', 'Data no futuro.']],
        ], $response->body);
        self::assertSame([], $reporter->reported);
    }

    public function testUnexpectedExceptionBecomesGenericInternalErrorAndIsReported(): void
    {
        $secret = new RuntimeException('SQLSTATE[42S02]: Table tag.secret_table doesn\'t exist at /app/app/models/X.php');
        $reporter = new SpyExceptionReporter();

        $response = (new ExceptionMapper($reporter))->map($secret);

        self::assertSame(500, $response->status);
        self::assertSame(['code' => 'internal_error', 'message' => ExceptionMapper::INTERNAL_ERROR_MESSAGE], $response->body);
        self::assertStringNotContainsString('SQLSTATE', json_encode($response->body, JSON_THROW_ON_ERROR));
        self::assertSame([$secret], $reporter->reported);
    }

    public function testEveryNonBusinessThrowableIsAnInternalError(): void
    {
        $reporter = new SpyExceptionReporter();
        $mapper = new ExceptionMapper($reporter);

        $first = $mapper->map(new InvalidArgumentException('x'));
        $second = $mapper->map(new TypeError('y'));

        self::assertSame(500, $first->status);
        self::assertSame(500, $second->status);
        self::assertCount(2, $reporter->reported);
    }

    public function testFailureToReportDoesNotChangeTheResponse(): void
    {
        $reporter = new class () implements ExceptionReporter {
            public function report(Throwable $exception): void
            {
                throw new RuntimeException('Sentry fora do ar');
            }
        };

        $response = (new ExceptionMapper($reporter))->map(new RuntimeException('falha real'));

        self::assertSame(500, $response->status);
        self::assertSame(ExceptionMapper::INTERNAL_ERROR_MESSAGE, $response->body['message']);
    }
}
