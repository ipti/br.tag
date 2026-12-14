<?php

declare(strict_types=1);

namespace Tag\Student\Infrastructure\Yii\Registration;

use StudentDisorder;
use StudentDocumentsAndAddress;
use StudentEnrollment;
use StudentIdentification;
use StudentRestrictions;
use StudentVaccine;
use Tag\Student\Domain\Registration\EnrollmentDatePolicy;
use Tag\Student\Domain\Registration\StudentRegistrationErrors;
use Tag\Student\Domain\Registration\StudentRegistrationPersistenceResult;
use Throwable;
use Yii;

use function array_key_exists;
use function count;
use function is_array;
use function is_scalar;
use function is_string;
use function trim;

/**
 * Repositorio concreto (nao final, para duble em testes) do cadastro de aluno sobre ActiveRecord Yii 1.1.
 *
 * Devolve apenas DTOs `readonly` e erros por model; nenhum ActiveRecord vaza para `Application` ou `Domain`.
 */
class StudentRegistrationRepository
{
    public function cpfExists(string $cpf): bool
    {
        return StudentDocumentsAndAddress::model()->find('cpf=:cpf', [':cpf' => $cpf]) !== null;
    }

    public function certificateTermExists(string $termNumber): bool
    {
        return StudentDocumentsAndAddress::model()->find(
            'civil_certification_term_number=:civil_certification_term_number',
            [':civil_certification_term_number' => $termNumber],
        ) !== null;
    }

