<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Grades;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Grades\Application\RecalculateFinalMediaInput;
use Tag\Shared\Exception\ValidationFailedException;

final class RecalculateFinalMediaInputTest extends TestCase
{
    public function testFromArrayParsesValidPayloadWithEmptyStageAndDefaultFlag(): void
    {
        $input = RecalculateFinalMediaInput::fromArray([
            'classroom' => '42',
            'stage' => '',
            'discipline' => '7',
            'isClassroomStage' => '0',
        ]);

        self::assertSame(42, $input->classroomId);
        self::assertNull($input->stageId);
        self::assertSame(7, $input->disciplineId);
        self::assertFalse($input->isClassroomStage);
    }

    public function testFromArrayParsesExplicitStageAndTrueFlag(): void
    {
        $input = RecalculateFinalMediaInput::fromArray([
            'classroom' => 10,
            'stage' => '19',
            'discipline' => 3,
            'isClassroomStage' => '1',
        ]);

        self::assertSame(10, $input->classroomId);
        self::assertSame(19, $input->stageId);
        self::assertSame(3, $input->disciplineId);
        self::assertTrue($input->isClassroomStage);
    }

    #[DataProvider('isClassroomStageProvider')]
    public function testFromArrayParsesOptionalIsClassroomStageVariants(mixed $raw, bool $expected): void
    {
        $input = RecalculateFinalMediaInput::fromArray([
            'classroom' => 1,
            'discipline' => 2,
            'isClassroomStage' => $raw,
        ]);

        self::assertSame($expected, $input->isClassroomStage);
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function isClassroomStageProvider(): iterable
    {
        yield 'null' => [null, false];
        yield 'empty string' => ['', false];
        yield 'whitespace string' => ['   ', false];
        yield 'bool false' => [false, false];
        yield 'int 0' => [0, false];
        yield 'string 0' => ['0', false];
        yield 'string 0 trimmed' => [' 0 ', false];
        yield 'bool true' => [true, true];
        yield 'int 1' => [1, true];
        yield 'string 1' => ['1', true];
        yield 'string 1 trimmed' => [' 1 ', true];
    }

    public function testFromArrayOmittingOptionalFieldsUsesDefaults(): void
    {
        $input = RecalculateFinalMediaInput::fromArray([
            'classroom' => ' 5 ',
            'discipline' => ' 8 ',
        ]);

        self::assertSame(5, $input->classroomId);
        self::assertNull($input->stageId);
        self::assertSame(8, $input->disciplineId);
        self::assertFalse($input->isClassroomStage);
    }

    public function testFromArrayCollectsAllFieldErrorsOnInvalidPayload(): void
    {
        try {
            RecalculateFinalMediaInput::fromArray([
                'classroom' => '0',
                'stage' => '-5',
                'discipline' => 'abc',
                'isClassroomStage' => 'talvez',
            ]);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            $errors = $e->errors();
            self::assertArrayHasKey('classroom', $errors);
            self::assertArrayHasKey('stage', $errors);
            self::assertArrayHasKey('discipline', $errors);
            self::assertArrayHasKey('isClassroomStage', $errors);
        }
    }

    #[DataProvider('invalidPositiveIntProvider')]
    public function testFromArrayRejectsInvalidClassroomOrDisciplineValues(mixed $invalid): void
    {
        try {
            RecalculateFinalMediaInput::fromArray([
                'classroom' => $invalid,
                'discipline' => 1,
            ]);
            self::fail('Era esperado ValidationFailedException para classroom.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroom', $e->errors());
            self::assertArrayNotHasKey('discipline', $e->errors());
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidPositiveIntProvider(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'zero int' => [0];
        yield 'negative int' => [-1];
        yield 'zero string' => ['0'];
        yield 'leading zero' => ['01'];
        yield 'float' => [1.5];
        yield 'bool true' => [true];
        yield 'array' => [['1']];
        yield 'sql injection' => ['1 OR 1=1'];
    }
}
