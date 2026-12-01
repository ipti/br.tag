<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * Contexto mínimo de turma e etapa necessário para o recálculo de média final.
 */
final readonly class ClassroomStageContext
{
    public function __construct(
        public int $classroomId,
        public int $classroomStageId,
        public bool $isMultiStage,
        public bool $isMinorEducation,
    ) {
    }
}
