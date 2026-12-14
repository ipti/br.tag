<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Student\Deletion;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Student\Application\Deletion\DeleteEnrollmentIfEmptyInput;
use Tag\Student\Application\Deletion\DeleteEnrollmentIfEmptyService;
use Tag\Student\Application\Deletion\DeleteStudentInput;
use Tag\Student\Application\Deletion\DeleteStudentService;
use Tag\Student\Domain\Deletion\StudentDeletionOutcome;
use Tag\Student\Domain\Deletion\StudentFileEnrollmentCounts;
use Tag\Student\Domain\Enrollment\EnrollmentDeletionPolicy;
use Tag\Student\Infrastructure\Yii\Deletion\StudentDeletionRepository;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

final class DeleteStudentServicesTest extends TestCase
{
    public function testInputsValidatePositiveIds(): void
    {
        self::assertSame(12, DeleteStudentInput::fromRaw('12')->studentId);
        self::assertSame(34, DeleteEnrollmentIfEmptyInput::fromRaw('34')->enrollmentId);

        try {
            DeleteStudentInput::fromRaw('0');
            self::fail('Esperava ValidationFailedException para DeleteStudentInput.');
        } catch (ValidationFailedException) {
            self::addToAssertionCount(1);
        }

        $this->expectException(ValidationFailedException::class);
        DeleteEnrollmentIfEmptyInput::fromRaw('abc');
    }

    public function testDeleteStudentCommitsOnSuccess(): void
    {
        $repo = $this->createRepositoryDouble(deleteResult: true);
        $transactions = new FakeTransactionManager();
        $service = new DeleteStudentService($repo, $transactions);

        $result = $service->handle(DeleteStudentInput::fromRaw(12), $this->managerUser());

        self::assertSame(StudentDeletionOutcome::Deleted, $result->outcome);
        self::assertSame('success', $result->flashType);
        self::assertSame(DeleteStudentService::FLASH_SUCCESS, $result->flashMessage);
        self::assertSame(1, $transactions->calls);
        self::assertSame(1, $transactions->completed);
        self::assertSame(0, $transactions->failed);
    }

    public function testDeleteStudentRollsBackAndReturnsNotDeletableOnFalseOrDbError(): void
    {
        $repoFalse = $this->createRepositoryDouble(deleteResult: false);
        $txFalse = new FakeTransactionManager();
        $resFalse = (new DeleteStudentService($repoFalse, $txFalse, rollbackOnFailure: true))
            ->handle(DeleteStudentInput::fromRaw(12), $this->managerUser());

        self::assertSame(StudentDeletionOutcome::NotDeletable, $resFalse->outcome);
        self::assertSame('error', $resFalse->flashType);
        self::assertSame(DeleteStudentService::FLASH_ERROR, $resFalse->flashMessage);
        self::assertSame(1, $txFalse->calls);
        self::assertSame(0, $txFalse->completed);
        self::assertSame(1, $txFalse->failed);

        $repoThrow = $this->createRepositoryDouble(
            onDelete: static fn (): bool => throw new RuntimeException('FK constraint'),
        );
        $txThrow = new FakeTransactionManager();
        $resThrow = (new DeleteStudentService($repoThrow, $txThrow, rollbackOnFailure: true))
            ->handle(DeleteStudentInput::fromRaw(12), $this->managerUser());

        self::assertSame(StudentDeletionOutcome::NotDeletable, $resThrow->outcome);
        self::assertSame(1, $txThrow->failed);
    }

    public function testDeleteStudentPropagatesNotFoundBeforeTransaction(): void
    {
        $repo = $this->createRepositoryDouble(studentExists: false);
        $transactions = new FakeTransactionManager();
        $service = new DeleteStudentService($repo, $transactions);

        try {
            $service->handle(DeleteStudentInput::fromRaw(999), $this->managerUser());
            self::fail('Esperava NotFoundException.');
        } catch (NotFoundException) {
            self::assertSame(0, $transactions->calls);
        }
    }

