<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\SubjectKind;

final class ClaimsTest extends TestCase
{
    public function testBuildsUserAndClientClaimsWithScopesAndContext(): void
    {
        $userClaims = new Claims(
            subject: 'user:42',
            kind: SubjectKind::User,
            scopes: ['grades:read', 'grades:write'],
            school: '28000001',
            year: 2026,
            sessionId: 'sid-123',
        );

        self::assertSame('user:42', $userClaims->subject);
        self::assertSame(SubjectKind::User, $userClaims->kind);
        self::assertFalse($userClaims->isMachine());
        self::assertTrue($userClaims->hasScope('grades:read'));
        self::assertFalse($userClaims->hasScope('foods.requests:write'));
        self::assertSame('28000001', $userClaims->school);
        self::assertSame(2026, $userClaims->year);
        self::assertSame('sid-123', $userClaims->sessionId);

        $clientClaims = new Claims(
            subject: 'client:nham-1',
            kind: SubjectKind::Client,
            scopes: ['foods.requests:write'],
        );

        self::assertTrue($clientClaims->isMachine());
        self::assertTrue($clientClaims->hasScope('foods.requests:write'));
        self::assertNull($clientClaims->school);
        self::assertNull($clientClaims->year);
        self::assertNull($clientClaims->sessionId);
    }

    public function testRejectsEmptySubject(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Claims(subject: '   ', kind: SubjectKind::User);
    }

    public function testRejectsNonPositiveYear(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Claims(subject: 'user:1', kind: SubjectKind::User, year: 0);
    }

    public function testRejectsEmptySchoolString(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Claims(subject: 'user:1', kind: SubjectKind::User, school: '  ');
    }

    public function testRejectsEmptySessionId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Claims(subject: 'user:1', kind: SubjectKind::User, sessionId: '   ');
    }

    public function testRejectsEmptyScope(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Claims(subject: 'client:1', kind: SubjectKind::Client, scopes: ['valid', '']);
    }
}
