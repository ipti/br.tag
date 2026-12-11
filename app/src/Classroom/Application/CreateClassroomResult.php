<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Resultado de `CreateClassroomService::handle()`.
 *
 * Criada: `classroomId`, `flash` e `message` preenchidos. Recusada: `classroomId` nulo, nada gravado, e o que a
 * tela precisa para voltar a desenhar o formulário (`errors`, `teachingDataErrors` e os atributos tentados).
 */
final readonly class CreateClassroomResult
{
    public const string FLASH_SUCCESS = 'success';

    public const string MESSAGE_CREATED = 'Turma adicionada com sucesso!';

    /**
     * @param array<string, list<string>>       $errors             erros da turma por campo
     * @param list<array<string, list<string>>> $teachingDataErrors erros de cada vínculo, na ordem do `Input` (vazia
     *                                                              se a validação dos vínculos não chegou a rodar)
     * @param array<string, mixed>              $formAttributes     o que veio do formulário (atribuição em massa)
     * @param array<string, mixed>              $computedAttributes colunas definidas pelo cadastro (escola, calendário,
     *                                                              tipo de atendimento e `discipline_*`)
     */
    public function __construct(
        public ?int $classroomId,
        public ?string $flash,
        public ?string $message,
        public array $errors,
        public array $teachingDataErrors,
        public array $formAttributes,
        public array $computedAttributes,
    ) {
    }

    /**
     * @param array<string, mixed> $formAttributes
     * @param array<string, mixed> $computedAttributes
     */
    public static function created(int $classroomId, array $formAttributes, array $computedAttributes): self
    {
        return new self(
            classroomId: $classroomId,
            flash: self::FLASH_SUCCESS,
            message: self::MESSAGE_CREATED,
            errors: [],
            teachingDataErrors: [],
            formAttributes: $formAttributes,
            computedAttributes: $computedAttributes,
        );
    }

    /**
     * @param array<string, list<string>>       $errors
     * @param list<array<string, list<string>>> $teachingDataErrors
     * @param array<string, mixed>              $formAttributes
     * @param array<string, mixed>              $computedAttributes
     */
    public static function rejected(array $errors, array $teachingDataErrors, array $formAttributes, array $computedAttributes): self
    {
        return new self(
            classroomId: null,
            flash: null,
            message: null,
            errors: $errors,
            teachingDataErrors: $teachingDataErrors,
            formAttributes: $formAttributes,
            computedAttributes: $computedAttributes,
        );
    }

    public function wasCreated(): bool
    {
        return $this->classroomId !== null;
    }
}
