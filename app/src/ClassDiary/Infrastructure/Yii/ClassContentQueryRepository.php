<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use CDbCriteria;
use ClassContents;
use ClassDiaries;
use Classroom;
use CourseClassAbilities;
use CoursePlan;
use InstructorIdentification;
use InstructorTeachingData;
use Schedule;
use TagUtils;
use Yii;

use function array_filter;
use function array_merge;
use function implode;
use function is_array;
use function is_numeric;
use function is_string;

/**
 * Repositorio Yii/ActiveRecord para consultas de conteudo ministrado e plano de curso do diario.
 *
 * As consultas de `courseClasses` da tela mensal (`ClassesController::actionGetClassContents`) e
 * da tela do dia (`ClassesService::getClassContents`) sao mantidas como metodos nomeados distintos
 * porque possuem colunas e filtros diferentes preservados pelo golden master R4-CLASSDIARY-09.
 *
 * Concreto e nao-`final` para permitir dubles em memoria nos testes unitarios.
 */
class ClassContentQueryRepository
{
    /**
     * @return array{id: int, name: string, modalityFk: ?int, isMinor: bool}|null
     */
    public function findClassroom(int $classroomId): ?array
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return null;
        }

        $rawId = $classroom->getAttribute('id');
        $rawName = $classroom->getAttribute('name');
        $rawModality = $classroom->getAttribute('edcenso_stage_vs_modality_fk');

        return [
            'id' => is_numeric($rawId) ? (int) $rawId : $classroomId,
            'name' => is_string($rawName) ? $rawName : '',
            'modalityFk' => is_numeric($rawModality) ? (int) $rawModality : null,
            'isMinor' => (bool) $classroom->checkIsStageMinorEducation(),
        ];
    }

    public function isStageMinorEducation(int $stageId): bool
    {
        return (bool) TagUtils::isStageMinorEducation($stageId);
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
     * @return list<array{id: int, day: int, month: int, year: int, classroomId: int, disciplineFk: ?int, diary: ?string}>
     */
    public function findMonthSchedules(
        int $classroomId,
        int $month,
        int $year,
        ?int $disciplineId,
        bool $isMinor,
        ?bool $substituteFilter,
    ): array {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, day, month, year, classroom_fk, discipline_fk, diary';
        $conditions = [
            'classroom_fk = :classroom_fk',
            'month = :month',
            'year = :year',
            'unavailable = 0',
        ];
        $params = [
            ':classroom_fk' => $classroomId,
            ':month' => $month,
            ':year' => $year,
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
        $criteria->group = 'day';
        $criteria->order = 'day, schedule';

        $rows = Schedule::model()->findAll($criteria);
        $result = [];
        foreach ($rows as $row) {
            $rawDiscipline = $row->getAttribute('discipline_fk');
            $rawDiary = $row->getAttribute('diary');
            $result[] = [
                'id' => $row->id,
                'day' => $row->day,
                'month' => $row->month,
                'year' => $row->year,
                'classroomId' => $row->classroom_fk,
                'disciplineFk' => is_numeric($rawDiscipline) ? (int) $rawDiscipline : null,
                'diary' => is_string($rawDiary) ? $rawDiary : null,
            ];
        }

        return $result;
    }

    /**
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
            $criteria->group = 'day';
            $criteria->order = 'day, schedule';
        } else {
            $criteria->condition = 'classroom_fk = :classroom_fk AND month = :month AND day = :day AND discipline_fk = :discipline_fk AND unavailable = 0';
            $criteria->params = [
                ':classroom_fk' => $classroomId,
                ':month' => $month,
                ':day' => $day,
                ':discipline_fk' => $disciplineId ?? '',
            ];
            $criteria->order = 'day, schedule';
        }

        $row = Schedule::model()->find($criteria);
        if (!$row instanceof Schedule) {
            return null;
        }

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

    /**
     * @return list<array{id: int, name: string}>
     */
    public function findStudentsByClassroom(int $classroomId): array
    {
        $rows = Yii::app()->db->createCommand(
            'SELECT si.id, si.name
            FROM student_enrollment se
            JOIN student_identification si ON si.id = se.student_fk
            WHERE classroom_fk = :classroom_fk
            ORDER BY si.name',
        )
            ->bindValue(':classroom_fk', $classroomId)
            ->queryAll();

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $result[] = [
                'id' => is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0,
                'name' => is_string($row['name'] ?? null) ? $row['name'] : '',
            ];
        }

        return $result;
    }

    /**
     * @return array<int, string> mapa [studentId => diary]
     */
    public function findStudentDiariesForSchedule(int $scheduleId): array
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'student_fk, diary';
        $criteria->condition = 'schedule_fk = :schedule_fk';
        $criteria->params = [':schedule_fk' => $scheduleId];

        $rows = ClassDiaries::model()->findAll($criteria);
        $map = [];
        foreach ($rows as $row) {
            $rawDiary = $row->getAttribute('diary');
            $map[$row->student_fk] = is_string($rawDiary) ? $rawDiary : '';
        }

        return $map;
    }

    /**
     * @return list<int>
     */
    public function findMonthDayCourseClassIds(
        int $classroomId,
        int $year,
        int $month,
        int $day,
        ?int $disciplineId,
    ): array {
        $criteria = new CDbCriteria();
        $criteria->select = 'course_class_fk';
        $criteria->condition = 'year = :year AND month = :month AND day = :day AND discipline_fk = :discipline_fk AND classroom_fk = :classroom_fk';
        $criteria->params = [
            ':year' => $year,
            ':month' => $month,
            ':day' => $day,
            ':discipline_fk' => $disciplineId ?? '',
            ':classroom_fk' => $classroomId,
        ];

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

    /**
     * @return list<int>
     */
    public function findDayScheduleCourseClassIds(int $scheduleId): array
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

    public function countMonthClasses(int $classroomId, int $month, int $year, ?int $disciplineId): int
    {
        if ($disciplineId === null) {
            $count = Yii::app()->db->createCommand(
                'SELECT COUNT(*) FROM schedule sc
                WHERE sc.year = :year AND sc.month = :month AND sc.classroom_fk = :classroom
                AND sc.unavailable = 0',
            )
                ->bindValue(':classroom', $classroomId)
                ->bindValue(':month', $month)
                ->bindValue(':year', $year)
                ->queryScalar();

            return is_numeric($count) ? (int) $count : 0;
        }

        $count = Yii::app()->db->createCommand(
            'SELECT COUNT(*) FROM schedule sc
            WHERE sc.year = :year AND sc.month = :month AND sc.classroom_fk = :classroom
            AND sc.discipline_fk = :discipline AND sc.unavailable = 0',
        )
            ->bindValue(':classroom', $classroomId)
            ->bindValue(':month', $month)
            ->bindValue(':year', $year)
            ->bindValue(':discipline', $disciplineId)
            ->queryScalar();

        return is_numeric($count) ? (int) $count : 0;
    }

    public function countMonthClassContents(int $classroomId, int $month, int $year, ?int $disciplineId): int
    {
        if ($disciplineId === null) {
            $count = Yii::app()->db->createCommand(
                'SELECT COUNT(*) FROM class_contents cc
                JOIN schedule sc ON sc.id = cc.schedule_fk
                WHERE sc.year = :year AND sc.month = :month AND sc.classroom_fk = :classroom
                AND sc.unavailable = 0',
            )
                ->bindValue(':classroom', $classroomId)
                ->bindValue(':month', $month)
                ->bindValue(':year', $year)
                ->queryScalar();

            return is_numeric($count) ? (int) $count : 0;
        }

        $count = Yii::app()->db->createCommand(
            'SELECT COUNT(*) FROM class_contents cc
            JOIN schedule sc ON sc.id = cc.schedule_fk
            WHERE sc.year = :year AND sc.month = :month AND sc.classroom_fk = :classroom
            AND sc.discipline_fk = :discipline AND sc.unavailable = 0',
        )
            ->bindValue(':classroom', $classroomId)
            ->bindValue(':month', $month)
            ->bindValue(':year', $year)
            ->bindValue(':discipline', $disciplineId)
            ->queryScalar();

        return is_numeric($count) ? (int) $count : 0;
    }

    /**
     * Origem: `ClassesController::actionGetClassContents` (professor, etapa maior).
     *
     * @return list<array<string, mixed>>
     */
    public function courseClassesForMonthInstructorMajor(
        string $schoolInep,
        ?int $modalityFk,
        ?int $disciplineId,
        int $userId,
        int $year,
    ): array {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand(
            'SELECT cc.id, cp.name AS cpname, ed.id AS edid, ed.name AS edname, cc.order, cc.content, cp.id AS cpid
            FROM course_class cc
            JOIN course_plan cp ON cp.id = cc.course_plan_fk
            JOIN edcenso_discipline ed ON cp.discipline_fk = ed.id
            WHERE cp.school_inep_fk = :school_inep_fk AND cp.modality_fk = :modality_fk
            AND cp.discipline_fk = :discipline_fk AND cp.users_fk = :users_fk
            AND YEAR(cp.start_date) = :year
            ORDER BY ed.name, cp.name',
        )
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':modality_fk', $modalityFk)
            ->bindValue(':discipline_fk', $disciplineId)
            ->bindValue(':users_fk', $userId)
            ->bindValue(':year', $year)
            ->queryAll();

        return $rows;
    }

    /**
     * Origem: `ClassesController::actionGetClassContents` (professor, etapa menor).
     *
     * @return list<array<string, mixed>>
     */
    public function courseClassesForMonthInstructorMinor(
        string $schoolInep,
        ?int $modalityFk,
        int $userId,
        int $year,
    ): array {
        /** @var list<array<string, mixed>> $withDiscipline */
        $withDiscipline = Yii::app()->db->createCommand(
            'SELECT cc.id, cp.name AS cpname, ed.id AS edid, ed.name AS edname, cc.order, cc.content, cp.id AS cpid
            FROM course_class cc
            JOIN course_plan cp ON cp.id = cc.course_plan_fk
            JOIN edcenso_discipline ed ON cp.discipline_fk = ed.id
            WHERE cp.school_inep_fk = :school_inep_fk AND cp.modality_fk = :modality_fk
            AND cp.users_fk = :users_fk
            AND YEAR(cp.start_date) = :year
            ORDER BY ed.name, cp.name',
        )
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':modality_fk', $modalityFk)
            ->bindValue(':users_fk', $userId)
            ->bindValue(':year', $year)
            ->queryAll();

        /** @var list<array<string, mixed>> $withoutDiscipline */
        $withoutDiscipline = Yii::app()->db->createCommand(
            'SELECT cc.id, cp.name AS cpname, cp.discipline_fk, cc.order, cc.content, cp.id AS cpid
            FROM course_class cc
            JOIN course_plan cp ON cp.id = cc.course_plan_fk
            WHERE cp.school_inep_fk = :school_inep_fk AND cp.modality_fk = :modality_fk
            AND cp.users_fk = :users_fk AND cp.discipline_fk IS NULL
            AND YEAR(cp.start_date) = :year
            ORDER BY cp.name',
        )
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':modality_fk', $modalityFk)
            ->bindValue(':users_fk', $userId)
            ->bindValue(':year', $year)
            ->queryAll();

        return array_merge($withDiscipline, $withoutDiscipline);
    }

    /**
     * Origem: `ClassesController::actionGetClassContents` (nao-professor, etapa maior).
     *
     * @return list<array<string, mixed>>
     */
    public function courseClassesForMonthAdminMajor(
        string $schoolInep,
        ?int $modalityFk,
        ?int $disciplineId,
        int $year,
    ): array {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand(
            'SELECT cc.id, cp.name AS cpname, ed.id AS edid, ed.name AS edname, cc.order, cc.content, cp.id AS cpid
            FROM course_class cc
            JOIN course_plan cp ON cp.id = cc.course_plan_fk
            JOIN edcenso_discipline ed ON cp.discipline_fk = ed.id
            WHERE cp.school_inep_fk = :school_inep_fk AND cp.modality_fk = :modality_fk
            AND cp.discipline_fk = :discipline_fk
            AND YEAR(cp.start_date) = :year
            ORDER BY ed.name, cp.name',
        )
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':modality_fk', $modalityFk)
            ->bindValue(':discipline_fk', $disciplineId)
            ->bindValue(':year', $year)
            ->queryAll();

        return $rows;
    }

    /**
     * Origem: `ClassesController::actionGetClassContents` (nao-professor, etapa menor).
     *
     * @return list<array<string, mixed>>
     */
    public function courseClassesForMonthAdminMinor(
        string $schoolInep,
        ?int $modalityFk,
        int $year,
    ): array {
        /** @var list<array<string, mixed>> $withDiscipline */
        $withDiscipline = Yii::app()->db->createCommand(
            'SELECT cc.id, cp.name AS cpname, ed.id AS edid, ed.name AS edname, cc.order, cc.content, cp.id AS cpid
            FROM course_class cc
            JOIN course_plan cp ON cp.id = cc.course_plan_fk
            JOIN edcenso_discipline ed ON cp.discipline_fk = ed.id
            WHERE cp.school_inep_fk = :school_inep_fk AND cp.modality_fk = :modality_fk
            AND YEAR(cp.start_date) = :year
            ORDER BY ed.name, cp.name',
        )
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':modality_fk', $modalityFk)
            ->bindValue(':year', $year)
            ->queryAll();

        /** @var list<array<string, mixed>> $withoutDiscipline */
        $withoutDiscipline = Yii::app()->db->createCommand(
            'SELECT cc.id, cp.name AS cpname, cp.discipline_fk, cc.order, cc.content, cp.id AS cpid
            FROM course_class cc
            JOIN course_plan cp ON cp.id = cc.course_plan_fk
            WHERE cp.school_inep_fk = :school_inep_fk AND cp.modality_fk = :modality_fk
            AND cp.discipline_fk IS NULL
            AND YEAR(cp.start_date) = :year
            ORDER BY cp.name',
        )
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':modality_fk', $modalityFk)
            ->bindValue(':year', $year)
            ->queryAll();

        return array_merge($withDiscipline, $withoutDiscipline);
    }

    /**
     * Origem: `ClassesService::getClassContents` (professor, etapa menor).
     * Diferenca preservada: primeira consulta nao filtra `YEAR(cp.start_date)` nem seleciona `cpid`.
     *
     * @return list<array<string, mixed>>
     */
    public function courseClassesForDayInstructorMinor(
        string $schoolInep,
        ?int $modalityFk,
        int $userId,
        ?int $sessionYear,
    ): array {
        /** @var list<array<string, mixed>> $withDiscipline */
        $withDiscipline = Yii::app()->db->createCommand(
            'SELECT cc.id, cp.name AS cpname, ed.id AS edid, ed.name AS edname, cc.order, cc.content
            FROM course_class cc
            JOIN course_plan cp ON cp.id = cc.course_plan_fk
            JOIN edcenso_discipline ed ON cp.discipline_fk = ed.id
            WHERE cp.school_inep_fk = :school_inep_fk AND cp.modality_fk = :modality_fk
            AND cp.users_fk = :users_fk
            ORDER BY ed.name, cp.name, cc.order',
        )
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':modality_fk', $modalityFk)
            ->bindValue(':users_fk', $userId)
            ->queryAll();

        /** @var list<array<string, mixed>> $withoutDiscipline */
        $withoutDiscipline = Yii::app()->db->createCommand(
            'SELECT cc.id, cp.name AS cpname, cp.discipline_fk, cc.order, cc.content, cp.id AS cpid
            FROM course_class cc
            JOIN course_plan cp ON cp.id = cc.course_plan_fk
            WHERE cp.school_inep_fk = :school_inep_fk AND cp.modality_fk = :modality_fk
            AND cp.users_fk = :users_fk AND cp.discipline_fk IS NULL
            AND YEAR(cp.start_date) = :year
            ORDER BY cp.name, cc.order',
        )
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':modality_fk', $modalityFk)
            ->bindValue(':users_fk', $userId)
            ->bindValue(':year', $sessionYear)
            ->queryAll();

        return array_merge($withDiscipline, $withoutDiscipline);
    }

    /**
     * Origem: `ClassesService::getClassContents` (professor, etapa maior).
     * Diferenca preservada: nao filtra `YEAR(cp.start_date)` nem seleciona `cpid`.
     *
     * @return list<array<string, mixed>>
     */
    public function courseClassesForDayInstructorMajor(
        string $schoolInep,
        ?int $modalityFk,
        ?int $disciplineId,
        int $userId,
    ): array {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand(
            'SELECT cc.id, cp.name AS cpname, ed.id AS edid, ed.name AS edname, cc.order, cc.content
            FROM course_class cc
            JOIN course_plan cp ON cp.id = cc.course_plan_fk
            JOIN edcenso_discipline ed ON cp.discipline_fk = ed.id
            WHERE cp.school_inep_fk = :school_inep_fk AND cp.modality_fk = :modality_fk
            AND cp.discipline_fk = :discipline_fk AND cp.users_fk = :users_fk
            ORDER BY ed.name, cp.name, cc.order',
        )
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':modality_fk', $modalityFk)
            ->bindValue(':discipline_fk', $disciplineId)
            ->bindValue(':users_fk', $userId)
            ->queryAll();

        return $rows;
    }

    /**
     * Origem: `CourseClassService::getCoursePlans`.
     *
     * @return array<int, string> mapa [coursePlanId => name]
     */
    public function listCoursePlans(
        int $userId,
        int $year,
        string $schoolInep,
        ?int $disciplineId,
        int $stageId,
    ): array {
        $criteria = new CDbCriteria();
        $criteria->condition = 'users_fk = :user_id AND YEAR(start_date) = :year AND school_inep_fk = :school_fk';
        $criteria->params = [
            ':user_id' => $userId,
            ':year' => $year,
            ':school_fk' => $schoolInep,
        ];

        $isMinor = $this->isStageMinorEducation($stageId);
        if (!$isMinor) {
            $criteria->condition .= ' AND discipline_fk = :discipline_fk AND modality_fk = :stage_fk';
            $criteria->params[':discipline_fk'] = $disciplineId ?? '';
            $criteria->params[':stage_fk'] = $stageId;
            $courses = CoursePlan::model()->findAll($criteria);
        } else {
            $courses = CoursePlan::model()->findAll($criteria);
            $courses = array_filter(
                $courses,
                static fn (CoursePlan $course): bool => (bool) TagUtils::isStageMinorEducation($course->modality_fk),
            );
        }

        $result = [];
        foreach ($courses as $course) {
            $rawId = $course->getAttribute('id');
            $rawName = $course->getAttribute('name');
            if (is_numeric($rawId)) {
                $result[(int) $rawId] = is_string($rawName) ? $rawName : '';
            }
        }

        return $result;
    }

    /**
     * Origem: `CourseClassService::getAbilities`.
     *
     * @return array<int, string> mapa [abilityId => "(code) description"]
     */
    public function listCourseAbilities(?int $disciplineId, int $stageId): array
    {
        $criteria = new CDbCriteria();
        if (!$this->isStageMinorEducation($stageId)) {
            $criteria->addCondition('code IS NOT NULL AND edcenso_discipline_fk = :disciplineFK');
            $criteria->params = [':disciplineFK' => $disciplineId ?? ''];
        } else {
            $criteria->addCondition('code IS NOT NULL');
        }

        $abilities = CourseClassAbilities::model()->findAll($criteria);
        $formatted = [];
        foreach ($abilities as $ability) {
            $rawId = $ability->getAttribute('id');
            $rawCode = $ability->getAttribute('code');
            $rawDesc = $ability->getAttribute('description');
            if (is_numeric($rawId)) {
                $code = is_string($rawCode) ? $rawCode : '';
                $desc = is_string($rawDesc) ? $rawDesc : '';
                $formatted[(int) $rawId] = "({$code}) {$desc}";
            }
        }

        return $formatted;
    }

    /**
     * Origem: `CourseClassService::getCourseClasses`.
     * Preserva indice `order - 1` e o acesso a `objective` (issue #1401) para manter o golden master intocado.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findCourseClassesForAccordion(int $coursePlanId): array
    {
        $coursePlan = CoursePlan::model()->findByPk($coursePlanId);
        if (!$coursePlan instanceof CoursePlan) {
            return [];
        }

        $courseClasses = [];
        foreach ($coursePlan->courseClasses as $courseClass) {
            $order = $courseClass->order - 1;
            // BUG PRESERVADO (#1401): acessa propriedade inexistente `objective` em CourseClass (lanca CException no legado).
            $objective = $courseClass->__get('objective');

            $resources = [];
            foreach ($courseClass->courseClassHasClassResources as $resourceLink) {
                $resources[] = [
                    'id' => $resourceLink->id,
                    'value' => $resourceLink->course_class_resource_fk,
                    'description' => $resourceLink->courseClassResourceFk->name,
                    'amount' => $resourceLink->amount,
                ];
            }

            $types = [];
            foreach ($courseClass->courseClassHasClassTypes as $typeLink) {
                $types[] = $typeLink->course_class_type_fk;
            }

            $abilities = [];
            foreach ($courseClass->courseClassHasClassAbilities as $abilityLink) {
                $abilities[] = [
                    'id' => $abilityLink->courseClassAbilityFk->id,
                    'code' => $abilityLink->courseClassAbilityFk->code,
                    'description' => $abilityLink->courseClassAbilityFk->description,
                ];
            }

            $courseClasses[$order] = [
                'class' => $courseClass->order,
                'courseClassId' => $courseClass->id,
                'objective' => $objective,
                'types' => $types,
                'resources' => $resources,
                'abilities' => $abilities,
                'deleteButton' => $courseClass->classContents === [] ? '' : 'js-unavailable',
            ];
        }

        return $courseClasses;
    }
}
