<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Exception;
use Tag\Classroom\Domain\ClassroomDeletionPolicy;
use Tag\Classroom\Infrastructure\Yii\ClassroomDeletionRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;

/**
 * Exclusão de turma (`classroom/default/delete`), extraída de `DefaultController::actionDelete` (R4-CLASSROOM-12).
 *
 * Dentro de uma transação:
 * - recusa informando todos os impedimentos (matrículas e/ou professores vinculados, #1454);
 * - apaga os registros de AEE vinculados, registra auditoria e informa na resposta quando houver remoção (#1453);
 * - apaga os vínculos em `classroom_vs_grade_rules` antes de apagar a turma (#1451);
 * - grava o log `D` da turma;
 * - em erro de banco/inesperado, desfaz a transação e devolve mensagem amigável ao usuário preservando o detalhe em `errorDetail` para log (#1452).
 */
final class DeleteClassroomService
{
    private const string FAILURE_MESSAGE = 'Falha ao excluir a turma.';

    public function __construct(
        private readonly ClassroomDeletionRepository $classrooms,
        private readonly TransactionManager $transactions,
        private readonly ClassroomAuditLog $auditLog,
    ) {
    }

    /**
     * @throws NotFoundException a turma não existe ou não é da escola da sessão
     */
    public function handle(DeleteClassroomInput $input, UserContext $user): DeleteClassroomResult
    {
        $classroom = $this->classrooms->find($input->classroomId);
        if ($classroom === null || (string) $classroom['school'] !== (string) $user->school) {
            // A resposta não revela que a turma de outra escola existe (SEC-2).
            throw new NotFoundException('Turma não encontrada.');
        }

        $deletedAeeCount = 0;

        try {
            $this->transactions->transactional(
                function () use ($input, $classroom, &$deletedAeeCount): void {
                    $refusal = ClassroomDeletionPolicy::refusal(
                        $this->classrooms->countEnrollments($input->classroomId),
                        $this->classrooms->countTeachingAssignments($input->classroomId),
                    );
                    if ($refusal !== null) {
                        throw new BusinessRuleException($refusal);
                    }

                    $deletedAeeCount = $this->classrooms->deleteAeeRecords($input->classroomId);
                    $this->classrooms->deleteGradeRules($input->classroomId);

                    if (!$this->classrooms->delete($input->classroomId)) {
                        throw new BusinessRuleException(self::FAILURE_MESSAGE);
                    }

                    if ($deletedAeeCount > 0) {
                        $this->auditLog->aeeRecordsDeleted($input->classroomId, $classroom['name'], $deletedAeeCount);
                    }

                    $this->auditLog->deleted($input->classroomId, $classroom['name']);
                },
            );
        } catch (BusinessRuleException $exception) {
            return DeleteClassroomResult::failed($exception->getMessage());
        } catch (Exception $exception) {
            return DeleteClassroomResult::failed(self::FAILURE_MESSAGE, $exception->getMessage());
        }

        return DeleteClassroomResult::deleted($deletedAeeCount);
    }
}
