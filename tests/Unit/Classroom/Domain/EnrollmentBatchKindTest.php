<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\EnrollmentBatchKind;

final class EnrollmentBatchKindTest extends TestCase
{
    /**
     * @return iterable<string, array{EnrollmentBatchKind, array<string, list<string>>}>
     */
    public static function acceptedValuesProvider(): iterable
    {
        yield 'admission: tipo de matrícula (0, 1, 3, 4) e situação na série (0, 1, 2)' => [
            EnrollmentBatchKind::Admission,
            ['admission_type' => ['0', '1', '3', '4'], 'current_stage_situation' => ['0', '1', '2']],
        ];
        yield 'stage and status: etapas da tela e situações 1 a 13' => [
            EnrollmentBatchKind::StageAndStatus,
            [
                'edcenso_stage_vs_modality_fk' => ['1', '2', '14', '15', '16', '17', '18', '19', '20', '21', '39', '40', '41', '69', '70'],
                'status' => ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13'],
            ],
        ];
        yield 'transport: só marca, sem lista' => [EnrollmentBatchKind::Transport, []];
        yield 'reenrollment: só marca, sem lista' => [EnrollmentBatchKind::Reenrollment, []];
    }

    /**
     * @param array<string, list<string>> $expected
     */
    #[DataProvider('acceptedValuesProvider')]
    public function testAcceptedValuesAreTheOnesTheScreenOffers(EnrollmentBatchKind $kind, array $expected): void
    {
        self::assertSame($expected, $kind->acceptedValues());
    }

    /**
     * @return iterable<string, array{EnrollmentBatchKind, list<string>}>
     */
    public static function columnsProvider(): iterable
    {
        yield 'admission' => [EnrollmentBatchKind::Admission, ['admission_type', 'current_stage_situation']];
        yield 'stage and status' => [EnrollmentBatchKind::StageAndStatus, ['edcenso_stage_vs_modality_fk', 'status']];
        yield 'transport' => [EnrollmentBatchKind::Transport, ['public_transport', 'transport_responsable_government', 'vehicle_type_bus']];
        yield 'reenrollment' => [EnrollmentBatchKind::Reenrollment, ['reenrollment']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('columnsProvider')]
    public function testColumnsAreTheOnesTheLegacyActionUpdated(EnrollmentBatchKind $kind, array $expected): void
    {
        self::assertSame($expected, $kind->columns());
    }

    /**
     * @return iterable<string, array{EnrollmentBatchKind, array<array-key, mixed>, array<string, string|null>}>
     */
    public static function valuesProvider(): iterable
    {
        yield 'admission grava os dois campos como texto' => [
            EnrollmentBatchKind::Admission,
            ['admission_type' => '4', 'current_stage_situation' => '2'],
            ['admission_type' => '4', 'current_stage_situation' => '2'],
        ];
        yield 'stage and status grava etapa e situação' => [
            EnrollmentBatchKind::StageAndStatus,
            ['edcenso_stage_vs_modality_fk' => '70', 'status' => '6'],
            ['edcenso_stage_vs_modality_fk' => '70', 'status' => '6'],
        ];
        yield 'campo extra do formulário é ignorado' => [
            EnrollmentBatchKind::Admission,
            ['admission_type' => '1', 'current_stage_situation' => '0', 'outro' => 'x'],
            ['admission_type' => '1', 'current_stage_situation' => '0'],
        ];
        foreach (['1', 'on', 'false', 1, true, 'qualquer texto', ['x']] as $index => $checked) {
            yield "transport marcado ({$index})" => [
                EnrollmentBatchKind::Transport,
                ['public_transport' => $checked],
                ['public_transport' => '1', 'transport_responsable_government' => '2', 'vehicle_type_bus' => '1'],
            ];
        }
        foreach (['0', '', 0, false, null, []] as $index => $unchecked) {
            yield "transport desmarcado ({$index}): 0 e NULL explícito" => [
                EnrollmentBatchKind::Transport,
                ['public_transport' => $unchecked],
                ['public_transport' => '0', 'transport_responsable_government' => null, 'vehicle_type_bus' => null],
            ];
        }
        yield 'transport com campo ausente é desmarcado' => [
            EnrollmentBatchKind::Transport,
            [],
            ['public_transport' => '0', 'transport_responsable_government' => null, 'vehicle_type_bus' => null],
        ];
        yield 'reenrollment marcado' => [EnrollmentBatchKind::Reenrollment, ['reenrollment' => '1'], ['reenrollment' => '1']];
        yield 'reenrollment "on"' => [EnrollmentBatchKind::Reenrollment, ['reenrollment' => 'on'], ['reenrollment' => '1']];
        yield 'reenrollment "0"' => [EnrollmentBatchKind::Reenrollment, ['reenrollment' => '0'], ['reenrollment' => '0']];
        yield 'reenrollment vazio' => [EnrollmentBatchKind::Reenrollment, ['reenrollment' => ''], ['reenrollment' => '0']];
        yield 'reenrollment ausente' => [EnrollmentBatchKind::Reenrollment, [], ['reenrollment' => '0']];
    }

    /**
     * @param array<array-key, mixed>   $fields
     * @param array<string, string|null> $expected
     */
    #[DataProvider('valuesProvider')]
    public function testValuesToWriteFollowTheLegacyAssignments(EnrollmentBatchKind $kind, array $fields, array $expected): void
    {
        self::assertSame($expected, $kind->valuesToWrite($fields));
    }

    public function testEveryWrittenColumnBelongsToTheKind(): void
    {
        foreach (EnrollmentBatchKind::cases() as $kind) {
            $posted = ['admission_type' => '1', 'current_stage_situation' => '1', 'edcenso_stage_vs_modality_fk' => '14', 'status' => '1', 'public_transport' => '1', 'reenrollment' => '1'];
            self::assertSame($kind->columns(), array_keys($kind->valuesToWrite($posted)), $kind->name);
        }
    }
}
