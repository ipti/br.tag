<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Domain\EnrollmentBatchPolicy;
use Tag\Classroom\Infrastructure\Yii\EnrollmentBatchRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

use function array_keys;

/**
 * Lotes de matrícula da turma (tipo de matrícula e situação na série, etapa e situação, transporte e rematrícula),
 * extraídos de `DefaultController::actionBatchupdate`, `actionBatchUpdateTotal`, `actionBatchUpdateTransport` e
 * `actionBatchupdatEnrollment` (R4-CLASSROOM-14).
 *
 * Valida TUDO antes de gravar a primeira linha (`EnrollmentBatchPolicy`: 404, 403 e 400, nessa ordem) e grava o lote
 * dentro de `TransactionManager::transactional`: se uma gravação falhar no meio, nenhuma linha do lote fica gravada
 * (decisão do usuário em 2026-12-11, issue #1459; o legado gravava em laço, sem transação).
 *
 * Os lotes não gravam log de auditoria (como o legado).
 */
final class BatchUpdateEnrollmentsService
{
    public function __construct(
        private readonly EnrollmentBatchRepository $enrollments,
        private readonly TransactionManager $transactions,
    ) {
    }

    /**
     * @throws NotFoundException         a turma não é da escola da sessão, ou alguma matrícula não existe
     * @throws AccessDeniedException     alguma matrícula não é da turma
     * @throws ValidationFailedException algum valor está fora das opções do lote
     * @throws BusinessRuleException     a gravação de uma matrícula foi recusada (o lote inteiro é desfeito)
     */
    public function handle(BatchUpdateEnrollmentsInput $input, UserContext $user): BatchUpdateEnrollmentsResult
    {
        // A action já carregou a turma da escola da sessão (404 para outra escola); conferir de novo aqui é a defesa do
        // service, que não confia em quem o chama (SEC-2).
        $school = $this->enrollments->schoolOfClassroom($input->classroomId);
        if ($school === null || $school !== (string) $user->school) {
            throw new NotFoundException('Turma não encontrada.');
        }

        if ($input->fieldsByEnrollment === []) {
            return new BatchUpdateEnrollmentsResult([]);
        }

        $classroomByEnrollment = $this->enrollments->classroomsOf(array_keys($input->fieldsByEnrollment), $school);
        EnrollmentBatchPolicy::verify($input->kind, $input->classroomId, $input->fieldsByEnrollment, $classroomByEnrollment);

        $updated = $this->transactions->transactional(function () use ($input): array {
            $ids = [];
            foreach ($input->fieldsByEnrollment as $enrollmentId => $fields) {
                if (!$this->enrollments->update($enrollmentId, $input->kind->valuesToWrite($fields))) {
                    throw new BusinessRuleException('A matrícula ' . $enrollmentId . ' não pôde ser gravada.');
                }
                $ids[] = $enrollmentId;
            }

            return $ids;
        });

        return new BatchUpdateEnrollmentsResult($updated);
    }
}
