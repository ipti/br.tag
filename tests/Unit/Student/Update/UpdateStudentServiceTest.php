<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Student\Update;

use Error;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Student\Application\Registration\UpdateStudentAbortedException;
use Tag\Student\Application\Registration\UpdateStudentInput;
use Tag\Student\Application\Registration\UpdateStudentService;
use Tag\Student\Domain\Registration\StudentRegistrationErrors;
use Tag\Student\Domain\Registration\StudentUpdatePersistenceResult;
use Tag\Student\Domain\Registration\UpdateStudentOutcome;
use Tag\Student\Infrastructure\Yii\Registration\StudentRegistrationRepository;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

final class UpdateStudentServiceTest extends TestCase
{
    public function testInputFromArrayValidatesIdAndExtractsCpfAndVaccines(): void
    {
        $input = UpdateStudentInput::fromArray(
            rawStudentId: '42',
            identification: ['name' => 'Ana'],
            documentsAndAddress: ['cpf' => '52998224725'],
            restrictions: [],
            disorder: [],
            enrollment: null,
            rawVaccineIds: [1, '2', null],
            today: '2026-04-15',
            lastChange: '2026-04-15 10:00:00',
        );

        self::assertSame(42, $input->studentId);
        self::assertSame('52998224725', $input->newCpf());
        self::assertSame([1, '2'], $input->vaccineIds);

        $noCpf = UpdateStudentInput::fromArray(
            rawStudentId: 10,
            identification: [],
            documentsAndAddress: [],
            restrictions: [],
            disorder: [],
            enrollment: null,
            rawVaccineIds: [],
            today: '2026-04-15',
            lastChange: '2026-04-15 10:00:00',
        );
        self::assertSame('', $noCpf->newCpf());

        $this->expectException(ValidationFailedException::class);
        UpdateStudentInput::fromArray('0', [], [], [], [], null, [], '2026-04-15', '2026-04-15 10:00:00');
    }

    public function testSameCpfDoesNotCheckDuplicateAndLogsAfterCommit(): void
    {
        $timeline = [];
        $persistence = new StudentUpdatePersistenceResult(
            outcome: UpdateStudentOutcome::Updated,
            studentId: 42,
            studentName: 'Maria Editada',
            errors: StudentRegistrationErrors::empty(),
        );

        $repo = $this->createRepositoryDouble(
            currentCpf: '52998224725',
            cpfExists: true,
            onUpdate: static function () use (&$timeline, $persistence): StudentUpdatePersistenceResult {
                $timeline[] = 'update';

                return $persistence;
            },
        );
        $audit = $this->createAuditDouble(static function () use (&$timeline): void {
            $timeline[] = 'log';
        });
        $transactions = new FakeTransactionManager();

        $service = new UpdateStudentService($repo, $audit, $transactions);
        $result = $service->handle($this->sampleInput('52998224725'), $this->managerUser());

        self::assertSame(UpdateStudentOutcome::Updated, $result->outcome);
        self::assertSame('success', $result->flashType);
        self::assertSame('O Cadastro de Maria Editada foi alterado com sucesso!', $result->flashMessage);
        self::assertSame(1, $transactions->calls);
        self::assertSame(1, $transactions->completed);
        self::assertSame(0, $transactions->failed);
        self::assertSame(['update', 'log'], $timeline);
        self::assertSame([
            ['reference' => 'student', 'referenceId' => 42, 'crud' => 'U', 'info' => 'Maria Editada'],
        ], $audit->recorded);
    }

    public function testChangedDuplicateCpfAbortsBeforeTransaction(): void
    {
        $repo = $this->createRepositoryDouble(currentCpf: '11111111111', cpfExists: true);
        $audit = $this->createAuditDouble();
        $transactions = new FakeTransactionManager();

        $service = new UpdateStudentService($repo, $audit, $transactions);
        $result = $service->handle($this->sampleInput('52998224725'), $this->managerUser());

        self::assertSame(UpdateStudentOutcome::DuplicateCpf, $result->outcome);
        self::assertSame('error', $result->flashType);
        self::assertSame(UpdateStudentService::FLASH_DUPLICATE_CPF, $result->flashMessage);
        self::assertSame(0, $transactions->calls);
        self::assertSame([], $audit->recorded);
    }

