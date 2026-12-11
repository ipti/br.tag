<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use CDbConnection;
use RuntimeException;

/**
 * Builder deterministico do dataset dos golden masters de transferencia e exclusao (R4-STUDENT-07).
 *
 * Reaproveita `StudentGoldenMasterDatasetBuilder` (semente fixa `20260404`, sem `ClassroomDataBuilder`
 * e sem dados reais). Semeia tres escolas (origem, destino e escola sem turmas), turmas do ano
 * (livre, 1 vaga, lotada e outro ano), alunos e matriculas cobrindo todos os cenarios de
 * `actionTransfer`, `actionGetTransferClassrooms`, `actionDelete` e `actionGetGradesAndFrequency`.
 */
final class StudentTransferGoldenMasterDatasetBuilder
{
    public const string DEST_SCHOOL_INEP_ID = '99000007';
    public const string EMPTY_SCHOOL_INEP_ID = '99000008';
    public const int DISCIPLINE_MATEMATICA = 3;

    private readonly StudentGoldenMasterDatasetBuilder $baseBuilder;

    public function __construct(private readonly CDbConnection $db)
    {
        $this->baseBuilder = new StudentGoldenMasterDatasetBuilder($this->db);
    }

    /**
     * @return array{
     *     originSchoolInepId: string,
     *     destSchoolInepId: string,
     *     emptySchoolInepId: string,
     *     schoolYear: int,
     *     userId: int,
     *     classrooms: array{origin: int, destLivre: int, destUmaVaga: int, destLotada: int, destOutroAno: int},
     *     students: array{
     *         ativo: int,
     *         comDestinoExistente: int,
     *         outro: int,
     *         semMatricula: int,
     *         comMatriculaLimpa: int,
     *         comMatriculaBloqueada: int,
     *         comNota: int,
     *         comFalta: int,
     *         soGradeResults: int
     *     },
     *     enrollments: array{
     *         ativoOrigem: int,
     *         comDestinoOrigem: int,
     *         comDestinoExistente: int,
     *         outroOrigem: int,
     *         limpa: int,
     *         bloqueadaLimpa: int,
     *         bloqueadaHistory: int,
     *         comNota: int,
     *         comFalta: int,
     *         soGradeResults: int
     *     }
     * }
     */
    public function seedTransferDeleteDataset(): array
    {
        $base = $this->baseBuilder->seedBase();
        $originSchool = $base['schoolInepId'];
        $originClassroom = $base['classrooms']['turma-1'];

        $this->seedExtraSchool(self::DEST_SCHOOL_INEP_ID, 'Escola Sintetica GM Destino');
        $this->seedExtraSchool(self::EMPTY_SCHOOL_INEP_ID, 'Escola Sintetica GM Sem Turmas');

        $destLivre = $this->insertClassroom(self::DEST_SCHOOL_INEP_ID, 'Turma GM Destino Livre', StudentGoldenMasterDatasetBuilder::SCHOOL_YEAR, 10);
        $destUmaVaga = $this->insertClassroom(self::DEST_SCHOOL_INEP_ID, 'Turma GM Destino 1 Vaga', StudentGoldenMasterDatasetBuilder::SCHOOL_YEAR, 2);
        $destLotada = $this->insertClassroom(self::DEST_SCHOOL_INEP_ID, 'Turma GM Destino Lotada', StudentGoldenMasterDatasetBuilder::SCHOOL_YEAR, 1);
        $destOutroAno = $this->insertClassroom(self::DEST_SCHOOL_INEP_ID, 'Turma GM Destino 2025', StudentGoldenMasterDatasetBuilder::SCHOOL_YEAR - 1, 10);

        $originSchedule = $this->insertSchedule($originClassroom);

        // Aluno auxiliar para ocupar vagas nas turmas de destino (1/2 em destUmaVaga e 1/1 em destLotada)
        $alunoOcupacao = $this->baseBuilder->insertExistingStudent(
            'Aluno GM Ocupacao Destino',
            ['school_inep_id_fk' => self::DEST_SCHOOL_INEP_ID, 'inep_id' => '990700000090'],
            ['school_inep_id_fk' => self::DEST_SCHOOL_INEP_ID]
        );
        $this->insertEnrollment(self::DEST_SCHOOL_INEP_ID, $alunoOcupacao, '990700000090', $destUmaVaga, 1, '2026-02-01');
        $this->insertEnrollment(self::DEST_SCHOOL_INEP_ID, $alunoOcupacao, '990700000090', $destLotada, 1, '2026-02-01');

        // 1. Aluno ativo na origem
        $ativo = $this->baseBuilder->insertExistingStudent('Aluno GM Transfer Ativo', ['inep_id' => '990700000001']);
        $enrAtivoOrigem = $this->insertEnrollment($originSchool, $ativo, '990700000001', $originClassroom, 1, '2026-02-01');

        // 2. Aluno com matricula ativa na origem e matricula anterior (status 2) no destino
        $comDestino = $this->baseBuilder->insertExistingStudent('Aluno GM Transfer Reaproveita', ['inep_id' => '990700000002']);
        $enrComDestinoOrigem = $this->insertEnrollment($originSchool, $comDestino, '990700000002', $originClassroom, 1, '2026-02-01');
        $enrComDestinoExistente = $this->insertEnrollment(self::DEST_SCHOOL_INEP_ID, $comDestino, '990700000002', $destLivre, 2, '2026-01-15', '2026-01-30');

        // 3. Outro aluno na origem (para testar origin_enrollment_id de outro aluno)
        $outro = $this->baseBuilder->insertExistingStudent('Aluno GM Transfer Outro', ['inep_id' => '990700000003']);
        $enrOutroOrigem = $this->insertEnrollment($originSchool, $outro, '990700000003', $originClassroom, 1, '2026-02-01');

        // 4. Aluno sem matricula (para actionDelete limpo)
        $semMatricula = $this->baseBuilder->insertExistingStudent('Aluno GM Delete Sem Matricula', ['inep_id' => '990700000004']);
        $this->insertRestrictions($semMatricula);

        // 5. Aluno com matricula limpa (para actionDelete e getGradesAndFrequency)
        $comMatriculaLimpa = $this->baseBuilder->insertExistingStudent('Aluno GM Delete Matricula Limpa', ['inep_id' => '990700000005']);
        $this->insertRestrictions($comMatriculaLimpa);
        $enrLimpa = $this->insertEnrollment($originSchool, $comMatriculaLimpa, '990700000005', $originClassroom, 1, '2026-02-01');

        // 6. Aluno com 2 matriculas: a primeira apaga e a segunda bloqueia por FK NO ACTION (estado parcial no actionDelete)
        $comMatriculaBloqueada = $this->baseBuilder->insertExistingStudent('Aluno GM Delete Parcial', ['inep_id' => '990700000006']);
        $this->insertRestrictions($comMatriculaBloqueada);
        $enrBloqLimpa = $this->insertEnrollment($originSchool, $comMatriculaBloqueada, '990700000006', $originClassroom, 1, '2026-02-01');
        $enrBloqHistory = $this->insertEnrollment($originSchool, $comMatriculaBloqueada, '990700000006', $base['classrooms']['turma-2'], 1, '2026-02-01');
        $this->db->createCommand()->insert('student_enrollment_history', [
            'student_enrollment_fk' => $enrBloqHistory,
            'status' => 1,
            'enrollment_date' => '2026-02-01',
        ]);

        // 7. Aluno com nota > 0 (bloqueia getGradesAndFrequency)
        $comNota = $this->baseBuilder->insertExistingStudent('Aluno GM Com Nota', ['inep_id' => '990700000007']);
        $enrComNota = $this->insertEnrollment($originSchool, $comNota, '990700000007', $originClassroom, 1, '2026-02-01');
        $this->db->createCommand()->insert('grade', [
            'enrollment_fk' => $enrComNota,
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'grade' => 8.0,
        ]);

        // 8. Aluno com falta na turma (bloqueia getGradesAndFrequency)
        $comFalta = $this->baseBuilder->insertExistingStudent('Aluno GM Com Falta', ['inep_id' => '990700000008']);
        $enrComFalta = $this->insertEnrollment($originSchool, $comFalta, '990700000008', $originClassroom, 1, '2026-02-01');
        $this->db->createCommand()->insert('class_faults', [
            'student_fk' => $comFalta,
            'schedule_fk' => $originSchedule,
        ]);

        // 9. Aluno apenas com grade_results (getGradesAndFrequency ignora e apaga)
        $soGradeResults = $this->baseBuilder->insertExistingStudent('Aluno GM So GradeResults', ['inep_id' => '990700000009']);
        $enrSoGradeResults = $this->insertEnrollment($originSchool, $soGradeResults, '990700000009', $originClassroom, 1, '2026-02-01');
        $this->db->createCommand()->insert('grade_results', [
            'enrollment_fk' => $enrSoGradeResults,
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'final_media' => 7.5,
        ]);
        $this->db->createCommand()->insert('student_enrollment_history', [
            'student_enrollment_fk' => $enrSoGradeResults,
            'status' => 1,
            'enrollment_date' => '2026-02-01',
        ]);

        return [
            'originSchoolInepId' => $originSchool,
            'destSchoolInepId' => self::DEST_SCHOOL_INEP_ID,
            'emptySchoolInepId' => self::EMPTY_SCHOOL_INEP_ID,
            'schoolYear' => $base['schoolYear'],
            'userId' => $base['userId'],
            'classrooms' => [
                'origin' => $originClassroom,
                'destLivre' => $destLivre,
                'destUmaVaga' => $destUmaVaga,
                'destLotada' => $destLotada,
                'destOutroAno' => $destOutroAno,
            ],
            'students' => [
                'ativo' => $ativo,
                'comDestinoExistente' => $comDestino,
                'outro' => $outro,
                'semMatricula' => $semMatricula,
                'comMatriculaLimpa' => $comMatriculaLimpa,
                'comMatriculaBloqueada' => $comMatriculaBloqueada,
                'comNota' => $comNota,
                'comFalta' => $comFalta,
                'soGradeResults' => $soGradeResults,
            ],
            'enrollments' => [
                'ativoOrigem' => $enrAtivoOrigem,
                'comDestinoOrigem' => $enrComDestinoOrigem,
                'comDestinoExistente' => $enrComDestinoExistente,
                'outroOrigem' => $enrOutroOrigem,
                'limpa' => $enrLimpa,
                'bloqueadaLimpa' => $enrBloqLimpa,
                'bloqueadaHistory' => $enrBloqHistory,
                'comNota' => $enrComNota,
                'comFalta' => $enrComFalta,
                'soGradeResults' => $enrSoGradeResults,
            ],
        ];
    }

