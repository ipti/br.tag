<?php

declare(strict_types=1);

namespace Tag\Student\Application\Deletion;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Student\Domain\Deletion\StudentDeletionOutcome;
use Tag\Student\Infrastructure\Yii\Deletion\StudentDeletionRepository;
use Throwable;

final class DeleteStudentService
{
    public const FLASH_SUCCESS = 'Aluno excluído com sucesso!';
    public const FLASH_ERROR = "Esse aluno não pode ser excluído,\n                    pois existem dados de frequência, notas ou matrículadas vinculadas a ele!";

    /**
     * Passo 7 do R4-STUDENT-17: mantido falso no commit 1 (paridade 100% com o golden master legado)
     * e ativado em commit dedicado citando a aprovacao da pergunta 6 do epico.
     */
    private readonly bool $rollbackOnFailure;

    public function __construct(
        private readonly StudentDeletionRepository $repository,
        private readonly TransactionManager $transactions,
        bool $rollbackOnFailure = false,
    ) {
        $this->rollbackOnFailure = $rollbackOnFailure;
    }

    public function handle(DeleteStudentInput $input, UserContext $user): DeleteStudentResult
    {
        // Valida existencia e escopo do aluno antes do try/catch (preserva 404 fora do catch legado).
        $this->repository->assertScopedStudentExists($input->studentId, $user);

        try {
            $this->transactions->transactional(
                function () use ($input): void {
                    $ok = $this->repository->deleteStudentCascade(
                        studentId: $input->studentId,
                        rollbackOnFailure: $this->rollbackOnFailure,
                    );

                    if (!$ok) {
                        throw new DeleteStudentAbortedException();
                    }
                },
            );

            return new DeleteStudentResult(
                outcome: StudentDeletionOutcome::Deleted,
                flashType: 'success',
                flashMessage: self::FLASH_SUCCESS,
            );
        } catch (Throwable) {
            // Preserva comportamento legado (R4-STUDENT-07): qualquer falha de FK ou exclusao
            // devolve NotDeletable com flash de erro (sem gravar Log, como no legado).
        }

        return new DeleteStudentResult(
            outcome: StudentDeletionOutcome::NotDeletable,
            flashType: 'error',
            flashMessage: self::FLASH_ERROR,
        );
    }
}
