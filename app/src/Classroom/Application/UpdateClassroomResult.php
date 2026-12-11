<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Resultado de `UpdateClassroomService::handle()`.
 *
 * Atualizada: `flash` e `message` preenchidos. Recusada: nada foi gravado, e o que a tela precisa para voltar a
 * desenhar o formulário (`errors`, `teachingDataErrors` e os atributos tentados).
 */
final readonly class UpdateClassroomResult
{
    public const string FLASH_SUCCESS = 'success';

    public const string MESSAGE_UPDATED = 'Turma atualizada com sucesso!';

    /**
     * @param array<string, list<string>>       $errors             erros da turma por campo
     * @param list<array<string, list<string>>> $teachingDataErrors erros de cada vínculo, na ordem do `Input` (vazia
     *                                                              se a validação dos vínculos não chegou a rodar)
     * @param array<string, mixed>              $formAttributes     o que veio do formulário (atribuição em massa)
     * @param array<string, mixed>              $computedAttributes colunas definidas pela atualização (calendário,
     *                                                              tipo de atendimento e `discipline_*`)
     */
    public function __construct(
        public bool $isUpdated,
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
    public static function updated(array $formAttributes, array $computedAttributes): self
    {
        return new self(
            isUpdated: true,
            flash: self::FLASH_SUCCESS,
            message: self::MESSAGE_UPDATED,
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
            isUpdated: false,
            flash: null,
            message: null,
            errors: $errors,
            teachingDataErrors: $teachingDataErrors,
            formAttributes: $formAttributes,
            computedAttributes: $computedAttributes,
        );
    }

    public function wasUpdated(): bool
    {
        return $this->isUpdated;
    }
}
