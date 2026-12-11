<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Student\Enrollment;

use DateTimeImmutable;
use Error;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Student\Application\Enrollment\ChangeEnrollmentInput;
use Tag\Student\Application\Enrollment\ChangeEnrollmentService;
use Tag\Student\Domain\Enrollment\EnrollmentStatusChange;
use Tag\Student\Domain\Enrollment\EnrollmentStatusChangeOutcome;
use Tag\Student\Domain\Enrollment\EnrollmentSummary;
use Tag\Student\Infrastructure\Yii\Enrollment\EnrollmentRepository;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;

final class ChangeEnrollmentServiceTest extends TestCase
{
    #[DataProvider('provideStatusChangeCases')]
    public function testStatusChangeLegacyAndRealRules(
        ?string $previous,
        ?string $assigned,
        ?string $posted,
        bool $expectedLegacyHistory,
        bool $expectedRealChange,
    ): void {
        $change = new EnrollmentStatusChange($previous, $assigned, $posted);

        self::assertSame($expectedLegacyHistory, $change->shouldRecordHistoryLegacy());
        self::assertSame($expectedRealChange, $change->hasRealStatusChange());
    }

    /**
     * @return iterable<string, array{?string, ?string, ?string, bool, bool}>
     */
    public static function provideStatusChangeCases(): iterable
    {
        yield 'mesmo status mantido' => ['1', '1', '1', false, false];
        yield 'status alterado via POST (regra legada nao grava historico)' => ['1', '2', '2', false, true];
        yield 'status ausente no POST mas preenchido no model' => ['1', '1', null, true, true];
        yield 'status nulo em ambos' => [null, null, null, false, false];
        yield 'string vazia e null em comparacao frouxa' => ['', '', null, false, false];
    }

    public function testFormatDateForFormConvertsValidAndFallsBackOnInvalid(): void
    {
        $now = new DateTimeImmutable('2026-05-20');

        self::assertSame('10/02/2026', EnrollmentStatusChange::formatDateForForm('2026-02-10', $now));
        self::assertSame('20/05/2026', EnrollmentStatusChange::formatDateForForm(null, $now));
        self::assertSame('20/05/2026', EnrollmentStatusChange::formatDateForForm('', $now));
        self::assertSame('20/05/2026', EnrollmentStatusChange::formatDateForForm('0000-00-00', $now));
        self::assertSame('20/05/2026', EnrollmentStatusChange::formatDateForForm('invalida', $now));
    }

    public function testInputFromRawAcceptsPositiveIntAndRejectsInvalid(): void
    {
        $input = ChangeEnrollmentInput::fromRaw('42', ['status' => '2']);
        self::assertSame(42, $input->enrollmentId);
        self::assertSame(['status' => '2'], $input->attributes);

        $this->expectException(ValidationFailedException::class);
        ChangeEnrollmentInput::fromRaw('0', []);
    }

    public function testHandleRecordsAuditLogAndReturnsFlashOnSuccess(): void
    {
        $summary = new EnrollmentSummary(
            id: 55,
            schoolInepId: '28000001',
            studentId: 10,
            studentName: 'Maria',
            classroomId: 20,
            classroomName: '2 Ano B',
        );
        $outcome = new EnrollmentStatusChangeOutcome(
            saved: true,
            enrollment: $summary,
            displayEnrollmentDate: '15/03/2026',
            historyRecorded: false,
            statusChange: new EnrollmentStatusChange('1', '2', '2'),
            errors: [],
        );

        $repo = $this->createRepositoryDouble(static fn (): EnrollmentStatusChangeOutcome => $outcome);
        $audit = $this->createAuditDouble();

        $service = new ChangeEnrollmentService($repo, $audit);
        $result = $service->handle(
            ChangeEnrollmentInput::fromRaw(55, ['classroom_fk' => '20', 'status' => '2']),
            $this->managerUser(),
        );

        self::assertTrue($result->saved);
        self::assertSame($summary, $result->enrollment);
        self::assertSame('15/03/2026', $result->displayEnrollmentDate);
        self::assertFalse($result->historyRecorded);
        self::assertSame([], $result->errors);
        self::assertSame('success', $result->flashType);
        self::assertSame('Matrícula alterada com sucesso!', $result->flashMessage);
        self::assertSame([
            ['reference' => 'enrollment', 'referenceId' => 55, 'crud' => 'U', 'info' => 'Maria|2 Ano B'],
        ], $audit->recorded);
    }

