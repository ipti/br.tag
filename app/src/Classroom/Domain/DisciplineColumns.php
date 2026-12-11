<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

use function in_array;
use function is_bool;
use function is_int;
use function is_numeric;
use function is_string;

/**
 * As 26 colunas `discipline_*` de `classroom` a partir do mapa `{id da disciplina => 0|1|2}` que a tela envia.
 *
 * Reproduz `DefaultController::setDisciplines` e `verifyDiscipline`: colunas nulas quando o atendimento é
 * atividade complementar ou AEE ou quando a etapa é 1, 2, 3 ou 65; senão o valor da tela, com `0` quando ausente.
 */
final class DisciplineColumns
{
    /** @var array<int, string> id da disciplina (`edcenso_discipline.id`) => coluna de `classroom` */
    public const array COLUMN_BY_DISCIPLINE_ID = [
        1 => 'discipline_chemistry',
        2 => 'discipline_physics',
        3 => 'discipline_mathematics',
        4 => 'discipline_biology',
        5 => 'discipline_science',
        6 => 'discipline_language_portuguese_literature',
        7 => 'discipline_foreign_language_english',
        8 => 'discipline_foreign_language_spanish',
        9 => 'discipline_foreign_language_other',
        10 => 'discipline_arts',
        11 => 'discipline_physical_education',
        12 => 'discipline_history',
        13 => 'discipline_geography',
        14 => 'discipline_philosophy',
        16 => 'discipline_informatics',
        17 => 'discipline_professional_disciplines',
        20 => 'discipline_special_education_and_inclusive_practices',
        21 => 'discipline_sociocultural_diversity',
        23 => 'discipline_libras',
        25 => 'discipline_pedagogical',
        26 => 'discipline_religious',
        27 => 'discipline_native_language',
        28 => 'discipline_social_study',
        29 => 'discipline_sociology',
        30 => 'discipline_foreign_language_franch',
        99 => 'discipline_others',
    ];

    /** @var list<int> etapas (`edcenso_stage_vs_modality.id`) em que as colunas ficam nulas */
    public const array NULLING_STAGES = [1, 2, 3, 65];

    /**
     * @param array<array-key, mixed> $disciplines o JSON decodificado da tela, indexado pelo id da disciplina
     * @param AssistanceType|null     $type        tipo de atendimento já definido (ou `null` se ainda não definido)
     * @param int|null                $stage       etapa da turma já definida (ou `null` se ainda não definida)
     *
     * @return array<string, int|null> coluna => valor
     */
    public static function resolve(array $disciplines, ?AssistanceType $type, ?int $stage): array
    {
        $putNull = $type === AssistanceType::Complementary
            || $type === AssistanceType::Aee
            || ($stage !== null && in_array($stage, self::NULLING_STAGES, true));

        $columns = [];
        foreach (self::COLUMN_BY_DISCIPLINE_ID as $disciplineId => $column) {
            $columns[$column] = $putNull ? null : self::toInt($disciplines[$disciplineId] ?? 0);
        }

        return $columns;
    }

    /**
     * O legado grava o valor cru no ActiveRecord e o banco o converte; aqui a conversão é explícita. O que não é
     * número vira 0 (o MySQL sem modo estrito faz o mesmo com texto não numérico).
     */
    private static function toInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        return 0;
    }
}
