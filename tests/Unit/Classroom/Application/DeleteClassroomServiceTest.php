<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Application;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Classroom\Application\ClassroomAuditLog;
use Tag\Classroom\Application\DeleteClassroomInput;
use Tag\Classroom\Application\DeleteClassroomResult;
use Tag\Classroom\Application\DeleteClassroomService;
use Tag\Classroom\Infrastructure\Yii\ClassroomDeletionRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

final class DeleteClassroomServiceTest extends TestCase
{
    private FakeTransactionManager $transactions;

    /** @var list<string> */
    private array $events = [];

    private ClassroomDeletionRepository $classrooms;

    private ClassroomAuditLog $audit;

    /** @var array{school: string|null, name: string|null}|null */
    private ?array $found = ['school' => '99000002', 'name' => 'Turma A'];

    private int $enrollments = 0;

    private int $teachers = 0;

    private int $deletedAeeCount = 0;

    private bool $deleted = true;

    private ?RuntimeException $deleteFailure = null;

    protected function setUp(): void
    {
        parent::setUp();

        $test = $this;
        $this->transactions = new FakeTransactionManager();
        $this->events = [];
        $this->found = ['school' => '99000002', 'name' => 'Turma A'];
        $this->enrollments = 0;
        $this->teachers = 0;
        $this->deletedAeeCount = 0;
        $this->deleted = true;
        $this->deleteFailure = null;

        $this->classrooms = new class ($test) extends ClassroomDeletionRepository {
            public function __construct(private readonly DeleteClassroomServiceTest $test)
            {
            }

            public function find(int $classroomId): ?array
            {
                $this->test->record("find:{$classroomId}");

                return $this->test->foundForFake();
            }

            public function countEnrollments(int $classroomId): int
            {
                $this->test->record('countEnrollments');

                return $this->test->enrollmentsForFake();
            }

            public function countTeachingAssignments(int $classroomId): int
            {
                $this->test->record('countTeachers');

                return $this->test->teachersForFake();
            }

            public function deleteAeeRecords(int $classroomId): int
            {
                $this->test->record("deleteAee:{$classroomId}");

                return $this->test->deletedAeeCountForFake();
            }

            public function deleteGradeRules(int $classroomId): void
            {
                $this->test->record("deleteGradeRules:{$classroomId}");
            }

            public function delete(int $classroomId): bool
            {
                $this->test->record("delete:{$classroomId}");
                $failure = $this->test->deleteFailureForFake();
                if ($failure !== null) {
                    throw $failure;
                }

                return $this->test->deletedForFake();
            }
        };

        $this->audit = new class ($test) implements ClassroomAuditLog {
            public function __construct(private readonly DeleteClassroomServiceTest $test)
            {
            }

            public function created(int $classroomId, ?string $name): void
            {
                $this->test->record('audit.created');
            }

            public function updated(int $classroomId, ?string $name): void
            {
                $this->test->record('audit.updated');
            }

            public function calendarChanged(int $classroomId, ?string $name): void
            {
                $this->test->record('audit.calendarChanged');
            }

            public function gradeRuleChanged(int $classroomId, ?string $name): void
            {
                $this->test->record('audit.gradeRuleChanged');
            }

            public function aeeRecordsDeleted(int $classroomId, ?string $name, int $deletedCount): void
            {
                $this->test->record("audit.aeeDeleted:{$classroomId}:{$name}:{$deletedCount}");
            }

            public function deleted(int $classroomId, ?string $name): void
            {
                $this->test->record("audit.deleted:{$classroomId}:{$name}");
            }
        };
    }

    public function record(string $event): void
    {
        $this->events[] = $event;
    }

    /**
     * @return array{school: string|null, name: string|null}|null
     */
    public function foundForFake(): ?array
    {
        return $this->found;
    }

    public function enrollmentsForFake(): int
    {
        return $this->enrollments;
    }

    public function teachersForFake(): int
    {
        return $this->teachers;
    }

    public function deletedAeeCountForFake(): int
    {
        return $this->deletedAeeCount;
    }

    public function deletedForFake(): bool
    {
        return $this->deleted;
    }

    public function deleteFailureForFake(): ?RuntimeException
    {
        return $this->deleteFailure;
    }

    public function testDeletesTheClassroomAndLogsInsideTheTransaction(): void
    {
        $result = $this->handle();

        self::assertTrue($result->valid);
        self::assertSame('Turma excluída com sucesso!', $result->message);
        self::assertSame(
            ['find:40', 'countEnrollments', 'countTeachers', 'deleteAee:40', 'deleteGradeRules:40', 'delete:40', 'audit.deleted:40:Turma A'],
            $this->events,
        );
        self::assertSame(1, $this->transactions->calls);
        self::assertSame(1, $this->transactions->completed);
        self::assertSame(0, $this->transactions->failed);
    }

