<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Student\Enrollment;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Student\Application\Enrollment\CheckEnrollmentDeletionInput;
use Tag\Student\Application\Enrollment\CheckEnrollmentDeletionService;
use Tag\Student\Application\Enrollment\DeleteEnrollmentInput;
use Tag\Student\Application\Enrollment\DeleteEnrollmentService;
use Tag\Student\Application\Enrollment\RegisterEnrollmentInput;
use Tag\Student\Application\Enrollment\RegisterEnrollmentService;
use Tag\Student\Domain\Enrollment\EnrollmentDeletionCounts;
use Tag\Student\Domain\Enrollment\EnrollmentDeletionPolicy;
use Tag\Student\Domain\Enrollment\EnrollmentPersistenceResult;
use Tag\Student\Domain\Enrollment\EnrollmentSummary;
use Tag\Student\Infrastructure\Yii\Enrollment\EnrollmentRepository;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;

final class EnrollmentServicesTest extends TestCase
{
    public function testRegisterEnrollmentCreatesAndLogsAudit(): void
    {
        $summary = $this->sampleSummary();
        $repo = new class ($summary) extends EnrollmentRepository {
            public function __construct(private readonly EnrollmentSummary $summary)
            {
            }

            /** @param array<string, mixed> $attributes */
            public function create(array $attributes, UserContext $user): EnrollmentPersistenceResult
            {
                return new EnrollmentPersistenceResult(saved: true, enrollment: $this->summary, errors: []);
            }
        };
        $audit = $this->makeFakeAuditLog();

        $service = new RegisterEnrollmentService($repo, $audit);
        $input = RegisterEnrollmentInput::fromArray(['student_fk' => 10, 'classroom_fk' => 20, 0 => 'ignored']);
        self::assertSame(['student_fk' => 10, 'classroom_fk' => 20], $input->attributes);

        $result = $service->handle($input, $this->sampleUser());

        self::assertTrue($result->created);
        self::assertSame($summary, $result->enrollment);
        self::assertSame([], $result->errors);
        self::assertCount(1, $audit->records);
        self::assertSame(['enrollment', 42, 'C', 'Maria Teste|Turma A'], $audit->records[0]);
    }

    public function testRegisterEnrollmentReturnsErrorsWithoutAuditLogWhenNotSaved(): void
    {
        $repo = new class () extends EnrollmentRepository {
            /** @param array<string, mixed> $attributes */
            public function create(array $attributes, UserContext $user): EnrollmentPersistenceResult
            {
                return new EnrollmentPersistenceResult(
                    saved: false,
                    enrollment: null,
                    errors: ['student_fk' => ['Aluno obrigatório.']],
                );
            }
        };
        $audit = $this->makeFakeAuditLog();

        $service = new RegisterEnrollmentService($repo, $audit);
        $result = $service->handle(RegisterEnrollmentInput::fromArray([]), $this->sampleUser());

        self::assertFalse($result->created);
        self::assertNull($result->enrollment);
        self::assertSame(['student_fk' => ['Aluno obrigatório.']], $result->errors);
        self::assertSame([], $audit->records);
    }

    public function testDeleteEnrollmentRejectsInvalidId(): void
    {
        $this->expectException(ValidationFailedException::class);
        DeleteEnrollmentInput::fromRaw('0');
    }

    public function testDeleteEnrollmentThrowsNotFoundWhenMissingOrOutOfScope(): void
    {
        $repo = new class () extends EnrollmentRepository {
            public function findScopedEnrollment(int $enrollmentId, UserContext $user): ?EnrollmentSummary
            {
                return null;
            }
        };
        $service = new DeleteEnrollmentService($repo, $this->makeFakeAuditLog());

        $this->expectException(NotFoundException::class);
        $service->handle(DeleteEnrollmentInput::fromRaw(99), $this->sampleUser());
    }

    public function testDeleteEnrollmentDeletesAndRecordsAuditLog(): void
    {
        $summary = $this->sampleSummary();
        $repo = new class ($summary) extends EnrollmentRepository {
            public function __construct(private readonly EnrollmentSummary $summary)
            {
            }

            public function findScopedEnrollment(int $enrollmentId, UserContext $user): ?EnrollmentSummary
            {
                return $this->summary;
            }

            public function deleteById(int $enrollmentId): bool
            {
                return true;
            }
        };
        $audit = $this->makeFakeAuditLog();

        $service = new DeleteEnrollmentService($repo, $audit);
        $result = $service->handle(DeleteEnrollmentInput::fromRaw(42), $this->sampleUser());

        self::assertTrue($result->deleted);
        self::assertSame($summary, $result->enrollment);
        self::assertSame([['enrollment', 42, 'D', 'Maria Teste|Turma A']], $audit->records);
    }

