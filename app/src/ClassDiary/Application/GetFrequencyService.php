<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Tag\ClassDiary\Domain\FaultEligibilityPolicy;
use Tag\ClassDiary\Domain\FrequencyCell;
use Tag\ClassDiary\Domain\FrequencyStudentRow;
use Tag\ClassDiary\Domain\FrequencyTable;
use Tag\ClassDiary\Infrastructure\SystemLocalClock;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;

use function array_key_exists;
use function array_map;
use function sprintf;

/**
 * Consulta a frequencia de uma turma, tanto na grade mensal (`ClassesController`)
 * quanto na tela do dia do professor (`DefaultController` / `GetFrequency`).
 *
 * Preserva explicitamente as duas granularidades de `available` (data exata vs. ano-mes da sessao)
 * e os dois modos de elegibilidade (`considerEnrollmentDate = true` vs. `false`).
 */
final class GetFrequencyService
{
    private readonly ClockInterface $clock;

    public function __construct(
        private readonly FrequencyRepository $repository,
        private readonly FaultEligibilityPolicy $eligibilityPolicy,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemLocalClock();
    }

    /**
     * @throws NotFoundException quando a turma nao existe
     */
    public function handle(GetFrequencyInput $input, UserContext $user): GetFrequencyResult
    {
        $classroom = $this->repository->findClassroom($input->classroomId);
        if ($classroom === null) {
            throw new NotFoundException('Turma nao encontrada.');
        }

        $isMinor = $classroom['isMinor'];

        if ($input->isMonthMode()) {
            $substituteFilter = $this->resolveSubstituteFilter($user, $classroom['id']);
            $schedules = $this->repository->findSchedulesForMonth(
                classroomId: $classroom['id'],
                year: $input->year,
                month: $input->month,
                disciplineId: $input->disciplineId,
                isMinor: $isMinor,
                substituteFilter: $substituteFilter,
            );
        } else {
            $schedules = $this->repository->findSchedulesForDate(
                classroomId: $classroom['id'],
                day: $input->day ?? 1,
                month: $input->month,
                disciplineId: $input->disciplineId,
                isMinor: $isMinor,
            );
        }

        $enrollments = $this->repository->findEnrollmentsOrderedByStudentName($classroom['id']);

        if ($schedules === []) {
            return GetFrequencyResult::error($this->noSchedulesMessage($input, $isMinor));
        }

        if ($enrollments === []) {
            return GetFrequencyResult::error($this->noEnrollmentsMessage($input));
        }

        $scheduleIds = array_map(static fn (array $schedule): int => $schedule['id'], $schedules);
        $faultsBySchedule = $this->repository->findFaultsBySchedules($scheduleIds);
        $todayYmd = $this->clock->now()->format('Y-m-d');

        $students = [];
        foreach ($enrollments as $enrollment) {
            $cells = [];
            foreach ($schedules as $schedule) {
                $scheduleFaults = $faultsBySchedule[$schedule['id']] ?? [];
                $hasFault = array_key_exists($enrollment['studentId'], $scheduleFaults);
                $justification = $hasFault ? $scheduleFaults[$enrollment['studentId']] : null;

                $classDate = (new DateTimeImmutable())
                    ->setDate($schedule['year'], $schedule['month'], $schedule['day'])
                    ->setTime(0, 0);

                $valid = $this->eligibilityPolicy->isEligible(
                    $enrollment['window'],
                    $classDate,
                    $input->considerEnrollmentDate,
                );

                $available = $this->isAvailable(
                    todayYmd: $todayYmd,
                    granularity: $input->availabilityGranularity,
                    year: $schedule['year'],
                    month: $schedule['month'],
                    day: $schedule['day'],
                    sessionYear: $user->year,
                );

                $cells[] = new FrequencyCell(
                    scheduleId: $schedule['id'],
                    day: $schedule['day'],
                    month: $schedule['month'],
                    year: $schedule['year'],
                    weekDay: $schedule['weekDay'],
                    schedule: $schedule['schedule'],
                    fault: $hasFault,
                    justification: $justification,
                    available: $available,
                    valid: $valid,
                );
            }

            $students[] = new FrequencyStudentRow(
                studentId: $enrollment['studentId'],
                studentName: $enrollment['studentName'],
                status: $enrollment['status'],
                statusLabel: $enrollment['statusLabel'],
                cells: $cells,
            );
        }

        return GetFrequencyResult::ok(new FrequencyTable(
            classroomId: $classroom['id'],
            isMinor: $isMinor,
            students: $students,
            scheduleDays: $this->buildScheduleDays($schedules),
            schedulePerDays: $this->buildSchedulePerDays($schedules),
        ));
    }

    private function resolveSubstituteFilter(UserContext $user, int $classroomId): ?bool
    {
        if (!$user->hasRole('instructor')) {
            return null;
        }

        return $this->repository->isSubstituteInstructor($user->userId, $classroomId);
    }

    private function isAvailable(
        string $todayYmd,
        string $granularity,
        int $year,
        int $month,
        int $day,
        ?int $sessionYear,
    ): bool {
        if ($granularity === GetFrequencyInput::GRANULARITY_EXACT_DATE) {
            return $todayYmd >= sprintf('%d-%02d-%02d', $year, $month, $day);
        }

        $referenceYear = $sessionYear ?? $year;

        return $todayYmd >= sprintf('%d-%02d', $referenceYear, $month);
    }

    private function noSchedulesMessage(GetFrequencyInput $input, bool $isMinor): string
    {
        if ($input->isMonthMode()) {
            return 'Mês/Ano ' . (!$isMinor ? 'e Disciplina' : '') . ' sem aula no Quadro de Horário.';
        }

        return 'No quadro de horário da turma, não existe dia letivo para este componente curricular/eixo na data selecionada.';
    }

    private function noEnrollmentsMessage(GetFrequencyInput $input): string
    {
        if ($input->isMonthMode()) {
            return 'Matricule alunos nesta turma para trazer o Quadro de Frequência.';
        }

        return 'Matricule alunos nesta turma para trazer o quadro de frequência.';
    }

    /**
     * @param list<array{id: int, day: int, month: int, year: int, weekDay: int, schedule: int}> $schedules
     * @return list<array{day: int, date: string}>
     */
    private function buildScheduleDays(array $schedules): array
    {
        $seen = [];
        $result = [];
        foreach ($schedules as $schedule) {
            $date = sprintf('%02d/%02d/%d', $schedule['day'], $schedule['month'], $schedule['year']);
            if (!isset($seen[$date])) {
                $seen[$date] = true;
                $result[] = [
                    'day' => $schedule['day'],
                    'date' => $date,
                ];
            }
        }

        return $result;
    }

    /**
     * @param list<array{id: int, day: int, month: int, year: int, weekDay: int, schedule: int}> $schedules
     * @return list<array{schedulePerDays: list<int>, date: string}>
     */
    private function buildSchedulePerDays(array $schedules): array
    {
        /** @var array<string, list<int>> $grouped */
        $grouped = [];
        foreach ($schedules as $schedule) {
            $date = sprintf('%02d/%02d/%d', $schedule['day'], $schedule['month'], $schedule['year']);
            $grouped[$date][] = $schedule['schedule'];
        }

        $result = [];
        foreach ($grouped as $date => $perDay) {
            $result[] = [
                'schedulePerDays' => $perDay,
                'date' => $date,
            ];
        }

        return $result;
    }
}
