<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use CDbCriteria;
use ClassFaults;
use Classroom;
use InstructorIdentification;
use InstructorTeachingData;
use Schedule;
use StudentEnrollment;
use StudentIdentification;
use Tag\ClassDiary\Domain\EnrollmentWindow;

use function array_key_exists;
use function implode;
use function is_int;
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
    public function findSchedulesForDay(
        int $classroomId,
        int $day,
        int $month,
        int $year,
        ?int $disciplineId = null,
    ): array {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, discipline_fk';
        $conditions = [
            'classroom_fk = :classroom_fk',
            'day = :day',
            'month = :month',
            'year = :year',
            'unavailable = 0',
        ];
        $params = [
            ':classroom_fk' => $classroomId,
            ':day' => $day,
            ':month' => $month,
            ':year' => $year,
        ];
        if ($disciplineId !== null) {
            $conditions[] = 'discipline_fk = :discipline_fk';
            $params[':discipline_fk'] = $disciplineId;
        }
        $criteria->condition = implode(' AND ', $conditions);
        $criteria->params = $params;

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

    public function isSubstituteInstructor(int $userId, int $classroomId): bool
    {
        $instructor = InstructorIdentification::model()->findByAttributes(['users_fk' => $userId]);
        if (!$instructor instanceof InstructorIdentification) {
            return false;
        }

        $teachingData = InstructorTeachingData::model()->findByAttributes([
            'instructor_fk' => $instructor->id,
            'classroom_id_fk' => $classroomId,
        ]);
        if (!$teachingData instanceof InstructorTeachingData) {
            return false;
        }

        $rawRole = $teachingData->getAttribute('role');

        return is_numeric($rawRole) && (int) $rawRole === 9;
    }

    /**
     * @return list<array{id: int, day: int, month: int, year: int, weekDay: int, schedule: int}>
     */
    public function findSchedulesForMonth(
        int $classroomId,
        int $year,
        int $month,
        ?int $disciplineId,
        bool $isMinor,
        ?bool $substituteFilter,
    ): array {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, day, month, year, week_day, schedule';
        $conditions = [
            'classroom_fk = :classroom_fk',
            'year = :year',
            'month = :month',
            'unavailable = 0',
        ];
        $params = [
            ':classroom_fk' => $classroomId,
            ':year' => $year,
            ':month' => $month,
        ];

        if (!$isMinor) {
            $conditions[] = 'discipline_fk = :discipline_fk';
            $params[':discipline_fk'] = $disciplineId ?? '';
        }

        if ($substituteFilter === true) {
            $conditions[] = 'substitute_instructor_fk IS NOT NULL';
        } elseif ($substituteFilter === false) {
            $conditions[] = 'substitute_instructor_fk IS NULL';
        }

        $criteria->condition = implode(' AND ', $conditions);
        $criteria->params = $params;
        if ($isMinor) {
            $criteria->group = 'day';
        }
        $criteria->order = 'day, schedule';

        return $this->mapScheduleRows(Schedule::model()->findAll($criteria));
    }

    /**
     * @return list<array{id: int, day: int, month: int, year: int, weekDay: int, schedule: int}>
     */
    public function findSchedulesForDate(
        int $classroomId,
        int $day,
        int $month,
        ?int $disciplineId,
        bool $isMinor,
    ): array {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, day, month, year, week_day, schedule';
        $conditions = [
            'classroom_fk = :classroom_fk',
            'day = :day',
            'month = :month',
            'unavailable = 0',
        ];
        $params = [
            ':classroom_fk' => $classroomId,
            ':day' => $day,
            ':month' => $month,
        ];

        if ($isMinor) {
            $criteria->condition = implode(' AND ', $conditions);
            $criteria->params = $params;
            $criteria->group = 'day';
            $criteria->order = 'day, schedule';
            $row = Schedule::model()->find($criteria);

            return $row instanceof Schedule ? $this->mapScheduleRows([$row]) : [];
        }

        $conditions[] = 'discipline_fk = :discipline_fk';
        $params[':discipline_fk'] = $disciplineId ?? '';
        $criteria->condition = implode(' AND ', $conditions);
        $criteria->params = $params;
        $criteria->order = 'day, schedule';

        return $this->mapScheduleRows(Schedule::model()->findAll($criteria));
    }

    /**
     * @return list<array{
     *     studentId: int,
     *     studentName: string,
     *     status: int|string|null,
     *     statusLabel: string,
     *     window: EnrollmentWindow
     * }>
     */
    public function findEnrollmentsOrderedByStudentName(int $classroomId): array
    {
        $criteria = new CDbCriteria();
        $criteria->with = ['studentFk'];
        $criteria->together = true;
        $criteria->order = 'name';

        $rows = StudentEnrollment::model()->findAllByAttributes(['classroom_fk' => $classroomId], $criteria);
        $result = [];
        foreach ($rows as $row) {
            $rawStatus = $row->getAttribute('status');
            $status = null;
            if (is_int($rawStatus) || is_string($rawStatus)) {
                $status = $rawStatus;
            }

            $rawLabel = $row->getCurrentStatus();
            $studentName = $row->studentFk->name;

            $result[] = [
                'studentId' => $row->student_fk,
                'studentName' => $studentName,
                'status' => $status,
                'statusLabel' => is_string($rawLabel) ? $rawLabel : '',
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

    /**
     * Carrega todas as faltas de um conjunto de aulas em uma unica consulta.
     *
     * @param list<int> $scheduleIds
     * @return array<int, array<int, ?string>> mapa [scheduleId][studentId] => justification
     */
    public function findFaultsBySchedules(array $scheduleIds): array
    {
        if ($scheduleIds === []) {
            return [];
        }

        $criteria = new CDbCriteria();
        $criteria->select = 'schedule_fk, student_fk, justification';
        $criteria->addInCondition('schedule_fk', $scheduleIds);
        $criteria->order = 'id ASC';

        $rows = ClassFaults::model()->findAll($criteria);
        $map = [];
        foreach ($rows as $row) {
            $scheduleId = $row->schedule_fk;
            $studentId = $row->student_fk;
            if (!isset($map[$scheduleId]) || !array_key_exists($studentId, $map[$scheduleId])) {
                $rawJust = $row->getAttribute('justification');
                $map[$scheduleId][$studentId] = is_string($rawJust) ? $rawJust : null;
            }
        }

        return $map;
    }

    /**
     * @return list<array{id: int, disciplineFk: ?int}>
     */
    public function findSchedulesForDayWithoutYear(int $classroomId, int $day, int $month): array
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, discipline_fk';
        $criteria->condition = 'classroom_fk = :classroom_fk AND day = :day AND month = :month AND unavailable = 0';
        $criteria->params = [
            ':classroom_fk' => $classroomId,
            ':day' => $day,
            ':month' => $month,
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
    public function findScheduleWithoutYear(int $classroomId, int $day, int $month, int $scheduleNumber): ?array
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, discipline_fk';
        $criteria->condition = 'classroom_fk = :classroom_fk AND day = :day AND month = :month AND schedule = :schedule';
        $criteria->params = [
            ':classroom_fk' => $classroomId,
            ':day' => $day,
            ':month' => $month,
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
     * @return array{id: int, disciplineFk: ?int}|null
     */
    public function findFirstAvailableScheduleForDate(
        int $classroomId,
        int $day,
        int $month,
        ?int $disciplineId,
        bool $isMinor,
        bool $orderBySchedule = false,
    ): ?array {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, discipline_fk';
        $conditions = [
            'classroom_fk = :classroom_fk',
            'day = :day',
            'month = :month',
            'unavailable = 0',
        ];
        $params = [
            ':classroom_fk' => $classroomId,
            ':day' => $day,
            ':month' => $month,
        ];

        if (!$isMinor) {
            $conditions[] = 'discipline_fk = :discipline_fk';
            $params[':discipline_fk'] = $disciplineId ?? '';
        }

        $criteria->condition = implode(' AND ', $conditions);
        $criteria->params = $params;
        if ($isMinor || !$orderBySchedule) {
            $criteria->group = 'day';
        }
        $criteria->order = $orderBySchedule ? 'schedule, schedule' : 'day, schedule';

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
     * @return array{id: int, disciplineFk: ?int}|null
     */
    public function findAvailableScheduleForFault(
        int $classroomId,
        int $day,
        int $month,
        ?int $disciplineId,
        ?int $scheduleNumber,
        bool $isMinor,
    ): ?array {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, discipline_fk';
        $conditions = [
            'classroom_fk = :classroom_fk',
            'day = :day',
            'month = :month',
            'unavailable = 0',
        ];
        $params = [
            ':classroom_fk' => $classroomId,
            ':day' => $day,
            ':month' => $month,
        ];

        if ($isMinor) {
            $criteria->group = 'day';
        } else {
            $conditions[] = 'discipline_fk = :discipline_fk';
            $conditions[] = 'schedule = :schedule';
            $params[':discipline_fk'] = $disciplineId ?? '';
            $params[':schedule'] = $scheduleNumber ?? '';
        }

        $criteria->condition = implode(' AND ', $conditions);
        $criteria->params = $params;
        $criteria->order = 'day, schedule';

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
     * @param array<Schedule> $rows
     * @return list<array{id: int, day: int, month: int, year: int, weekDay: int, schedule: int}>
     */
    private function mapScheduleRows(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'id' => $row->id,
                'day' => $row->day,
                'month' => $row->month,
                'year' => $row->year,
                'weekDay' => $row->week_day,
                'schedule' => $row->schedule,
            ];
        }

        return $result;
    }
}
