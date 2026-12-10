<?php

declare(strict_types=1);

namespace Tag\Tests\Support\ClassDiary;

use CDbConnection;

use function sprintf;

/**
 * Dataset complementar de consulta de frequencia e matriz de elegibilidade (R4-CLASSDIARY-07).
 *
 * Reutiliza `ClassDiaryDatasetBuilder` (R4-CLASSDIARY-06) sem altera-lo, acrescentando:
 * - turma sem matriculas (para testar erro de turma vazia nas duas implementacoes);
 * - aulas em 2099 (futuro, available=false) e aula de professor substituto;
 * - faltas com e sem justificativa;
 * - matriz completa de status de matricula para `FrequencyEligibilityGoldenMasterTest`.
 */
final class FrequencyQueryDataset
{
    public const int FUTURE_YEAR = 2099;
    public const int FUTURE_DAY = 20;
    public const int EMPTY_MONTH = 11;

    private int $extraStudentSeq = 1000;

    public function __construct(private readonly CDbConnection $db)
    {
    }

    /**
     * @return array{
     *     base: array{
     *         schoolInepId: string,
     *         otherSchoolInepId: string,
     *         schoolYear: int,
     *         userId: int,
     *         instructorId: int,
     *         calendarId: int,
     *         minorClassroomId: int,
     *         majorClassroomId: int,
     *         otherSchoolClassroomId: int,
     *         students: array<string, array{id: int, name: string}>,
     *         schedules: array<string, int>
     *     },
     *     emptyClassroomId: int,
     *     futureSchedules: array{minor_2099: int, major_2099: int},
     *     substituteScheduleId: int
     * }
     */
    public function buildForQuery(): array
    {
        $baseBuilder = new ClassDiaryDatasetBuilder($this->db);
        $base = $baseBuilder->build();

        // Turma sem matriculas, com 1 aula no dia 10/03/2020 (para atingir valid=false sem alunos)
        $emptyClassroomId = $this->insertClassroom(
            $base['schoolInepId'],
            'TURMA SEM MATRICULAS GM',
            ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            $base['schoolYear'],
            $base['calendarId'],
        );
        $baseBuilder->addSchedule(
            $emptyClassroomId,
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            $base['schoolYear'],
            1,
        );

        // Aulas no futuro (20/03/2099) em dia distinto de DAY_ONE (10) para evitar colisao em StudentService::getFrequency (sem filtro de year)
        $minorFuture = $baseBuilder->addSchedule(
            $base['minorClassroomId'],
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            self::FUTURE_DAY,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            self::FUTURE_YEAR,
            1,
        );
        $majorFuture = $baseBuilder->addSchedule(
            $base['majorClassroomId'],
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            self::FUTURE_DAY,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            self::FUTURE_YEAR,
            1,
        );

        // Aula de professor substituto na etapa maior (mesmo dia 10/03/2020, disciplina 3, schedule 3)
        $substituteScheduleId = $this->insertScheduleWithSubstitute(
            $base['majorClassroomId'],
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            $base['schoolYear'],
            3,
            $base['instructorId'],
        );

        // Faltas iniciais para exercitar: falta sem justificativa, falta com justificativa e sem falta (null)
        $this->insertFault($base['schedules']['minor_d1_s1'], $base['students']['matriculado_antes']['id'], null);
        $this->insertFault($base['schedules']['minor_d1_s1'], $base['students']['transferido_depois']['id'], 'Atestado médico');
        $this->insertFault($base['schedules']['major_d1_s1'], $base['students']['matriculado_antes']['id'], null);
        $this->insertFault($base['schedules']['major_d1_s1'], $base['students']['transferido_depois']['id'], 'Atestado médico');

        return [
            'base' => $base,
            'emptyClassroomId' => $emptyClassroomId,
            'futureSchedules' => [
                'minor_2099' => $minorFuture,
                'major_2099' => $majorFuture,
            ],
            'substituteScheduleId' => $substituteScheduleId,
        ];
    }

