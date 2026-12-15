<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Student\Transfer;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Student\Application\Transfer\ListTransferClassroomsInput;
use Tag\Student\Application\Transfer\ListTransferClassroomsService;
use Tag\Student\Application\Transfer\TransferStudentInput;
use Tag\Student\Application\Transfer\TransferStudentService;
use Tag\Student\Domain\Transfer\EnrollmentHistorySnapshot;
use Tag\Student\Domain\Transfer\TransferClassroomOption;
use Tag\Student\Domain\Transfer\TransferOutcome;
use Tag\Student\Domain\Transfer\TransferPersistenceResult;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;
use Tag\Student\Infrastructure\Yii\Transfer\TransferRepository;

final class TransferStudentServiceTest extends TestCase
{
    public function testEnrollmentHistorySnapshotCopiesDatesAccordingToStatus(): void
    {
        $status1 = EnrollmentHistorySnapshot::fromEnrollment(
            enrollmentId: 10,
            status: 1,
            enrollmentDate: '2026-02-01',
            transferDate: '2026-03-01',
            classTransferDate: '2026-03-02',
            schoolReadmissionDate: '2026-03-03',
        );
        self::assertSame(1, $status1->status);
        self::assertSame('2026-02-01', $status1->enrollmentDate);
        self::assertNull($status1->transferDate);
        self::assertNull($status1->classTransferDate);
        self::assertNull($status1->schoolReadmissionDate);

        $status2 = EnrollmentHistorySnapshot::fromEnrollment(
            enrollmentId: 11,
            status: 2,
            enrollmentDate: '2026-02-01',
            transferDate: '2026-03-01',
            classTransferDate: '2026-03-02',
            schoolReadmissionDate: '2026-03-03',
        );
        self::assertSame('2026-03-01', $status2->transferDate);
        self::assertNull($status2->classTransferDate);
        self::assertNull($status2->schoolReadmissionDate);

        $status13 = EnrollmentHistorySnapshot::fromEnrollment(
            enrollmentId: 12,
            status: 13,
            enrollmentDate: '2026-02-01',
            transferDate: '2026-03-01',
            classTransferDate: '2026-03-02',
            schoolReadmissionDate: '2026-03-03',
        );
        self::assertNull($status13->transferDate);
        self::assertSame('2026-03-02', $status13->classTransferDate);
        self::assertSame('2026-03-03', $status13->schoolReadmissionDate);
    }

    public function testTransferInputValidatesStudentAndTarget(): void
    {
        $input = TransferStudentInput::fromRaw('15', '99', [
            'school_inep_id_fk' => '28000001',
            'classroom_fk' => '33',
            'transfer_date' => '15/04/2026',
            'observation' => 'Mudança',
        ], '2026-04-15');

        self::assertSame(15, $input->studentId);
        self::assertSame(99, $input->originEnrollmentId);
        self::assertSame('28000001', $input->targetSchoolInep);
        self::assertSame(33, $input->targetClassroomId);

        $invalidOrigin = TransferStudentInput::fromRaw(15, '', [
            'school_inep_id_fk' => '28000001',
            'classroom_fk' => 33,
        ], '2026-04-15');
        self::assertNull($invalidOrigin->originEnrollmentId);

        try {
            TransferStudentInput::fromRaw('0', '99', ['school_inep_id_fk' => '28000001', 'classroom_fk' => '33'], '2026-04-15');
            self::fail('Esperava ValidationFailedException para studentId invalido.');
        } catch (ValidationFailedException) {
            self::addToAssertionCount(1);
        }

        $this->expectException(ValidationFailedException::class);
        TransferStudentInput::fromRaw(15, '99', ['school_inep_id_fk' => '', 'classroom_fk' => '0'], '2026-04-15');
    }

    public function testOriginNotSelectedReturnsErrorFlashWithoutLogging(): void
    {
        $repo = $this->createRepositoryDouble(
            onTransfer: static fn (): TransferPersistenceResult => new TransferPersistenceResult(
                outcome: TransferOutcome::OriginNotSelected,
                originEnrollmentId: null,
                originSaved: false,
                originLogInfo: null,
                destinationEnrollmentId: null,
                destinationSaved: false,
                destinationReused: false,
            ),
        );
        $audit = $this->createAuditDouble();
        $service = new TransferStudentService($repo, $audit);

        $result = $service->handle($this->sampleTransferInput(), $this->managerUser());

        self::assertSame(TransferOutcome::OriginNotSelected, $result->outcome);
        self::assertSame('error', $result->flashType);
        self::assertSame(TransferStudentService::FLASH_ORIGIN_NOT_SELECTED, $result->flashMessage);
        self::assertSame([], $audit->recorded);
    }