    public function testDeleteEnrollmentSkipsAuditLogWhenDeleteReturnsFalse(): void
    {
        $summary = $this->sampleSummary();
        $repo = new class ($summary) extends EnrollmentRepository {
            public function __construct(private readonly EnrollmentSummary $summary)
            {
            }

            public function findScopedEnrollment(int $enrollmentId, UserContext $user): ?EnrollmentSummary
            {
                return $this->summary;
            }

            public function deleteById(int $enrollmentId): bool
            {
                return false;
            }
        };
        $audit = $this->makeFakeAuditLog();

        $service = new DeleteEnrollmentService($repo, $audit);
        $result = $service->handle(DeleteEnrollmentInput::fromRaw(42), $this->sampleUser());

        self::assertFalse($result->deleted);
        self::assertSame([], $audit->records);
    }

    public function testCheckEnrollmentDeletionRejectsInvalidId(): void
    {
        $this->expectException(ValidationFailedException::class);
        CheckEnrollmentDeletionInput::fromRaw('abc');
    }

    public function testCheckEnrollmentDeletionThrowsNotFoundWhenOutOfScope(): void
    {
        $repo = new class () extends EnrollmentRepository {
            public function findScopedEnrollment(int $enrollmentId, UserContext $user): ?EnrollmentSummary
            {
                return null;
            }
        };
        $service = new CheckEnrollmentDeletionService($repo, new EnrollmentDeletionPolicy());

        $this->expectException(NotFoundException::class);
        $service->handle(CheckEnrollmentDeletionInput::fromRaw(42), $this->sampleUser());
    }

    public function testCheckEnrollmentDeletionEvaluatesPolicyAndFormatsLegacyPayload(): void
    {
        $summary = $this->sampleSummary();
        $repo = new class ($summary) extends EnrollmentRepository {
            public function __construct(private readonly EnrollmentSummary $summary)
            {
            }

            public function findScopedEnrollment(int $enrollmentId, UserContext $user): ?EnrollmentSummary
            {
                return $this->summary;
            }

            public function countEnrollmentCheckDependencies(int $enrollmentId): EnrollmentDeletionCounts
            {
                return new EnrollmentDeletionCounts(faults: 0, grades: 1, gradeResults: 0);
            }
        };

        $service = new CheckEnrollmentDeletionService($repo, new EnrollmentDeletionPolicy());
        $result = $service->handle(CheckEnrollmentDeletionInput::fromRaw(42), $this->sampleUser());

        self::assertTrue($result->blocked);
        self::assertSame(EnrollmentDeletionPolicy::ENROLLMENT_BLOCKED_MESSAGE, $result->message);
        self::assertSame(
            ['block' => true, 'message' => EnrollmentDeletionPolicy::ENROLLMENT_BLOCKED_MESSAGE],
            $result->toLegacyPayload(),
        );
    }

    private function sampleSummary(): EnrollmentSummary
    {
        return new EnrollmentSummary(
            id: 42,
            schoolInepId: '99000004',
            studentId: 10,
            studentName: 'Maria Teste',
            classroomId: 20,
            classroomName: 'Turma A',
        );
    }

    private function sampleUser(): UserContext
    {
        return new UserContext(
            userId: 1,
            isMachine: false,
            school: '99000004',
            year: 2026,
            roles: ['manager'],
            scopes: [],
        );
    }

    /**
     * @return StudentAuditLog&object{records: list<array{0: string, 1: int|string, 2: string, 3: ?string}>}
     */
    private function makeFakeAuditLog(): StudentAuditLog
    {
        return new class () extends StudentAuditLog {
            /** @var list<array{0: string, 1: int|string, 2: string, 3: ?string}> */
            public array $records = [];

            public function record(string $reference, int|string $referenceIds, string $crud, ?string $additionalInfo = null): void
            {
                $this->records[] = [$reference, $referenceIds, $crud, $additionalInfo];
            }
        };
    }
}
