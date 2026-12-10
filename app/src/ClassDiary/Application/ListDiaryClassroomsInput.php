<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use function filter_var;
use function trim;

use const FILTER_VALIDATE_INT;

/**
 * Entrada para `ListDiaryClassroomsService`.
 */
final readonly class ListDiaryClassroomsInput
{
    public const string MODE_HOME = 'home';
    public const string MODE_PAGE = 'page';

    /**
     * @param self::MODE_* $mode
     */
    public function __construct(
        public string $mode,
        public ?int $disciplineId = null,
    ) {
    }

    public static function forHome(?string $discipline = null): self
    {
        $disciplineId = null;
        if ($discipline !== null) {
            $trimmed = trim($discipline);
            if ($trimmed !== '') {
                $filtered = filter_var($trimmed, FILTER_VALIDATE_INT);
                if ($filtered !== false && $filtered > 0) {
                    $disciplineId = $filtered;
                }
            }
        }

        return new self(mode: self::MODE_HOME, disciplineId: $disciplineId);
    }

    public static function forPage(): self
    {
        return new self(mode: self::MODE_PAGE, disciplineId: null);
    }

    public function isHomeMode(): bool
    {
        return $this->mode === self::MODE_HOME;
    }
}
