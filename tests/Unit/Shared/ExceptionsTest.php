<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\ConflictException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\TagException;
use Tag\Shared\Exception\ValidationFailedException;

final class ExceptionsTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<TagException>}>
     */
    public static function businessExceptionClasses(): iterable
    {
        yield 'NotFound' => [NotFoundException::class];
        yield 'AccessDenied' => [AccessDeniedException::class];
        yield 'Conflict' => [ConflictException::class];
        yield 'BusinessRule' => [BusinessRuleException::class];
    }

    /**
     * @param class-string<TagException> $class
     */
    #[DataProvider('businessExceptionClasses')]
    public function testAllShareTheCommonBaseAndKeepTheMessage(string $class): void
    {
        $previous = new RuntimeException('causa');
        $exception = new $class('mensagem para o usuário', 0, $previous);

        self::assertInstanceOf(TagException::class, $exception);
        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertSame('mensagem para o usuário', $exception->getMessage());
        self::assertSame($previous, $exception->getPrevious());
    }

    public function testValidationFailedKeepsErrorsAndHasADefaultMessage(): void
    {
        $exception = new ValidationFailedException(['cpf' => ['CPF inválido.']]);

        self::assertInstanceOf(TagException::class, $exception);
        self::assertSame(['cpf' => ['CPF inválido.']], $exception->errors());
        self::assertSame('Os dados enviados são inválidos.', $exception->getMessage());
    }

    public function testValidationFailedForField(): void
    {
        $exception = ValidationFailedException::forField('name', 'Informe o nome.');

        self::assertSame(['name' => ['Informe o nome.']], $exception->errors());
    }
}
