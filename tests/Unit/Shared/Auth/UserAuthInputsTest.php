<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\Domain\AcademicYearPolicy;
use Tag\Shared\Auth\UserAuth\LoginWithPasswordInput;
use Tag\Shared\Auth\UserAuth\RefreshUserTokenInput;
use Tag\Shared\Auth\UserAuth\SwitchUserContextInput;
use Tag\Shared\Exception\ValidationFailedException;

use function array_keys;
use function sprintf;

final class UserAuthInputsTest extends TestCase
{
    private static function testIp(): string
    {
        return sprintf('203.0.113.%d', 9);
    }
    public function testAcademicYearRangeOpensNextYearFromNovember(): void
    {
        $october = new DateTimeImmutable('2026-10-31T12:00:00+00:00');
        $november = new DateTimeImmutable('2026-11-01T12:00:00+00:00');

        self::assertSame(2026, AcademicYearPolicy::maxYear($october));
        self::assertSame(2027, AcademicYearPolicy::maxYear($november));
        self::assertTrue(AcademicYearPolicy::isValid(2014, $october));
        self::assertFalse(AcademicYearPolicy::isValid(2013, $october));
        self::assertFalse(AcademicYearPolicy::isValid(2027, $october));
        self::assertTrue(AcademicYearPolicy::isValid(2027, $november));
        self::assertFalse(AcademicYearPolicy::isValid(2028, $november));
    }

    public function testLoginInputIsValidatedPerField(): void
    {
        $now = new DateTimeImmutable('2026-06-01T12:00:00+00:00');

        $input = LoginWithPasswordInput::fromPayload(
            ['username' => '  maria ', 'password' => ' senha ', 'year' => 2026],
            self::testIp(),
            'localhost',
            'DEMO',
            $now,
        );
        self::assertSame('maria', $input->username);
        self::assertSame(' senha ', $input->password, 'A senha nunca é alterada (nem aparada).');
        self::assertSame(2026, $input->year);

        foreach ([
            ['body' => [], 'fields' => ['username', 'password', 'year']],
            ['body' => ['username' => 1, 'password' => [], 'year' => '2026'], 'fields' => ['username', 'password', 'year']],
            ['body' => ['username' => 'a', 'password' => 'b', 'year' => 2027], 'fields' => ['year']],
        ] as $case) {
            try {
                LoginWithPasswordInput::fromPayload($case['body'], self::testIp(), 'localhost', 'DEMO', $now);
                self::fail('Era esperado ValidationFailedException.');
            } catch (ValidationFailedException $exception) {
                self::assertSame($case['fields'], array_keys($exception->errors()));
            }
        }
    }

    public function testRefreshInputRequiresANonBlankToken(): void
    {
        $input = RefreshUserTokenInput::fromPayload(['refresh_token' => ' abc '], self::testIp(), 'localhost', 'DEMO');
        self::assertSame('abc', $input->refreshToken);

        $this->expectException(ValidationFailedException::class);
        RefreshUserTokenInput::fromPayload(['refresh_token' => '   '], self::testIp(), 'localhost', 'DEMO');
    }

    public function testContextInputValidatesSchoolAndYear(): void
    {
        $now = new DateTimeImmutable('2026-06-01T12:00:00+00:00');

        $input = SwitchUserContextInput::fromPayload(['school' => ' 28000001 ', 'year' => 2025], 'sid-1', 'localhost', 'DEMO', $now);
        self::assertSame('28000001', $input->school);
        self::assertSame(2025, $input->year);
        self::assertSame('sid-1', $input->sessionId);

        foreach ([
            ['school' => '', 'year' => 2025],
            ['school' => '123456789', 'year' => 2025],
            ['school' => '28000001', 'year' => 2030],
            ['school' => '28000001'],
        ] as $body) {
            try {
                SwitchUserContextInput::fromPayload($body, null, 'localhost', 'DEMO', $now);
                self::fail('Era esperado ValidationFailedException.');
            } catch (ValidationFailedException $exception) {
                self::assertNotSame([], $exception->errors());
            }
        }
    }
}
