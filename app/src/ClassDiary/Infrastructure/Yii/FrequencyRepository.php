<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use CDbCriteria;
use ClassFaults;
use Classroom;
use Schedule;
use StudentEnrollment;
use StudentIdentification;
use Tag\ClassDiary\Domain\EnrollmentWindow;

use function is_numeric;
use function is_string;

/**
 * Repositorio Yii/ActiveRecord para leitura e gravacao de frequencia (`class_faults`).
 *
 * Concreto e nao-`final` para permitir dubles em memoria nos testes unitarios de Application.
 * Nenhum ActiveRecord sai desta camada: todos os metodos devolvem primitivos ou DTOs puros.
 */
class FrequencyRepository
{
    /**
     * @return array{id: int, name: string, isMinor: bool}|null
     */
    public function findClassroom(int $classroomId): ?array
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return null;
        }

        $rawId = $classroom->getAttribute('id');
        $rawName = $classroom->getAttribute('name');

        return [
            'id' => is_numeric($rawId) ? (int) $rawId : $classroomId,
            'name' => is_string($rawName) ? $rawName : '',
            'isMinor' => (bool) $classroom->checkIsStageMinorEducation(),
        ];
    }

    /**
     * @return list<array{id: int, disciplineFk: ?int}>
     */
    public function findSchedulesForDay(int $classroomId, int $day, int $month, int $year): array
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, discipline_fk';
        $criteria->condition = 'classroom_fk = :classroom_fk AND day = :day AND month = :month AND year = :year';
        $criteria->params = [
            ':classroom_fk' => $classroomId,
            ':day' => $day,
            ':month' => $month,
            ':year' => $year,
        ];

        $rows = Schedule::model()->findAll($criteria);
        $result = [];
        foreach ($rows as $row) {
            $rawDiscipline = $row->getAttribute('discipline_fk');
            $result[] = [
                'id' => $row->id,
                'disciplineFk' => is_numeric($rawDiscipline) ? (int) $rawDiscipline : null,
            ];
        }

        return $result;
    }

    /**
     * @return array{id: int, disciplineFk: ?int}|null
     */
    public function findSchedule(int $classroomId, int $day, int $month, int $year, int $scheduleNumber): ?array
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, discipline_fk';
        $criteria->condition = 'classroom_fk = :classroom_fk AND day = :day AND month = :month AND year = :year AND schedule = :schedule';
        $criteria->params = [
            ':classroom_fk' => $classroomId,
            ':day' => $day,
            ':month' => $month,
            ':year' => $year,
            ':schedule' => $scheduleNumber,
        ];

        $row = Schedule::model()->find($criteria);
        if (!$row instanceof Schedule) {
            return null;
        }

        $rawDiscipline = $row->getAttribute('discipline_fk');

        return [
            'id' => $row->id,
            'disciplineFk' => is_numeric($rawDiscipline) ? (int) $rawDiscipline : null,
        ];
    }

    /**
     * @return list<array{studentId: int, window: EnrollmentWindow}>
     */
    public function findEnrollments(int $classroomId): array
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'student_fk, status, enrollment_date, transfer_date, school_readmission_date, class_transfer_date';
        $criteria->condition = 'classroom_fk = :classroom_fk';
        $criteria->params = [':classroom_fk' => $classroomId];

        $rows = StudentEnrollment::model()->findAll($criteria);
        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'studentId' => $row->student_fk,
                'window' => EnrollmentWindow::fromRaw(
                    status: $row->status,
                    enrollmentDate: $row->enrollment_date,
                    transferDate: $row->transfer_date,
                    schoolReadmissionDate: $row->school_readmission_date,
                    classTransferDate: $row->class_transfer_date,
                ),
            ];
        }

        return $result;
    }

    public function hasFault(int $scheduleId, int $studentId): bool
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'id';
        $criteria->condition = 'schedule_fk = :schedule_fk AND student_fk = :student_fk';
        $criteria->params = [
            ':schedule_fk' => $scheduleId,
            ':student_fk' => $studentId,
        ];

        return ClassFaults::model()->find($criteria) !== null;
    }

    public function insertFault(int $scheduleId, int $studentId): void
    {
        $fault = new ClassFaults();
        $fault->schedule_fk = $scheduleId;
        $fault->student_fk = $studentId;
        $fault->save();
    }

    public function deleteStudentFaults(int $scheduleId, int $studentId): void
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 'schedule_fk = :schedule_fk AND student_fk = :student_fk';
        $criteria->params = [
            ':schedule_fk' => $scheduleId,
            ':student_fk' => $studentId,
        ];

        ClassFaults::model()->deleteAll($criteria);
    }

    public function deleteAllScheduleFaults(int $scheduleId): void
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 'schedule_fk = :schedule_fk';
        $criteria->params = [':schedule_fk' => $scheduleId];

        ClassFaults::model()->deleteAll($criteria);
    }

    public function findStudentName(int $studentId): ?string
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'name';
        $criteria->condition = 'id = :id';
        $criteria->params = [':id' => $studentId];

        $student = StudentIdentification::model()->find($criteria);
        if (!$student instanceof StudentIdentification) {
            return null;
        }

        return $student->name;
    }
}