    public function testTransferredLogsOriginAndPreservesSuccessFlashForNewReusedAndUnsavedDestination(): void
    {
        $audit = $this->createAuditDouble();

        $repoNew = $this->createRepositoryDouble(
            onTransfer: static fn (): TransferPersistenceResult => new TransferPersistenceResult(
                outcome: TransferOutcome::Transferred,
                originEnrollmentId: 101,
                originSaved: true,
                originLogInfo: 'Ana|Turma A',
                destinationEnrollmentId: 202,
                destinationSaved: true,
                destinationReused: false,
            ),
        );
        $resNew = (new TransferStudentService($repoNew, $audit))->handle($this->sampleTransferInput(), $this->managerUser());
        self::assertSame(TransferOutcome::Transferred, $resNew->outcome);
        self::assertSame(202, $resNew->destinationEnrollmentId);
        self::assertTrue($resNew->destinationSaved);
        self::assertFalse($resNew->destinationReused);
        self::assertSame('success', $resNew->flashType);
        self::assertSame(TransferStudentService::FLASH_SUCCESS, $resNew->flashMessage);

        $repoUnsaved = $this->createRepositoryDouble(
            onTransfer: static fn (): TransferPersistenceResult => new TransferPersistenceResult(
                outcome: TransferOutcome::Transferred,
                originEnrollmentId: 102,
                originSaved: true,
                originLogInfo: 'Ana|Turma B',
                destinationEnrollmentId: null,
                destinationSaved: false,
                destinationReused: true,
            ),
        );
        $resUnsaved = (new TransferStudentService($repoUnsaved, $audit))->handle($this->sampleTransferInput(), $this->managerUser());
        self::assertSame(TransferOutcome::ValidationFailed, $resUnsaved->outcome);
        self::assertFalse($resUnsaved->destinationSaved);
        self::assertTrue($resUnsaved->destinationReused);
        self::assertSame('error', $resUnsaved->flashType);
        self::assertCount(1, $audit->recorded);
        self::assertSame('Ana|Turma A', $audit->recorded[0]['info']);
    }

    public function testListTransferClassroomsHandlesSeatsLabelsAndEmptyInput(): void
    {
        $optionSingle = new TransferClassroomOption(1, '1 Ano A', 1);
        $optionMany = new TransferClassroomOption(2, '1 Ano B', 5);
        self::assertSame('Vaga', $optionSingle->seatsLabel());
        self::assertSame('Vagas', $optionMany->seatsLabel());

        $repo = $this->createRepositoryDouble(options: [$optionSingle, $optionMany]);
        $service = new ListTransferClassroomsService($repo);

        $result = $service->handle(ListTransferClassroomsInput::fromRaw('28000001'), $this->managerUser());
        self::assertCount(2, $result->options);
        self::assertSame('1 Ano A', $result->options[0]->name);

        $this->expectException(ValidationFailedException::class);
        ListTransferClassroomsInput::fromRaw('');
    }

    private function sampleTransferInput(): TransferStudentInput
    {
        return TransferStudentInput::fromRaw(15, 101, [
            'school_inep_id_fk' => '28000001',
            'classroom_fk' => 33,
            'transfer_date' => '15/04/2026',
            'observation' => 'Obs',
        ], '2026-04-15');
    }

    /**
     * @param (callable(): TransferPersistenceResult)|null $onTransfer
     * @param list<TransferClassroomOption>                $options
     */
    private function createRepositoryDouble(?callable $onTransfer = null, array $options = []): TransferRepository
    {
        return new class ($onTransfer, $options) extends TransferRepository {
            /** @var (callable(): TransferPersistenceResult)|null */
            private $onTransfer;

            /**
             * @param (callable(): TransferPersistenceResult)|null $onTransfer
             * @param list<TransferClassroomOption>                $options
             */
            public function __construct(?callable $onTransfer, private readonly array $optionsList)
            {
                $this->onTransfer = $onTransfer;
            }

            public function transfer(
                int $studentId,
                ?int $originEnrollmentId,
                string $targetSchoolInep,
                int $targetClassroomId,
                string $transferDate,
                string $observation,
                string $today,
                UserContext $user,
            ): TransferPersistenceResult {
                if ($this->onTransfer !== null) {
                    return ($this->onTransfer)();
                }

                return new TransferPersistenceResult(
                    outcome: TransferOutcome::OriginNotSelected,
                    originEnrollmentId: null,
                    originSaved: false,
                    originLogInfo: null,
                    destinationEnrollmentId: null,
                    destinationSaved: false,
                    destinationReused: false,
                );
            }

            public function listAvailableClassrooms(string $schoolInepId, int $schoolYear): array
            {
                return $this->optionsList;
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
