<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Classroom\Application\ReorderEnrollmentsInput;
use Tag\Classroom\Application\ReorderEnrollmentsService;
use Tag\Classroom\Infrastructure\Yii\EnrollmentOrderRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

use function array_column;
use function json_encode;

use const JSON_THROW_ON_ERROR;

final class ReorderEnrollmentsServiceTest extends TestCase
{
    private const int CLASSROOM = 10;

    private const string SCHOOL = '99000002';

    private FakeTransactionManager $transactions;

    private EnrollmentOrderRepository $repository;

    /** @var list<string> */
    public array $events = [];

    /** @var array<int, int> id da matrícula => posição gravada */
    public array $written = [];

    public ?string $school = self::SCHOOL;

    /** @var array<int, array{name: string, classroom: int}> */
    public array $enrollments = [];

    /** @var array<int, true> ids cuja gravação o dublê recusa (retorna false) */
    public array $refused = [];

    /** @var array<int, true> ids cuja gravação o dublê faz lançar exceção */
    public array $failing = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->transactions = new FakeTransactionManager();
        $this->events = [];
        $this->written = [];
        $this->school = self::SCHOOL;
        $this->refused = [];
        $this->failing = [];
        // 1 Ana, 2 ana, 3 Álvaro, 4 Zeca, 5 e 6 João Silva (alunos distintos), todos da turma 10.
        $this->enrollments = [
            1 => ['name' => 'Ana', 'classroom' => self::CLASSROOM],
            2 => ['name' => 'ana', 'classroom' => self::CLASSROOM],
            3 => ['name' => 'Álvaro', 'classroom' => self::CLASSROOM],
            4 => ['name' => 'Zeca', 'classroom' => self::CLASSROOM],
            5 => ['name' => 'João Silva', 'classroom' => self::CLASSROOM],
            6 => ['name' => 'João Silva', 'classroom' => self::CLASSROOM],
            7 => ['name' => 'Beto', 'classroom' => 11],
        ];

