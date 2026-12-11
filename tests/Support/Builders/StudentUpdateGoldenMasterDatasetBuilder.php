<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use CDbConnection;

use function array_replace_recursive;

/**
 * Builder deterministico do dataset do golden master de atualizacao de aluno (R4-STUDENT-05).
 *
 * Reaproveita `StudentGoldenMasterDatasetBuilder` (semente fixa `20260404`, sem dados reais)
 * e prepara:
 * - um aluno completo (ficha, documentos, restricoes, transtornos, 1 matricula em turma-1 e 2 vacinas);
 * - um segundo aluno com CPF conhecido (para duplicidade);
 * - um aluno sem vacinas (para testar inclusao inicial de vacinas);
 * - um aluno sem linha em `student_documents_and_address` (para testar criacao sob demanda no update).
 */
final class StudentUpdateGoldenMasterDatasetBuilder
{
    private readonly StudentGoldenMasterDatasetBuilder $baseBuilder;

    public function __construct(private readonly CDbConnection $db)
    {
        $this->baseBuilder = new StudentGoldenMasterDatasetBuilder($this->db);
    }

    /**
     * Semeia toda a base do golden master de `actionUpdate`.
     *
     * @return array{
     *     schoolInepId: string,
     *     schoolYear: int,
     *     userId: int,
     *     classrooms: array<string, int>,
     *     vaccines: array<string, int>,
     *     primaryStudent: array{id: int, inep_id: string, name: string, cpf: string, term: string},
     *     otherStudent: array{id: int, cpf: string},
     *     noVaccinesStudent: array{id: int, inep_id: string, name: string, cpf: string, term: string},
     *     noDocsStudent: array{id: int, inep_id: string, name: string}
     * }
     */
    public function seedUpdateDataset(): array
    {
        $base = $this->baseBuilder->seedBase();

        $primaryCpf = $this->baseBuilder->nextValidCpf();
        $primaryInep = '990500000001';
        $primaryTerm = 'UPD00001';
        $primaryName = 'Aluno GM Update Principal';
        $primaryId = $this->baseBuilder->insertExistingStudent(
            $primaryName,
            ['inep_id' => $primaryInep],
            ['cpf' => $primaryCpf, 'civil_certification_term_number' => $primaryTerm]
        );
        $this->insertDefaultRestrictions($primaryId);
        $this->insertDefaultDisorder($primaryId);
        $this->insertEnrollment($primaryId, $primaryInep, $base['classrooms']['turma-1']);
        $this->insertVaccine($primaryId, $base['vaccines']['vacina-1']);
        $this->insertVaccine($primaryId, $base['vaccines']['vacina-2']);

        $otherCpf = $this->baseBuilder->nextValidCpf();
        $otherId = $this->baseBuilder->insertExistingStudent(
            'Aluno GM Update Outro CPF',
            ['inep_id' => '990500000002'],
            ['cpf' => $otherCpf, 'civil_certification_term_number' => 'UPD00002']
        );

        $noVacCpf = $this->baseBuilder->nextValidCpf();
        $noVacInep = '990500000003';
        $noVacTerm = 'UPD00003';
        $noVacName = 'Aluno GM Update Sem Vacinas';
        $noVacId = $this->baseBuilder->insertExistingStudent(
            $noVacName,
            ['inep_id' => $noVacInep],
            ['cpf' => $noVacCpf, 'civil_certification_term_number' => $noVacTerm]
        );
        $this->insertDefaultRestrictions($noVacId);
        $this->insertDefaultDisorder($noVacId);

        $noDocsInep = '990500000004';
        $noDocsName = 'Aluno GM Update Sem Documentos';
        $this->db->createCommand()->insert('student_identification', [
            'school_inep_id_fk' => StudentGoldenMasterDatasetBuilder::SCHOOL_INEP_ID,
            'inep_id' => $noDocsInep,
            'name' => $noDocsName,
            'birthday' => '10/04/2017',
            'sex' => 1,
            'color_race' => 3,
            'filiation' => 1,
            'filiation_1' => 'Mae GM Sem Docs',
            'nationality' => 1,
            'edcenso_nation_fk' => StudentGoldenMasterDatasetBuilder::NATION_BRASIL,
            'deficiency' => 0,
            'send_year' => StudentGoldenMasterDatasetBuilder::SCHOOL_YEAR,
        ]);
        $noDocsId = (int) $this->db->getLastInsertID();

        return [
            'schoolInepId' => $base['schoolInepId'],
            'schoolYear' => $base['schoolYear'],
            'userId' => $base['userId'],
            'classrooms' => $base['classrooms'],
            'vaccines' => $base['vaccines'],
            'primaryStudent' => [
                'id' => $primaryId,
                'inep_id' => $primaryInep,
                'name' => $primaryName,
                'cpf' => $primaryCpf,
                'term' => $primaryTerm,
            ],
            'otherStudent' => [
                'id' => $otherId,
                'cpf' => $otherCpf,
            ],
            'noVaccinesStudent' => [
                'id' => $noVacId,
                'inep_id' => $noVacInep,
                'name' => $noVacName,
                'cpf' => $noVacCpf,
                'term' => $noVacTerm,
            ],
            'noDocsStudent' => [
                'id' => $noDocsId,
                'inep_id' => $noDocsInep,
                'name' => $noDocsName,
            ],
        ];
    }

