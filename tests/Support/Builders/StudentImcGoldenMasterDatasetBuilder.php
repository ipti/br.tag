<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use CDbConnection;
use DateInterval;
use DateTimeImmutable;

use function sprintf;

/**
 * Builder deterministico do dataset do golden master de `StudentIMCController` (R4-STUDENT-09).
 *
 * Calcula os nascimentos a partir da data atual (idade exata + 6 meses atras) para que o snapshot
 * nunca envelheca nem dependa do dia da execucao.
 */
final class StudentImcGoldenMasterDatasetBuilder
{
    private readonly StudentGoldenMasterDatasetBuilder $baseBuilder;

    public function __construct(private readonly CDbConnection $db)
    {
        $this->baseBuilder = new StudentGoldenMasterDatasetBuilder($this->db);
    }

    /**
     * @return array{
     *     schoolInepId: string,
     *     schoolYear: int,
     *     userId: int,
     *     students: array{
     *         criancaMasc8: int,
     *         criancaFem8: int,
     *         idade4: int,
     *         idade5: int,
     *         idade18: int,
     *         idade19: int,
     *         adulto25: int,
     *         semImc: int,
     *         umImc: int,
     *         variosImc: int
     *     },
     *     imcIds: array{
     *         paraUpdate: int,
     *         paraDelete: int
     *     }
     * }
     */
    public function seedImcDataset(): array
    {
        $base = $this->baseBuilder->seedBase();
        $this->seedImcClassifications();

        $criancaMasc8 = $this->insertStudentWithAge('Aluno IMC Masc 8', 8, 1, '990900000001');
        $criancaFem8 = $this->insertStudentWithAge('Aluno IMC Fem 8', 8, 2, '990900000002');
        $idade4 = $this->insertStudentWithAge('Aluno IMC Idade 4', 4, 1, '990900000003');
        $idade5 = $this->insertStudentWithAge('Aluno IMC Idade 5', 5, 1, '990900000004');
        $idade18 = $this->insertStudentWithAge('Aluno IMC Idade 18', 18, 2, '990900000005');
        $idade19 = $this->insertStudentWithAge('Aluno IMC Idade 19', 19, 1, '990900000006');
        $adulto25 = $this->insertStudentWithAge('Aluno IMC Adulto 25', 25, 1, '990900000007');
        $semImc = $this->insertStudentWithAge('Aluno IMC Zero', 10, 1, '990900000008');
        $umImc = $this->insertStudentWithAge('Aluno IMC Um', 10, 1, '990900000009');
        $variosImc = $this->insertStudentWithAge('Aluno IMC Varios', 10, 2, '990900000010');

        $imcUm = $this->insertImc($umImc, 140, 35.0, 17.86, 4);
        $this->db->createCommand()->insert('student_disorder', [
            'student_fk' => $umImc,
            'tdah' => 0,
            'food_allergies' => 0,
        ]);
        $disorderId = (int) $this->db->getLastInsertID();
        $this->db->createCommand()->insert('student_disorder_history', [
            'student_fk' => $umImc,
            'student_disorder_fk' => $disorderId,
            'student_imc_fk' => $imcUm,
            'tdah' => 0,
            'food_allergies' => 0,
        ]);

        $this->insertImc($variosImc, 140, 30.0, 15.00, 4);
        $imcParaDelete = $this->insertImc($variosImc, 140, 36.0, 18.00, 5);
        $this->insertImc($variosImc, 140, 40.0, 20.00, 5);

        return [
            'schoolInepId' => $base['schoolInepId'],
            'schoolYear' => $base['schoolYear'],
            'userId' => $base['userId'],
            'students' => [
                'criancaMasc8' => $criancaMasc8,
                'criancaFem8' => $criancaFem8,
                'idade4' => $idade4,
                'idade5' => $idade5,
                'idade18' => $idade18,
                'idade19' => $idade19,
                'adulto25' => $adulto25,
                'semImc' => $semImc,
                'umImc' => $umImc,
                'variosImc' => $variosImc,
            ],
            'imcIds' => [
                'paraUpdate' => $imcUm,
                'paraDelete' => $imcParaDelete,
            ],
        ];
    }

    private function seedImcClassifications(): void
    {
        $labels = [
            1 => 'Desnutricao Grave',
            2 => 'Desnutricao Moderada',
            3 => 'Desnutricao',
            4 => 'Normal',
            5 => 'Sobrepeso',
            6 => 'Obesidade',
        ];

        foreach ($labels as $id => $classification) {
            $exists = (int) $this->db->createCommand(
                'SELECT COUNT(*) FROM student_imc_classification WHERE id = :id'
            )->queryScalar([':id' => $id]);

            if ($exists === 0) {
                $this->db->createCommand()->insert('student_imc_classification', [
                    'id' => $id,
                    'classification' => $classification,
                ]);
            }
        }
    }

    private function insertStudentWithAge(string $name, int $yearsOld, int $sex, string $inepId): int
    {
        $birthday = (new DateTimeImmutable('today'))
            ->sub(new DateInterval(sprintf('P%dY6M', $yearsOld)))
            ->format('d/m/Y');

        return $this->baseBuilder->insertExistingStudent(
            $name,
            [
                'inep_id' => $inepId,
                'birthday' => $birthday,
                'sex' => $sex,
                'deficiency' => 0,
                'deficiency_type_autism' => 0,
            ]
        );
    }

    private function insertImc(int $studentId, int $height, float $weight, float $imc, int $classificationFk): int
    {
        $this->db->createCommand()->insert('student_imc', [
            'student_fk' => $studentId,
            'height' => $height,
            'weight' => $weight,
            'IMC' => $imc,
            'student_imc_classification_fk' => $classificationFk,
            'created_at' => '2026-03-01 10:00:00',
        ]);

        return (int) $this->db->getLastInsertID();
    }
}
