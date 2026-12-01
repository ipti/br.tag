<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\SchoolScope;

final class SchoolScopeTest extends TestCase
{
    public function testTheManagerAlwaysUsesTheSessionSchoolAndTheOtherPostedOneIsIgnored(): void
    {
        self::assertSame('111', SchoolScope::resolve(true, '111', '999'));
    }

    public function testTheManagerCannotEscapeToTheCentralStockByPostingAnEmptySchool(): void
    {
        self::assertSame('111', SchoolScope::resolve(true, '111', ''));
        self::assertSame('111', SchoolScope::resolve(true, '111', null));
    }

    public function testTheManagerWithoutASessionSchoolGetsNoSchoolInsteadOfThePostedOne(): void
    {
        self::assertNull(SchoolScope::resolve(true, null, '999'));
        self::assertNull(SchoolScope::resolve(true, '', '999'));
    }

    public function testOtherProfilesKeepChoosingTheSchool(): void
    {
        self::assertSame('999', SchoolScope::resolve(false, '111', '999'));
    }

    public function testOtherProfilesPostingNothingGetNoSchool(): void
    {
        self::assertNull(SchoolScope::resolve(false, '111', ''));
        self::assertNull(SchoolScope::resolve(false, '111', null));
    }
}
