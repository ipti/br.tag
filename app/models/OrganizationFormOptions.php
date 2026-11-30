<?php

enum OrganizationFormOptions: int
{
    case GRADE_YEAR = 1;
    case SEMESTER_PERIODS = 2;
    case CYCLES = 3;
    case NON_GRADED_GROUPS = 4;
    case MODULES = 5;

    public function label(): string
    {
        return static::getLabel($this);
    }

    public static function getLabel(self $value): string
    {
        return match ($value) {
            self::GRADE_YEAR => 'Série/Ano (séries anuais)',
            self::SEMESTER_PERIODS => 'Períodos semestrais',
            self::CYCLES => 'Ciclo(s)',
            self::NON_GRADED_GROUPS => 'Grupos não seriados com base na idade ou competência',
            self::MODULES => 'Módulos',
        };
    }

    public static function asArray(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
