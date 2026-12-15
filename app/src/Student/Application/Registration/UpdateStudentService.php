<?php

declare(strict_types=1);

namespace Tag\Student\Application\Registration;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Student\Domain\Registration\StudentRegistrationErrors;
use Tag\Student\Domain\Registration\StudentUpdatePersistenceResult;
use Tag\Student\Domain\Registration\UpdateStudentOutcome;
use Tag\Student\Infrastructure\Yii\Registration\StudentRegistrationRepository;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;

final class UpdateStudentService
{
    public const FLASH_DUPLICATE_CPF = 'Já existe um registro associado a este CPF de um aluno cadastrado!';
    public const FLASH_DUPLICATE_CERTIFICATE = RegisterStudentService::FLASH_DUPLICATE_CERTIFICATE;
    public const FLASH_DUPLICATE_ENROLLMENT = 'Aluno já está matriculado nessa turma.';

    /**
     * Passo 6 do R4-STUDENT-15: atomicidade transacional ativada conforme aprovacao da pergunta 6 do epico.
     */
    private readonly bool $rollbackOnFailure;

    public function __construct(
        private readonly StudentRegistrationRepository $repository,
        private readonly StudentAuditLog $auditLog,
        private readonly TransactionManager $transactions,
        bool $rollbackOnFailure = true,
    ) {
        $this->rollbackOnFailure = $rollbackOnFailure;
    }

    public function handle(UpdateStudentInput $input, UserContext $user): UpdateStudentResult
    {
        $oldCpf = $this->repository->findStudentCurrentCpf($input->studentId, $user);
        $newCpf = $input->newCpf();

        if ($oldCpf !== $newCpf && $newCpf !== '' && $this->repository->cpfExists($newCpf)) {
            return new UpdateStudentResult(
                outcome: UpdateStudentOutcome::DuplicateCpf,
                studentId: $input->studentId,
                studentName: '',
                errors: StudentRegistrationErrors::empty(),
                flashType: 'error',
                flashMessage: self::FLASH_DUPLICATE_CPF,
            );
        }

        $oldTerm = $this->repository->findStudentCurrentCertificateTerm($input->studentId, $user);
        $newTerm = $input->newCertificateTermNumber();

        if ($oldTerm !== $newTerm && $newTerm !== '' && $this->repository->certificateTermExists($newTerm)) {
            return new UpdateStudentResult(
                outcome: UpdateStudentOutcome::DuplicateCertificate,
                studentId: $input->studentId,
                studentName: '',
                errors: StudentRegistrationErrors::empty(),
                flashType: 'error',
                flashMessage: self::FLASH_DUPLICATE_CERTIFICATE,
            );
        }

        try {
            $persistence = $this->transactions->transactional(
                function () use ($input, $user): StudentUpdatePersistenceResult {
                    $result = $this->repository->updateStudent(
                        studentId: $input->studentId,
                        identification: $input->identification,
                        documentsAndAddress: $input->documentsAndAddress,
                        restrictions: $input->restrictions,
                        disorder: $input->disorder,
                        enrollment: $input->enrollment,
                        vaccineIds: $input->vaccineIds,
                        today: $input->today,
                        lastChange: $input->lastChange,
                        user: $user,
                        rollbackOnFailure: $this->rollbackOnFailure,
                    );

                    if ($this->rollbackOnFailure && $result->outcome !== UpdateStudentOutcome::Updated) {
                        throw new UpdateStudentAbortedException($result);
                    }

                    return $result;
                },
            );
        } catch (UpdateStudentAbortedException $aborted) {
            $persistence = $aborted->persistenceResult;
        }

        if ($persistence->outcome === UpdateStudentOutcome::Updated) {
            $this->auditLog->record(
                'student',
                $persistence->studentId,
                'U',
                $persistence->studentName,
            );

            return new UpdateStudentResult(
                outcome: UpdateStudentOutcome::Updated,
                studentId: $persistence->studentId,
                studentName: $persistence->studentName,
                errors: StudentRegistrationErrors::empty(),
                flashType: 'success',
                flashMessage: 'O Cadastro de ' . $persistence->studentName . ' foi alterado com sucesso!',
            );
        }

        if ($persistence->outcome === UpdateStudentOutcome::DuplicateEnrollment) {
            return new UpdateStudentResult(
                outcome: UpdateStudentOutcome::DuplicateEnrollment,
                studentId: $persistence->studentId,
                studentName: $persistence->studentName,
                errors: $persistence->errors,
                flashType: 'error',
                flashMessage: self::FLASH_DUPLICATE_ENROLLMENT,
            );
        }

        if ($persistence->outcome === UpdateStudentOutcome::EnrollmentFailed) {
            return new UpdateStudentResult(
                outcome: UpdateStudentOutcome::EnrollmentFailed,
                studentId: $persistence->studentId,
                studentName: $persistence->studentName,
                errors: $persistence->errors,
                flashType: 'error',
                flashMessage: 'Não foi possível realizar as modificações do aluno: ' . $persistence->studentName,
            );
        }

        return new UpdateStudentResult(
            outcome: UpdateStudentOutcome::ValidationFailed,
            studentId: $persistence->studentId,
            studentName: $persistence->studentName,
            errors: $persistence->errors,
            flashType: null,
            flashMessage: null,
        );
    }
}
