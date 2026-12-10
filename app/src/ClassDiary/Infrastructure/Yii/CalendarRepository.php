<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use Calendar;
use Classroom;
use DateTimeImmutable;
use EdcensoDiscipline;

use function is_numeric;
use function is_string;

/**
 * Repositorio Yii/ActiveRecord para leitura do calendario escolar e metadados de navegacao
 * de turmas e disciplinas do diario de classe.
 *
 * Concreto e nao-`final` para permitir dubles em memoria nos testes unitarios.
 * Nenhum ActiveRecord sai desta camada.
 */
class CalendarRepository
{
    /**
     * @return array{startDate: DateTimeImmutable, endDate: DateTimeImmutable}|null
     */
    public function findClassroomCalendarRange(int $classroomId): ?array
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return null;
        }

        $calendarFk = $classroom->getAttribute('calendar_fk');
        if (!is_numeric($calendarFk)) {
            return null;
        }

        $calendar = Calendar::model()->findByPk((int) $calendarFk);
        if (!$calendar instanceof Calendar) {
            return null;
        }

        $rawStart = $calendar->getAttribute('start_date');
        $rawEnd = $calendar->getAttribute('end_date');
        if (!is_string($rawStart) || $rawStart === '' || !is_string($rawEnd) || $rawEnd === '') {
            return null;
        }

        return [
            'startDate' => new DateTimeImmutable($rawStart),
            'endDate' => new DateTimeImmutable($rawEnd),
        ];
    }

    /**
     * @return array{id: int, name: string, stageFk: string, isMinor: bool}|null
     */
    public function findClassroomNavigationInfo(int $classroomId): ?array
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return null;
        }

        $rawId = $classroom->getAttribute('id');
        $rawName = $classroom->getAttribute('name');
        $rawStage = $classroom->getAttribute('edcenso_stage_vs_modality_fk');

        return [
            'id' => is_numeric($rawId) ? (int) $rawId : $classroomId,
            'name' => is_string($rawName) ? $rawName : '',
            'stageFk' => is_string($rawStage) ? $rawStage : (is_numeric($rawStage) ? (string) $rawStage : ''),
            'isMinor' => (bool) $classroom->checkIsStageMinorEducation(),
        ];
    }

    public function findDisciplineName(int $disciplineId): ?string
    {
        $discipline = EdcensoDiscipline::model()->findByPk($disciplineId);
        if (!$discipline instanceof EdcensoDiscipline) {
            return null;
        }

        $rawName = $discipline->getAttribute('name');

        return is_string($rawName) ? $rawName : null;
    }
}
