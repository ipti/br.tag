<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom;

use PHPUnit\Framework\TestCase;
use Tag\Classroom\Application\ListMyClassroomsInput;
use Tag\Classroom\Application\ListMyClassroomsService;
use Tag\Classroom\Domain\ClassroomSummary;
use Tag\Classroom\Infrastructure\Yii\ClassroomQuery;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;

final class ListMyClassroomsServiceTest extends TestCase
{
    public function testInstructorReceivesOnlyTheirOwnClassrooms(): void
    {
        $query = $this->fakeQuery(
            instructorItems: [
                new ClassroomSummary(10, '1º Ano A', '28000001', 2026, '14', 'M'),
            ],
            schoolItems: [
                new ClassroomSummary(10, '1º Ano A', '28000001', 2026, '14', 'M'),
                new ClassroomSummary(11, '2º Ano A', '28000001', 2026, '15', 'T'),
            ],
        );

        $service = new ListMyClassroomsService($query);
        $actor = new UserContext(42, false, '28000001', 2026, ['instructor'], ['app:user']);
        $result = $service->handle(new ListMyClassroomsInput(42, ['instructor'], '28000001', 2026), $actor);

        self::assertSame([
            'items' => [
                [
                    'id' => 10,
                    'name' => '1º Ano A',
                    'school_inep_fk' => '28000001',
                    'school_year' => 2026,
                    'edcenso_stage_vs_modality_fk' => '14',
                    'turn' => 'M',
                ],
            ],
        ], $result->toArray());
    }

    public function testSchoolWideRolesReceiveAllClassroomsOfSchoolAndYear(): void
    {
        $schoolItems = [
            new ClassroomSummary(10, '1º Ano A', '28000001', 2026, '14', 'M'),
            new ClassroomSummary(11, '2º Ano A', '28000001', 2026, '15', null),
        ];

        foreach (ListMyClassroomsService::SCHOOL_WIDE_ROLES as $role) {
            $service = new ListMyClassroomsService($this->fakeQuery([], $schoolItems));
            $actor = new UserContext(7, false, '28000001', 2026, [$role], ['app:user']);
            $result = $service->handle(new ListMyClassroomsInput(7, [$role], '28000001', 2026), $actor);

            self::assertCount(2, $result->items, $role);
            self::assertNull($result->items[1]->turn, $role);
        }
    }

    public function testRejectsM2mUnauthenticatedMismatchedUserAndUnsupportedRoles(): void
    {
        $service = new ListMyClassroomsService($this->fakeQuery([], []));

        foreach ([
            [new UserContext(42, true, '28000001', 2026, ['admin'], ['foods.requests:write']), 42, ['admin'], 403],
            [new UserContext(0, false, '28000001', 2026, ['admin'], ['app:user']), 0, ['admin'], 401],
            [new UserContext(42, false, '28000001', 2026, ['admin'], ['app:user']), 99, ['admin'], 403],
            [new UserContext(42, false, '28000001', 2026, ['guardian'], ['app:user']), 42, ['guardian'], 403],
            [new UserContext(42, false, '28000001', 2026, [], ['app:user']), 42, [], 403],
        ] as [$actor, $userId, $roles, $expectedCode]) {
            try {
                $service->handle(new ListMyClassroomsInput($userId, $roles, '28000001', 2026), $actor);
                self::fail("Era esperado HTTP {$expectedCode}.");
            } catch (AccessDeniedException $exception) {
                self::assertSame($expectedCode, $exception->getCode());
            }
        }
    }

    /**
     * @param list<ClassroomSummary> $instructorItems
     * @param list<ClassroomSummary> $schoolItems
     */
    private function fakeQuery(array $instructorItems, array $schoolItems): ClassroomQuery
    {
        return new class ($instructorItems, $schoolItems) extends ClassroomQuery {
            /**
             * @param list<ClassroomSummary> $instructorItems
             * @param list<ClassroomSummary> $schoolItems
             */
            public function __construct(
                private readonly array $instructorItems,
                private readonly array $schoolItems,
            ) {
            }

            public function findForInstructor(int $userId, string $schoolInep, int $year): array
            {
                return $this->instructorItems;
            }

            public function findForSchool(string $schoolInep, int $year): array
            {
                return $this->schoolItems;
            }
        };
    }
}