    /**
     * Monta uma turma dedicada com 1 aula em 10/03/2020 e um aluno por linha da matriz de elegibilidade.
     *
     * @return array{
     *     base: array{
     *         schoolInepId: string,
     *         otherSchoolInepId: string,
     *         schoolYear: int,
     *         userId: int,
     *         instructorId: int,
     *         calendarId: int,
     *         minorClassroomId: int,
     *         majorClassroomId: int,
     *         otherSchoolClassroomId: int,
     *         students: array<string, array{id: int, name: string}>,
     *         schedules: array<string, int>
     *     },
     *     classroomId: int,
     *     scheduleId: int,
     *     cases: array<string, array{studentId: int, studentName: string, enrollmentId: int}>
     * }
     */
    public function buildForEligibilityMatrix(): array
    {
        $baseBuilder = new ClassDiaryDatasetBuilder($this->db);
        $base = $baseBuilder->build();

        $classroomId = $this->insertClassroom(
            $base['schoolInepId'],
            'TURMA MATRIZ ELEGIBILIDADE GM',
            ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            $base['schoolYear'],
            $base['calendarId'],
        );

        $scheduleId = $baseBuilder->addSchedule(
            $classroomId,
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            $base['schoolYear'],
            1,
        );

        // Data da aula: 10/03/2020 (2020-03-10)
        $matrix = [
            'status_01_enrollment_before' => ['status' => 1, 'enrollment_date' => '2020-03-09'],
            'status_01_enrollment_equal' => ['status' => 1, 'enrollment_date' => '2020-03-10'],
            'status_01_enrollment_after' => ['status' => 1, 'enrollment_date' => '2020-03-11'],
            'status_01_enrollment_null' => ['status' => 1],
            'status_02_transfer_before' => ['status' => 2, 'transfer_date' => '2020-03-09'],
            'status_02_transfer_equal' => ['status' => 2, 'transfer_date' => '2020-03-10'],
            'status_02_transfer_after' => ['status' => 2, 'transfer_date' => '2020-03-11'],
            'status_02_transfer_null' => ['status' => 2],
            'status_11_deceased' => ['status' => 11],
            'status_13_both_null' => ['status' => 13],
            'status_13_inside_window' => [
                'status' => 13,
                'school_readmission_date' => '20/03/2020',
                'class_transfer_date' => '05/03/2020',
            ],
            'status_13_before_transfer_and_readmission' => [
                'status' => 13,
                'school_readmission_date' => '20/03/2020',
                'class_transfer_date' => '15/03/2020',
            ],
            'status_13_after_readmission_and_transfer' => [
                'status' => 13,
                'school_readmission_date' => '05/03/2020',
                'class_transfer_date' => '01/03/2020',
            ],
            'status_13_readmission_only' => [
                'status' => 13,
                'school_readmission_date' => '20/03/2020',
            ],
            'status_13_transfer_only' => [
                'status' => 13,
                'class_transfer_date' => '05/03/2020',
            ],
            'status_03' => ['status' => 3],
            'status_04' => ['status' => 4],
            'status_05' => ['status' => 5],
            'status_06' => ['status' => 6],
            'status_empty' => ['status' => null],
        ];

        $cases = [];
        $index = 1;
        foreach ($matrix as $caseKey => $spec) {
            $studentName = sprintf('MATRIZ %02d %s', $index, strtoupper($caseKey));
            $studentId = $this->insertStudent($base['schoolInepId'], $studentName);
            $enrollmentId = $this->insertEnrollment($base['schoolInepId'], $studentId, $classroomId, $spec);
            $cases[$caseKey] = [
                'studentId' => $studentId,
                'studentName' => $studentName,
                'enrollmentId' => $enrollmentId,
            ];
            $index++;
        }

        return [
            'base' => $base,
            'classroomId' => $classroomId,
            'scheduleId' => $scheduleId,
            'cases' => $cases,
        ];
    }