    public function testHandleDoesNotLogOnValidationFailure(): void
    {
        $outcome = new EnrollmentStatusChangeOutcome(
            saved: false,
            enrollment: null,
            displayEnrollmentDate: null,
            historyRecorded: false,
            statusChange: null,
            errors: ['classroom_fk' => ['Não pode ficar vazio.']],
        );

        $repo = $this->createRepositoryDouble(static fn (): EnrollmentStatusChangeOutcome => $outcome);
        $audit = $this->createAuditDouble();

        $service = new ChangeEnrollmentService($repo, $audit);
        $result = $service->handle(
            ChangeEnrollmentInput::fromRaw(55, ['classroom_fk' => '']),
            $this->managerUser(),
        );

        self::assertFalse($result->saved);
        self::assertNull($result->enrollment);
        self::assertNull($result->flashType);
        self::assertNull($result->flashMessage);
        self::assertSame(['classroom_fk' => ['Não pode ficar vazio.']], $result->errors);
        self::assertSame([], $audit->recorded);
    }

    public function testHandlePropagatesNotFoundAndInvalidDateErrorWithoutLogging(): void
    {
        $audit = $this->createAuditDouble();
        $repoNotFound = $this->createRepositoryDouble(
            static fn (): EnrollmentStatusChangeOutcome => throw new NotFoundException('Turma não encontrada.'),
        );
        $serviceNotFound = new ChangeEnrollmentService($repoNotFound, $audit);

        try {
            $serviceNotFound->handle(ChangeEnrollmentInput::fromRaw(55, ['classroom_fk' => '999']), $this->managerUser());
            self::fail('Esperava NotFoundException.');
        } catch (NotFoundException $e) {
            self::assertSame('Turma não encontrada.', $e->getMessage());
            self::assertSame([], $audit->recorded);
        }

        $repoError = $this->createRepositoryDouble(
            static fn (): EnrollmentStatusChangeOutcome => throw new Error('Call to a member function format() on false'),
        );
        $serviceError = new ChangeEnrollmentService($repoError, $audit);

        $this->expectException(Error::class);
        $serviceError->handle(ChangeEnrollmentInput::fromRaw(55, ['enrollment_date' => 'data-invalida']), $this->managerUser());
    }

    /**
     * @param callable(int, array<string, mixed>, UserContext): EnrollmentStatusChangeOutcome $onUpdate
     */
    private function createRepositoryDouble(callable $onUpdate): EnrollmentRepository
    {
        return new class ($onUpdate) extends EnrollmentRepository {
            /** @var callable(int, array<string, mixed>, UserContext): EnrollmentStatusChangeOutcome */
            private $onUpdate;

            /**
             * @param callable(int, array<string, mixed>, UserContext): EnrollmentStatusChangeOutcome $onUpdate
             */
            public function __construct(callable $onUpdate)
            {
                $this->onUpdate = $onUpdate;
            }

            /**
             * @param array<string, mixed> $attributes
             */
            public function update(int $enrollmentId, array $attributes, UserContext $user): EnrollmentStatusChangeOutcome
            {
                return ($this->onUpdate)($enrollmentId, $attributes, $user);
            }
        };
    }

    private function createAuditDouble(): StudentAuditLog
    {
        return new class () extends StudentAuditLog {
            /** @var list<array{reference: string, referenceId: int|string, crud: string, info: ?string}> */
            public array $recorded = [];

            public function record(string $reference, int|string $referenceIds, string $crud, ?string $additionalInfo = null): void
            {
                $this->recorded[] = [
                    'reference' => $reference,
                    'referenceId' => $referenceIds,
                    'crud' => $crud,
                    'info' => $additionalInfo,
                ];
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
