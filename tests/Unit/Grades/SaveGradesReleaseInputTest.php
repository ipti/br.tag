<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Grades;

use PHPUnit\Framework\TestCase;
use Tag\Grades\Application\SaveGradesReleaseInput;
use Tag\Shared\Exception\ValidationFailedException;

final class SaveGradesReleaseInputTest extends TestCase
{
    public function testFromArrayParsesValidNumericAndConceptPayloads(): void
    {
        $input = SaveGradesReleaseInput::fromArray([
            'classroom' => '15',
            'discipline' => '3',
            'rule' => 'N',
            'students' => [
                [
                    'enrollmentId' => '101',
                    'recFinal' => '',
                    'finalConcept' => '',
                    'grades' => [
                        ['value' => '8.5', 'faults' => '2', 'givenClasses' => '20'],
                        ['value' => '7.0', 'faults' => '0', 'givenClasses' => '20'],
                    ],
                ],
            ],
        ]);

        self::assertSame(15, $input->classroomId);
        self::assertSame(3, $input->disciplineId);
        self::assertSame('N', $input->rule);
        self::assertCount(1, $input->students);
        self::assertSame(101, $input->students[0]->enrollmentId);
        self::assertSame('', $input->students[0]->recFinal);
        self::assertCount(2, $input->students[0]->grades);
        self::assertSame('8.5', $input->students[0]->grades[0]->value);
        self::assertSame('2', $input->students[0]->grades[0]->faults);
        self::assertSame('20', $input->students[0]->grades[0]->givenClasses);
    }

    public function testFromArrayAcceptsEmptyStudentsAndMissingRule(): void
    {
        $input = SaveGradesReleaseInput::fromArray([
            'classroom' => 10,
            'discipline' => 6,
            'students' => [],
        ]);

        self::assertSame(10, $input->classroomId);
        self::assertSame(6, $input->disciplineId);
        self::assertSame('', $input->rule);
        self::assertSame([], $input->students);
    }

    public function testFromArrayCollectsTopLevelFieldErrors(): void
    {
        try {
            SaveGradesReleaseInput::fromArray([
                'classroom' => '0',
                'discipline' => 'abc',
                'rule' => ['N'],
                'students' => 'invalid',
            ]);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            $errors = $e->errors();
            self::assertArrayHasKey('classroom', $errors);
            self::assertArrayHasKey('discipline', $errors);
            self::assertArrayHasKey('rule', $errors);
            self::assertArrayHasKey('students', $errors);
        }
    }

    public function testFromArrayValidatesNestedStudentAndGradeEntries(): void
    {
        try {
            SaveGradesReleaseInput::fromArray([
                'classroom' => 1,
                'discipline' => 2,
                'rule' => 'C',
                'students' => [
                    'not-an-array',
                    [
                        'enrollmentId' => -1,
                        'recFinal' => ['bad'],
                        'finalConcept' => ['bad'],
                        'grades' => 'not-a-list',
                    ],
                    [
                        'enrollmentId' => 50,
                        'grades' => [
                            'not-an-entry',
                            ['value' => ['bad'], 'faults' => ['bad'], 'givenClasses' => ['bad']],
                        ],
                    ],
                    [
                        'enrollmentId' => 51,
                        'grades' => array_fill(0, 9, ['value' => '8']),
                    ],
                ],
            ]);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            $errors = $e->errors();
            self::assertArrayHasKey('students.0', $errors);
            self::assertArrayHasKey('students.1.enrollmentId', $errors);
            self::assertArrayHasKey('students.1.recFinal', $errors);
            self::assertArrayHasKey('students.1.finalConcept', $errors);
            self::assertArrayHasKey('students.1.grades', $errors);
            self::assertArrayHasKey('students.2.grades.0', $errors);
            self::assertArrayHasKey('students.2.grades.1.value', $errors);
            self::assertArrayHasKey('students.2.grades.1.faults', $errors);
            self::assertArrayHasKey('students.2.grades.1.givenClasses', $errors);
            self::assertArrayHasKey('students.3.grades', $errors);
        }
    }
}
