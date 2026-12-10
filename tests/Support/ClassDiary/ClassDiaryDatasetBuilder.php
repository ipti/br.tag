<?php

declare(strict_types=1);

namespace Tag\Tests\Support\ClassDiary;

use CDbConnection;
use Faker\Generator;
use RuntimeException;
use Tag\Tests\Support\Builders\FakerFactory;

use function sprintf;

/**
 * Builder deterministico do dataset sintetico do modulo classdiary (R4-CLASSDIARY-06..09).
 *
 * Usa semente fixa e datas no passado (2020) para eliminar dependencia do relogio.
 * Nenhum dado real entra no dataset; todas as insercoes ficam dentro da transacao do IntegrationTestCase.
 */
final class ClassDiaryDatasetBuilder
{
    public const int SEED = 20260406;
    public const int SCHOOL_YEAR = 2020;
    public const string SCHOOL_INEP_ID = '99040601';
    public const string OTHER_SCHOOL_INEP_ID = '99040602';

    public const int STAGE_MINOR_1_ANO = 14;
    public const int STAGE_MAJOR_6_ANO = 19;

    public const int DISCIPLINE_MATEMATICA = 3;
    public const int DISCIPLINE_CIENCIAS = 5;

    /** Dois dias em meses distintos de 2020 (passado) para garantir available = true sem relogio falso. */
    public const int DAY_ONE = 10;
    public const int MONTH_ONE = 3;
    public const int DAY_TWO = 15;
    public const int MONTH_TWO = 4;

    private readonly Generator $faker;
    private int $studentSeq = 0;

    public function __construct(private readonly CDbConnection $db)
    {
        $this->faker = FakerFactory::create(self::SEED);
    }

