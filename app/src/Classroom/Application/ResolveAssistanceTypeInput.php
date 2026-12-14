<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function in_array;
use function is_array;

/**
 * DTO imutável de entrada para `ResolveAssistanceTypeService::handle()`: o que o formulário da turma postou em
 * `Classroom[...]` (tipo de atendimento, modalidade e etapa), sem conversão de tipo: o legado comparava os valores crus
 * com `==` (veja `AssistanceTypeOptions::isPosted()`).
 *
 * Dois pedidos usam o mesmo input: `TYPE_OPTIONS` (`actionGetAssistanceType`: as opções de tipo da escola da sessão) e
 * `DEPENDENCIES` (`actionUpdateAssistanceTypeDependencies`: etapas, modalidades e marcas que dependem do tipo).
 * `Classroom` ausente (ou que não é lista) vale como nenhum campo postado.
 */
final readonly class ResolveAssistanceTypeInput
{
    /** `actionGetAssistanceType`. */
    public const string TYPE_OPTIONS = 'type_options';

    /** `actionUpdateAssistanceTypeDependencies`. */
    public const string DEPENDENCIES = 'dependencies';

    public function __construct(
        public string $kind,
        public mixed $assistanceType,
        public mixed $modality,
        public mixed $stage,
    ) {
    }

    /**
     * @param string                  $kind `TYPE_OPTIONS` ou `DEPENDENCIES`
     * @param array<array-key, mixed> $post o POST da requisição
     *
     * @throws ValidationFailedException o pedido não é um dos dois conhecidos
     */
    public static function fromArray(string $kind, array $post): self
    {
        if (!in_array($kind, [self::TYPE_OPTIONS, self::DEPENDENCIES], true)) {
            throw ValidationFailedException::forField('kind', 'Consulta de tipo de atendimento desconhecida.');
        }

        $classroom = $post['Classroom'] ?? null;
        $attributes = is_array($classroom) ? $classroom : [];

        return new self(
            $kind,
            $attributes['assistance_type'] ?? null,
            $attributes['modality'] ?? null,
            $attributes['edcenso_stage_vs_modality_fk'] ?? null,
        );
    }
}
