<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use Error;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\UserContext;

final class UserContextTest extends TestCase
{
    public function testExposesWhatWasInformed(): void
    {
        $context = new UserContext(7, false, '35000001', 2026, ['admin', 'manager'], ['grades:write']);

        self::assertSame(7, $context->userId);
        self::assertFalse($context->isMachine);
        self::assertSame('35000001', $context->school);
        self::assertSame(2026, $context->year);
        self::assertSame(['admin', 'manager'], $context->roles);
        self::assertSame(['grades:write'], $context->scopes);
    }

    public function testSchoolAndYearAreOptional(): void
    {
        $context = new UserContext(1, true, null, null, [], []);

        self::assertNull($context->school);
        self::assertNull($context->year);
        self::assertTrue($context->isMachine);
    }

    public function testHasRoleMatchesExactNamesOnly(): void
    {
        $context = new UserContext(1, false, null, null, ['admin', '123'], []);

        self::assertTrue($context->hasRole('admin'));
        self::assertTrue($context->hasRole('123'));
        self::assertFalse($context->hasRole('Admin'));
        self::assertFalse($context->hasRole('superuser'));
    }

    public function testHasScopeMatchesExactNamesOnly(): void
    {
        $context = new UserContext(1, true, null, null, [], ['foods.requests:write']);

        self::assertTrue($context->hasScope('foods.requests:write'));
        self::assertFalse($context->hasScope('foods.requests'));
        self::assertFalse($context->hasScope('foods.requests:read'));
    }

    public function testIsImmutable(): void
    {
        $context = new UserContext(1, false, null, null, [], []);

        $this->expectException(Error::class);
        $this->expectExceptionMessageMatches('/readonly/i');

        // @phpstan-ignore-next-line a escrita proibida é justamente o que o teste verifica
        $context->userId = 2;
    }
}
