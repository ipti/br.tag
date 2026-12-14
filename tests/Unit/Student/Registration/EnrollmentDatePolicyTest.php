<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Student\Registration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Student\Domain\Registration\EnrollmentDatePolicy;

final class EnrollmentDatePolicyTest extends TestCase
{
    #[DataProvider('provideDateCases')]
    public function testResolve(string $status, ?string $postedDate, string $today, string $expected): void
    {
        self::assertSame($expected, EnrollmentDatePolicy::resolve($status, $postedDate, $today));
    }

    /**
     * @return iterable<string, array{string, ?string, string, string}>
     */
    public static function provideDateCases(): iterable
    {
        yield 'status 1 sempre usa hoje mesmo com data informada' => ['1', '10/02/2026', '2026-04-15', '2026-04-15'];
        yield 'status 1 com data nula usa hoje' => ['1', null, '2026-04-15', '2026-04-15'];
        yield 'status diferente de 1 com data valida converte para Y-m-d' => ['2', '10/02/2026', '2026-04-15', '2026-02-10'];
        yield 'status diferente de 1 com data invalida cai em hoje' => ['2', 'data-invalida', '2026-04-15', '2026-04-15'];
        yield 'status diferente de 1 com data vazia cai em hoje' => ['2', '', '2026-04-15', '2026-04-15'];
        yield 'status diferente de 1 com data nula cai em hoje' => ['2', null, '2026-04-15', '2026-04-15'];
    }
}