    public function testChangedDuplicateCertificateAbortsBeforeTransaction(): void
    {
        $repo = $this->createRepositoryDouble(
            currentCpf: null,
            currentTerm: '111111',
            termExists: true,
        );
        $audit = $this->createAuditDouble();
        $transactions = new FakeTransactionManager();

        $service = new UpdateStudentService($repo, $audit, $transactions);
        $result = $service->handle($this->sampleInput('', '222222'), $this->managerUser());

        self::assertSame(UpdateStudentOutcome::DuplicateCertificate, $result->outcome);
        self::assertSame('error', $result->flashType);
        self::assertSame(UpdateStudentService::FLASH_DUPLICATE_CERTIFICATE, $result->flashMessage);
        self::assertSame(0, $transactions->calls);
        self::assertSame([], $audit->recorded);
    }

    public function testDuplicateEnrollmentAndEnrollmentFailureReturnDistinctErrorFlashes(): void
    {
        $audit = $this->createAuditDouble();
        $transactions = new FakeTransactionManager();

        $repoDup = $this->createRepositoryDouble(
            currentCpf: null,
            onUpdate: static fn (): StudentUpdatePersistenceResult => new StudentUpdatePersistenceResult(
                outcome: UpdateStudentOutcome::DuplicateEnrollment,
                studentId: 42,
                studentName: 'Maria',
                errors: StudentRegistrationErrors::empty(),
            ),
        );
        $serviceDup = new UpdateStudentService($repoDup, $audit, $transactions);
        $resultDup = $serviceDup->handle($this->sampleInput(''), $this->managerUser());

        self::assertSame(UpdateStudentOutcome::DuplicateEnrollment, $resultDup->outcome);
        self::assertSame('error', $resultDup->flashType);
        self::assertSame(UpdateStudentService::FLASH_DUPLICATE_ENROLLMENT, $resultDup->flashMessage);
        self::assertSame([], $audit->recorded);

        $repoFail = $this->createRepositoryDouble(
            currentCpf: null,
            onUpdate: static fn (): StudentUpdatePersistenceResult => new StudentUpdatePersistenceResult(
                outcome: UpdateStudentOutcome::EnrollmentFailed,
                studentId: 42,
                studentName: 'Maria',
                errors: new StudentRegistrationErrors(enrollment: ['status' => ['Inválido']]),
            ),
        );
        $serviceFail = new UpdateStudentService($repoFail, $audit, $transactions);
        $resultFail = $serviceFail->handle($this->sampleInput(''), $this->managerUser());

        self::assertSame(UpdateStudentOutcome::EnrollmentFailed, $resultFail->outcome);
        self::assertSame('error', $resultFail->flashType);
        self::assertSame('Não foi possível realizar as modificações do aluno: Maria', $resultFail->flashMessage);
        self::assertSame([], $audit->recorded);
    }

    public function testValidationFailureAndRollbackModeTriggerTransactionRollbackWithoutLogging(): void
    {
        $errors = new StudentRegistrationErrors(restrictions: ['celiac' => ['Deve ser um número.']]);
        $persistence = new StudentUpdatePersistenceResult(
            outcome: UpdateStudentOutcome::ValidationFailed,
            studentId: 42,
            studentName: 'Maria',
            errors: $errors,
        );
        $repo = $this->createRepositoryDouble(
            currentCpf: null,
            onUpdate: static fn (): StudentUpdatePersistenceResult => $persistence,
        );
        $audit = $this->createAuditDouble();
        $transactions = new FakeTransactionManager();

        $serviceAtomic = new UpdateStudentService($repo, $audit, $transactions, rollbackOnFailure: true);
        $result = $serviceAtomic->handle($this->sampleInput(''), $this->managerUser());

        self::assertSame(UpdateStudentOutcome::ValidationFailed, $result->outcome);
        self::assertNull($result->flashType);
        self::assertNull($result->flashMessage);
        self::assertSame($errors, $result->errors);
        self::assertSame(1, $transactions->calls);
        self::assertSame(0, $transactions->completed);
        self::assertSame(1, $transactions->failed);
        self::assertSame([], $audit->recorded);
    }

