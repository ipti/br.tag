<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Domain\MonthOption;
use Tag\ClassDiary\Infrastructure\Yii\CalendarRepository;
use Tag\ClassDiary\Infrastructure\Yii\DiaryClassroomRepository;
use Tag\Shared\Auth\UserContext;

/**
 * Lista meses do calendario e disciplinas disponiveis da turma (`ClassesController::actionGetMonthsAndDisciplines`).
 *
 * Reusa `ListCalendarMonthsService` e acrescenta `disciplines` (somente etapa maior) e `isMinor`.
 */
final class ListMonthsAndDisciplinesService
{
    public function __construct(
        private readonly ListCalendarMonthsService $listCalendarMonths,
        private readonly CalendarRepository $calendarRepository,
        private readonly DiaryClassroomRepository $classroomRepository,
    ) {
    }

    /**
     * @return array{
     *     valid: bool,
     *     months: list<MonthOption>,
     *     disciplines: list<array{id: int, name: string}>,
     *     isMinor: bool,
     *     error: ?string
     * }
     */
    public function handle(ListCalendarMonthsInput $input, UserContext $user): array
    {
        $classroom = $this->calendarRepository->findClassroomNavigationInfo($input->classroomId);
        $isMinor = $classroom !== null ? $classroom['isMinor'] : false;

        $monthsResult = $this->listCalendarMonths->handle($input);
        if (!$monthsResult['valid']) {
            return [
                'valid' => false,
                'months' => [],
                'disciplines' => [],
                'isMinor' => $isMinor,
                'error' => $monthsResult['error'],
            ];
        }

        $disciplines = [];
        if ($isMinor === false && $classroom !== null) {
            if ($user->hasRole('instructor')) {
                $disciplines = $this->classroomRepository->findClassroomDisciplinesForInstructor(
                    $user->userId,
                    $classroom['id'],
                );
            } else {
                $disciplines = $this->classroomRepository->findStageDisciplinesForYear(
                    $classroom['stageFk'],
                    $user->year ?? 0,
                );
            }
        }

        return [
            'valid' => true,
            'months' => $monthsResult['months'],
            'disciplines' => $disciplines,
            'isMinor' => $isMinor,
            'error' => null,
        ];
    }
}