    private function seedExtraSchool(string $inepId, string $name): void
    {
        /** @var array{id: string|int, edcenso_city_fk: string|int}|false $district */
        $district = $this->db->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district ORDER BY id LIMIT 1')->queryRow();
        if ($district === false) {
            throw new RuntimeException('Tabela de referencia edcenso_district esta vazia.');
        }

        $ufId = (int) $this->db->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')
            ->queryScalar([':id' => (int) $district['edcenso_city_fk']]);

        $this->db->createCommand()->insert('school_identification', [
            'inep_id' => $inepId,
            'name' => $name,
            'cep' => '49000000',
            'address' => 'Rua Sintetica Destino, 700',
            'edcenso_uf_fk' => $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
        ]);
    }

    private function insertClassroom(string $schoolInep, string $name, int $year, int $capacity): int
    {
        $this->db->createCommand()->insert('classroom', [
            'school_inep_fk' => $schoolInep,
            'name' => $name,
            'initial_hour' => '07',
            'initial_minute' => '30',
            'final_hour' => '11',
            'final_minute' => '30',
            'week_days_sunday' => 0,
            'week_days_monday' => 1,
            'week_days_tuesday' => 1,
            'week_days_wednesday' => 1,
            'week_days_thursday' => 1,
            'week_days_friday' => 1,
            'week_days_saturday' => 0,
            'assistance_type' => 0,
            'edcenso_stage_vs_modality_fk' => (string) StudentGoldenMasterDatasetBuilder::STAGE_EF_1_ANO,
            'school_year' => $year,
            'pedagogical_mediation_type' => 1,
            'modality' => 1,
            'capacity' => $capacity,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertSchedule(int $classroomId): int
    {
        $this->db->createCommand()->insert('schedule', [
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'classroom_fk' => $classroomId,
            'day' => 12,
            'month' => 3,
            'year' => StudentGoldenMasterDatasetBuilder::SCHOOL_YEAR,
            'week' => 2,
            'week_day' => 4,
            'unavailable' => 0,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertRestrictions(int $studentId): void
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

    private function insertEnrollment(
        string $schoolInep,
        int $studentId,
        string $studentInep,
        int $classroomId,
        int $status,
        string $enrollmentDate,
        ?string $transferDate = null
    ): int {
        $this->db->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => $schoolInep,
            'student_fk' => $studentId,
            'student_inep_id' => $studentInep,
            'classroom_fk' => $classroomId,
            'status' => $status,
            'create_date' => '2026-02-01',
            'enrollment_date' => $enrollmentDate,
            'transfer_date' => $transferDate,
            'current_enrollment' => $status === 1 ? 1 : 0,
            'daily_order' => 1,
        ]);

        return (int) $this->db->getLastInsertID();
    }
}
