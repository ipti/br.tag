<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Student\Domain\Health\StudentHealthPersistenceResult;
use Tag\Student\Infrastructure\Yii\Health\StudentHealthRepository;

final class UpdateStudentImcService
{
    /**
     * Passo 7 do R4-STUDENT-18: mantido falso no commit 1 (paridade 100% com o golden master legado)
     * e ativado em commit dedicado citando a aprovacao da pergunta 6 do epico.
     */
    private readonly bool $rollbackOnFailure;

    public function __construct(
        private readonly StudentHealthRepository $repository,
        private readonly TransactionManager $transactions,
        bool $rollbackOnFailure = false,
    ) {
        $this->rollbackOnFailure = $rollbackOnFailure;
    }

    public function handle(UpdateStudentImcInput $input, UserContext $user): UpdateStudentImcResult
    {
        try {
            $persistence = $this->transactions->transactional(
                function () use ($input, $user): StudentHealthPersistenceResult {
                    $result = $this->repository->updateImc(
                        imcId: $input->imcId,
                        imcAttributes: $input->imcAttributes,
                        disorderHistoryAttributes: $input->disorderHistoryAttributes,
                        identificationAttributes: $input->identificationAttributes,
                        foodAllergyTypes: $input->foodAllergyTypes,
                        foodAllergyOther: $input->foodAllergyOther,
                        today: $input->today,
                        user: $user,
                        rollbackOnFailure: $this->rollbackOnFailure,
                    );

                    if ($this->rollbackOnFailure && !$result->saved) {
                        throw new UpdateStudentImcAbortedException($result);
                    }

                    return $result;
                },
            );
        } catch (UpdateStudentImcAbortedException $aborted) {
            $persistence = $aborted->persistenceResult;
        }

        return new UpdateStudentImcResult(
            updated: $persistence->saved,
            imcId: $input->imcId,
            studentId: $persistence->studentId,
            errors: $persistence->errors,
        );
    }
}
