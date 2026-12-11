<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function is_array;
use function is_int;
use function is_object;
use function is_string;
use function json_decode;
use function preg_match;

/**
 * DTO imutável de entrada para `CreateClassroomService::handle()` (o POST do formulário de criar turma).
 *
 * `fromArray()` só confere o formato (JSON de `disciplines` e `teachingData`, ids inteiros); as regras de cadastro
 * (escola, tipo de atendimento, dias da semana) são do service e a validação dos campos é do model.
 */
final readonly class CreateClassroomInput
{
    /**
     * @param array<string, mixed>            $classroom      campo `Classroom` do formulário, sem `school_inep_fk` (a escola vem da sessão)
     * @param string|null                     $postedSchool   `school_inep_fk` postado (descartado pela política da escola)
     * @param string|null                     $calendarFk     campo `calendar_fk` do formulário
     * @param array<array-key, mixed>         $disciplines    o JSON de `disciplines`, indexado pelo id da disciplina
     * @param list<TeachingAssignmentInput>   $teachingData   os vínculos de professor
     * @param string|null                     $gradeRule      campo `grade_rules` do formulário (regra de avaliação da turma)
     * @param array<int, string>              $stageGradeRules `grade_rules_<id da etapa>` => regra de avaliação da etapa
     */
    public function __construct(
        public array $classroom,
        public ?string $postedSchool,
        public ?string $calendarFk,
        public array $disciplines,
        public array $teachingData,
        public ?string $gradeRule,
        public array $stageGradeRules,
    ) {
    }

    /**
     * O formulário só é tratado como envio quando os quatro campos chegam (como o legado: `isset` nos quatro).
     *
     * @param array<array-key, mixed> $post
     */
    public static function isSubmission(array $post): bool
    {
        return isset($post['Classroom'], $post['teachingData'], $post['disciplines'], $post['events']);
    }

    /**
     * @param array<array-key, mixed> $post
     *
     * @throws ValidationFailedException
     */
    public static function fromArray(array $post): self
    {
        $classroom = $post['Classroom'] ?? null;
        if (!is_array($classroom)) {
            throw ValidationFailedException::forField('Classroom', 'Dados da turma inválidos.');
        }

        $attributes = [];
        foreach ($classroom as $name => $value) {
            $attributes[(string) $name] = $value;
        }
        $postedSchool = is_string($attributes['school_inep_fk'] ?? null) ? $attributes['school_inep_fk'] : null;
        unset($attributes['school_inep_fk']);

        $disciplines = self::readDisciplines($post);
        $teachingData = self::readTeachingData($post);
        $stageGradeRules = self::readStageGradeRules($post);

        return new self(
            classroom: $attributes,
            postedSchool: $postedSchool,
            calendarFk: self::text($post['calendar_fk'] ?? null),
            disciplines: $disciplines,
            teachingData: $teachingData,
            gradeRule: self::text($post['grade_rules'] ?? null),
            stageGradeRules: $stageGradeRules,
        );
    }

    /**
     * O JSON de `disciplines` do POST, como mapa. Compartilhado com `UpdateClassroomInput`.
     *
     * @param array<array-key, mixed> $post
     *
     * @return array<array-key, mixed>
     *
     * @throws ValidationFailedException
     */
    public static function readDisciplines(array $post): array
    {
        $disciplinesRaw = $post['disciplines'] ?? null;
        $disciplines = is_string($disciplinesRaw) ? json_decode($disciplinesRaw, true) : null;
        if (!is_array($disciplines)) {
            throw ValidationFailedException::forField('disciplines', 'Dados da turma inválidos.');
        }

        return $disciplines;
    }

    /**
     * O JSON de `teachingData` do POST, um vínculo por elemento. Compartilhado com `UpdateClassroomInput`.
     *
     * @param array<array-key, mixed> $post
     *
     * @return list<TeachingAssignmentInput>
     *
     * @throws ValidationFailedException
     */
    public static function readTeachingData(array $post): array
    {
        $teachingRaw = $post['teachingData'] ?? null;
        $decoded = is_string($teachingRaw) ? json_decode($teachingRaw) : null;
        if (!is_array($decoded)) {
            throw ValidationFailedException::forField('teachingData', 'Dados da turma inválidos.');
        }
        $teachingData = [];
        foreach ($decoded as $assignment) {
            if (!is_object($assignment)) {
                throw ValidationFailedException::forField('teachingData', 'Dados da turma inválidos.');
            }
            $teachingData[] = TeachingAssignmentInput::fromObject($assignment);
        }

        return $teachingData;
    }

    /**
     * As regras de avaliação por etapa (`grade_rules_<id da etapa>`). Compartilhado com `UpdateClassroomInput`.
     *
     * @param array<array-key, mixed> $post
     *
     * @return array<int, string>
     */
    public static function readStageGradeRules(array $post): array
    {
        $stageGradeRules = [];
        foreach ($post as $key => $value) {
            if (is_string($key) && is_string($value) && preg_match('/^grade_rules_(\d+)$/', $key, $matches) === 1) {
                $stageGradeRules[(int) $matches[1]] = $value;
            }
        }

        return $stageGradeRules;
    }

    /**
     * Texto de um campo escalar do POST (inteiro vira texto), ou `null`. Compartilhado com `UpdateClassroomInput`.
     */
    public static function text(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        return is_int($value) ? (string) $value : null;
    }
}
