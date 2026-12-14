<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Student\Registration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Shared\Auth\UserContext;
use Tag\Student\Application\Registration\RegisterStudentAbortedException;
use Tag\Student\Application\Registration\RegisterStudentInput;
use Tag\Student\Application\Registration\RegisterStudentService;
use Tag\Student\Domain\Registration\RegistrationOutcome;
use Tag\Student\Domain\Registration\StudentRegistrationErrors;
use Tag\Student\Domain\Registration\StudentRegistrationPersistenceResult;
use Tag\Student\Infrastructure\Yii\Registration\StudentRegistrationRepository;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

final class RegisterStudentServiceTest extends TestCase
{
    public function testInputExtractsCpfCertificateAndVaccines(): void
    {
        $input = RegisterStudentInput::fromArray(
            identification: ['name' => 'Ana'],
            documentsAndAddress: ['cpf' => '12345678901', 'civil_certification_term_number' => 'TERM-1'],
            restrictions: [],
            disorder: [],
            enrollment: ['classroom_fk' => '10'],
            rawVaccineIds: [1, '2', null, ['ignored']],
            today: '2026-04-15',
            lastChange: '2026-04-15 10:00:00',
        );

        self::assertSame('12345678901', $input->cpf());
        self::assertSame('TERM-1', $input->certificateTermNumber());
        self::assertSame([1, '2'], $input->vaccineIds);
        self::assertSame([3, '4'], RegisterStudentInput::extractVaccineIds(['vaccine_id' => [3, '4', null]]));
        self::assertSame([], RegisterStudentInput::extractVaccineIds(null));
        self::assertSame([], RegisterStudentInput::extractVaccineIds(['vaccine_id' => 'invalid']));

        $emptyInput = RegisterStudentInput::fromArray(
            identification: [],
            documentsAndAddress: ['cpf' => '', 'civil_certification_term_number' => ''],
            restrictions: [],
            disorder: [],
            enrollment: null,
            rawVaccineIds: [],
            today: '2026-04-15',
            lastChange: '2026-04-15 10:00:00',
        );
        self::assertNull($emptyInput->cpf());
        self::assertNull($emptyInput->certificateTermNumber());
    }

    public function testReturnsDuplicateCpfWithoutStartingTransactionOrLogging(): void
    {
        $repo = $this->createRepositoryDouble(cpfExists: true);
        $audit = $this->createAuditDouble();
        $transactions = new FakeTransactionManager();

        $service = new RegisterStudentService($repo, $audit, $transactions);
        $result = $service->handle($this->sampleInput(), $this->managerUser());

        self::assertSame(RegistrationOutcome::DuplicateCpf, $result->outcome);
        self::assertNull($result->studentId);
        self::assertSame('error', $result->flashType);
        self::assertSame(RegisterStudentService::FLASH_DUPLICATE_CPF, $result->flashMessage);
        self::assertFalse($result->errors->hasAny());
        self::assertSame(0, $transactions->calls);
        self::assertSame([], $audit->recorded);
    }

    public function testReturnsDuplicateCertificateWithoutStartingTransactionOrLogging(): void
    {
        $repo = $this->createRepositoryDouble(certificateExists: true);
        $audit = $this->createAuditDouble();
        $transactions = new FakeTransactionManager();

        $service = new RegisterStudentService($repo, $audit, $transactions);
        $result = $service->handle($this->sampleInput(), $this->managerUser());

        self::assertSame(RegistrationOutcome::DuplicateCertificate, $result->outcome);
        self::assertSame('error', $result->flashType);
        self::assertSame(RegisterStudentService::FLASH_DUPLICATE_CERTIFICATE, $result->flashMessage);
        self::assertSame(0, $transactions->calls);
        self::assertSame([], $audit->recorded);
    }

    public function testCreatesStudentInsideTransactionAndLogsOnlyAfterCommit(): void
    {
        $timeline = [];
        $persistence = new StudentRegistrationPersistenceResult(
            saved: true,
            studentId: 77,
            studentName: 'Maria Silva',
            errors: StudentRegistrationErrors::empty(),
        );
        $repo = $this->createRepositoryDouble(
            onSave: static function () use (&$timeline, $persistence): StudentRegistrationPersistenceResult {
                $timeline[] = 'save';

                return $persistence;
            },
        );
        $audit = $this->createAuditDouble(static function () use (&$timeline): void {
            $timeline[] = 'log';
        });
        $transactions = new FakeTransactionManager();

        $service = new RegisterStudentService($repo, $audit, $transactions);
        $result = $service->handle($this->sampleInput(), $this->managerUser());

        self::assertSame(RegistrationOutcome::Created, $result->outcome);
        self::assertSame(77, $result->studentId);
        self::assertSame('Maria Silva', $result->studentName);
        self::assertSame('success', $result->flashType);
        self::assertSame('O Cadastro de Maria Silva foi criado com sucesso!', $result->flashMessage);
        self::assertSame(1, $transactions->calls);
        self::assertSame(1, $transactions->completed);
        self::assertSame(0, $transactions->failed);
        self::assertSame(['save', 'log'], $timeline);
        self::assertSame([
            ['reference' => 'student', 'referenceId' => 77, 'crud' => 'C', 'info' => 'Maria Silva'],
        ], $audit->recorded);
    }

