<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

use function in_array;

/**
 * Quais etapas de ensino (`edcenso_stage_vs_modality.id`) o formulário oferece para cada tipo de atendimento, extraído de
 * `DefaultController::actionUpdateAssistanceTypeDependencies` (R4-CLASSROOM-16).
 *
 * O legado montava condições em texto SQL (`(id<4 || id>38) && id!=38 && id!=41 && id!=56` e
 * `id!=1 && id!=2 && id!=3 && id!=56`); aqui a regra é um conjunto de ids, equivalente a elas:
 *
 * - tipo 0 (ou ausente, `null == 0`): todas as etapas;
 * - tipo 1 (Mais Educação): os ids 1 a 3 e os maiores que 38, menos 41 e 56 (o 38 já fica de fora por ser `> 38`);
 * - tipos 2 e 3: todas, menos 1, 2, 3 e 56;
 * - qualquer outro valor (4, 5, texto, lista): nenhuma etapa (`StageEmpty`).
 */
final readonly class StageFilterByAssistance
{
    /** @var list<int> */
    private const array MAIS_EDUCACAO_EXCLUDED = [38, 41, 56];

    /** @var list<int> */
    private const array UNIT_EXCLUDED = [1, 2, 3, 56];

    private const string ALL = 'all';
    private const string MAIS_EDUCACAO = 'mais_educacao';
    private const string UNIT = 'unit';
    private const string NONE = 'none';

    private function __construct(private string $rule)
    {
    }

    /**
     * @param mixed $assistanceType o `assistance_type` postado
     */
    public static function forPosted(mixed $assistanceType): self
    {
        if (AssistanceTypeOptions::isPosted($assistanceType, 0)) {
            return new self(self::ALL);
        }
        if (AssistanceTypeOptions::isPosted($assistanceType, 1)) {
            return new self(self::MAIS_EDUCACAO);
        }
        if (AssistanceTypeOptions::isPosted($assistanceType, 2) || AssistanceTypeOptions::isPosted($assistanceType, 3)) {
            return new self(self::UNIT);
        }

        return new self(self::NONE);
    }

    /**
     * `StageEmpty`: o tipo não oferece etapa nenhuma (e o legado nem consultava o banco).
     */
    public function isEmpty(): bool
    {
        return $this->rule === self::NONE;
    }

    public function allows(int $stageId): bool
    {
        return match ($this->rule) {
            self::ALL => true,
            self::MAIS_EDUCACAO => ($stageId < 4 || $stageId > 38) && !in_array($stageId, self::MAIS_EDUCACAO_EXCLUDED, true),
            self::UNIT => !in_array($stageId, self::UNIT_EXCLUDED, true),
            default => false,
        };
    }

    /**
     * O conjunto de ids que a regra mantém, na ordem recebida.
     *
     * @param list<int> $stageIds as etapas do catálogo
     *
     * @return list<int>
     */
    public function allowedIds(array $stageIds): array
    {
        $allowed = [];
        foreach ($stageIds as $stageId) {
            if ($this->allows($stageId)) {
                $allowed[] = $stageId;
            }
        }

        return $allowed;
    }
}
