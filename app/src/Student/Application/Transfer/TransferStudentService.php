<?php

declare(strict_types=1);

namespace Tag\Student\Application\Transfer;

use Tag\Shared\Auth\UserContext;
use Tag\Student\Domain\Transfer\TransferOutcome;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;
use Tag\Student\Infrastructure\Yii\Transfer\TransferRepository;

final class TransferStudentService
{
    public const FLASH_ORIGIN_NOT_SELECTED = 'Selecione qual matrícula do aluno será transferida.';
    public const FLASH_SUCCESS = 'transferred enrollment';

    public function __construct(
        private readonly TransferRepository $repository,
        private readonly StudentAuditLog $auditLog,
    ) {
    }

    public function handle(TransferStudentInput $input, UserContext $user): TransferStudentResult
    {
        $persistence = $this->repository->transfer(
            studentId: $input->studentId,
            originEnrollmentId: $input->originEnrollmentId,
            targetSchoolInep: $input->targetSchoolInep,
            targetClassroomId: $input->targetClassroomId,
            transferDate: $input->transferDate,
            observation: $input->observation,
            today: $input->today,
            user: $user,
        );

        if ($persistence->outcome === TransferOutcome::OriginNotSelected) {
            return new TransferStudentResult(
                outcome: TransferOutcome::OriginNotSelected,
                studentId: $input->studentId,
                destinationEnrollmentId: null,
                destinationSaved: false,
                destinationReused: false,
                flashType: 'error',
                flashMessage: self::FLASH_ORIGIN_NOT_SELECTED,
            );
        }

        if ($persistence->outcome === TransferOutcome::ValidationFailed || !$persistence->destinationSaved) {
            return new TransferStudentResult(
                outcome: TransferOutcome::ValidationFailed,
                studentId: $input->studentId,
                destinationEnrollmentId: null,
                destinationSaved: false,
                destinationReused: $persistence->destinationReused,
                flashType: 'error',
                flashMessage: $persistence->errorMessage ?? 'Não foi possível concluir a transferência do aluno.',
            );
        }

        if ($persistence->originSaved && $persistence->originEnrollmentId !== null && $persistence->originLogInfo !== null) {
            $this->auditLog->record(
                'enrollment',
                $persistence->originEnrollmentId,
                'U',
                $persistence->originLogInfo,
            );
        }

        return new TransferStudentResult(
            outcome: TransferOutcome::Transferred,
            studentId: $input->studentId,
            destinationEnrollmentId: $persistence->destinationEnrollmentId,
            destinationSaved: $persistence->destinationSaved,
            destinationReused: $persistence->destinationReused,
            flashType: 'success',
            flashMessage: self::FLASH_SUCCESS,
        );
    }
}
