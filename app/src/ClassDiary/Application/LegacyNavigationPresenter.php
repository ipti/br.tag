<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Domain\MonthOption;

use function array_map;

/**
 * Serializa os resultados de navegacao do diario (meses, disciplinas e dias) no formato JSON
 * exato esperado pelo JS legado, preservando a ordem das chaves.
 */
final class LegacyNavigationPresenter
{
    /**
     * @param array{valid: bool, months: list<MonthOption>, error: ?string} $result
     * @return array<string, mixed>
     */
    public function toMonthsArray(array $result): array
    {
        if (!$result['valid']) {
            return [
                'valid' => false,
                'error' => $result['error'] ?? '',
            ];
        }

        return [
            'months' => $this->mapMonths($result['months']),
            'valid' => true,
        ];
    }

    /**
     * @param array{
     *     valid: bool,
     *     months: list<MonthOption>,
     *     disciplines: list<array{id: int, name: string}>,
     *     isMinor: bool,
     *     error: ?string
     * } $result
     * @return array<string, mixed>
     */
    public function toMonthsAndDisciplinesArray(array $result): array
    {
        if (!$result['valid']) {
            return [
                'valid' => false,
                'error' => $result['error'] ?? '',
                'isMinor' => $result['isMinor'],
            ];
        }

        return [
            'months' => $this->mapMonths($result['months']),
            'disciplines' => $result['disciplines'],
            'valid' => true,
            'isMinor' => $result['isMinor'],
        ];
    }

    /**
     * @param array{
     *     valid: bool,
     *     scheduleDays: list<array{day: int, date: string, week_day: string}>,
     *     classroomFk: string,
     *     stageFk: string,
     *     disciplineFk: string,
     *     disciplineName: ?string,
     *     classroomName: string,
     *     error: ?string
     * } $result
     * @return array<string, mixed>
     */
    public function toClassDaysArray(array $result): array
    {
        if (!$result['valid']) {
            return [
                'valid' => false,
                'error' => $result['error'] ?? '',
            ];
        }

        return [
            'valid' => true,
            'scheduleDays' => $result['scheduleDays'],
            'classroom_fk' => $result['classroomFk'],
            'stage_fk' => $result['stageFk'],
            'discipline_fk' => $result['disciplineFk'],
            'discipline_name' => $result['disciplineName'],
            'classroom_name' => $result['classroomName'],
        ];
    }

    /**
     * @param list<MonthOption> $months
     * @return list<array{id: string, name: string}>
     */
    private function mapMonths(array $months): array
    {
        return array_map(
            static fn (MonthOption $month): array => [
                'id' => $month->id,
                'name' => $month->name,
            ],
            $months,
        );
    }
}