    /**
     * @return array{
     *     schoolInepId: string,
     *     otherSchoolInepId: string,
     *     schoolYear: int,
     *     userId: int,
     *     instructorId: int,
     *     calendarId: int,
     *     minorClassroomId: int,
     *     majorClassroomId: int,
     *     otherSchoolClassroomId: int,
     *     students: array<string, array{id: int, name: string}>,
     *     schedules: array<string, int>
     * }
     */
    public function build(): array
    {
        $this->seedClassroomStatus();
        $this->seedSchool(self::SCHOOL_INEP_ID, 'ESCOLA TESTE DIARIO PRINCIPAL');
        $this->seedSchool(self::OTHER_SCHOOL_INEP_ID, 'ESCOLA TESTE DIARIO SECUNDARIA');

        $userId = $this->seedUser('qa_classdiary_gm', 'Professor Teste Diario');
        $instructorId = $this->seedInstructor(self::SCHOOL_INEP_ID, $userId, 'PROFESSOR TESTE DIARIO');
        $calendarId = $this->seedCalendar('Calendario Letivo 2020', '2020-02-01', '2020-12-20');

        $minorClassroomId = $this->seedClassroom(
            self::SCHOOL_INEP_ID,
            'TURMA 1 ANO MENOR GM',
            self::STAGE_MINOR_1_ANO,
            self::SCHOOL_YEAR,
            $calendarId,
        );
        $majorClassroomId = $this->seedClassroom(
            self::SCHOOL_INEP_ID,
            'TURMA 6 ANO MAIOR GM',
            self::STAGE_MAJOR_6_ANO,
            self::SCHOOL_YEAR,
            $calendarId,
        );
        $otherSchoolClassroomId = $this->seedClassroom(
            self::OTHER_SCHOOL_INEP_ID,
            'TURMA OUTRA ESCOLA GM',
            self::STAGE_MINOR_1_ANO,
            self::SCHOOL_YEAR,
            $calendarId,
        );

        $this->seedInstructorTeachingData(self::SCHOOL_INEP_ID, $instructorId, $minorClassroomId);
        $this->seedInstructorTeachingData(self::SCHOOL_INEP_ID, $instructorId, $majorClassroomId);

        $studentSpecs = [
            'matriculado_antes' => [
                'name' => 'ALUNO 01 MATRICULADO ANTES',
                'status' => 1,
                'enrollment_date' => '2020-02-10',
            ],
            'matriculado_depois' => [
                'name' => 'ALUNO 02 MATRICULADO DEPOIS',
                'status' => 1,
                'enrollment_date' => '2020-04-01',
            ],
            'transferido_antes' => [
                'name' => 'ALUNO 03 TRANSFERIDO ANTES',
                'status' => 2,
                'transfer_date' => '2020-03-01',
            ],
            'transferido_depois' => [
                'name' => 'ALUNO 04 TRANSFERIDO DEPOIS',
                'status' => 2,
                'transfer_date' => '2020-05-01',
            ],
            'falecido' => [
                'name' => 'ALUNO 05 FALECIDO',
                'status' => 11,
            ],
            'saiu_retornou' => [
                'name' => 'ALUNO 06 SAIU RETORNOU',
                'status' => 13,
                'school_readmission_date' => '20/03/2020',
                'class_transfer_date' => '05/03/2020',
            ],
            'outro_status' => [
                'name' => 'ALUNO 07 OUTRO STATUS',
                'status' => 6,
            ],
        ];

        $students = [];
        foreach ($studentSpecs as $key => $spec) {
            $studentId = $this->seedStudent(self::SCHOOL_INEP_ID, $spec['name']);
            $students[$key] = ['id' => $studentId, 'name' => $spec['name']];

            $this->seedEnrollment(self::SCHOOL_INEP_ID, $studentId, $minorClassroomId, $spec);
            $this->seedEnrollment(self::SCHOOL_INEP_ID, $studentId, $majorClassroomId, $spec);
        }

        // Schedules: dois dias em meses de 2020, cada dia com aulas 1 e 2.
        // Etapa menor: disciplina 3 nas aulas 1 e 2.
        // Etapa maior: disciplina 3 (Matematica) na aula 1 e disciplina 5 (Ciencias) na aula 2.
        $schedules = [
            'minor_d1_s1' => $this->seedSchedule($minorClassroomId, self::DISCIPLINE_MATEMATICA, self::DAY_ONE, self::MONTH_ONE, self::SCHOOL_YEAR, 1),
            'minor_d1_s2' => $this->seedSchedule($minorClassroomId, self::DISCIPLINE_MATEMATICA, self::DAY_ONE, self::MONTH_ONE, self::SCHOOL_YEAR, 2),
            'minor_d2_s1' => $this->seedSchedule($minorClassroomId, self::DISCIPLINE_MATEMATICA, self::DAY_TWO, self::MONTH_TWO, self::SCHOOL_YEAR, 1),
            'minor_d2_s2' => $this->seedSchedule($minorClassroomId, self::DISCIPLINE_MATEMATICA, self::DAY_TWO, self::MONTH_TWO, self::SCHOOL_YEAR, 2),
            'major_d1_s1' => $this->seedSchedule($majorClassroomId, self::DISCIPLINE_MATEMATICA, self::DAY_ONE, self::MONTH_ONE, self::SCHOOL_YEAR, 1),
            'major_d1_s2' => $this->seedSchedule($majorClassroomId, self::DISCIPLINE_CIENCIAS, self::DAY_ONE, self::MONTH_ONE, self::SCHOOL_YEAR, 2),
            'major_d2_s1' => $this->seedSchedule($majorClassroomId, self::DISCIPLINE_MATEMATICA, self::DAY_TWO, self::MONTH_TWO, self::SCHOOL_YEAR, 1),
            'major_d2_s2' => $this->seedSchedule($majorClassroomId, self::DISCIPLINE_CIENCIAS, self::DAY_TWO, self::MONTH_TWO, self::SCHOOL_YEAR, 2),
        ];

        return [
            'schoolInepId' => self::SCHOOL_INEP_ID,
            'otherSchoolInepId' => self::OTHER_SCHOOL_INEP_ID,
            'schoolYear' => self::SCHOOL_YEAR,
            'userId' => $userId,
            'instructorId' => $instructorId,
            'calendarId' => $calendarId,
            'minorClassroomId' => $minorClassroomId,
            'majorClassroomId' => $majorClassroomId,
            'otherSchoolClassroomId' => $otherSchoolClassroomId,
            'students' => $students,
            'schedules' => $schedules,
        ];
    }

