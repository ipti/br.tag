<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use CDbConnection;

use function max;

/**
 * Builder deterministico do dataset do golden master do `EnrollmentController` (R4-STUDENT-06).
 *
 * Reaproveita `StudentGoldenMasterDatasetBuilder` (semente fixa `20260404`, sem `ClassroomDataBuilder`
 * e sem dados reais). Prepara:
 * - escola `99000004` e usuario `gm.student`;
 * - duas turmas do ano letivo (uma regular e uma multisseriada, etapa 22);
 * - tres alunos principais + um aluno auxiliar para o cenario de ID confundido em `checkEnrollmentDelete`;
 * - matriculas com diferentes dependencias (limpa, com frequency_and_mean/frequency_by_exam, com grade,
 *   com grade_results, com falta do proprio aluno e com falta de outro aluno cujo id == id da matricula).
 */
final class EnrollmentGoldenMasterDatasetBuilder
{
    public const int STAGE_EF_MULTI = 22;
    public const int DISCIPLINE_MATEMATICA = 3;

    private readonly StudentGoldenMasterDatasetBuilder $baseBuilder;

    public function __construct(private readonly CDbConnection $db)
    {
        $this->baseBuilder = new StudentGoldenMasterDatasetBuilder($this->db);
    }

    /**
     * Semeia toda a base do golden master de `EnrollmentController`.
     *
     * @return array{
     *     schoolInepId: string,
     *     schoolYear: int,
     *     userId: int,
     *     classrooms: array{regular: int, multi: int},
     *     students: array{aluno1: int, aluno2: int, aluno3: int, alunoColisao: int},
     *     enrollments: array{
     *         baseUpdate: int,
     *         cleanDelete: int,
     *         withFrequencyTables: int,
     *         withGradeFk: int,
     *         withGradeResults: int,
     *         withOwnStudentFault: int,
     *         withCollidingOtherStudentFault: int
     *     }
     * }
     */
    public function seedEnrollmentDataset(): array
    {
        $base = $this->baseBuilder->seedBase();
        $regularClassroomId = $base['classrooms']['turma-1'];
        $multiClassroomId = $this->insertMultiClassroom();

        $scheduleId = $this->insertSchedule($regularClassroomId);
        $multiScheduleId = $this->insertSchedule($multiClassroomId);

        $aluno1 = $this->baseBuilder->insertExistingStudent('Aluno GM Matricula 1', ['inep_id' => '990600000001']);
        $aluno2 = $this->baseBuilder->insertExistingStudent('Aluno GM Matricula 2', ['inep_id' => '990600000002']);
        $aluno3 = $this->baseBuilder->insertExistingStudent('Aluno GM Matricula 3', ['inep_id' => '990600000003']);

        // Aloca faixa de IDs explicitamente disjunta dos IDs de alunos para que nenhum teste anterior
        // cause colisao acidental entre `student_identification.id` e `student_enrollment.id`.
        $maxStudent = (int) $this->db->createCommand('SELECT COALESCE(MAX(id), 0) FROM student_identification')->queryScalar();
        $maxEnroll = (int) $this->db->createCommand('SELECT COALESCE(MAX(id), 0) FROM student_enrollment')->queryScalar();
        $disjointBase = max($maxStudent, $maxEnroll) + 100;

        // Matricula principal para testes de update e duplicidade (aluno1 em regular)
        $baseUpdate = $this->insertEnrollment($aluno1, '990600000001', $regularClassroomId, 1, '2026-02-10', $disjointBase + 1);

        // Matricula limpa para exclusao e checkEnrollmentDelete sem dependencias (aluno2 em regular)
        $cleanDelete = $this->insertEnrollment($aluno2, '990600000002', $regularClassroomId, 1, '2026-02-10', $disjointBase + 2);

        // Matricula com registros em frequency_and_mean_by_discipline e frequency_by_exam (aluno2 em multi)
        $withFrequencyTables = $this->insertEnrollment($aluno2, '990600000002', $multiClassroomId, 1, '2026-02-10', $disjointBase + 3);
        $this->db->createCommand()->insert('frequency_and_mean_by_discipline', [
            'enrollment_fk' => $withFrequencyTables,
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
        ]);
        $this->db->createCommand()->insert('frequency_by_exam', [
            'enrollment_fk' => $withFrequencyTables,
            'exam' => 1,
        ]);

        // Matricula com nota em `grade` (bloqueia checkEnrollmentDelete) e historico (bloqueia delete por FK NO ACTION)
        $withGradeFk = $this->insertEnrollment($aluno3, '990600000003', $regularClassroomId, 1, '2026-02-10', $disjointBase + 4);
        $this->db->createCommand()->insert('grade', [
            'enrollment_fk' => $withGradeFk,
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'grade' => 7.5,
        ]);
        $this->db->createCommand()->insert('student_enrollment_history', [
            'student_enrollment_fk' => $withGradeFk,
            'status' => 1,
            'enrollment_date' => '2026-02-10',
        ]);

        // Matricula com `grade_results` (bloqueia checkEnrollmentDelete)
        $withGradeResults = $this->insertEnrollment($aluno3, '990600000003', $multiClassroomId, 1, '2026-02-10', $disjointBase + 5);
        $this->db->createCommand()->insert('grade_results', [
            'enrollment_fk' => $withGradeResults,
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'final_media' => 8.0,
        ]);

        // Matricula cujo proprio aluno (aluno1) tem falta na MESMA turma (multi), com id da matricula != id do aluno
        $withOwnStudentFault = $this->insertEnrollment($aluno1, '990600000001', $multiClassroomId, 1, '2026-02-10', $disjointBase + 6);
        $this->db->createCommand()->insert('class_faults', [
            'student_fk' => $aluno1,
            'schedule_fk' => $multiScheduleId,
        ]);

        // Cenario de ID confundido: cria um aluno com id = $collidingId e uma matricula de OUTRO aluno com id = $collidingId,
        // e registra falta para `student_fk = $collidingId` (o aluno auxiliar).
        $collidingId = $disjointBase + 50;

        $alunoColisao = $this->baseBuilder->insertExistingStudent(
            'Aluno GM Colisao ID',
            ['id' => $collidingId, 'inep_id' => '990600000099']
        );
        // `class_faults.student_fk` tem FK para `student_enrollment.student_fk`, entao `alunoColisao` precisa de uma matricula propria
        $this->insertEnrollment($alunoColisao, '990600000099', $multiClassroomId, 1, '2026-02-10', $disjointBase + 51);
        $this->db->createCommand()->insert('class_faults', [
            'student_fk' => $alunoColisao,
            'schedule_fk' => $scheduleId,
        ]);

        $withCollidingOtherStudentFault = $this->insertEnrollment(
            $aluno2,
            '990600000002',
            $base['classrooms']['turma-2'],
            1,
            '2026-02-10',
            $collidingId
        );

        return [
            'schoolInepId' => $base['schoolInepId'],
            'schoolYear' => $base['schoolYear'],
            'userId' => $base['userId'],
            'classrooms' => [
                'regular' => $regularClassroomId,
                'multi' => $multiClassroomId,
            ],
            'students' => [
                'aluno1' => $aluno1,
                'aluno2' => $aluno2,
                'aluno3' => $aluno3,
                'alunoColisao' => $alunoColisao,
            ],
            'enrollments' => [
                'baseUpdate' => $baseUpdate,
                'cleanDelete' => $cleanDelete,
                'withFrequencyTables' => $withFrequencyTables,
                'withGradeFk' => $withGradeFk,
                'withGradeResults' => $withGradeResults,
                'withOwnStudentFault' => $withOwnStudentFault,
                'withCollidingOtherStudentFault' => $withCollidingOtherStudentFault,
            ],
        ];
    }

