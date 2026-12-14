<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Exception;
use Tag\Classroom\Domain\ClassroomDeletionPolicy;
use Tag\Classroom\Infrastructure\Yii\ClassroomDeletionRepository;
use Tag\Classroom\Infrastructure\Yii\YiiClassroomAuditLog;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;

/**
 * Exclusão de turma (`classroom/default/delete`), extraída de `DefaultController::actionDelete` (R4-CLASSROOM-12).
 *
 * Não muda o comportamento: dentro de uma transação, recusa se houver matrículas e depois se houver professores
 * vinculados, apaga os registros de AEE da turma, apaga a turma e grava o log `D`. Qualquer falha desfaz a transação e
 * devolve `valid = false` com a mensagem da exceção, como o legado (inclusive a mensagem crua do banco).
 *
 * Preservado de propósito, mesmo parecendo defeito (não corrigido aqui):
 * - turma com regra de nota não é excluída: a FK de `classroom_vs_grade_rules` não tem cascata e o serviço não apaga o
 *   vínculo (issue #1451); a mensagem crua do MySQL vai no resultado (issue #1452);
 * - os registros de AEE da turma são apagados sem aviso e sem log (issue #1453);
 * - só o primeiro impedimento é informado (issue #1454, `ClassroomDeletionPolicy`).
 */
final class DeleteClassroomService
{
    private const string FAILURE_MESSAGE = 'Falha ao excluir a turma.';

    private readonly ClassroomAuditLog $auditLog;

    public function __construct(
        private readonly ClassroomDeletionRepository $classrooms,
        private readonly TransactionManager $transactions,
        ?ClassroomAuditLog $auditLog = null,
    ) {
        // Parâmetro opcional de propósito (como nos services de criar e atualizar): o autowiring do PHP-DI não resolve
        // interface sem definição no `ContainerFactory` (arquivo do núcleo Shared). Issue #1499 trata o contrato.
        $this->auditLog = $auditLog ?? new YiiClassroomAuditLog();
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

        try {
            $this->transactions->transactional(
                function () use ($input, $classroom): void {
                    $refusal = ClassroomDeletionPolicy::refusal(
                        $this->classrooms->countEnrollments($input->classroomId),
                        $this->classrooms->countTeachingAssignments($input->classroomId),
                    );
                    if ($refusal !== null) {
                        throw new BusinessRuleException($refusal);
                    }

                    $this->classrooms->deleteAeeRecords($input->classroomId);

                    if (!$this->classrooms->delete($input->classroomId)) {
                        throw new BusinessRuleException(self::FAILURE_MESSAGE);
                    }

                    $this->auditLog->deleted($input->classroomId, $classroom['name']);
                },
            );
        } catch (Exception $exception) {
            // Como o legado (`catch (Exception)`): a transação já foi desfeita e o usuário recebe a mensagem da exceção,
            // a da regra ou a do banco. Nunca responde sucesso; quem chama registra o erro no log da aplicação.
            return DeleteClassroomResult::failed($exception->getMessage());
        }

        return DeleteClassroomResult::deleted();
    }
}
