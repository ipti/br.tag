<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Domain\ClassroomAccessFacts;
use Tag\ClassDiary\Domain\ClassroomAccessPolicy;
use Tag\Shared\Auth\UserContext;

#[CoversClass(ClassroomAccessPolicy::class)]
class ClassroomAccessPolicyTest extends TestCase
{
    private ClassroomAccessPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new ClassroomAccessPolicy();
    }

    #[DataProvider('allowedCases')]
    public function testIsAllowed(UserContext $user, ClassroomAccessFacts $facts, bool $expected): void
    {
        self::assertSame($expected, $this->policy->isAllowed($user, $facts));
    }

    /**
     * @return array<string, array{UserContext, ClassroomAccessFacts, bool}>
     */
    public static function allowedCases(): array
    {
        return [
            'admin com escola e ano iguais' => [
                new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['admin'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '123456', year: 2026, userTeachesInClassroom: false),
                true,
            ],
            'admin com escola diferente' => [
                new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['admin'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '999999', year: 2026, userTeachesInClassroom: false),
                false,
            ],
            'admin com ano diferente' => [
                new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['admin'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '123456', year: 2025, userTeachesInClassroom: false),
                false,
            ],
            'superuser com escola e ano iguais' => [
                new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['superuser'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '123456', year: 2026, userTeachesInClassroom: false),
                true,
            ],
            'manager com escola e ano iguais' => [
                new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['manager'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '123456', year: 2026, userTeachesInClassroom: false),
                true,
            ],
            'professor que leciona na turma' => [
                new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['instructor'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '123456', year: 2026, userTeachesInClassroom: true),
                true,
            ],
            'professor que nao leciona na turma' => [
                new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['instructor'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '123456', year: 2026, userTeachesInClassroom: false),
                false,
            ],
            'professor com escola diferente' => [
                new UserContext(userId: 1, isMachine: false, school: '123456', year: 2026, roles: ['instructor'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '999999', year: 2026, userTeachesInClassroom: true),
                false,
            ],
            'sessao sem escola' => [
                new UserContext(userId: 1, isMachine: false, school: null, year: 2026, roles: ['admin'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '123456', year: 2026, userTeachesInClassroom: false),
                false,
            ],
            'sessao sem ano' => [
                new UserContext(userId: 1, isMachine: false, school: '123456', year: null, roles: ['admin'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '123456', year: 2026, userTeachesInClassroom: false),
                false,
            ],
            'sessao sem escola e sem ano' => [
                new UserContext(userId: 1, isMachine: false, school: null, year: null, roles: ['admin'], scopes: []),
                new ClassroomAccessFacts(schoolInep: '123456', year: 2026, userTeachesInClassroom: false),
                false,
            ],
        ];
    }
}
