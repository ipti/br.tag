<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Grades;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Grades\Application\CloseClassroomInput;
use Tag\Shared\Exception\ValidationFailedException;

final class CloseClassroomInputTest extends TestCase
{
    #[DataProvider('emptyClassroomIdProvider')]
    public function testFromArrayNormalizesEmptyOrZeroToBatchMode(array $payload): void
    {
        $input = CloseClassroomInput::fromArray($payload);

        self::assertNull($input->classroomId);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function emptyClassroomIdProvider(): iterable
    {
        yield 'missing key' => [[]];
        yield 'null' => [['classroomId' => null]];
        yield 'empty string' => [['classroomId' => '']];
        yield 'whitespace string' => [['classroomId' => '   ']];
        yield 'int zero' => [['classroomId' => 0]];
        yield 'string zero' => [['classroomId' => '0']];
        yield 'trimmed zero' => [['classroomId' => ' 0 ']];
    }

    public function testFromArrayParsesPositiveClassroomId(): void
    {
        self::assertSame(42, CloseClassroomInput::fromArray(['classroomId' => 42])->classroomId);
        self::assertSame(42, CloseClassroomInput::fromArray(['classroomId' => '42'])->classroomId);
        self::assertSame(42, CloseClassroomInput::fromArray(['classroomId' => ' 42 '])->classroomId);
    }

    #[DataProvider('invalidClassroomIdProvider')]
    public function testFromArrayRejectsInvalidClassroomId(mixed $invalid): void
    {
        try {
            CloseClassroomInput::fromArray(['classroomId' => $invalid]);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroomId', $e->errors());
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidClassroomIdProvider(): iterable
    {
        yield 'negative int' => [-5];
        yield 'negative string' => ['-5'];
        yield 'leading zero' => ['01'];
        yield 'float' => [1.5];
        yield 'bool true' => [true];
        yield 'bool false' => [false];
        yield 'non-numeric' => ['abc'];
        yield 'array' => [['1']];
        yield 'sql injection' => ['1 OR 1=1'];
    }
}
