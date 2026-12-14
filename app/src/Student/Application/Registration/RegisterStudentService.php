<?php

declare(strict_types=1);

namespace Tag\Student\Application\Registration;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Student\Domain\Registration\RegistrationOutcome;
use Tag\Student\Domain\Registration\StudentRegistrationErrors;
use Tag\Student\Domain\Registration\StudentRegistrationPersistenceResult;
use Tag\Student\Infrastructure\Yii\Registration\StudentRegistrationRepository;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;

final class RegisterStudentService
{
    public const FLASH_DUPLICATE_CPF = 'O CPF do responsável informado já está cadastrado';
    public const FLASH_DUPLICATE_CERTIFICATE = 'O Nº do Termo da Certidão informado já está cadastrado';

    /**
     * Passo 6 do R4-STUDENT-14: mantido falso no commit 1 (paridade 100% com o golden master legado)
     * e ativado em commit dedicado apos aprovacao da pergunta 6 do epico.
     */
    private readonly bool $rollbackOnFailure;

    public function __construct(
        private readonly StudentRegistrationRepository $repository,
        private readonly StudentAuditLog $auditLog,
        private readonly TransactionManager $transactions,
        bool $rollbackOnFailure = false,
    ) {
        $this->rollbackOnFailure = $rollbackOnFailure;
    }

    public function handle(RegisterStudentInput $input, UserContext $user): RegisterStudentResult
    {
        $cpf = $input->cpf();
        if ($cpf !== null && $this->repository->cpfExists($cpf)) {
            return new RegisterStudentResult(
                outcome: RegistrationOutcome::DuplicateCpf,
                studentId: null,
                studentName: null,
                errors: StudentRegistrationErrors::empty(),
                flashType: 'error',
                flashMessage: self::FLASH_DUPLICATE_CPF,
            );
        }

        $termNumber = $input->certificateTermNumber();
        if ($termNumber !== null && $this->repository->certificateTermExists($termNumber)) {
            return new RegisterStudentResult(
                outcome: RegistrationOutcome::DuplicateCertificate,
                studentId: null,
                studentName: null,
                errors: StudentRegistrationErrors::empty(),
                flashType: 'error',
                flashMessage: self::FLASH_DUPLICATE_CERTIFICATE,
            );
        }

        try {
            $persistence = $this->transactions->transactional(
                function () use ($input): StudentRegistrationPersistenceResult {
                    $result = $this->repository->saveStudent(
                        identification: $input->identification,
                        documentsAndAddress: $input->documentsAndAddress,
                        restrictions: $input->restrictions,
                        disorder: $input->disorder,
                        enrollment: $input->enrollment,
                        vaccineIds: $input->vaccineIds,
                        today: $input->today,
                        lastChange: $input->lastChange,
                        rollbackOnFailure: $this->rollbackOnFailure,
                    );

                    if ($this->rollbackOnFailure && !$result->saved) {
                        throw new RegisterStudentAbortedException($result);
                    }

                    return $result;
                },
            );
        } catch (RegisterStudentAbortedException $aborted) {
            $persistence = $aborted->persistenceResult;
        }

        if ($persistence->saved && $persistence->studentId !== null) {
            $studentName = $persistence->studentName ?? '';
            $this->auditLog->record(
                'student',
                $persistence->studentId,
                'C',
                $studentName,
            );

            return new RegisterStudentResult(
                outcome: RegistrationOutcome::Created,
                studentId: $persistence->studentId,
                studentName: $studentName,
                errors: StudentRegistrationErrors::empty(),
                flashType: 'success',
                flashMessage: 'O Cadastro de ' . $studentName . ' foi criado com sucesso!',
            );
        }

        return new RegisterStudentResult(
            outcome: RegistrationOutcome::ValidationFailed,
            studentId: $persistence->studentId,
            studentName: $persistence->studentName,
            errors: $persistence->errors,
            flashType: null,
            flashMessage: null,
        );
    }
}
