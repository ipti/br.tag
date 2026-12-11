<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function is_array;

/**
 * DTO imutável de entrada para `UpdateClassroomService::handle()` (o POST do formulário de atualizar turma).
 *
 * `fromArray()` só confere o formato (JSON de `disciplines` e `teachingData`, ids inteiros); as regras de cadastro
 * (tipo de atendimento, dias da semana) são do service e a validação dos campos é do model. A escola postada é
 * descartada aqui (SEC-2): a turma fica com a escola gravada.
 */
final readonly class UpdateClassroomInput
{
    /**
     * @param int                           $classroomId     id da turma (da URL), já conferido contra a escola da sessão pela action
     * @param array<string, mixed>          $classroom       campo `Classroom` do formulário, sem `school_inep_fk`
     * @param string|null                   $calendarFk      campo `calendar_fk` do formulário
     * @param array<array-key, mixed>       $disciplines     o JSON de `disciplines`, indexado pelo id da disciplina
     * @param list<TeachingAssignmentInput> $teachingData    os vínculos de professor (substituem os atuais)
     * @param string|null                   $gradeRule       campo `grade_rules` do formulário (regra de avaliação da turma)
     * @param array<int, string>            $stageGradeRules `grade_rules_<id da etapa>` => regra de avaliação da etapa
     */
    public function __construct(
        public int $classroomId,
        public array $classroom,
        public ?string $calendarFk,
        public array $disciplines,
        public array $teachingData,
        public ?string $gradeRule,
        public array $stageGradeRules,
    ) {
    }

    /**
     * O formulário só é tratado como envio quando os três campos chegam (como o legado: `isset` nos três; a edição,
     * diferente da criação, não exige `events`).
     *
     * @param array<array-key, mixed> $post
     */
    public static function isSubmission(array $post): bool
    {
        return isset($post['Classroom'], $post['teachingData'], $post['disciplines']);
    }

    /**
     * @param array<array-key, mixed> $post
     *
     * @throws ValidationFailedException
     */
    public static function fromArray(int $classroomId, array $post): self
    {
        $classroom = $post['Classroom'] ?? null;
        if (!is_array($classroom)) {
            throw ValidationFailedException::forField('Classroom', 'Dados da turma inválidos.');
        }

        $attributes = [];
        foreach ($classroom as $name => $value) {
            $attributes[(string) $name] = $value;
        }
        // A escola gravada da turma não muda pelo POST (SEC-2): o campo é descartado.
        unset($attributes['school_inep_fk']);

        $disciplines = CreateClassroomInput::readDisciplines($post);
        $teachingData = CreateClassroomInput::readTeachingData($post);

        return new self(
            classroomId: $classroomId,
            classroom: $attributes,
            calendarFk: CreateClassroomInput::text($post['calendar_fk'] ?? null),
            disciplines: $disciplines,
            teachingData: $teachingData,
            gradeRule: CreateClassroomInput::text($post['grade_rules'] ?? null),
            stageGradeRules: CreateClassroomInput::readStageGradeRules($post),
        );
    }
}