    public function nextValidCpf(): string
    {
        return $this->baseBuilder->nextValidCpf();
    }

    /**
     * Monta o payload `$_POST` completo para `actionUpdate`.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    public function buildUpdatePost(
        string $name,
        string $inepId,
        string $cpf,
        string $term,
        array $overrides = []
    ): array {
        $base = [
            'StudentIdentification' => [
                'school_inep_id_fk' => StudentGoldenMasterDatasetBuilder::SCHOOL_INEP_ID,
                'inep_id' => $inepId,
                'name' => $name,
                'birthday' => '10/04/2017',
                'sex' => '1',
                'color_race' => '3',
                'filiation' => '1',
                'filiation_1' => 'Mae Preexistente GM',
                'nationality' => '1',
                'edcenso_nation_fk' => (string) StudentGoldenMasterDatasetBuilder::NATION_BRASIL,
                'deficiency' => '0',
                'send_year' => (string) StudentGoldenMasterDatasetBuilder::SCHOOL_YEAR,
                'id_indigenous_people' => '',
            ],
            'StudentDocumentsAndAddress' => [
                'school_inep_id_fk' => StudentGoldenMasterDatasetBuilder::SCHOOL_INEP_ID,
                'residence_zone' => '1',
                'cpf' => $cpf,
                'civil_certification_term_number' => $term,
            ],
            'StudentRestrictions' => [
                'celiac' => '0',
                'diabetes' => '0',
                'hypertension' => '0',
                'iron_deficiency_anemia' => '0',
                'sickle_cell_anemia' => '0',
                'lactose_intolerance' => '0',
                'malnutrition' => '0',
                'obesity' => '0',
                'others' => '',
            ],
            'StudentDisorder' => [
                'tdah' => '0',
                'depressao' => '0',
                'tab' => '0',
                'toc' => '0',
                'tag' => '0',
                'tod' => '0',
                'tcne' => '0',
                'others' => '',
            ],
        ];

        /** @var array<string, mixed> $merged */
        $merged = array_replace_recursive($base, $overrides);

        return $merged;
    }

    private function insertDefaultRestrictions(int $studentId): void
    {
        $this->db->createCommand()->insert('student_restrictions', [
            'student_fk' => $studentId,
            'celiac' => 0,
            'diabetes' => 0,
            'hypertension' => 0,
            'iron_deficiency_anemia' => 0,
            'sickle_cell_anemia' => 0,
            'lactose_intolerance' => 0,
            'malnutrition' => 0,
            'obesity' => 0,
            'others' => '',
        ]);
    }

    private function insertDefaultDisorder(int $studentId): void
    {
        $this->db->createCommand()->insert('student_disorder', [
            'student_fk' => $studentId,
            'tdah' => 0,
            'depressao' => 0,
            'tab' => 0,
            'toc' => 0,
            'tag' => 0,
            'tod' => 0,
            'tcne' => 0,
            'others' => '',
        ]);
    }

    private function insertEnrollment(int $studentId, string $studentInep, int $classroomId): void
    {
        $this->db->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => StudentGoldenMasterDatasetBuilder::SCHOOL_INEP_ID,
            'student_fk' => $studentId,
            'student_inep_id' => $studentInep,
            'classroom_fk' => $classroomId,
            'status' => 1,
            'create_date' => '2026-02-01',
            'enrollment_date' => '2026-02-01',
            'daily_order' => 1,
        ]);
    }

    private function insertVaccine(int $studentId, int $vaccineId): void
    {
        $this->db->createCommand()->insert('student_vaccine', [
            'student_id' => $studentId,
            'vaccine_id' => $vaccineId,
        ]);
    }
}
