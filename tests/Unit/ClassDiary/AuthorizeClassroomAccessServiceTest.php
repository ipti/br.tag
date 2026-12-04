<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\AuthorizeClassroomAccessInput;
use Tag\ClassDiary\Application\AuthorizeClassroomAccessService;
use Tag\ClassDiary\Domain\ClassroomAccessFacts;
use Tag\ClassDiary\Domain\ClassroomAccessPolicy;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Tests\Unit\ClassDiary\Support\InMemoryClassroomAccessRepository;

#[CoversClass(AuthorizeClassroomAccessService::class)]
#[CoversClass(AuthorizeClassroomAccessInput::class)]
class AuthorizeClassroomAccessServiceTest extends TestCase
{
    public function testHandleThrowsNotFoundWhenClassroomDoesNotExist(): void
    {
        $repository = new InMemoryClassroomAccessRepository();
        $service = new AuthorizeClassroomAccessService($repository, new ClassroomAccessPolicy());

        $input = AuthorizeClassroomAccessInput::fromMixed(999);
        $user = new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['admin'], scopes: []);

        $this->expectException(NotFoundException::class);
        $service->handle($input, $user);
    }

    public function testHandleThrowsAccessDeniedWhenUserCannotAccessClassroom(): void
    {
        $repository = new InMemoryClassroomAccessRepository([
            1 => new ClassroomAccessFacts(schoolInep: '999999', year: 2026, userTeachesInClassroom: false),
        ]);
        $service = new AuthorizeClassroomAccessService($repository, new ClassroomAccessPolicy());

        $input = AuthorizeClassroomAccessInput::fromMixed(1);
        $user = new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['admin'], scopes: []);

        $this->expectException(AccessDeniedException::class);
        $service->handle($input, $user);
    }

    public function testHandleReturnsFactsWhenUserCanAccessClassroom(): void
    {
        $facts = new ClassroomAccessFacts(schoolInep: '123456', year: 2026, userTeachesInClassroom: false);
        $repository = new InMemoryClassroomAccessRepository([1 => $facts]);
        $service = new AuthorizeClassroomAccessService($repository, new ClassroomAccessPolicy());

        $input = AuthorizeClassroomAccessInput::fromMixed(1);
        $user = new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['admin'], scopes: []);

        $result = $service->handle($input, $user);

        self::assertSame($facts, $result);
    }

    public function testInputFromMixedAcceptsInteger(): void
    {
        $input = AuthorizeClassroomAccessInput::fromMixed(42);
        self::assertSame(42, $input->classroomId);
    }

    public function testInputFromMixedAcceptsNumericString(): void
    {
        $input = AuthorizeClassroomAccessInput::fromMixed('42');
        self::assertSame(42, $input->classroomId);
    }

    public function testInputFromMixedThrowsOnInvalidValue(): void
    {
        $this->expectException(ValidationFailedException::class);
        AuthorizeClassroomAccessInput::fromMixed('invalid');
    }

    public function testInputFromMixedThrowsOnZero(): void
    {
        $this->expectException(ValidationFailedException::class);
        AuthorizeClassroomAccessInput::fromMixed(0);
    }

    public function testInputFromMixedThrowsOnNegative(): void
    {
        $this->expectException(ValidationFailedException::class);
        AuthorizeClassroomAccessInput::fromMixed(-1);
    }

    public function testInputFromMixedThrowsOnNull(): void
    {
        $this->expectException(ValidationFailedException::class);
        AuthorizeClassroomAccessInput::fromMixed(null);
    }
}
