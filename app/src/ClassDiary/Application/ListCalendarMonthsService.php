<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Domain\CalendarMonths;
use Tag\ClassDiary\Domain\MonthOption;
use Tag\ClassDiary\Infrastructure\Yii\CalendarRepository;

/**
 * Lista os meses do calendario escolar vinculado a uma turma (`DefaultController::actionGetMonths`).
 */
final class ListCalendarMonthsService
{
    public const string ERROR_NO_CALENDAR = 'A Turma está sem Calendário Escolar vinculado.';

    public function __construct(
        private readonly CalendarRepository $calendarRepository,
    ) {
    }

    /**
     * @return array{valid: bool, months: list<MonthOption>, error: ?string}
     */
    public function handle(ListCalendarMonthsInput $input): array
    {
        $range = $this->calendarRepository->findClassroomCalendarRange($input->classroomId);
        if ($range === null) {
            return [
                'valid' => false,
                'months' => [],
                'error' => self::ERROR_NO_CALENDAR,
            ];
        }

        return [
            'valid' => true,
            'months' => CalendarMonths::between($range['startDate'], $range['endDate']),
            'error' => null,
        ];
    }
}
