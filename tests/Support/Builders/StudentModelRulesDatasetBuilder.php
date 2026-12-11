<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use Faker\Generator;

use function array_merge;
use function str_repeat;
use function strlen;
use function substr;

/**
 * Builder deterministico dos casos de validacao dos 5 models de aluno (R4-STUDENT-08).
 *
 * Usa Faker pt_BR com semente fixa (`20260408`), sem acesso a rede e sem dados reais.
 * Cobre valores validos, campos obrigatorios ausentes, fronteiras de tamanho (exato e +1),
 * formatos (CPF, certidao, e-mail, mascaras) e o cenario `censoimport`.
 */
final class StudentModelRulesDatasetBuilder
{
    public const int SEED = 20260408;

    private readonly Generator $faker;

    public function __construct()
    {
        $this->faker = FakerFactory::create(self::SEED);
    }

    /**
     * @return array{
     *     StudentIdentification: array<string, array{scenario: string, attributes: array<string, mixed>}>,
     *     StudentDocumentsAndAddress: array<string, array{scenario: string, attributes: array<string, mixed>}>,
     *     StudentEnrollment: array<string, array{scenario: string, attributes: array<string, mixed>}>,
     *     StudentRestrictions: array<string, array{scenario: string, attributes: array<string, mixed>}>,
     *     StudentDisorder: array<string, array{scenario: string, attributes: array<string, mixed>}>
     * }
     */
    public function buildAllCases(): array
    {
        /** @var string $validCpf */
        $validCpf = $this->faker->cpf(false);
        $maskedValidCpf = substr($validCpf, 0, 3) . '.' . substr($validCpf, 3, 3) . '.' . substr($validCpf, 6, 3) . '-' . substr($validCpf, 9, 2);
        $validCivilRegister = $this->buildValidCivilRegister('123456015520201000010010000001');
        $invalidDvCivilRegister = substr($validCivilRegister, 0, 30) . (substr($validCivilRegister, 30, 2) === '00' ? '99' : '00');
        $futureYearCivilRegister = $this->buildValidCivilRegister('123456015520991000010010000001');

        return [
            'StudentIdentification' => $this->buildStudentIdentificationCases($validCpf, $maskedValidCpf),
            'StudentDocumentsAndAddress' => $this->buildStudentDocumentsCases(
                $validCpf,
                $maskedValidCpf,
                $validCivilRegister,
                $invalidDvCivilRegister,
                $futureYearCivilRegister
            ),
            'StudentEnrollment' => $this->buildStudentEnrollmentCases(),
            'StudentRestrictions' => $this->buildStudentRestrictionsCases(),
            'StudentDisorder' => $this->buildStudentDisorderCases(),
        ];
    }

