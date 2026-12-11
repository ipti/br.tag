<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use CDbCriteria;
use ClassContents;
use ClassDiaries;
use Classroom;
use CourseClass;
use CourseClassHasClassAbility;
use PDO;
use Schedule;
use Yii;

use function array_column;
use function count;
use function is_array;
use function is_numeric;
use function is_string;

/**
 * Repositorio Yii/ActiveRecord para gravacao de conteudos ministrados (`class_contents`),
 * diario do dia (`schedule.diary`), observacao por aluno (`class_diaries`) e novas aulas
 * de plano de curso (`course_class` + `course_class_has_class_ability`).
 *
 * Concreto e nao-`final` para permitir dubles em memoria nos testes unitarios.
 * Nenhum ActiveRecord sai desta camada.
 */
class ClassContentRepository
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
     * Carrega as aulas do quadro do mes (equivalente a `ClassesController::loadSchedulesByStage`).
     *
     * @return list<array{id: int, day: int, month: int, year: int, classroomId: int, disciplineFk: ?int}>
     */
    public function findMonthSchedules(
        int $classroomId,
        int $month,
        int $year,
        ?int $disciplineId,
        bool $isMinor,
    ): array {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, day, month, year, classroom_fk, discipline_fk';
        if ($isMinor) {
            $criteria->condition = 'classroom_fk = :classroom_fk AND month = :month AND year = :year AND unavailable = 0';
            $criteria->params = [
                ':classroom_fk' => $classroomId,
                ':month' => $month,
                ':year' => $year,
            ];
            $criteria->group = 'day';
            $criteria->order = 'day, schedule';
        } else {
            $criteria->condition = 'classroom_fk = :classroom_fk AND month = :month AND year = :year AND discipline_fk = :discipline_fk AND unavailable = 0';
            $criteria->params = [
                ':classroom_fk' => $classroomId,
                ':month' => $month,
                ':year' => $year,
                ':discipline_fk' => $disciplineId ?? '',
            ];
            $criteria->order = 'day, schedule';
        }

        $rows = Schedule::model()->findAll($criteria);
        $result = [];
        foreach ($rows as $row) {
            $result[] = $this->mapSchedule($row);
        }

        return $result;
    }

    /**
     * Carrega a aula do dia (equivalente a `ClassesService::saveClassContents`).
     *
     * @return array{id: int, day: int, month: int, year: int, classroomId: int, disciplineFk: ?int}|null
     */
    public function findDaySchedule(
        int $classroomId,
        int $day,
        int $month,
        ?int $disciplineId,
        bool $isMinor,
    ): ?array {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, day, month, year, classroom_fk, discipline_fk';
        if ($isMinor) {
            $criteria->condition = 'classroom_fk = :classroom_fk AND month = :month AND day = :day AND unavailable = 0';
            $criteria->params = [
                ':classroom_fk' => $classroomId,
                ':month' => $month,
                ':day' => $day,
            ];
        } else {
            $criteria->condition = 'classroom_fk = :classroom_fk AND month = :month AND day = :day AND discipline_fk = :discipline_fk';
            $criteria->params = [
                ':classroom_fk' => $classroomId,
                ':month' => $month,
                ':day' => $day,
                ':discipline_fk' => $disciplineId ?? '',
            ];
        }
        $criteria->group = 'day';
        $criteria->order = 'day, schedule';

        $row = Schedule::model()->find($criteria);
        if (!$row instanceof Schedule) {
            return null;
        }

        return $this->mapSchedule($row);
    }

    public function updateScheduleDiary(int $scheduleId, ?string $diary): void
    {
        $schedule = Schedule::model()->findByPk($scheduleId);
        if (!$schedule instanceof Schedule) {
            return;
        }

        $schedule->setAttribute('diary', $diary);
        $schedule->save();
    }

    public function upsertStudentDiary(int $scheduleId, int $studentId, string $diary): void
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 'schedule_fk = :schedule_fk AND student_fk = :student_fk';
        $criteria->params = [
            ':schedule_fk' => $scheduleId,
            ':student_fk' => $studentId,
        ];

        $row = ClassDiaries::model()->find($criteria);
        if (!$row instanceof ClassDiaries) {
            $row = new ClassDiaries();
            $row->schedule_fk = $scheduleId;
            $row->student_fk = $studentId;
        }

        $row->setAttribute('diary', $diary === '' ? null : $diary);
        $row->save();
    }

    public function deleteStudentDiary(int $scheduleId, int $studentId): void
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 'schedule_fk = :schedule_fk AND student_fk = :student_fk';
        $criteria->params = [
            ':schedule_fk' => $scheduleId,
            ':student_fk' => $studentId,
        ];

        ClassDiaries::model()->deleteAll($criteria);
    }

    public function deleteUserClassContentsForSchedule(int $scheduleId, int $userId): int
    {
        $rows = ClassContents::model()->with('courseClassFk.coursePlanFk')->findAll(
            'schedule_fk = :schedule_fk AND coursePlanFk.users_fk = :user_fk',
            [
                ':schedule_fk' => $scheduleId,
                ':user_fk' => $userId,
            ],
        );

        $ids = array_column($rows, 'id');
        if ($ids === []) {
            return 0;
        }

        $criteria = new CDbCriteria();
        $criteria->addInCondition('id', $ids);
        ClassContents::model()->deleteAll($criteria);

        return count($ids);
    }

    /**
     * Filtra os `course_class.id` que pertencem a planos de curso do usuario informado (#1402).
     *
     * @param list<int> $courseClassIds
     * @return list<int>
     */
    public function filterOwnedCourseClassIds(array $courseClassIds, int $userId): array
    {
        if ($courseClassIds === []) {
            return [];
        }

        $criteria = new CDbCriteria();
        $criteria->with = ['coursePlanFk'];
        $criteria->addInCondition('t.id', $courseClassIds);
        $criteria->addCondition('coursePlanFk.users_fk = :user_fk');
        $criteria->params[':user_fk'] = $userId;

        $rows = CourseClass::model()->findAll($criteria);
        $ownedMap = [];
        foreach ($rows as $row) {
            $rawId = $row->getAttribute('id');
            if (is_numeric($rawId)) {
                $ownedMap[(int) $rawId] = true;
            }
        }

        $filtered = [];
        foreach ($courseClassIds as $courseClassId) {
            if (isset($ownedMap[$courseClassId])) {
                $filtered[] = $courseClassId;
            }
        }

        return $filtered;
    }

    /**
     * Retorna os `course_class_fk` ja vinculados a uma aula do quadro (de qualquer dono).
     *
     * @return list<int>
     */
    public function findLinkedCourseClassIdsForSchedule(int $scheduleId): array
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'course_class_fk';
        $criteria->condition = 'schedule_fk = :schedule_fk';
        $criteria->params = [':schedule_fk' => $scheduleId];

        $rows = ClassContents::model()->findAll($criteria);
        $ids = [];
        foreach ($rows as $row) {
            $rawId = $row->getAttribute('course_class_fk');
            if (is_numeric($rawId)) {
                $ids[] = (int) $rawId;
            }
        }

        return $ids;
    }

    public function insertClassContent(
        int $scheduleId,
        int $courseClassId,
        int $day,
        int $month,
        int $year,
        int $classroomId,
        ?int $disciplineFk,
    ): void {
        $row = new ClassContents();
        $row->schedule_fk = $scheduleId;
        $row->course_class_fk = $courseClassId;
        $row->day = $day;
        $row->month = $month;
        $row->year = $year;
        $row->classroom_fk = $classroomId;
        $row->setAttribute('discipline_fk', $disciplineFk);
        $row->save();
    }

    public function countClassroomMonthContents(
        int $classroomId,
        int $month,
        int $year,
        ?int $disciplineId,
    ): int {
        $condition = 'classroom_fk = :classroom_fk AND month = :month AND year = :year';
        $params = [
            ':classroom_fk' => $classroomId,
            ':month' => $month,
            ':year' => $year,
        ];
        if ($disciplineId !== null) {
            $condition .= ' AND discipline_fk = :discipline_fk';
            $params[':discipline_fk'] = $disciplineId;
        }

        return (int) ClassContents::model()->count($condition, $params);
    }

    public function countTeacherDayContents(
        int $classroomId,
        int $day,
        int $month,
        int $year,
        int $userId,
    ): int {
        return (int) ClassContents::model()->with('courseClassFk.coursePlanFk')->count(
            't.classroom_fk = :classroom_fk AND t.day = :day AND t.month = :month AND t.year = :year AND coursePlanFk.users_fk = :user_fk',
            [
                ':classroom_fk' => $classroomId,
                ':day' => $day,
                ':month' => $month,
                ':year' => $year,
                ':user_fk' => $userId,
            ],
        );
    }

    /**
     * Cria uma nova aula no plano de curso com `order = MAX(order) + 1` e vincula suas habilidades.
     * Preserva a falha silenciosa do `CourseClass::save()` quando campos obrigatorios estao vazios
     * (retorna `null` nesse caso).
     *
     * @param list<int> $abilityIds
     */
    public function createCourseClass(
        int $coursePlanId,
        string $content,
        string $methodology,
        array $abilityIds,
    ): ?int {
        $nextOrderRow = Yii::app()->db->createCommand(
            'SELECT MAX(`order`) AS max_order FROM course_class WHERE course_plan_fk = :coursePlanId',
        )
            ->bindValue(':coursePlanId', $coursePlanId, PDO::PARAM_INT)
            ->queryRow();

        $maxOrder = 0;
        if (is_array($nextOrderRow) && isset($nextOrderRow['max_order']) && is_numeric($nextOrderRow['max_order'])) {
            $maxOrder = (int) $nextOrderRow['max_order'];
        }

        $courseClass = new CourseClass();
        $courseClass->course_plan_fk = $coursePlanId;
        $courseClass->content = $content;
        $courseClass->methodology = $methodology;
        $courseClass->order = $maxOrder + 1;
        $saved = $courseClass->save();

        $rawId = $courseClass->getAttribute('id');
        if (!$saved || !is_numeric($rawId)) {
            return null;
        }

        $courseClassId = (int) $rawId;
        foreach ($abilityIds as $abilityId) {
            $ability = new CourseClassHasClassAbility();
            $ability->course_class_fk = $courseClassId;
            $ability->course_class_ability_fk = $abilityId;
            $ability->save();
        }

        return $courseClassId;
    }

    /**
     * @return array{id: int, day: int, month: int, year: int, classroomId: int, disciplineFk: ?int}
     */
    private function mapSchedule(Schedule $row): array
    {
        $rawDiscipline = $row->getAttribute('discipline_fk');

        return [
            'id' => $row->id,
            'day' => $row->day,
            'month' => $row->month,
            'year' => $row->year,
            'classroomId' => $row->classroom_fk,
            'disciplineFk' => is_numeric($rawDiscipline) ? (int) $rawDiscipline : null,
        ];
    }
}
