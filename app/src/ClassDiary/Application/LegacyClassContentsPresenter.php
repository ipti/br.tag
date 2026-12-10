<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

/**
 * Apresentador para os formatos legados de consulta de conteudos ministrados:
 * - tela mensal (`ClassesController::actionGetClassContents`);
 * - tela do dia do professor (`DefaultController::actionGetClassesContents`).
 */
final class LegacyClassContentsPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function toMonthArray(GetMonthClassContentsResult $result): array
    {
        if (!$result->valid) {
            return [
                'valid' => false,
                'error' => $result->error ?? '',
            ];
        }

        return [
            'valid' => true,
            'classContents' => $result->classContents,
            'courseClasses' => $result->courseClasses,
            'isMinorEducation' => $result->isMinorEducation,
            'totalClasses' => $result->totalClasses,
            'totalClassContents' => $result->totalClassContents,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDayArray(GetDayClassContentsResult $result): array
    {
        if (!$result->valid) {
            return [
                'valid' => false,
                'error' => $result->error ?? '',
            ];
        }

        return [
            'valid' => true,
            'courseClasses' => $result->courseClasses,
            'classContents' => $result->classContents,
        ];
    }
}