        $this->repository = new class ($this) extends EnrollmentOrderRepository {
            public function __construct(private readonly ReorderEnrollmentsServiceTest $test)
            {
            }

            public function schoolOfClassroom(int $classroomId): ?string
            {
                $this->test->events[] = 'school';

                return $this->test->school;
            }

            public function enrollmentsOf(array $enrollmentIds, ?string $school = null): array
            {
                $this->test->events[] = 'enrollmentsOf';
                $found = [];
                foreach ($enrollmentIds as $id) {
                    if (isset($this->test->enrollments[$id])) {
                        $found[$id] = $this->test->enrollments[$id];
                    }
                }

                return $found;
            }

            public function updateDailyOrder(int $enrollmentId, int $position): bool
            {
                $this->test->events[] = "update:{$enrollmentId}";
                if (isset($this->test->failing[$enrollmentId])) {
                    throw new RuntimeException('falha de banco');
                }
                if (isset($this->test->refused[$enrollmentId])) {
                    return false;
                }
                $this->test->written[$enrollmentId] = $position;

                return true;
            }
        };
    }

    private function service(): ReorderEnrollmentsService
    {
        return new ReorderEnrollmentsService($this->repository, $this->transactions);
    }

    private function user(): UserContext
    {
        return new UserContext(7, false, self::SCHOOL, 2026, ['admin'], []);
    }

    /**
     * @param list<int|string> $ids
     */
    private function alphabetical(array $ids): ReorderEnrollmentsInput
    {
        return ReorderEnrollmentsInput::fromArray(ReorderEnrollmentsInput::ALPHABETICAL, $ids);
    }

    /**
     * @param list<int|string> $ids
     */
    private function explicit(array $ids): ReorderEnrollmentsInput
    {
        return ReorderEnrollmentsInput::fromArray(ReorderEnrollmentsInput::EXPLICIT, $ids);
    }

    public function testAlphabeticalWholeClassroomWritesDistinctPositionsInOneTransaction(): void
    {
        $result = $this->service()->handle($this->alphabetical([1, 2, 3, 4, 5, 6]), $this->user());

        self::assertSame([
            ['id' => 3, 'name' => 'Álvaro', 'daily_order' => 1],
            ['id' => 1, 'name' => 'Ana', 'daily_order' => 2],
            ['id' => 2, 'name' => 'ana', 'daily_order' => 3],
            ['id' => 5, 'name' => 'João Silva', 'daily_order' => 4],
            ['id' => 6, 'name' => 'João Silva', 'daily_order' => 5],
            ['id' => 4, 'name' => 'Zeca', 'daily_order' => 6],
        ], $result->toArray());
        self::assertSame([3 => 1, 1 => 2, 2 => 3, 5 => 4, 6 => 5, 4 => 6], $this->written);
        self::assertSame(1, $this->transactions->calls);
        self::assertSame(1, $this->transactions->completed);
    }

    public function testTheResultSerializesToTheJsonTheDailyOrderTabReads(): void
    {
        $result = $this->service()->handle($this->alphabetical([6, 5]), $this->user());

        self::assertSame(
            '[{"id":5,"name":"Jo\u00e3o Silva","daily_order":1},{"id":6,"name":"Jo\u00e3o Silva","daily_order":2}]',
            json_encode($result->toArray(), JSON_THROW_ON_ERROR),
            'o JS le id e daily_order como numeros, e a ordem das chaves e id, name, daily_order.'
        );
    }

    public function testAlphabeticalSubsetWithARepeatedIdCountsItOnce(): void
    {
        $result = $this->service()->handle($this->alphabetical([4, 1, 4, 3]), $this->user());

        self::assertSame([3 => 1, 1 => 2, 4 => 3], $this->written);
        self::assertSame([3, 1, 4], array_column($result->toArray(), 'id'));
    }

    public function testAlphabeticalTwoEqualNamesGetDifferentPositions(): void
    {
        $this->service()->handle($this->alphabetical([6, 5]), $this->user());

        self::assertSame([5 => 1, 6 => 2], $this->written);
    }

    public function testExplicitFollowsTheListAndTheResultKeepsTheListOrder(): void
    {
        $result = $this->service()->handle($this->explicit([4, 6, 2, 5, 1, 3]), $this->user());

        self::assertSame([4, 6, 2, 5, 1, 3], array_column($result->toArray(), 'id'));
        self::assertSame([1, 2, 3, 4, 5, 6], array_column($result->toArray(), 'daily_order'));
        self::assertSame([4 => 1, 6 => 2, 2 => 3, 5 => 4, 1 => 5, 3 => 6], $this->written);
    }

    public function testExplicitRepeatedIdsKeepTheFirstPosition(): void
    {
        $result = $this->service()->handle($this->explicit([3, 1, 3, 2]), $this->user());

        self::assertSame([3 => 1, 1 => 2, 2 => 3], $this->written);
        self::assertCount(3, $result->toArray());
    }

    public function testExplicitWithASingleEnrollmentWritesPositionOne(): void
    {
        $result = $this->service()->handle($this->explicit([3]), $this->user());

        self::assertSame([['id' => 3, 'name' => 'Álvaro', 'daily_order' => 1]], $result->toArray());
    }

    public function testAnEmptyListWritesNothingAndOpensNoTransaction(): void
    {
        $result = $this->service()->handle($this->alphabetical([]), $this->user());

        self::assertSame([], $result->toArray());
        self::assertSame([], $this->written);
        self::assertSame([], $this->events, 'nem consulta o banco');
        self::assertSame(0, $this->transactions->calls);
    }

    public function testMissingEnrollmentIsNotFoundAndNothingIsWritten(): void
    {
        try {
            $this->service()->handle($this->alphabetical([1, 999999999]), $this->user());
            self::fail('Era esperado o 404.');
        } catch (NotFoundException) {
            self::assertSame([], $this->written);
            self::assertSame(0, $this->transactions->calls);
        }
    }

    public function testEnrollmentsOfTwoClassroomsAreDeniedAndNothingIsWritten(): void
    {
        try {
            $this->service()->handle($this->explicit([1, 7]), $this->user());
            self::fail('Era esperado o 403.');
        } catch (AccessDeniedException) {
            self::assertSame([], $this->written);
            self::assertSame(0, $this->transactions->calls);
            self::assertNotContains('school', $this->events, 'as turmas são conferidas antes da escola');
        }
    }

    public function testMissingEnrollmentWinsOverTwoClassrooms(): void
    {
        $this->expectException(NotFoundException::class);

        $this->service()->handle($this->explicit([1, 7, 999999999]), $this->user());
    }

    public function testClassroomOfAnotherSchoolIsNotFoundAndNothingIsWritten(): void
    {
        $this->school = '99000009';

        try {
            $this->service()->handle($this->alphabetical([1, 2]), $this->user());
            self::fail('Era esperado o 404.');
        } catch (NotFoundException) {
            self::assertSame([], $this->written);
            self::assertSame(0, $this->transactions->calls);
        }
    }

    public function testClassroomThatNoLongerExistsIsNotFound(): void
    {
        $this->school = null;

        $this->expectException(NotFoundException::class);
        $this->service()->handle($this->alphabetical([1]), $this->user());
    }

    public function testRefusedWriteInTheMiddleFailsTheWholeTransaction(): void
    {
        $this->refused[2] = true;

        try {
            $this->service()->handle($this->explicit([1, 2, 3]), $this->user());
            self::fail('Era esperada a falha do lote.');
        } catch (BusinessRuleException) {
            self::assertSame(1, $this->transactions->failed, 'a transação é desfeita');
            self::assertSame(0, $this->transactions->completed);
            self::assertNotContains('update:3', $this->events, 'o lote para na linha recusada');
        }
    }

    public function testDatabaseErrorInTheMiddleFailsTheWholeTransaction(): void
    {
        $this->failing[3] = true;

        try {
            $this->service()->handle($this->explicit([1, 3]), $this->user());
            self::fail('Era esperada a falha do lote.');
        } catch (RuntimeException $exception) {
            self::assertSame('falha de banco', $exception->getMessage());
            self::assertSame(1, $this->transactions->failed);
            self::assertSame(0, $this->transactions->completed);
        }
    }

    public function testValidationRunsBeforeTheTransactionAndTheWrites(): void
    {
        $this->service()->handle($this->explicit([1]), $this->user());

        self::assertSame(['enrollmentsOf', 'school', 'update:1'], $this->events);
    }

    // ---- ReorderEnrollmentsInput ----

    public function testInputKeepsTheIdsAsPostedAsIntegers(): void
    {
        $input = ReorderEnrollmentsInput::fromArray(ReorderEnrollmentsInput::EXPLICIT, ['4', 1, '3', '4']);

        self::assertSame([4, 1, 3, 4], $input->ids);
        self::assertSame(ReorderEnrollmentsInput::EXPLICIT, $input->mode);
    }

    public function testInputAcceptsAnEmptyList(): void
    {
        self::assertSame([], ReorderEnrollmentsInput::fromArray(ReorderEnrollmentsInput::ALPHABETICAL, [])->ids);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidLists(): iterable
    {
        yield 'ausente' => [null];
        yield 'escalar' => ['5'];
        yield 'item não numérico' => [[1, '1abc']];
        yield 'item zero' => [[1, 0]];
        yield 'item negativo' => [[1, '-1']];
        yield 'item array' => [[1, [1]]];
        yield 'item decimal' => [[1, '1.5']];
        yield 'item vazio' => [[1, '']];
    }

    #[DataProvider('invalidLists')]
    public function testInputRejectsAnInvalidList(mixed $list): void
    {
        $this->expectException(ValidationFailedException::class);

        ReorderEnrollmentsInput::fromArray(ReorderEnrollmentsInput::EXPLICIT, $list);
    }

    public function testInputRejectsAnUnknownMode(): void
    {
        $this->expectException(ValidationFailedException::class);

        ReorderEnrollmentsInput::fromArray('outro', [1]);
    }
}
