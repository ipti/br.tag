<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

/**
 * Celula de frequencia de um aluno em uma aula especifica.
 */
final readonly class FrequencyCell
{
    public function __construct(
        public int $scheduleId,
        public int $day,
        public int $month,
        public int $year,
        public int $weekDay,
        public int $schedule,
        public bool $fault,
        public ?string $justification,
        public bool $available,
        public bool $valid,
    ) {
    }
}