    private function insertMultiClassroom(): int
    {
        $this->db->createCommand()->insert('classroom', [
            'school_inep_fk' => StudentGoldenMasterDatasetBuilder::SCHOOL_INEP_ID,
            'name' => 'Turma GM Student Multi',
            'initial_hour' => '13',
            'initial_minute' => '00',
            'final_hour' => '17',
            'final_minute' => '00',
            'week_days_sunday' => 0,
            'week_days_monday' => 1,
            'week_days_tuesday' => 1,
            'week_days_wednesday' => 1,
            'week_days_thursday' => 1,
            'week_days_friday' => 1,
            'week_days_saturday' => 0,
            'assistance_type' => 0,
            'edcenso_stage_vs_modality_fk' => (string) self::STAGE_EF_MULTI,
            'school_year' => StudentGoldenMasterDatasetBuilder::SCHOOL_YEAR,
            'pedagogical_mediation_type' => 1,
            'modality' => 1,
            'capacity' => 25,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertSchedule(int $classroomId): int
    {
        $this->db->createCommand()->insert('schedule', [
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'classroom_fk' => $classroomId,
            'day' => 10,
            'month' => 3,
            'year' => StudentGoldenMasterDatasetBuilder::SCHOOL_YEAR,
            'week' => 1,
            'week_day' => 2,
            'unavailable' => 0,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertEnrollment(
        int $studentId,
        string $studentInep,
        int $classroomId,
        int $status,
        string $enrollmentDate,
        ?int $explicitId = null
    ): int {
        $row = [
            'school_inep_id_fk' => StudentGoldenMasterDatasetBuilder::SCHOOL_INEP_ID,
            'student_fk' => $studentId,
            'student_inep_id' => $studentInep,
            'classroom_fk' => $classroomId,
            'status' => $status,
            'create_date' => '2026-02-01',
            'enrollment_date' => $enrollmentDate,
            'daily_order' => 1,
        ];
        if ($explicitId !== null) {
            $row['id'] = $explicitId;
        }

        $this->db->createCommand()->insert('student_enrollment', $row);

        return $explicitId ?? (int) $this->db->getLastInsertID();
    }
}
