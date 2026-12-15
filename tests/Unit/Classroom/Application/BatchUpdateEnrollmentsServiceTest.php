<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Application;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Classroom\Application\BatchUpdateEnrollmentsInput;
use Tag\Classroom\Application\BatchUpdateEnrollmentsService;
use Tag\Classroom\Domain\EnrollmentBatchKind;
use Tag\Classroom\Infrastructure\Yii\EnrollmentBatchRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

final class BatchUpdateEnrollmentsServiceTest extends TestCase
{
    private const int CLASSROOM = 10;

    private const string SCHOOL = '99000002';

    private FakeTransactionManager $transactions;

    private EnrollmentBatchRepository $repository;

    /** @var list<string> */
    public array $events = [];

    /** @var list<array{int, array<string, string|null>}> */
    public array $written = [];

    public ?string $school = self::SCHOOL;

    /** @var array<int, int> */
    public array $classrooms = [1 => self::CLASSROOM, 2 => self::CLASSROOM, 3 => self::CLASSROOM];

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
        $this->classrooms = [1 => self::CLASSROOM, 2 => self::CLASSROOM, 3 => self::CLASSROOM];
        $this->refused = [];
        $this->failing = [];

        $this->repository = new class ($this) extends EnrollmentBatchRepository {
            public function __construct(private readonly BatchUpdateEnrollmentsServiceTest $test)
            {
            }

            public function schoolOfClassroom(int $classroomId): ?string
            {
                $this->test->events[] = 'school';

                return $this->test->school;
            }

            public function classroomsOf(array $enrollmentIds, ?string $school = null): array
            {
                $this->test->events[] = 'classroomsOf';
                $found = [];
                foreach ($enrollmentIds as $id) {
                    if (isset($this->test->classrooms[$id])) {
                        $found[$id] = $this->test->classrooms[$id];
                    }
                }

                return $found;
            }

            public function update(int $enrollmentId, array $values): bool
            {
                $this->test->events[] = "update:{$enrollmentId}";
                if (isset($this->test->failing[$enrollmentId])) {
                    throw new RuntimeException('falha de banco');
                }
                if (isset($this->test->refused[$enrollmentId])) {
                    return false;
                }
                $this->test->written[] = [$enrollmentId, $values];

                return true;
            }
        };
    }

    private function service(): BatchUpdateEnrollmentsService
    {
        return new BatchUpdateEnrollmentsService($this->repository, $this->transactions);
    }

    private function user(): UserContext
    {
        return new UserContext(7, false, self::SCHOOL, 2026, ['admin'], []);
    }

    /**
     * @param array<array-key, mixed> $post
     */
    private function input(EnrollmentBatchKind $kind, array $post, int $classroom = self::CLASSROOM): BatchUpdateEnrollmentsInput
    {
        return BatchUpdateEnrollmentsInput::fromArray($kind, $classroom, $post);
    }

    public function testWritesEveryRowInsideOneTransactionAndReturnsTheIds(): void
    {
        $result = $this->service()->handle($this->input(EnrollmentBatchKind::StageAndStatus, [
            1 => ['edcenso_stage_vs_modality_fk' => '14', 'status' => '1'],
            3 => ['edcenso_stage_vs_modality_fk' => '15', 'status' => '6'],
        ]), $this->user());

        self::assertSame([1, 3], $result->updatedEnrollmentIds);
        self::assertSame(2, $result->updatedCount());
        self::assertSame([
            [1, ['edcenso_stage_vs_modality_fk' => '14', 'status' => '1']],
            [3, ['edcenso_stage_vs_modality_fk' => '15', 'status' => '6']],
        ], $this->written);
        self::assertSame(1, $this->transactions->calls);
        self::assertSame(1, $this->transactions->completed);
    }

    public function testTransportUncheckedWritesExplicitNull(): void
    {
        $this->service()->handle($this->input(EnrollmentBatchKind::Transport, [1 => ['public_transport' => '0'], 2 => ['public_transport' => '1'], 3 => []]), $this->user());

        self::assertSame([
            [1, ['public_transport' => '0', 'transport_responsable_government' => null, 'vehicle_type_bus' => null]],
            [2, ['public_transport' => '1', 'transport_responsable_government' => '2', 'vehicle_type_bus' => '1']],
            [3, ['public_transport' => '0', 'transport_responsable_government' => null, 'vehicle_type_bus' => null]],
        ], $this->written);
    }

    public function testReenrollmentWritesOneOrZero(): void
    {
        $this->service()->handle($this->input(EnrollmentBatchKind::Reenrollment, [1 => ['reenrollment' => '1'], 2 => []]), $this->user());

        self::assertSame([[1, ['reenrollment' => '1']], [2, ['reenrollment' => '0']]], $this->written);
    }

    public function testScalarControlKeysAreIgnoredAndMalformedEnrollmentKeysAreRejected(): void
    {
        $result = $this->service()->handle($this->input(EnrollmentBatchKind::Reenrollment, [
            'YII_CSRF_TOKEN' => 'token',
            2 => ['reenrollment' => '1'],
        ]), $this->user());

        self::assertSame([2], $result->updatedEnrollmentIds);

        foreach ([
            [0 => ['reenrollment' => '1']],
            [-3 => ['reenrollment' => '1']],
            ['abc' => ['reenrollment' => '1']],
            [1 => 'texto'],
        ] as $invalidPost) {
            try {
                BatchUpdateEnrollmentsInput::fromArray(EnrollmentBatchKind::Reenrollment, self::CLASSROOM, $invalidPost);
                self::fail('Chave malformada no POST de lote deve lançar ValidationFailedException (#1560).');
            } catch (ValidationFailedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testEmptyBatchWritesNothingAndOpensNoTransaction(): void
    {
        $result = $this->service()->handle($this->input(EnrollmentBatchKind::StageAndStatus, ['YII_CSRF_TOKEN' => 'token']), $this->user());

        self::assertSame([], $result->updatedEnrollmentIds);
        self::assertSame([], $this->written);
        self::assertSame(0, $this->transactions->calls);
    }

    public function testMissingEnrollmentIsNotFoundAndNothingIsWritten(): void
    {
        try {
            $this->service()->handle($this->input(EnrollmentBatchKind::Reenrollment, [1 => ['reenrollment' => '1'], 999999999 => ['reenrollment' => '1']]), $this->user());
            self::fail('Era esperado o 404.');
        } catch (NotFoundException) {
            self::assertSame([], $this->written);
            self::assertNotContains('update:1', $this->events);
            self::assertSame(0, $this->transactions->calls);
        }
    }

    public function testEnrollmentOfAnotherClassroomIsDeniedAndNothingIsWritten(): void
    {
        $this->classrooms[2] = 11;

        try {
            $this->service()->handle($this->input(EnrollmentBatchKind::Reenrollment, [1 => ['reenrollment' => '1'], 2 => ['reenrollment' => '1']]), $this->user());
            self::fail('Era esperado o 403.');
        } catch (AccessDeniedException) {
            self::assertSame([], $this->written);
            self::assertSame(0, $this->transactions->calls);
        }
    }

    public function testOneInvalidRowMeansNothingIsWritten(): void
    {
        try {
            $this->service()->handle($this->input(EnrollmentBatchKind::StageAndStatus, [
                1 => ['edcenso_stage_vs_modality_fk' => '14', 'status' => '1'],
                2 => ['edcenso_stage_vs_modality_fk' => '3', 'status' => '1'],
            ]), $this->user());
            self::fail('Era esperado o 400.');
        } catch (ValidationFailedException) {
            self::assertSame([], $this->written);
            self::assertSame(0, $this->transactions->calls, 'a validação vem antes de abrir a transação');
        }
    }

    public function testClassroomOfAnotherSchoolIsNotFound(): void
    {
        $this->school = '99000009';

        $this->expectException(NotFoundException::class);
        $this->service()->handle($this->input(EnrollmentBatchKind::Reenrollment, [1 => ['reenrollment' => '1']]), $this->user());
    }

    public function testMissingClassroomIsNotFoundBeforeAnyEnrollmentLookup(): void
    {
        $this->school = null;

        try {
            $this->service()->handle($this->input(EnrollmentBatchKind::Reenrollment, [1 => ['reenrollment' => '1']]), $this->user());
            self::fail('Era esperado o 404.');
        } catch (NotFoundException) {
            self::assertSame(['school'], $this->events);
        }
    }

    public function testRefusedWriteInTheMiddleFailsTheWholeTransaction(): void
    {
        $this->refused[2] = true;

        try {
            $this->service()->handle($this->input(EnrollmentBatchKind::Reenrollment, [1 => ['reenrollment' => '1'], 2 => ['reenrollment' => '1'], 3 => ['reenrollment' => '1']]), $this->user());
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
            $this->service()->handle($this->input(EnrollmentBatchKind::Reenrollment, [1 => ['reenrollment' => '1'], 3 => ['reenrollment' => '1']]), $this->user());
            self::fail('Era esperada a falha do lote.');
        } catch (RuntimeException $exception) {
            self::assertSame('falha de banco', $exception->getMessage());
            self::assertSame(1, $this->transactions->failed);
            self::assertSame(0, $this->transactions->completed);
        }
    }

    public function testValidationRunsBeforeTheTransactionAndTheWrites(): void
    {
        $this->service()->handle($this->input(EnrollmentBatchKind::Reenrollment, [1 => ['reenrollment' => '1']]), $this->user());

        self::assertSame(['school', 'classroomsOf', 'update:1'], $this->events);
    }
}
