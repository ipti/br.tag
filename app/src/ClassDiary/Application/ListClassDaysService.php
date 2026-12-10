<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Infrastructure\Yii\CalendarRepository;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\Shared\Auth\UserContext;

/**
 * Lista os dias de aula de uma turma no mes, com filtro de professor titular/substituto
 * e dia da semana por extenso (`DefaultController::actionGetDates`).
 */
final class ListClassDaysService
{
    /** @var array<int, string> */
    private const array DAY_NAMES = [
        0 => 'Domingo',
        1 => 'Segunda-feira',
        2 => 'Terça-feira',
        3 => 'Quarta-feira',
        4 => 'Quinta-feira',
        5 => 'Sexta-feira',
        6 => 'Sábado',
    ];

    public function __construct(
        private readonly CalendarRepository $calendarRepository,
        private readonly FrequencyRepository $frequencyRepository,
    ) {
    }

    /**
     * @return array{
     *     valid: bool,
     *     scheduleDays: list<array{day: int, date: string, week_day: string}>,
     *     classroomFk: string,
     *     stageFk: string,
     *     disciplineFk: string,
     *     disciplineName: ?string,
     *     classroomName: string,
     *     error: ?string
     * }
     */
    public function handle(ListClassDaysInput $input, UserContext $user): array
    {
        $classroom = $this->calendarRepository->findClassroomNavigationInfo($input->classroomId);
        if ($classroom === null) {
            return $this->errorResult(false);
        }

        $isMinor = $classroom['isMinor'];
        $substituteFilter = $user->hasRole('instructor')
            ? $this->frequencyRepository->isSubstituteInstructor($user->userId, $classroom['id'])
            : null;

        $schedules = $this->frequencyRepository->findSchedulesForMonth(
            classroomId: $classroom['id'],
            year: $input->year,
            month: $input->month,
            disciplineId: $input->disciplineId,
            isMinor: $isMinor,
            substituteFilter: $substituteFilter,
        );

        if ($schedules === []) {
            return $this->errorResult($isMinor);
        }

        $scheduleDays = [];
        $seenDates = [];
        foreach ($schedules as $schedule) {
            $day = $schedule['day'] < 10 ? '0' . $schedule['day'] : (string) $schedule['day'];
            $month = $schedule['month'] < 10 ? '0' . $schedule['month'] : (string) $schedule['month'];
            $date = $day . '/' . $month . '/' . $schedule['year'];
            if (isset($seenDates[$date])) {
                continue;
            }
            $seenDates[$date] = true;
            $scheduleDays[] = [
                'day' => $schedule['day'],
                'date' => $date,
                'week_day' => self::DAY_NAMES[$schedule['weekDay']] ?? '',
            ];
        }

        $disciplineName = $input->disciplineId !== null
            ? $this->calendarRepository->findDisciplineName($input->disciplineId)
            : null;

        return [
            'valid' => true,
            'scheduleDays' => $scheduleDays,
            'classroomFk' => $input->rawClassroomId,
            'stageFk' => $classroom['stageFk'],
            'disciplineFk' => $input->rawDisciplineId,
            'disciplineName' => $disciplineName,
            'classroomName' => $classroom['name'],
            'error' => null,
        ];
    }

    /**
     * @return array{
     *     valid: bool,
     *     scheduleDays: list<array{day: int, date: string, week_day: string}>,
     *     classroomFk: string,
     *     stageFk: string,
     *     disciplineFk: string,
     *     disciplineName: ?string,
     *     classroomName: string,
     *     error: string
     * }
     */
    private function errorResult(bool $isMinor): array
    {
        return [
            'valid' => false,
            'scheduleDays' => [],
            'classroomFk' => '',
            'stageFk' => '',
            'disciplineFk' => '',
            'disciplineName' => null,
            'classroomName' => '',
            'error' => 'Mês/Ano ' . ($isMinor === false ? 'e Disciplina' : '') . ' sem aula no Quadro de Horário.',
        ];
    }
}
