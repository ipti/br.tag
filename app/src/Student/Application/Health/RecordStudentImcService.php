<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Student\Domain\Health\StudentHealthErrors;
use Tag\Student\Domain\Health\StudentHealthPersistenceResult;
use Tag\Student\Infrastructure\Yii\Health\StudentHealthRepository;
use Throwable;

final class RecordStudentImcService
{
    public const FLASH_SUCCESS = 'Student IMC successfully created.';
    public const FLASH_ERROR = 'An error occurred while saving the data.';

    public function __construct(
        private readonly StudentHealthRepository $repository,
        private readonly TransactionManager $transactions,
    ) {
    }

    public function handle(RecordStudentImcInput $input, UserContext $user): RecordStudentImcResult
    {
        $this->repository->assertScopedStudentExists($input->studentId, $user);

        try {
            $persistence = $this->transactions->transactional(
                fn (): StudentHealthPersistenceResult => $this->repository->createImc(
                    studentId: $input->studentId,
                    imcAttributes: $input->imcAttributes,
                    disorderAttributes: $input->disorderAttributes,
                    identificationAttributes: $input->identificationAttributes,
                    foodAllergyTypes: $input->foodAllergyTypes,
                    foodAllergyOther: $input->foodAllergyOther,
                    today: $input->today,
                ),
            );
        } catch (Throwable $exception) {
            return new RecordStudentImcResult(
                created: false,
                imcId: null,
                studentId: $input->studentId,
                errors: StudentHealthErrors::empty(),
                flashType: 'error',
                flashMessage: self::FLASH_ERROR,
                logError: 'Erro ao salvar IMC: ' . $exception->getMessage(),
            );
        }

        if ($persistence->saved) {
            return new RecordStudentImcResult(
                created: true,
                imcId: $persistence->imcId,
                studentId: $persistence->studentId,
                errors: StudentHealthErrors::empty(),
                flashType: 'success',
                flashMessage: self::FLASH_SUCCESS,
                logError: null,
            );
        }

        return new RecordStudentImcResult(
            created: false,
            imcId: null,
            studentId: $persistence->studentId,
            errors: $persistence->errors,
            flashType: null,
            flashMessage: null,
            logError: null,
        );
    }
}
