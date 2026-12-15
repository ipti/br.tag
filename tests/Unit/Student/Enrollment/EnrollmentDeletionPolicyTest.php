<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Student\Enrollment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Student\Domain\Enrollment\EnrollmentDeletionPolicy;

final class EnrollmentDeletionPolicyTest extends TestCase
{
    /**
     * @return array<string, array{int, int, int, bool}>
     */
    public static function enrollmentCheckCombinations(): array
    {
        return [
            'nenhuma dependencia' => [0, 0, 0, false],
            'somente faltas' => [1, 0, 0, true],
            'somente notas' => [0, 1, 0, true],
            'somente grade_results' => [0, 0, 1, true],
            'faltas e notas' => [2, 3, 0, true],
            'faltas e grade_results' => [1, 0, 2, true],
            'notas e grade_results' => [0, 2, 1, true],
            'todas as dependencias' => [3, 4, 5, true],
        ];
    }

    #[DataProvider('enrollmentCheckCombinations')]
    public function testEnrollmentCheckCombinations(int $faults, int $grades, int $gradeResults, bool $expectedBlocked): void
    {
        $policy = new EnrollmentDeletionPolicy();

        self::assertSame($expectedBlocked, $policy->blockedByEnrollmentCheck($faults, $grades, $gradeResults));

        $verdict = $policy->evaluateEnrollmentCheck($faults, $grades, $gradeResults);
        self::assertSame($expectedBlocked, $verdict->blocked);
        self::assertSame(
            $expectedBlocked ? EnrollmentDeletionPolicy::ENROLLMENT_BLOCKED_MESSAGE : EnrollmentDeletionPolicy::ENROLLMENT_ALLOWED_MESSAGE,
            $verdict->message,
        );
        self::assertSame(
            ['block' => $expectedBlocked, 'message' => $verdict->message],
            $verdict->toEnrollmentCheckPayload(),
        );
    }

    /**
     * @return array<string, array{int, int, int, bool}>
     */
    public static function studentFileCheckCombinations(): array
    {
        return [
            'sem faltas nem notas nem grade_results' => [0, 0, 0, false],
            'com falta' => [1, 0, 0, true],
            'com nota nao zero' => [0, 1, 0, true],
            'com grade_results' => [0, 0, 1, true],
            'com falta e nota' => [2, 3, 0, true],
        ];
    }

    #[DataProvider('studentFileCheckCombinations')]
    public function testStudentFileCheckCombinations(int $faults, int $nonZeroGrades, int $gradeResults, bool $expectedBlocked): void
    {
        $policy = new EnrollmentDeletionPolicy();

        self::assertSame($expectedBlocked, $policy->blockedByStudentFileCheck($faults, $nonZeroGrades, $gradeResults));

        $verdict = $policy->evaluateStudentFileCheck($faults, $nonZeroGrades, $gradeResults);
        self::assertSame($expectedBlocked, $verdict->blocked);
        self::assertSame(
            $expectedBlocked ? EnrollmentDeletionPolicy::STUDENT_FILE_BLOCKED_MESSAGE : EnrollmentDeletionPolicy::STUDENT_FILE_ALLOWED_MESSAGE,
            $verdict->message,
        );
        self::assertSame(
            ['success' => !$expectedBlocked, 'message' => $verdict->message],
            $verdict->toStudentFilePayload(),
        );
    }
}
