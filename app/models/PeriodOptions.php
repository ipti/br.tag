<?php

enum PeriodOptions: int
{
    case ANUALY = 0;
    case FIRST_SEMESTER = 1;
    case SECOND_SEMESTER = 2;

    public function label(): string
    {
        return static::getLabel($this);
    }

    public static function getLabel(self $value): string
    {
        return match ($value) {
            PeriodOptions::ANUALY => 'Anual',
            PeriodOptions::FIRST_SEMESTER => '1° Semestre',
            PeriodOptions::SECOND_SEMESTER => '2º Semestre',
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
