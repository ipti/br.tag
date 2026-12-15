<?php

declare(strict_types=1);

namespace Tag\Student\Infrastructure\Yii\Health;

use CDbConnection;
use IAuthManager;
use StudentDisorder;
use StudentDisorderHistory;
use StudentFoodAllergy;
use StudentIdentification;
use StudentImc;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Domain\Health\ImcClassifier;
use Tag\Student\Domain\Health\StudentHealthErrors;
use Tag\Student\Domain\Health\StudentHealthPersistenceResult;
use Tag\Student\Domain\Health\StudentImcSummary;
use Throwable;
use Yii;

use function array_intersect;
use function array_key_exists;
use function array_keys;
use function is_array;
use function is_scalar;
use function is_string;
use function number_format;
use function trim;

/**
 * Repositorio concreto (nao final, para duble em testes) do acompanhamento de saude
 * (IMC, classificacao, historico de transtornos e alergias alimentares) sobre ActiveRecord Yii 1.1.
 *
 * Devolve apenas escalares e DTOs `readonly`; nenhum ActiveRecord vaza para `Application` ou `Domain`.
 */
class StudentHealthRepository
{
    public function assertScopedStudentExists(int $studentId, UserContext $user): void
    {
        $this->loadScopedStudent($studentId, $user);
    }

