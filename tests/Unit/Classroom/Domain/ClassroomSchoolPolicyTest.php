<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\ClassroomSchoolPolicy;

final class ClassroomSchoolPolicyTest extends TestCase
{
    #[DataProvider('schoolProvider')]
    public function testCreationAlwaysUsesTheSessionSchool(?string $session, ?string $posted, ?string $expected): void
    {
        self::assertSame($expected, ClassroomSchoolPolicy::forCreation($session, $posted));
    }

    /**
     * @return iterable<string, array{string|null, string|null, string|null}>
     */
    public static function schoolProvider(): iterable
    {
        yield 'posted school is ignored' => ['99000002', '12345678', '99000002'];
        yield 'no posted school' => ['99000002', null, '99000002'];
        yield 'empty posted school' => ['99000002', '', '99000002'];
        yield 'no session school' => [null, '12345678', null];
        yield 'blank session school' => ['', '12345678', null];
    }
}