    /**
     * Persiste ficha, documentos, restricoes, transtornos, matricula inline (opcional) e vacinas.
     *
     * Quando `$rollbackOnFailure` e verdadeiro e ja existe transacao ativa (ex.: `IntegrationTestCase`),
     * usa `SAVEPOINT` para desfazer escritas parciais sem comprometer a transacao externa.
     *
     * @param array<string, mixed>      $identification
     * @param array<string, mixed>      $documentsAndAddress
     * @param array<string, mixed>      $restrictions
     * @param array<string, mixed>      $disorder
     * @param array<string, mixed>|null $enrollment
     * @param list<int|string>          $vaccineIds
     */
    public function saveStudent(
        array $identification,
        array $documentsAndAddress,
        array $restrictions,
        array $disorder,
        ?array $enrollment,
        array $vaccineIds,
        string $today,
        string $lastChange,
        bool $rollbackOnFailure = false,
    ): StudentRegistrationPersistenceResult {
        $useSavepoint = $rollbackOnFailure && $this->hasActiveTransaction();
        if ($useSavepoint) {
            Yii::app()->getDb()->createCommand('SAVEPOINT r4_student_register')->execute();
        }

        try {
            $result = $this->executeSave(
                $identification,
                $documentsAndAddress,
                $restrictions,
                $disorder,
                $enrollment,
                $vaccineIds,
                $today,
                $lastChange,
            );

            if ($useSavepoint) {
                if (!$result->saved) {
                    Yii::app()->getDb()->createCommand('ROLLBACK TO SAVEPOINT r4_student_register')->execute();
                }
                Yii::app()->getDb()->createCommand('RELEASE SAVEPOINT r4_student_register')->execute();
            }

            return $result;
        } catch (Throwable $exception) {
            if ($useSavepoint) {
                try {
                    Yii::app()->getDb()->createCommand('ROLLBACK TO SAVEPOINT r4_student_register')->execute();
                    Yii::app()->getDb()->createCommand('RELEASE SAVEPOINT r4_student_register')->execute();
                } catch (Throwable) {
                    // Preserva a excecao original.
                }
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed>      $identification
     * @param array<string, mixed>      $documentsAndAddress
     * @param array<string, mixed>      $restrictions
     * @param array<string, mixed>      $disorder
     * @param array<string, mixed>|null $enrollment
     * @param list<int|string>          $vaccineIds
     */
    private function executeSave(
        array $identification,
        array $documentsAndAddress,
        array $restrictions,
        array $disorder,
        ?array $enrollment,
        array $vaccineIds,
        string $today,
        string $lastChange,
    ): StudentRegistrationPersistenceResult {
        $modelIdentification = new StudentIdentification();
        $modelIdentification->setAttribute('deficiency', 0);
        $modelDocuments = new StudentDocumentsAndAddress();
        $modelRestrictions = new StudentRestrictions();
        $modelDisorder = new StudentDisorder();
        $modelEnrollment = new StudentEnrollment();

        $modelIdentification->attributes = $identification;

        $idIndigenousPeople = array_key_exists('id_indigenous_people', $identification)
            ? $identification['id_indigenous_people']
            : null;
        $modelIdentification->setAttribute(
            'id_indigenous_people',
            $idIndigenousPeople === '' ? null : $idIndigenousPeople,
        );

        $modelDocuments->attributes = $documentsAndAddress;
        $modelRestrictions->attributes = $restrictions;
        $modelDisorder->attributes = $disorder;

        $trimmedName = trim($this->stringAttr($modelIdentification->getAttribute('name')));
        $modelIdentification->setAttribute('name', $trimmedName);

        // Preserva comportamento legado (R4-STUDENT-04): student_fk recebe inep_id no create.
        $modelDocuments->setAttribute('school_inep_id_fk', $modelIdentification->getAttribute('school_inep_id_fk'));
        $modelDocuments->setAttribute('student_fk', $modelIdentification->getAttribute('inep_id'));
        $modelIdentification->setAttribute('last_change', $lastChange);

        $saved = false;
        $studentId = null;

        if ($modelIdentification->validate() && $modelDocuments->validate() && $modelIdentification->save()) {
            $studentId = $this->intAttr($modelIdentification->getAttribute('id'));
            $modelDocuments->setAttribute('id', $studentId);
            $modelRestrictions->setAttribute('student_fk', $studentId);
            $modelDisorder->setAttribute('student_fk', $studentId);

            if (
                $modelDocuments->save()
                && $modelRestrictions->save()
                && $modelDisorder->save()
            ) {
                $saved = true;

                $rawClassroomFk = $enrollment !== null && array_key_exists('classroom_fk', $enrollment)
                    ? $enrollment['classroom_fk']
                    : null;
                if ($enrollment !== null && $rawClassroomFk !== null && $rawClassroomFk !== '' && $rawClassroomFk !== 0 && $rawClassroomFk !== '0') {
                    $modelEnrollment = new StudentEnrollment();
                    $modelEnrollment->attributes = $enrollment;
                    $modelEnrollment->setAttribute(
                        'school_inep_id_fk',
                        $modelIdentification->getAttribute('school_inep_id_fk'),
                    );
                    $modelEnrollment->setAttribute('student_fk', $studentId);
                    $modelEnrollment->setAttribute('create_date', $today);

                    $status = $this->stringAttr($modelEnrollment->getAttribute('status'));
                    $postedDate = $this->nullableStringAttr($modelEnrollment->getAttribute('enrollment_date'));
                    $modelEnrollment->setAttribute(
                        'enrollment_date',
                        EnrollmentDatePolicy::resolve($status, $postedDate, $today),
                    );
                    $modelEnrollment->setAttribute('daily_order', $modelEnrollment->getDailyOrder());

                    $saved = false;
                    if ($modelEnrollment->validate()) {
                        $saved = $modelEnrollment->save();
                    }
                }

                if (count($vaccineIds) > 0) {
                    StudentVaccine::model()->deleteAll('student_id = :id', [':id' => $studentId]);

                    foreach ($vaccineIds as $vaccineId) {
                        $studentVaccine = new StudentVaccine();
                        $studentVaccine->setAttribute('student_id', $studentId);
                        $studentVaccine->setAttribute('vaccine_id', $vaccineId);
                        $studentVaccine->save();
                    }
                }
            }
        }

        if ($saved) {
            return new StudentRegistrationPersistenceResult(
                saved: true,
                studentId: $studentId,
                studentName: $trimmedName,
                errors: StudentRegistrationErrors::empty(),
            );
        }

        return new StudentRegistrationPersistenceResult(
            saved: false,
            studentId: $studentId,
            studentName: $trimmedName,
            errors: new StudentRegistrationErrors(
                identification: $this->normalizeModelErrors($modelIdentification->getErrors()),
                documentsAndAddress: $this->normalizeModelErrors($modelDocuments->getErrors()),
                restrictions: $this->normalizeModelErrors($modelRestrictions->getErrors()),
                disorder: $this->normalizeModelErrors($modelDisorder->getErrors()),
                enrollment: $this->normalizeModelErrors($modelEnrollment->getErrors()),
            ),
        );
    }

    private function hasActiveTransaction(): bool
    {
        return $this->isNotNull(Yii::app()->getDb()->getCurrentTransaction());
    }

    private function isNotNull(mixed $value): bool
    {
        return $value !== null;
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

    private function stringAttr(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function nullableStringAttr(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }
}