    public function testAbortedExceptionAndInvalidDateErrorRollBackTransactionWithoutLogging(): void
    {
        $persistence = new StudentUpdatePersistenceResult(
            outcome: UpdateStudentOutcome::EnrollmentFailed,
            studentId: 42,
            studentName: 'Maria',
            errors: StudentRegistrationErrors::empty(),
        );
        $repoAbort = $this->createRepositoryDouble(
            currentCpf: null,
            onUpdate: static fn (): StudentUpdatePersistenceResult => throw new UpdateStudentAbortedException($persistence),
        );
        $audit = $this->createAuditDouble();
        $transactions = new FakeTransactionManager();

        $serviceAbort = new UpdateStudentService($repoAbort, $audit, $transactions);
        $result = $serviceAbort->handle($this->sampleInput(''), $this->managerUser());

        self::assertSame(UpdateStudentOutcome::EnrollmentFailed, $result->outcome);
        self::assertSame(1, $transactions->failed);
        self::assertSame([], $audit->recorded);

        $repoError = $this->createRepositoryDouble(
            currentCpf: null,
            onUpdate: static fn (): StudentUpdatePersistenceResult => throw new Error('Call to a member function format() on false'),
        );
        $transactions2 = new FakeTransactionManager();
        $serviceError = new UpdateStudentService($repoError, $audit, $transactions2);

        try {
            $serviceError->handle($this->sampleInput(''), $this->managerUser());
            self::fail('Esperava Error.');
        } catch (Error) {
            self::assertSame(1, $transactions2->calls);
            self::assertSame(0, $transactions2->completed);
            self::assertSame(1, $transactions2->failed);
            self::assertSame([], $audit->recorded);
        }
    }

    private function sampleInput(string $cpf, string $term = ''): UpdateStudentInput
    {
        return UpdateStudentInput::fromArray(
            rawStudentId: 42,
            identification: ['name' => 'Maria Editada'],
            documentsAndAddress: ['cpf' => $cpf, 'civil_certification_term_number' => $term],
            restrictions: [],
            disorder: [],
            enrollment: null,
            rawVaccineIds: [],
            today: '2026-04-15',
            lastChange: '2026-04-15 10:00:00',
        );
    }

    /**
     * @param (callable(): StudentUpdatePersistenceResult)|null $onUpdate
     */
    private function createRepositoryDouble(
        ?string $currentCpf,
        bool $cpfExists = false,
        ?callable $onUpdate = null,
        ?string $currentTerm = null,
        bool $termExists = false,
    ): StudentRegistrationRepository {
        return new class ($currentCpf, $cpfExists, $onUpdate, $currentTerm, $termExists) extends StudentRegistrationRepository {
            /** @var (callable(): StudentUpdatePersistenceResult)|null */
            private $onUpdate;

            /**
             * @param (callable(): StudentUpdatePersistenceResult)|null $onUpdate
             */
            public function __construct(
                private readonly ?string $currentCpfValue,
                private readonly bool $cpfExistsValue,
                ?callable $onUpdate,
                private readonly ?string $currentTermValue,
                private readonly bool $termExistsValue,
            ) {
                $this->onUpdate = $onUpdate;
            }

            public function findStudentCurrentCpf(int $studentId, UserContext $user): ?string
            {
                return $this->currentCpfValue;
            }

            public function cpfExists(string $cpf): bool
            {
                return $this->cpfExistsValue;
            }

            public function findStudentCurrentCertificateTerm(int $studentId, UserContext $user): ?string
            {
                return $this->currentTermValue;
            }

            public function certificateTermExists(string $termNumber): bool
            {
                return $this->termExistsValue;
            }

            public function updateStudent(
                int $studentId,
                array $identification,
                array $documentsAndAddress,
                array $restrictions,
                array $disorder,
                ?array $enrollment,
                array $vaccineIds,
                string $today,
                string $lastChange,
                UserContext $user,
                bool $rollbackOnFailure = false,
            ): StudentUpdatePersistenceResult {
                if ($this->onUpdate !== null) {
                    return ($this->onUpdate)();
                }

                return new StudentUpdatePersistenceResult(
                    outcome: UpdateStudentOutcome::ValidationFailed,
                    studentId: $studentId,
                    studentName: '',
                    errors: StudentRegistrationErrors::empty(),
                );
            }
        };
    }

    /**
     * @param (callable(): void)|null $onRecord
     */
    private function createAuditDouble(?callable $onRecord = null): StudentAuditLog
    {
        return new class ($onRecord) extends StudentAuditLog {
            /** @var list<array{reference: string, referenceId: int|string, crud: string, info: ?string}> */
            public array $recorded = [];

            /** @var (callable(): void)|null */
            private $onRecord;

            /**
             * @param (callable(): void)|null $onRecord
             */
            public function __construct(?callable $onRecord)
            {
                $this->onRecord = $onRecord;
            }

            public function record(string $reference, int|string $referenceIds, string $crud, ?string $additionalInfo = null): void
            {
                if ($this->onRecord !== null) {
                    ($this->onRecord)();
                }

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