    /**
     * @param array<string, mixed> $imcAttributes
     * @param array<string, mixed> $disorderAttributes
     * @param array<string, mixed> $identificationAttributes
     * @param list<string>         $foodAllergyTypes
     */
    public function createImc(
        int $studentId,
        array $imcAttributes,
        array $disorderAttributes,
        array $identificationAttributes,
        array $foodAllergyTypes,
        string $foodAllergyOther,
        string $today,
    ): StudentHealthPersistenceResult {
        $this->ensureImcModelLoaded();

        $modelStudentIdentification = StudentIdentification::model()->findByPk($studentId);
        if (!$modelStudentIdentification instanceof StudentIdentification) {
            throw new NotFoundException('Estudante não encontrado.');
        }

        $model = new StudentImc();
        $modelStudentDisorder = StudentDisorder::model()->findByAttributes(['student_fk' => $studentId]);
        if (!$modelStudentDisorder instanceof StudentDisorder) {
            $modelStudentDisorder = new StudentDisorder();
            $modelStudentDisorder->setAttribute('student_fk', $studentId);
        }

        $model->attributes = $imcAttributes;
        $model->setAttribute('student_fk', $studentId);

        $classification = $this->classifyForStudent($model, $modelStudentIdentification, $today);
        $model->setAttribute('student_imc_classification_fk', $classification);

        $modelStudentDisorder->attributes = $disorderAttributes;
        $modelStudentIdentification->attributes = $identificationAttributes;

        if (
            array_key_exists('deficiency_type_autism', $identificationAttributes)
            && is_scalar($identificationAttributes['deficiency_type_autism'])
            && (int) $identificationAttributes['deficiency_type_autism'] === 1
        ) {
            $modelStudentIdentification->setAttribute('deficiency', 1);
        }

        $disorderHistory = new StudentDisorderHistory();
        $disorderHistory->setAttribute('student_fk', $studentId);
        $disorderHistory->setAttribute('student_disorder_fk', $modelStudentDisorder->getAttribute('id'));
        $disorderHistory->attributes = $disorderAttributes;

        $isValid = $model->validate();
        $isValid = $modelStudentDisorder->validate() && $isValid;
        $isValid = $modelStudentIdentification->validate() && $isValid;
        $isValid = $disorderHistory->validate() && $isValid;

        if (!$isValid) {
            return new StudentHealthPersistenceResult(
                saved: false,
                imcId: null,
                studentId: $studentId,
                errors: new StudentHealthErrors(
                    imc: $this->normalizeModelErrors($model->getErrors()),
                    disorder: $this->normalizeModelErrors($modelStudentDisorder->getErrors()),
                    identification: $this->normalizeModelErrors($modelStudentIdentification->getErrors()),
                    disorderHistory: $this->normalizeModelErrors($disorderHistory->getErrors()),
                ),
            );
        }

        $db = Yii::app()->getDb();
        $supportsNestedTx = $db::class !== CDbConnection::class;
        $innerTransaction = $supportsNestedTx ? $db->beginTransaction() : null;
        $useSavepoint = !$supportsNestedTx && $this->hasActiveTransaction();
        if ($useSavepoint) {
            $db->createCommand('SAVEPOINT r4_student_imc_create')->execute();
        }

        try {
            $model->save(false);
            $modelStudentDisorder->save(false);
            $modelStudentIdentification->save(false);
            $imcId = $this->intAttr($model->getAttribute('id'));
            $disorderHistory->setAttribute('student_imc_fk', $imcId);
            $disorderHistory->save(false);
            $this->syncFoodAllergies(
                $studentId,
                $this->boolAttr($modelStudentDisorder->getAttribute('food_allergies')),
                $foodAllergyTypes,
                $foodAllergyOther,
            );

            if ($innerTransaction !== null) {
                $innerTransaction->commit();
            } elseif ($useSavepoint) {
                $db->createCommand('RELEASE SAVEPOINT r4_student_imc_create')->execute();
            }

            return new StudentHealthPersistenceResult(
                saved: true,
                imcId: $imcId,
                studentId: $studentId,
                errors: StudentHealthErrors::empty(),
            );
        } catch (Throwable $exception) {
            if ($innerTransaction !== null) {
                try {
                    $innerTransaction->rollback();
                } catch (Throwable) {
                    // Preserva a excecao original.
                }
            } elseif ($useSavepoint) {
                try {
                    $db->createCommand('ROLLBACK TO SAVEPOINT r4_student_imc_create')->execute();
                    $db->createCommand('RELEASE SAVEPOINT r4_student_imc_create')->execute();
                } catch (Throwable) {
                    // Preserva a excecao original.
                }
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed>      $imcAttributes
     * @param array<string, mixed>|null $disorderHistoryAttributes
     * @param array<string, mixed>|null $identificationAttributes
     * @param list<string>              $foodAllergyTypes
     */
    public function updateImc(
        int $imcId,
        array $imcAttributes,
        ?array $disorderHistoryAttributes,
        ?array $identificationAttributes,
        array $foodAllergyTypes,
        string $foodAllergyOther,
        string $today,
        UserContext $user,
        bool $rollbackOnFailure = false,
    ): StudentHealthPersistenceResult {
        $this->ensureImcModelLoaded();

        $model = StudentImc::model()->findByPk($imcId);
        if (!$model instanceof StudentImc) {
            throw new NotFoundException('The requested page does not exist.');
        }

        $studentId = $this->intAttr($model->getAttribute('student_fk'));
        $modelStudentIdentification = $this->loadScopedStudent($studentId, $user);

        $modelStudentDisorderHistory = StudentDisorderHistory::model()->findByAttributes([
            'student_fk' => $studentId,
            'student_imc_fk' => $imcId,
        ]);
        if (!$modelStudentDisorderHistory instanceof StudentDisorderHistory) {
            $modelStudentDisorderHistory = new StudentDisorderHistory();
            $modelStudentDisorderHistory->setAttribute('student_fk', $studentId);
            $modelStudentDisorderHistory->setAttribute('student_imc_fk', $imcId);
        }

        $createdAt = $model->getAttribute('created_at');
        $model->attributes = $imcAttributes;
        $model->setAttribute('created_at', $createdAt);

        $classification = $this->classifyForStudent($model, $modelStudentIdentification, $today);
        $model->setAttribute('student_imc_classification_fk', $classification);

        $modelStudentDisorder = null;
        if ($disorderHistoryAttributes !== null) {
            $modelStudentDisorderHistory->attributes = $disorderHistoryAttributes;

            $modelStudentDisorder = StudentDisorder::model()->findByAttributes(['student_fk' => $studentId]);
            if (!$modelStudentDisorder instanceof StudentDisorder) {
                $modelStudentDisorder = new StudentDisorder();
                $modelStudentDisorder->setAttribute('student_fk', $studentId);
            }
            $modelStudentDisorder->attributes = $disorderHistoryAttributes;
        }

        if ($identificationAttributes !== null) {
            $modelStudentIdentification->attributes = $identificationAttributes;
            if (
                array_key_exists('deficiency_type_autism', $identificationAttributes)
                && is_scalar($identificationAttributes['deficiency_type_autism'])
                && (int) $identificationAttributes['deficiency_type_autism'] === 1
            ) {
                $modelStudentIdentification->setAttribute('deficiency', 1);
            }
        }

        $useSavepoint = $rollbackOnFailure && $this->hasActiveTransaction();
        if ($useSavepoint) {
            Yii::app()->getDb()->createCommand('SAVEPOINT r4_student_imc_update')->execute();
        }

        try {
            $saved = $model->save()
                && $modelStudentDisorderHistory->save()
                && ($modelStudentDisorder === null || $modelStudentDisorder->save())
                && $modelStudentIdentification->save();

            if ($saved) {
                $this->syncFoodAllergies(
                    $studentId,
                    $this->boolAttr($modelStudentDisorderHistory->getAttribute('food_allergies')),
                    $foodAllergyTypes,
                    $foodAllergyOther,
                );
            }

            if ($useSavepoint) {
                if (!$saved) {
                    Yii::app()->getDb()->createCommand('ROLLBACK TO SAVEPOINT r4_student_imc_update')->execute();
                }
                Yii::app()->getDb()->createCommand('RELEASE SAVEPOINT r4_student_imc_update')->execute();
            }

            if ($saved) {
                return new StudentHealthPersistenceResult(
                    saved: true,
                    imcId: $imcId,
                    studentId: $studentId,
                    errors: StudentHealthErrors::empty(),
                );
            }

            return new StudentHealthPersistenceResult(
                saved: false,
                imcId: $imcId,
                studentId: $studentId,
                errors: new StudentHealthErrors(
                    imc: $this->normalizeModelErrors($model->getErrors()),
                    disorder: $modelStudentDisorder !== null
                        ? $this->normalizeModelErrors($modelStudentDisorder->getErrors())
                        : [],
                    identification: $this->normalizeModelErrors($modelStudentIdentification->getErrors()),
                    disorderHistory: $this->normalizeModelErrors($modelStudentDisorderHistory->getErrors()),
                ),
            );
        } catch (Throwable $exception) {
            if ($useSavepoint) {
                try {
                    Yii::app()->getDb()->createCommand('ROLLBACK TO SAVEPOINT r4_student_imc_update')->execute();
                    Yii::app()->getDb()->createCommand('RELEASE SAVEPOINT r4_student_imc_update')->execute();
                } catch (Throwable) {
                    // Preserva a excecao original.
                }
            }

            throw $exception;
        }
    }

    public function deleteImc(int $imcId, UserContext $user): int
    {
        $this->ensureImcModelLoaded();

        $model = StudentImc::model()->findByPk($imcId);
        if (!$model instanceof StudentImc) {
            throw new NotFoundException('The requested page does not exist.');
        }

        $studentId = $this->intAttr($model->getAttribute('student_fk'));
        $this->loadScopedStudent($studentId, $user);

        $model->delete();

        return $studentId;
    }

    public function getImcSummary(int $studentId, UserContext $user): StudentImcSummary
    {
        $this->ensureImcModelLoaded();
        $this->loadScopedStudent($studentId, $user);

        $highestModel = StudentImc::model()->find([
            'condition' => 'student_fk = :student_fk',
            'params' => [':student_fk' => $studentId],
            'order' => 'imc DESC',
            'limit' => 1,
        ]);
        $lowestModel = StudentImc::model()->find([
            'condition' => 'student_fk = :student_fk',
            'params' => [':student_fk' => $studentId],
            'order' => 'imc ASC',
            'limit' => 1,
        ]);

        if (!$highestModel instanceof StudentImc || !$lowestModel instanceof StudentImc) {
            return new StudentImcSummary(highest: null, lowest: null, variationRate: null);
        }

        $highest = $this->floatAttr($highestModel->getAttribute('IMC'));
        $lowest = $this->floatAttr($lowestModel->getAttribute('IMC'));
        $variationRate = null;
        if ($lowest !== 0.0) {
            $variationRate = number_format((($highest - $lowest) / $lowest) * 100.0, 2);
        }

        return new StudentImcSummary(
            highest: $highest,
            lowest: $lowest,
            variationRate: $variationRate,
        );
    }

    private function classifyForStudent(
        StudentImc $model,
        StudentIdentification $student,
        string $today,
    ): int {
        $imcValue = $this->floatAttr($model->getAttribute('IMC'));
        $birthday = $this->stringAttr($student->getAttribute('birthday'));
        $sex = $this->stringAttr($student->getAttribute('sex'));
        $ageYears = ImcClassifier::calculateAgeYears($birthday, $today);

        return ImcClassifier::classify($imcValue, $ageYears, $sex);
    }

    /**
     * @param list<string> $postedTypes
     */
    private function syncFoodAllergies(
        int $studentId,
        bool $foodAllergiesEnabled,
        array $postedTypes,
        string $rawOtherDescription,
    ): void {
        StudentFoodAllergy::model()->deleteAll('student_fk = :student_fk', [':student_fk' => $studentId]);

        if (!$foodAllergiesEnabled) {
            return;
        }

        $otherDescription = trim($rawOtherDescription);
        $validTypes = array_keys(StudentFoodAllergy::typeLabels());

        foreach (array_intersect($postedTypes, $validTypes) as $type) {
            if ($type === StudentFoodAllergy::TYPE_OTHER && $otherDescription === '') {
                continue;
            }

            $allergy = new StudentFoodAllergy();
            $allergy->setAttribute('student_fk', $studentId);
            $allergy->setAttribute('allergy_type', $type);
            $allergy->setAttribute('description', $type === StudentFoodAllergy::TYPE_OTHER ? $otherDescription : null);
            $allergy->save(false);
        }
    }

    /**
     * Garante o carregamento explicito de `StudentIMC.php` em sistemas case-sensitive (Linux),
     * onde o arquivo tem sufixo `IMC` mas a classe declarada e `StudentImc`.
     */
    private function ensureImcModelLoaded(): void
    {
        Yii::import('application.modules.student.models.StudentIMC', true);
    }

    private function loadScopedStudent(int $studentId, UserContext $user): StudentIdentification
    {
        $student = StudentIdentification::model()->findByPk($studentId);
        if (!$student instanceof StudentIdentification) {
            throw new NotFoundException('Estudante não encontrado.');
        }

        if (!$this->canAccessAllSchools($user)) {
            $studentSchool = $this->stringAttr($student->getAttribute('school_inep_id_fk'));
            if ($studentSchool !== (string) $user->school) {
                throw new NotFoundException('Estudante não encontrado.');
            }
        }

        return $student;
    }

    private function hasActiveTransaction(): bool
    {
        return $this->isNotNull(Yii::app()->getDb()->getCurrentTransaction());
    }

    private function isNotNull(mixed $value): bool
    {
        return $value !== null;
    }

    private function canAccessAllSchools(UserContext $user): bool
    {
        if ($user->hasRole('admin') || $user->hasRole('superuser')) {
            return true;
        }

        if ($user->userId <= 0) {
            return false;
        }

        $authManager = Yii::app()->getComponent('authManager');
        if (!$authManager instanceof IAuthManager) {
            return false;
        }

        return $authManager->checkAccess('admin', $user->userId)
            || $authManager->checkAccess('superuser', $user->userId);
    }

    /**
     * @param array<mixed, mixed> $rawErrors
     *
     * @return array<string, list<string>>
     */
    private function normalizeModelErrors(array $rawErrors): array
    {
        $normalized = [];
        foreach ($rawErrors as $field => $messages) {
            if (!is_string($field) || !is_array($messages)) {
                continue;
            }
            $fieldMessages = [];
            foreach ($messages as $message) {
                if (is_string($message)) {
                    $fieldMessages[] = $message;
                }
            }
            if ($fieldMessages !== []) {
                $normalized[$field] = $fieldMessages;
            }
        }

        return $normalized;
    }

    private function intAttr(mixed $value): int
    {
        return is_scalar($value) ? (int) $value : 0;
    }

    private function floatAttr(mixed $value): float
    {
        return is_scalar($value) ? (float) $value : 0.0;
    }

    private function boolAttr(mixed $value): bool
    {
        return is_scalar($value) && (bool) $value;
    }

    private function stringAttr(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
