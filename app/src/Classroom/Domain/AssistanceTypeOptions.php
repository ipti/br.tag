<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

use function is_bool;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;

/**
 * Opções do tipo de atendimento e da modalidade do formulário da turma, extraídas de
 * `DefaultController::actionGetAssistanceType` e `actionUpdateAssistanceTypeDependencies` (R4-CLASSROOM-16).
 *
 * O formulário compara o que foi postado com `==` (comparação frouxa do PHP: `null == 0`, `'1.0' == 1`, `'abc' != 0`).
 * `isPosted()` reproduz essa comparação sem usar `==`, porque o texto devolvido ao navegador depende dela (o golden master
 * do card 09 grava, por exemplo, que um tipo ausente marca "Não se Aplica").
 */
final class AssistanceTypeOptions
{
    public const int NOT_APPLICABLE = 0;
    public const int HOSPITAL = 1;
    public const int SOCIOEDUCATIONAL = 2;
    public const int PRISON = 3;
    public const int COMPLEMENTARY = 4;
    public const int AEE = 5;

    /** @var array<int, string> */
    private const array TYPE_LABELS = [
        self::NOT_APPLICABLE => 'Não se Aplica',
        self::HOSPITAL => 'Classe Hospitalar',
        self::SOCIOEDUCATIONAL => 'Unidade de Internação Socioeducativa',
        self::PRISON => 'Unidade Prisional',
        self::COMPLEMENTARY => 'Atividade Complementar',
        self::AEE => 'Atendimento Educacional Especializado (AEE)',
    ];

    /** @var array<int, string> */
    private const array MODALITY_LABELS = [
        1 => 'Ensino Regular',
        2 => 'Educação Especial - Modalidade Substitutiva',
        3 => 'Educação de Jovens e Adultos (EJA)',
    ];

    /**
     * Os tipos oferecidos pela escola: os quatro primeiros sempre; atividade complementar e AEE só quando a estrutura
     * da escola marca `complementary_activities` e `aee` como 1 ou 2. Sem estrutura (escola sem registro), a lista é vazia.
     *
     * @param mixed $posted                 o `assistance_type` postado (decide qual opção sai marcada)
     * @param mixed $complementaryActivities `school_structure.complementary_activities`
     * @param mixed $aee                    `school_structure.aee`
     *
     * @return list<array{value: int, label: string, selected: bool}>
     */
    public static function forSchool(mixed $posted, mixed $complementaryActivities, mixed $aee): array
    {
        $options = [];
        for ($type = self::NOT_APPLICABLE; $type <= self::PRISON; ++$type) {
            $options[] = self::typeOption($type, $posted);
        }
        if (self::isPosted($complementaryActivities, 1) || self::isPosted($complementaryActivities, 2)) {
            $options[] = self::typeOption(self::COMPLEMENTARY, $posted);
        }
        if (self::isPosted($aee, 1) || self::isPosted($aee, 2)) {
            $options[] = self::typeOption(self::AEE, $posted);
        }

        return $options;
    }

    /**
     * As três modalidades do formulário, com a postada marcada.
     *
     * @return list<array{value: int, label: string, selected: bool}>
     */
    public static function modalities(mixed $postedModality): array
    {
        $options = [];
        foreach (self::MODALITY_LABELS as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label, 'selected' => self::isPosted($postedModality, $value)];
        }

        return $options;
    }

    /**
     * `MaisEdu`: os tipos 1 e 5 participam do Mais Educação.
     */
    public static function maisEducacao(mixed $assistanceType): bool
    {
        return self::isPosted($assistanceType, self::HOSPITAL) || self::isPosted($assistanceType, self::AEE);
    }

    /**
     * `AeeActivity`: só o tipo 5 (AEE) a desliga.
     */
    public static function aeeActivity(mixed $assistanceType): bool
    {
        return !self::isPosted($assistanceType, self::AEE);
    }

    /**
     * Se as modalidades saem na resposta. Preserva o defeito do legado (issue do card 09): a condição original,
     * `$at != 4 || $at != 5`, é sempre verdadeira (nenhum valor é 4 e 5 ao mesmo tempo), então as três modalidades
     * saem para qualquer tipo. A intenção parecia ser `&&`; a correção é de outro card.
     */
    public static function showsModality(mixed $assistanceType): bool
    {
        return !self::isPosted($assistanceType, self::COMPLEMENTARY) || !self::isPosted($assistanceType, self::AEE);
    }

    /**
     * `$posted == $number` do PHP 8 para um valor vindo do POST (texto, lista ou ausente) ou do banco (inteiro, texto ou
     * nulo): `null` só vale 0; texto numérico (com espaços nas pontas, `1.0`, `1e0`) compara pelo número; texto que não é
     * numérico e lista nunca valem um inteiro.
     */
    public static function isPosted(mixed $posted, int $number): bool
    {
        if ($posted === null) {
            return $number === 0;
        }
        if (is_int($posted)) {
            return $posted === $number;
        }
        if (is_float($posted)) {
            return $posted === (float) $number;
        }
        if (is_bool($posted)) {
            return $posted === ($number !== 0);
        }
        if (is_string($posted) && is_numeric($posted)) {
            return (float) $posted === (float) $number;
        }

        return false;
    }

    /**
     * @return array{value: int, label: string, selected: bool}
     */
    private static function typeOption(int $type, mixed $posted): array
    {
        return ['value' => $type, 'label' => self::TYPE_LABELS[$type], 'selected' => self::isPosted($posted, $type)];
    }
}
