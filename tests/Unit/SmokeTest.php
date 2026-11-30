<?php

declare(strict_types=1);

namespace Tag\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tag\Tests\Support\Builders\ClassroomDataBuilder;
use Tag\Tests\Support\Builders\StudentDataBuilder;

use function class_exists;

final class SmokeTest extends TestCase
{
    public function testUnitSuiteDoesNotBootstrapYii(): void
    {
        self::assertFalse(
            class_exists('Yii', false),
            'A suite Unit nao deve carregar o framework Yii.'
        );
    }

    public function testStudentBuilderGeneratesValidIdentifiers(): void
    {
        $student = StudentDataBuilder::aStudent(42)
            ->withName('Estudante Teste')
            ->build();

        self::assertSame('Estudante Teste', $student['name']);
        self::assertIsString($student['cns']);
        self::assertMatchesRegularExpression('/^\d{15}$/', $student['cns']);
        self::assertIsString($student['nis']);
        self::assertMatchesRegularExpression('/^1\d{10}$/', $student['nis']);
        self::assertIsString($student['inep_id']);
        self::assertMatchesRegularExpression('/^1\d{9}$/', $student['inep_id']);
        self::assertIsString($student['civil_register_number']);
        self::assertNotEmpty($student['civil_register_number']);
    }

    public function testClassroomBuilderGeneratesValidSchedule(): void
    {
        $classroom = ClassroomDataBuilder::aClassroom(7)
            ->withSchoolYear(2026)
            ->build();

        self::assertSame(2026, $classroom['school_year']);
        self::assertIsString($classroom['name']);
        self::assertNotEmpty($classroom['name']);
        self::assertIsString($classroom['initial_time']);
        self::assertIsString($classroom['final_time']);
        self::assertMatchesRegularExpression('/^\d{2}:\d{2}$/', $classroom['initial_time']);
        self::assertMatchesRegularExpression('/^\d{2}:\d{2}$/', $classroom['final_time']);
        self::assertGreaterThan($classroom['initial_time'], $classroom['final_time']);
    }
}