    public function testReturnsValidationErrorsWithoutLogging(): void
    {
        $errors = new StudentRegistrationErrors(
            identification: ['name' => ['Nome é obrigatório.']],
        );
        self::assertTrue($errors->hasAny());

        $persistence = new StudentRegistrationPersistenceResult(
            saved: false,
            studentId: null,
            studentName: '',
            errors: $errors,
        );
        $repo = $this->createRepositoryDouble(
            onSave: static fn (): StudentRegistrationPersistenceResult => $persistence,
        );
        $audit = $this->createAuditDouble();
        $transactions = new FakeTransactionManager();

        $service = new RegisterStudentService($repo, $audit, $transactions);
        $result = $service->handle($this->sampleInput(), $this->managerUser());

        self::assertSame(RegistrationOutcome::ValidationFailed, $result->outcome);
        self::assertNull($result->flashType);
        self::assertNull($result->flashMessage);
        self::assertSame($errors, $result->errors);
        self::assertSame(1, $transactions->calls);
        self::assertSame(0, $transactions->completed);
        self::assertSame(1, $transactions->failed);
        self::assertSame([], $audit->recorded);
    }

    public function testAbortedExceptionTriggersTransactionRollbackAndReturnsValidationFailed(): void
    {
        $errors = new StudentRegistrationErrors(
            enrollment: ['status' => ['Situação da matrícula deve ser um número.']],
        );
        $persistence = new StudentRegistrationPersistenceResult(
            saved: false,
            studentId: 88,
            studentName: 'Aluno Parcial',
            errors: $errors,
        );
        $repo = $this->createRepositoryDouble(
            onSave: static fn (): StudentRegistrationPersistenceResult => throw new RegisterStudentAbortedException($persistence),
        );
        $audit = $this->createAuditDouble();
        $transactions = new FakeTransactionManager();

        $service = new RegisterStudentService($repo, $audit, $transactions);
        $result = $service->handle($this->sampleInput(), $this->managerUser());

        self::assertSame(RegistrationOutcome::ValidationFailed, $result->outcome);
        self::assertSame(1, $transactions->calls);
        self::assertSame(0, $transactions->completed);
        self::assertSame(1, $transactions->failed);
        self::assertSame([], $audit->recorded);
    }

    public function testUnexpectedExceptionRollsBackTransactionWithoutLogging(): void
    {
        $repo = $this->createRepositoryDouble(
            onSave: static fn (): StudentRegistrationPersistenceResult => throw new RuntimeException('DB offline'),
        );
        $audit = $this->createAuditDouble();
        $transactions = new FakeTransactionManager();

        $service = new RegisterStudentService($repo, $audit, $transactions);

        try {
            $service->handle($this->sampleInput(), $this->managerUser());
            self::fail('Esperava RuntimeException.');
        } catch (RuntimeException $e) {
            self::assertSame('DB offline', $e->getMessage());
            self::assertSame(1, $transactions->calls);
            self::assertSame(0, $transactions->completed);
            self::assertSame(1, $transactions->failed);
            self::assertSame([], $audit->recorded);
        }
    }

    private function sampleInput(): RegisterStudentInput
    {
        return RegisterStudentInput::fromArray(
            identification: ['name' => 'Maria Silva'],
            documentsAndAddress: ['cpf' => '12345678901', 'civil_certification_term_number' => '9999'],
            restrictions: [],
            disorder: [],
            enrollment: null,
            rawVaccineIds: [],
            today: '2026-04-15',
            lastChange: '2026-04-15 10:00:00',
        );
    }

    /**
     * @param (callable(): StudentRegistrationPersistenceResult)|null $onSave
     */
    private function createRepositoryDouble(
        bool $cpfExists = false,
        bool $certificateExists = false,
        ?callable $onSave = null,
    ): StudentRegistrationRepository {
        return new class ($cpfExists, $certificateExists, $onSave) extends StudentRegistrationRepository {
            /** @var (callable(): StudentRegistrationPersistenceResult)|null */
            private $onSave;

            /**
             * @param (callable(): StudentRegistrationPersistenceResult)|null $onSave
             */
            public function __construct(
                private readonly bool $cpfExistsValue,
                private readonly bool $certificateExistsValue,
                ?callable $onSave,
            ) {
                $this->onSave = $onSave;
            }

            public function cpfExists(string $cpf): bool
            {
                return $this->cpfExistsValue;
            }

            public function certificateTermExists(string $termNumber): bool
            {
                return $this->certificateExistsValue;
            }

            public function saveStudent(
                array $identification,
                array $documentsAndAddress,
                array $restrictions,
                array $disorder,
                ?array $enrollment,
                array $vaccineIds,
                string $today,
                string $lastChange,
                bool $rollbackOnFailure = false,
            ): StudentRegistrationPersistenceResult {
                if ($this->onSave !== null) {
                    return ($this->onSave)();
                }

                return new StudentRegistrationPersistenceResult(
                    saved: false,
                    studentId: null,
                    studentName: null,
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