    public function setInstructorTeachingRole(int $instructorId, int $classroomId, int $role): void
    {
        $this->db->createCommand()->update(
            'instructor_teaching_data',
            ['role' => $role],
            'instructor_fk = :instructor_fk AND classroom_id_fk = :classroom_id_fk',
            [':instructor_fk' => $instructorId, ':classroom_id_fk' => $classroomId],
        );
    }

    private function insertClassroom(
        string $schoolInepId,
        string $name,
        int $stageFk,
        int $schoolYear,
        int $calendarId,
    ): int {
        $this->db->createCommand()->insert('classroom', [
            'school_inep_fk' => $schoolInepId,
            'name' => $name,
            'school_year' => $schoolYear,
            'edcenso_stage_vs_modality_fk' => $stageFk,
            'calendar_fk' => $calendarId,
            'classroom_status' => 2,
            'initial_hour' => '07',
            'initial_minute' => '30',
            'final_hour' => '11',
            'final_minute' => '30',
            'week_days_monday' => 1,
            'week_days_tuesday' => 1,
            'week_days_wednesday' => 1,
            'week_days_thursday' => 1,
            'week_days_friday' => 1,
            'assistance_type' => 0,
            'modality' => 1,
            'turn' => 'M',
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertScheduleWithSubstitute(
        int $classroomId,
        int $disciplineId,
        int $day,
        int $month,
        int $year,
        int $scheduleNumber,
        int $instructorId,
    ): int {
        $teachingDataId = (int) $this->db->createCommand(
            'SELECT id FROM instructor_teaching_data WHERE instructor_fk = :instructor_fk AND classroom_id_fk = :classroom_id_fk LIMIT 1'
        )->queryScalar([
            ':instructor_fk' => $instructorId,
            ':classroom_id_fk' => $classroomId,
        ]);

        $this->db->createCommand()->insert('substitute_instructor', [
            'instructor_fk' => $instructorId,
            'teaching_data_fk' => $teachingDataId,
        ]);
        $substituteInstructorRowId = (int) $this->db->getLastInsertID();

        $this->db->createCommand()->insert('schedule', [
            'classroom_fk' => $classroomId,
            'discipline_fk' => $disciplineId,
            'day' => $day,
            'month' => $month,
            'year' => $year,
            'week' => 1,
            'week_day' => 2,
            'schedule' => $scheduleNumber,
            'unavailable' => 0,
            'substitute_instructor_fk' => $substituteInstructorRowId,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertFault(int $scheduleId, int $studentId, ?string $justification): void
    {
        $this->db->createCommand()->insert('class_faults', [
            'schedule_fk' => $scheduleId,
            'student_fk' => $studentId,
            'justification' => $justification,
        ]);
    }

    private function insertStudent(string $schoolInepId, string $name): int
    {
        $this->extraStudentSeq++;
        $nationId = (int) $this->db->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar();

        $this->db->createCommand()->insert('student_identification', [
            'school_inep_id_fk' => $schoolInepId,
            'inep_id' => sprintf('990407%06d', $this->extraStudentSeq),
            'name' => $name,
            'birthday' => '15/06/2010',
            'sex' => 1,
            'color_race' => 0,
            'filiation' => 0,
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId > 0 ? $nationId : 76,
            'deficiency' => 0,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    /**
     * @param array<string, mixed> $spec
     */
    private function insertEnrollment(string $schoolInepId, int $studentId, int $classroomId, array $spec): int
    {
        $row = [
            'school_inep_id_fk' => $schoolInepId,
            'student_fk' => $studentId,
            'classroom_fk' => $classroomId,
            'status' => $spec['status'],
        ];

        foreach (['enrollment_date', 'transfer_date', 'school_readmission_date', 'class_transfer_date'] as $field) {
            if (isset($spec[$field])) {
                $row[$field] = $spec[$field];
            }
        }

        $this->db->createCommand()->insert('student_enrollment', $row);

        return (int) $this->db->getLastInsertID();
    }
}