    /**
     * Insere um schedule extra (por exemplo, de outro ano para testar bug conhecido de DefaultController).
     */
    public function addSchedule(
        int $classroomId,
        int $disciplineId,
        int $day,
        int $month,
        int $year,
        int $scheduleNumber,
        int $unavailable = 0,
    ): int {
        return $this->seedSchedule($classroomId, $disciplineId, $day, $month, $year, $scheduleNumber, $unavailable);
    }

    private function seedClassroomStatus(): void
    {
        $exists = (int) $this->db->createCommand('SELECT COUNT(*) FROM classroom_status WHERE id = 2')->queryScalar();
        if ($exists === 0) {
            $this->db->createCommand()->insert('classroom_status', [
                'id' => 2,
                'name' => 'ATIVA',
            ]);
        }
    }

    private function seedSchool(string $inepId, string $name): void
    {
        /** @var array{id: string|int, edcenso_city_fk: string|int}|false $district */
        $district = $this->db->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district LIMIT 1')->queryRow();
        if ($district === false) {
            throw new RuntimeException('Tabela edcenso_district sem registros de referencia no banco de teste.');
        }

        /** @var array{id: string|int, edcenso_uf_fk: string|int}|false $city */
        $city = $this->db->createCommand('SELECT id, edcenso_uf_fk FROM edcenso_city WHERE id = :id')
            ->queryRow(true, [':id' => $district['edcenso_city_fk']]);
        if ($city === false) {
            throw new RuntimeException('Tabela edcenso_city sem registro correspondente no banco de teste.');
        }

        $this->db->createCommand()->insert('school_identification', [
            'inep_id' => $inepId,
            'name' => $name,
            'situation' => 1,
            'edcenso_uf_fk' => (int) $city['edcenso_uf_fk'],
            'edcenso_city_fk' => (int) $city['id'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
            'regulation' => 1,
        ]);
    }

    private function seedUser(string $username, string $name): int
    {
        $this->db->createCommand()->insert('users', [
            'name' => $name,
            'username' => $username,
            'password' => password_hash('GmTestPassword!2020', PASSWORD_BCRYPT),
            'active' => 1,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function seedInstructor(string $schoolInepId, int $userId, string $name): int
    {
        $nationId = (int) $this->db->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar();
        if ($nationId <= 0) {
            throw new RuntimeException('Tabela edcenso_nation sem registros de referencia no banco de teste.');
        }

        $this->db->createCommand()->insert('instructor_identification', [
            'school_inep_id_fk' => $schoolInepId,
            'name' => $name,
            'birthday_date' => '15/05/1985',
            'sex' => 1,
            'color_race' => 0,
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId,
            'deficiency' => 0,
            'users_fk' => $userId,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function seedInstructorTeachingData(string $schoolInepId, int $instructorId, int $classroomId): void
    {
        $this->db->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => $schoolInepId,
            'instructor_fk' => $instructorId,
            'classroom_id_fk' => $classroomId,
            'role' => 1,
        ]);
    }

    private function seedCalendar(string $title, string $startDate, string $endDate): int
    {
        $this->db->createCommand()->insert('calendar', [
            'title' => $title,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'school_year' => self::SCHOOL_YEAR,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function seedClassroom(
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

    private function seedStudent(string $schoolInepId, string $name): int
    {
        $this->studentSeq++;
        $nationId = (int) $this->db->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar();

        $this->db->createCommand()->insert('student_identification', [
            'school_inep_id_fk' => $schoolInepId,
            'inep_id' => sprintf('990406%06d', $this->studentSeq),
            'name' => $name,
            'birthday' => $this->faker->dateTimeBetween('2008-01-01', '2013-12-31')->format('d/m/Y'),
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
    private function seedEnrollment(string $schoolInepId, int $studentId, int $classroomId, array $spec): int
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

    private function seedSchedule(
        int $classroomId,
        int $disciplineId,
        int $day,
        int $month,
        int $year,
        int $scheduleNumber,
        int $unavailable = 0,
    ): int {
        $this->db->createCommand()->insert('schedule', [
            'classroom_fk' => $classroomId,
            'discipline_fk' => $disciplineId,
            'day' => $day,
            'month' => $month,
            'year' => $year,
            'week' => 1,
            'week_day' => 2,
            'schedule' => $scheduleNumber,
            'unavailable' => $unavailable,
        ]);

        return (int) $this->db->getLastInsertID();
    }
}
