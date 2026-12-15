<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

use function array_map;
use function is_scalar;

/**
 * Os três lotes ativos de matrícula do módulo `classroom` (telas "Atualizar todos" da turma, R4-CLASSROOM-14 / #1559):
 * quais campos cada lote recebe, quais valores aceita e o que grava em `student_enrollment`.
 *
 * Regra extraída de `DefaultController::actionBatchUpdateTotal`, `actionBatchUpdateTransport` e
 * `actionBatchupdatEnrollment`.
 */
enum EnrollmentBatchKind: string
{
    /** Etapa individual e situação da matrícula. */
    case StageAndStatus = 'stage_and_status';

    /** Transporte escolar. */
    case Transport = 'transport';

    /** Rematrícula. */
    case Reenrollment = 'reenrollment';

    /** Etapas que a tela de etapa e situação oferece (`edcenso_stage_vs_modality.id`), em ordem de id. */
    public const array STAGE_OPTION_IDS = [1, 2, 14, 15, 16, 17, 18, 19, 20, 21, 39, 40, 41, 69, 70];

    /** Situações da matrícula (`StudentEnrollment::getListStatus()`, as chaves). */
    public const array STATUS_IDS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13'];

    /**
     * Os campos do lote que só aceitam valores de uma lista (campo => valores aceitos, como texto). Os lotes de
     * transporte e de rematrícula não têm lista: o campo é uma marca (marcado ou não).
     *
     * @return array<string, list<string>>
     */
    public function acceptedValues(): array
    {
        return match ($this) {
            self::StageAndStatus => [
                'edcenso_stage_vs_modality_fk' => array_map(strval(...), self::STAGE_OPTION_IDS),
                'status' => self::STATUS_IDS,
            ],
            self::Transport, self::Reenrollment => [],
        };
    }

    /**
     * As colunas de `student_enrollment` que o lote grava.
     *
     * @return list<string>
     */
    public function columns(): array
    {
        return match ($this) {
            self::StageAndStatus => ['edcenso_stage_vs_modality_fk', 'status'],
            self::Transport => ['public_transport', 'transport_responsable_government', 'vehicle_type_bus'],
            self::Reenrollment => ['reenrollment'],
        };
    }

    /**
     * O que gravar numa matrícula, a partir dos campos postados dela (já validados por `EnrollmentBatchPolicy`).
     *
     * Transporte marcado grava 1, 2 (governo) e 1 (ônibus); desmarcado grava 0 e NULL nas outras duas colunas (o legado
     * atribuía texto vazio, que o typecast do Yii convertia em NULL: mesmo resultado no banco, agora explícito).
     * Rematrícula grava 1 ou 0. "Marcado" segue a semântica booleana não-vazia do legado: `'0'`, `''` e campo ausente
     * são desmarcados; `'on'` e `'false'` são marcados.
     *
     * @param array<array-key, mixed> $fields os campos postados da matrícula
     *
     * @return array<string, string|null> coluna => valor
     */
    public function valuesToWrite(array $fields): array
    {
        return match ($this) {
            self::StageAndStatus => [
                'edcenso_stage_vs_modality_fk' => self::text($fields['edcenso_stage_vs_modality_fk'] ?? null),
                'status' => self::text($fields['status'] ?? null),
            ],
            self::Transport => self::isChecked($fields['public_transport'] ?? null)
                ? ['public_transport' => '1', 'transport_responsable_government' => '2', 'vehicle_type_bus' => '1']
                : ['public_transport' => '0', 'transport_responsable_government' => null, 'vehicle_type_bus' => null],
            self::Reenrollment => ['reenrollment' => self::isChecked($fields['reenrollment'] ?? null) ? '1' : '0'],
        };
    }

    /**
     * "Marcado" conforme a semântica booleana não-vazia do legado: só null, false, 0, 0.0, '', '0' e array vazio são desmarcados.
     */
    private static function isChecked(mixed $value): bool
    {
        return $value !== null && $value !== false && $value !== 0 && $value !== 0.0 && $value !== '' && $value !== '0' && $value !== [];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