    public function testEnrollmentsRefuseBeforeAnyWrite(): void
    {
        $this->enrollments = 2;

        $result = $this->handle();

        self::assertFalse($result->valid);
        self::assertSame('Não foi possível excluir a turma porque existem alunos matriculados.', $result->message);
        self::assertSame(['find:40', 'countEnrollments', 'countTeachers'], $this->events);
        self::assertSame(1, $this->transactions->failed, 'A recusa desfaz a transação.');
    }

    public function testTeachersRefuseBeforeAnyWrite(): void
    {
        $this->teachers = 1;

        $result = $this->handle();

        self::assertFalse($result->valid);
        self::assertSame('Não se pode remover turma com professores vinculados.', $result->message);
        self::assertSame(['find:40', 'countEnrollments', 'countTeachers'], $this->events);
        self::assertSame(1, $this->transactions->failed);
    }

    public function testDeletesClassroomWithAeeRecordsLogsAuditAndWarnsUser(): void
    {
        $this->deletedAeeCount = 2;

        $result = $this->handle();

        self::assertTrue($result->valid);
        self::assertSame(
            'Turma excluída com sucesso! (2 registros de AEE vinculados também foram removidos.)',
            $result->message,
        );
        self::assertSame(
            [
                'find:40',
                'countEnrollments',
                'countTeachers',
                'deleteAee:40',
                'deleteGradeRules:40',
                'delete:40',
                'audit.aeeDeleted:40:Turma A:2',
                'audit.deleted:40:Turma A',
            ],
            $this->events,
        );
    }

    public function testEnrollmentsAndTeachersReportBothImpediments(): void
    {
        $this->enrollments = 1;
        $this->teachers = 3;

        $result = $this->handle();

        self::assertSame(
            'Não foi possível excluir a turma porque existem alunos matriculados. Não se pode remover turma com professores vinculados.',
            $result->message,
        );
    }

    public function testADeleteThatTheModelRefusesRollsBackWithTheFailureMessageAndWritesNoLog(): void
    {
        $this->deleted = false;

        $result = $this->handle();

        self::assertFalse($result->valid);
        self::assertSame('Falha ao excluir a turma.', $result->message);
        self::assertSame(['find:40', 'countEnrollments', 'countTeachers', 'deleteAee:40', 'deleteGradeRules:40', 'delete:40'], $this->events, 'Sem log quando o delete falha; os registros de AEE e regras de nota voltam pelo rollback.');
        self::assertSame(1, $this->transactions->failed);
        self::assertSame(0, $this->transactions->completed);
    }

    public function testADatabaseErrorHidesRawMessageFromUserPreservesDetailAndRollsBack(): void
    {
        // Issue #1452: a mensagem crua do banco fica em errorDetail (para log), nunca no JSON do usuário.
        $raw = 'CDbCommand failed to execute the SQL statement: SQLSTATE[23000]: Integrity constraint violation: 1451';
        $this->deleteFailure = new RuntimeException($raw);

        $result = $this->handle();

        self::assertFalse($result->valid, 'Nunca responde sucesso quando o banco recusa.');
        self::assertSame('Falha ao excluir a turma.', $result->message);
        self::assertSame($raw, $result->errorDetail);
        self::assertNotContains('audit.deleted:40:Turma A', $this->events);
        self::assertSame(1, $this->transactions->failed);
        self::assertSame(0, $this->transactions->completed);
    }

    public function testAClassroomOfAnotherSchoolIsNotFoundAndNothingRuns(): void
    {
        $this->found = ['school' => '99000003', 'name' => 'Outra'];

        try {
            $this->handle();
            self::fail('Era esperada a NotFoundException.');
        } catch (NotFoundException) {
            self::assertSame(['find:40'], $this->events);
            self::assertSame(0, $this->transactions->calls, 'Sem transação para turma de outra escola.');
        }
    }

    public function testAMissingClassroomIsNotFound(): void
    {
        $this->found = null;

        $this->expectException(NotFoundException::class);

        $this->handle();
    }

    public function testTheSchoolIsComparedAsText(): void
    {
        $this->found = ['school' => '99000002', 'name' => null];

        $result = $this->handle(new UserContext(1, false, '99000002', 2026, ['admin'], []));

        self::assertTrue($result->valid);
        self::assertContains('audit.deleted:40:', $this->events, 'O nome nulo segue para o log como nulo.');
    }

    public function testTheResultFactories(): void
    {
        self::assertEquals(new DeleteClassroomResult(true, 'Turma excluída com sucesso!'), DeleteClassroomResult::deleted());
        self::assertEquals(new DeleteClassroomResult(false, 'x'), DeleteClassroomResult::failed('x'));
    }

    private function handle(?UserContext $user = null): DeleteClassroomResult
    {
        $service = new DeleteClassroomService($this->classrooms, $this->transactions, $this->audit);

        return $service->handle(new DeleteClassroomInput(40), $user ?? new UserContext(1, false, '99000002', 2026, ['admin'], []));
    }
}
