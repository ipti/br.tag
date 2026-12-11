<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Application\CreateClassroomInput;
use Tag\Shared\Exception\ValidationFailedException;

use function json_encode;

use const JSON_THROW_ON_ERROR;

final class CreateClassroomInputTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function post(array $overrides = []): array
    {
        return $overrides + [
            'Classroom' => ['name' => 'Turma A', 'school_inep_fk' => '12345678', 'schooling' => '1', 'week_days_monday' => '1'],
            'calendar_fk' => '7',
            'grade_rules' => '3',
            'disciplines' => json_encode([3 => 2, 6 => 1], JSON_THROW_ON_ERROR),
            'teachingData' => json_encode([
                ['Instructor' => 5, 'Role' => 1, 'ContractType' => 2, 'RegentTeacher' => 1, 'Disciplines' => [3, '6']],
                ['Instructor' => '6', 'Role' => null, 'ContractType' => null, 'RegentTeacher' => 0, 'Disciplines' => []],
            ], JSON_THROW_ON_ERROR),
            'events' => '',
        ];
    }

    public function testFromArrayParsesTheFormPost(): void
    {
        $input = CreateClassroomInput::fromArray(self::post(['grade_rules_22' => '9', 'grade_rules_x' => '1', 'grade_rules_23' => ['no']]));

        self::assertSame(['name' => 'Turma A', 'schooling' => '1', 'week_days_monday' => '1'], $input->classroom);
        self::assertSame('12345678', $input->postedSchool);
        self::assertSame('7', $input->calendarFk);
        self::assertSame('3', $input->gradeRule);
        self::assertSame([3 => 2, 6 => 1], $input->disciplines);
        self::assertSame([22 => '9'], $input->stageGradeRules);

        self::assertCount(2, $input->teachingData);
        self::assertSame(5, $input->teachingData[0]->instructor);
        self::assertSame(1, $input->teachingData[0]->role);
        self::assertSame(2, $input->teachingData[0]->contractType);
        self::assertSame(1, $input->teachingData[0]->regent);
        self::assertSame([3, 6], $input->teachingData[0]->disciplines);
        self::assertSame('6', $input->teachingData[1]->instructor);
        self::assertNull($input->teachingData[1]->role);
        self::assertSame([], $input->teachingData[1]->disciplines);
    }

    public function testMissingOptionalFieldsBecomeNull(): void
    {
        $post = self::post();
        unset($post['calendar_fk'], $post['grade_rules']);
        $post['Classroom'] = ['name' => 'Turma A'];

        $input = CreateClassroomInput::fromArray($post);

        self::assertNull($input->calendarFk);
        self::assertNull($input->gradeRule);
        self::assertNull($input->postedSchool);
        self::assertSame([], $input->stageGradeRules);
    }

    public function testMissingTeachingFieldsBecomeNullAndNoDisciplines(): void
    {
        $input = CreateClassroomInput::fromArray(self::post(['teachingData' => '[{}]']));

        self::assertNull($input->teachingData[0]->instructor);
        self::assertNull($input->teachingData[0]->role);
        self::assertNull($input->teachingData[0]->contractType);
        self::assertNull($input->teachingData[0]->regent);
        self::assertSame([], $input->teachingData[0]->disciplines);
    }

    public function testBooleanFlagsBecomeIntegers(): void
    {
        $input = CreateClassroomInput::fromArray(self::post(['teachingData' => '[{"Instructor":1,"Role":1,"RegentTeacher":true,"ContractType":false}]']));

        self::assertSame(1, $input->teachingData[0]->regent);
        self::assertSame(0, $input->teachingData[0]->contractType);
    }

    public function testEmptyTeachingDataIsAccepted(): void
    {
        self::assertSame([], CreateClassroomInput::fromArray(self::post(['teachingData' => '[]']))->teachingData);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'Classroom is not an array' => [['Classroom' => 'abc'], 'Classroom'];
        yield 'disciplines is invalid JSON' => [['disciplines' => '{nope'], 'disciplines'];
        yield 'disciplines is a scalar JSON' => [['disciplines' => '42'], 'disciplines'];
        yield 'disciplines is not a string' => [['disciplines' => ['3' => 1]], 'disciplines'];
        yield 'teachingData is invalid JSON' => [['teachingData' => '[{'], 'teachingData'];
        yield 'teachingData is a JSON object' => [['teachingData' => '{"a":1}'], 'teachingData'];
        yield 'teachingData is not a string' => [['teachingData' => [1]], 'teachingData'];
        yield 'teachingData item is not an object' => [['teachingData' => '[5]'], 'teachingData'];
        yield 'discipline id is not numeric' => [['teachingData' => '[{"Instructor":1,"Disciplines":["abc"]}]'], 'teachingData'];
        yield 'discipline id is negative' => [['teachingData' => '[{"Instructor":1,"Disciplines":["-1"]}]'], 'teachingData'];
        yield 'discipline id is a float' => [['teachingData' => '[{"Instructor":1,"Disciplines":[1.5]}]'], 'teachingData'];
        yield 'disciplines list is not an array' => [['teachingData' => '[{"Instructor":1,"Disciplines":"3"}]'], 'teachingData'];
        yield 'instructor is an array' => [['teachingData' => '[{"Instructor":[1]}]'], 'teachingData'];
        yield 'role is a float' => [['teachingData' => '[{"Instructor":1,"Role":1.5}]'], 'teachingData'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidProvider')]
    public function testFromArrayRejectsMalformedPayloads(array $overrides, string $field): void
    {
        try {
            CreateClassroomInput::fromArray(self::post($overrides));
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey($field, $e->errors());
        }
    }

    public function testIsSubmissionNeedsTheFourFields(): void
    {
        self::assertTrue(CreateClassroomInput::isSubmission(self::post()));
        self::assertTrue(CreateClassroomInput::isSubmission(self::post(['events' => ''])));

        foreach (['Classroom', 'teachingData', 'disciplines', 'events'] as $field) {
            $post = self::post();
            unset($post[$field]);
            self::assertFalse(CreateClassroomInput::isSubmission($post), $field);
        }
        self::assertFalse(CreateClassroomInput::isSubmission([]));
        self::assertFalse(CreateClassroomInput::isSubmission(self::post(['events' => null])));
    }
}