    public function testDeleteEnrollmentIfEmptyAllowsWhenZeroFaultsAndZeroNonZeroGrades(): void
    {
        $deletedIds = [];
        $repo = $this->createRepositoryDouble(
            counts: new StudentFileEnrollmentCounts(enrollmentId: 55, faults: 0, nonZeroGrades: 0),
            onDeleteEnrollment: static function (int $id) use (&$deletedIds): void {
                $deletedIds[] = $id;
            },
        );
        $service = new DeleteEnrollmentIfEmptyService($repo, new EnrollmentDeletionPolicy());

        $result = $service->handle(DeleteEnrollmentIfEmptyInput::fromRaw(55), $this->managerUser());

        self::assertTrue($result->deleted);
        self::assertSame(EnrollmentDeletionPolicy::STUDENT_FILE_ALLOWED_MESSAGE, $result->message);
        self::assertSame(['success' => true, 'message' => 'matricula excluida com sucesso'], $result->toPayload());
        self::assertSame([55], $deletedIds);
    }

    public function testDeleteEnrollmentIfEmptyBlocksOnFaultsOrNonZeroGrades(): void
    {
        $deletedIds = [];
        $onDelete = static function (int $id) use (&$deletedIds): void {
            $deletedIds[] = $id;
        };

        $repoFaults = $this->createRepositoryDouble(
            counts: new StudentFileEnrollmentCounts(enrollmentId: 56, faults: 2, nonZeroGrades: 0),
            onDeleteEnrollment: $onDelete,
        );
        $resFaults = (new DeleteEnrollmentIfEmptyService($repoFaults, new EnrollmentDeletionPolicy()))
            ->handle(DeleteEnrollmentIfEmptyInput::fromRaw(56), $this->managerUser());

        self::assertFalse($resFaults->deleted);
        self::assertSame(EnrollmentDeletionPolicy::STUDENT_FILE_BLOCKED_MESSAGE, $resFaults->message);
        self::assertSame([], $deletedIds);

        $repoGrades = $this->createRepositoryDouble(
            counts: new StudentFileEnrollmentCounts(enrollmentId: 57, faults: 0, nonZeroGrades: 1),
            onDeleteEnrollment: $onDelete,
        );
        $resGrades = (new DeleteEnrollmentIfEmptyService($repoGrades, new EnrollmentDeletionPolicy()))
            ->handle(DeleteEnrollmentIfEmptyInput::fromRaw(57), $this->managerUser());

        self::assertFalse($resGrades->deleted);
        self::assertSame([], $deletedIds);
    }

    /**
     * @param (callable(): bool)|null    $onDelete
     * @param (callable(int): void)|null $onDeleteEnrollment
     */
    private function createRepositoryDouble(
        bool $studentExists = true,
        bool $deleteResult = true,
        ?callable $onDelete = null,
        ?StudentFileEnrollmentCounts $counts = null,
        ?callable $onDeleteEnrollment = null,
    ): StudentDeletionRepository {
        return new class ($studentExists, $deleteResult, $onDelete, $counts, $onDeleteEnrollment) extends StudentDeletionRepository {
            /** @var (callable(): bool)|null */
            private $onDelete;

            /** @var (callable(int): void)|null */
            private $onDeleteEnrollment;

            /**
             * @param (callable(): bool)|null    $onDelete
             * @param (callable(int): void)|null $onDeleteEnrollment
             */
            public function __construct(
                private readonly bool $exists,
                private readonly bool $deleteValue,
                ?callable $onDelete,
                private readonly ?StudentFileEnrollmentCounts $countsValue,
                ?callable $onDeleteEnrollment,
            ) {
                $this->onDelete = $onDelete;
                $this->onDeleteEnrollment = $onDeleteEnrollment;
            }

            public function assertScopedStudentExists(int $studentId, UserContext $user): void
            {
                if (!$this->exists) {
                    throw new NotFoundException('Aluno não encontrado.');
                }
            }

            public function deleteStudentCascade(int $studentId, bool $rollbackOnFailure = false): bool
            {
                if ($this->onDelete !== null) {
                    return ($this->onDelete)();
                }

                return $this->deleteValue;
            }

            public function countStudentFileEnrollmentDependencies(int $enrollmentId, UserContext $user): StudentFileEnrollmentCounts
            {
                if ($this->countsValue === null) {
                    throw new NotFoundException('Matrícula não encontrada.');
                }

                return $this->countsValue;
            }

            public function deleteEnrollmentWithHistory(int $enrollmentId): void
            {
                if ($this->onDeleteEnrollment !== null) {
                    ($this->onDeleteEnrollment)($enrollmentId);
                }
            }
        };
    }

    private function managerUser(): UserContext
    {
        return new UserContext(
            userId: 7,
            isMachine: false,
            school: '28000001',
            year: 2026,
            roles: ['manager'],
            scopes: [],
        );
    }
}