    /**
     * @return array<string, array{scenario: string, attributes: array<string, mixed>}>
     */
    private function buildStudentIdentificationCases(string $validCpf, string $maskedValidCpf): array
    {
        $base = [
            'school_inep_id_fk' => '99000008',
            'birthday' => '15/05/2018',
            'sex' => 1,
            'name' => 'Aluno Sintetico Regras',
            'color_race' => 3,
            'filiation' => 1,
            'nationality' => 1,
            'edcenso_nation_fk' => 76,
            'deficiency' => 0,
            'send_year' => 2026,
        ];

        return [
            '01_valid_minimal' => ['scenario' => 'insert', 'attributes' => $base],
            '02_missing_all_required' => ['scenario' => 'insert', 'attributes' => []],
            '03_missing_name' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['name' => ''])],
            '04_optional_uf_and_city_null' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['edcenso_uf_fk' => null, 'edcenso_city_fk' => null])],
            '05_boundary_name_100' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['name' => str_repeat('A', 100)])],
            '06_overflow_name_101' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['name' => str_repeat('A', 101)])],
            '07_boundary_school_inep_8' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['school_inep_id_fk' => '12345678'])],
            '08_overflow_school_inep_9' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['school_inep_id_fk' => '123456789'])],
            '09_boundary_inep_id_12' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['inep_id' => str_repeat('1', 12)])],
            '10_overflow_inep_id_13' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['inep_id' => str_repeat('1', 13)])],
            '11_boundary_birthday_10' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['birthday' => '15/05/2018'])],
            '12_overflow_birthday_11' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['birthday' => '15/05/20180'])],
            '13_boundary_responsable_cpf_11' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['responsable_cpf' => $validCpf])],
            '14_masked_responsable_cpf_14' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['responsable_cpf' => $maskedValidCpf])],
            '15_boundary_responsable_telephone_11' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['responsable_telephone' => '79999999999'])],
            '16_masked_responsable_telephone_15' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['responsable_telephone' => '(79) 99999-9999'])],
            '17_invalid_integer_sex' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['sex' => 'nao-inteiro'])],
            '18_valid_email' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['id_email' => 'aluno.gm@example.org'])],
            '19_invalid_email' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['id_email' => 'email-invalido'])],
            '20_boundary_register_type_2' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['register_type' => '60'])],
            '21_overflow_register_type_3' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['register_type' => '601'])],
            '22_boundary_email_responsable_255' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['email_responsable' => str_repeat('a', 243) . '@example.org'])],
            '23_overflow_email_responsable_256' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['email_responsable' => str_repeat('a', 244) . '@example.org'])],
            '24_boundary_responsable_name_90' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['responsable_name' => str_repeat('N', 90)])],
            '25_overflow_responsable_name_91' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['responsable_name' => str_repeat('N', 91)])],
            '26_boundary_responsable_rg_45' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['responsable_rg' => str_repeat('9', 45)])],
            '27_overflow_responsable_rg_46' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['responsable_rg' => str_repeat('9', 46)])],
            '28_boundary_hash_40' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['hash' => str_repeat('f', 40)])],
            '29_overflow_hash_41' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['hash' => str_repeat('f', 41)])],
        ];
    }

    /**
     * @return array<string, array{scenario: string, attributes: array<string, mixed>}>
     */
    private function buildStudentDocumentsCases(
        string $validCpf,
        string $maskedValidCpf,
        string $validCivilRegister,
        string $invalidDvCivilRegister,
        string $futureYearCivilRegister
    ): array {
        $base = [
            'school_inep_id_fk' => '99000008',
            'residence_zone' => 1,
            'cpf' => '',
        ];

        return [
            '01_valid_minimal_cpf_empty' => ['scenario' => 'insert', 'attributes' => $base],
            '02_missing_required' => ['scenario' => 'insert', 'attributes' => ['cpf' => '']],
            '03_invalid_integer_residence_zone' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['residence_zone' => 'abc'])],
            '04_boundary_cep_8' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['cep' => '49000000'])],
            '05_overflow_cep_9_masked' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['cep' => '49000-000'])],
            '06_boundary_nis_11' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['nis' => '12345678901'])],
            '07_overflow_nis_12' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['nis' => '123456789012'])],
            '08_boundary_term_8' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['civil_certification_term_number' => '12345678'])],
            '09_overflow_term_9' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['civil_certification_term_number' => '123456789'])],
            '10_boundary_rg_20' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['rg_number' => str_repeat('1', 20)])],
            '11_overflow_rg_21' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['rg_number' => str_repeat('1', 21)])],
            '12_boundary_address_100' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['address' => str_repeat('R', 100)])],
            '13_overflow_address_101' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['address' => str_repeat('R', 101)])],
            '14_cpf_valid' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['cpf' => $validCpf])],
            '15_cpf_invalid_digits' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['cpf' => '12345678900'])],
            '16_cpf_all_same_digits' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['cpf' => '11111111111'])],
            '17_cpf_masked_valid' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['cpf' => $maskedValidCpf])],
            '18_cpf_null' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['cpf' => null])],
            '19_cpf_invalid_censoimport' => ['scenario' => 'censoimport', 'attributes' => array_merge($base, ['cpf' => '11111111111'])],
            '20_civil_register_valid' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['civil_register_enrollment_number' => $validCivilRegister])],
            '21_civil_register_invalid_length' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['civil_register_enrollment_number' => '123456'])],
            '22_civil_register_invalid_dv' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['civil_register_enrollment_number' => $invalidDvCivilRegister])],
            '23_civil_register_future_year' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['civil_register_enrollment_number' => $futureYearCivilRegister])],
            '24_civil_register_invalid_censoimport' => ['scenario' => 'censoimport', 'attributes' => array_merge($base, ['civil_register_enrollment_number' => '123456'])],
            '25_overflow_civil_register_33_censoimport' => ['scenario' => 'censoimport', 'attributes' => array_merge($base, ['civil_register_enrollment_number' => str_repeat('1', 33)])],
            '26_boundary_register_type_2' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['register_type' => '70'])],
            '27_overflow_register_type_3' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['register_type' => '701'])],
            '28_boundary_student_fk_12' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['student_fk' => str_repeat('1', 12)])],
            '29_overflow_student_fk_13' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['student_fk' => str_repeat('1', 13)])],
            '30_boundary_number_10' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['number' => str_repeat('1', 10)])],
            '31_overflow_number_11' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['number' => str_repeat('1', 11)])],
            '32_boundary_civil_certification_sheet_4' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['civil_certification_sheet' => '1234'])],
            '33_overflow_civil_certification_sheet_5' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['civil_certification_sheet' => '12345'])],
            '34_boundary_neighborhood_50' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['neighborhood' => str_repeat('B', 50)])],
            '35_overflow_neighborhood_51' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['neighborhood' => str_repeat('B', 51)])],
            '36_boundary_hash_40' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['hash' => str_repeat('a', 40)])],
            '37_overflow_hash_41' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['hash' => str_repeat('a', 41)])],
        ];
    }

    /**
     * @return array<string, array{scenario: string, attributes: array<string, mixed>}>
     */
    private function buildStudentEnrollmentCases(): array
    {
        $base = [
            'school_inep_id_fk' => '99000008',
            'student_fk' => 1,
        ];

        return [
            '01_valid_minimal' => ['scenario' => 'insert', 'attributes' => $base],
            '02_missing_required' => ['scenario' => 'insert', 'attributes' => []],
            '03_invalid_integer_status' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['status' => 'invalido'])],
            '04_boundary_observation_200' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['observation' => str_repeat('O', 200)])],
            '05_overflow_observation_201' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['observation' => str_repeat('O', 201)])],
            '06_boundary_school_inep_8' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['school_inep_id_fk' => '12345678'])],
            '07_overflow_school_inep_9' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['school_inep_id_fk' => '123456789'])],
            '08_boundary_enrollment_id_12' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['enrollment_id' => str_repeat('2', 12)])],
            '09_overflow_enrollment_id_13' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['enrollment_id' => str_repeat('2', 13)])],
            '10_boundary_register_type_2' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['register_type' => '80'])],
            '11_overflow_register_type_3' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['register_type' => '801'])],
            '12_boundary_hash_40' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['hash' => str_repeat('e', 40)])],
            '13_overflow_hash_41' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['hash' => str_repeat('e', 41)])],
        ];
    }

    /**
     * @return array<string, array{scenario: string, attributes: array<string, mixed>}>
     */
    private function buildStudentRestrictionsCases(): array
    {
        $base = [
            'student_fk' => 1,
            'celiac' => 0,
            'diabetes' => 0,
            'hypertension' => 0,
            'iron_deficiency_anemia' => 0,
            'sickle_cell_anemia' => 0,
            'lactose_intolerance' => 0,
            'malnutrition' => 0,
            'obesity' => 0,
        ];

        return [
            '01_valid_minimal' => ['scenario' => 'insert', 'attributes' => $base],
            '02_missing_required' => ['scenario' => 'insert', 'attributes' => []],
            '03_invalid_integer_celiac' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['celiac' => 'sim'])],
            '04_boundary_others_200' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['others' => str_repeat('A', 200)])],
            '05_overflow_others_201' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['others' => str_repeat('A', 201)])],
        ];
    }

    /**
     * @return array<string, array{scenario: string, attributes: array<string, mixed>}>
     */
    private function buildStudentDisorderCases(): array
    {
        $base = [
            'student_fk' => 1,
        ];

        return [
            '01_valid_minimal' => ['scenario' => 'insert', 'attributes' => $base],
            '02_missing_required' => ['scenario' => 'insert', 'attributes' => []],
            '03_invalid_integer_tdah' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['tdah' => 'sim'])],
            '04_boundary_others_200' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['others' => str_repeat('D', 200)])],
            '05_overflow_others_201' => ['scenario' => 'insert', 'attributes' => array_merge($base, ['others' => str_repeat('D', 201)])],
        ];
    }

    /**
     * Calcula os 2 digitos verificadores da matricula de certidao civil (30 digitos -> 32 digitos)
     * com o mesmo algoritmo ponderado de `StudentDocumentsAndAddressValidation::validateCertidao`.
     */
    private function buildValidCivilRegister(string $first30Digits): string
    {
        $dv1 = $this->weightedSumCertidao($first30Digits) % 11;
        $dv1 = $dv1 > 9 ? 1 : $dv1;

        $dv2 = $this->weightedSumCertidao($first30Digits . $dv1) % 11;
        $dv2 = $dv2 > 9 ? 1 : $dv2;

        return $first30Digits . $dv1 . $dv2;
    }

    private function weightedSumCertidao(string $number): int
    {
        $sum = 0;
        $length = strlen($number);
        $multiplier = 32 - $length;

        for ($i = 0; $i < $length; $i++) {
            $sum += ((int) $number[$i]) * $multiplier;
            $multiplier = $multiplier === 10 ? 0 : $multiplier + 1;
        }

        return $sum;
    }
}
