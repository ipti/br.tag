<?php

declare(strict_types=1);

namespace Tag\Tests\Support\ClassDiary;

use CDbConnection;

use function password_hash;

use const PASSWORD_BCRYPT;

/**
 * Dataset complementar de conteudo ministrado e planos de curso (R4-CLASSDIARY-09).
 *
 * Reutiliza `ClassDiaryDatasetBuilder` (R4-CLASSDIARY-06) sem altera-lo, acrescentando:
 * - segundo professor (Teacher B) com vinculo nas mesmas turmas;
 * - planos de curso de Teacher A e Teacher B (etapa menor com e sem disciplina, etapa maior, e plano com salto de ordem 1, 3);
 * - habilidades (`course_class_abilities`);
 * - conteudos (`class_contents`) de ambos os professores no mesmo dia, `schedule.diary` e `class_diaries` iniciais;
 * - aulas em 20/03/2099 para exercitar `available = false` sem colidir com 10/03/2020.
 */
final class ContentDataset
{
    public const int FUTURE_YEAR = 2099;
    public const int FUTURE_DAY = 20;
    public const int EMPTY_MONTH = 11;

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
     *     teacherBUserId: int,
     *     teacherBInstructorId: int,
     *     plans: array<string, int>,
     *     courseClasses: array<string, int>,
     *     abilities: array<string, int>,
     *     futureSchedules: array{minor_2099: int, major_2099: int}
     * }
     */
    public function build(): array
    {
        $baseBuilder = new ClassDiaryDatasetBuilder($this->db);
        $base = $baseBuilder->build();

        $teacherAUserId = $base['userId'];
        $teacherBUserId = $this->insertUser('qa_classdiary_teacher_b', 'Professor B Teste Diario');
        $teacherBInstructorId = $this->insertInstructor($base['schoolInepId'], $teacherBUserId, 'PROFESSOR B TESTE DIARIO');
        $this->insertTeachingData($base['schoolInepId'], $teacherBInstructorId, $base['minorClassroomId']);
        $this->insertTeachingData($base['schoolInepId'], $teacherBInstructorId, $base['majorClassroomId']);

        // Planos de curso (start_date em 2020)
        $planAMinorMat = $this->insertCoursePlan(
            'PLANO A MENOR MAT',
            $base['schoolInepId'],
            ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            $teacherAUserId,
        );
        $planAMinorNoDisc = $this->insertCoursePlan(
            'PLANO A MENOR SEM DISCIPLINA',
            $base['schoolInepId'],
            ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            null,
            $teacherAUserId,
        );
        $planAMajorMat = $this->insertCoursePlan(
            'PLANO A MAIOR MAT',
            $base['schoolInepId'],
            ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            $teacherAUserId,
        );
        $planASparse = $this->insertCoursePlan(
            'PLANO A SALTO ORDEM',
            $base['schoolInepId'],
            ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            ClassDiaryDatasetBuilder::DISCIPLINE_CIENCIAS,
            $teacherAUserId,
        );
        $planBMinorMat = $this->insertCoursePlan(
            'PLANO B MENOR MAT',
            $base['schoolInepId'],
            ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            $teacherBUserId,
        );
        $planBMajorMat = $this->insertCoursePlan(
            'PLANO B MAIOR MAT',
            $base['schoolInepId'],
            ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            $teacherBUserId,
        );

        $plans = [
            'a_minor_mat' => $planAMinorMat,
            'a_minor_no_disc' => $planAMinorNoDisc,
            'a_major_mat' => $planAMajorMat,
            'a_sparse' => $planASparse,
            'b_minor_mat' => $planBMinorMat,
            'b_major_mat' => $planBMajorMat,
        ];

        // Aulas dos planos (course_class)
        $courseClasses = [
            'a_minor_mat_1' => $this->insertCourseClass($planAMinorMat, 1, 'Conteudo A Menor Mat 1'),
            'a_minor_mat_2' => $this->insertCourseClass($planAMinorMat, 2, 'Conteudo A Menor Mat 2'),
            'a_minor_mat_3' => $this->insertCourseClass($planAMinorMat, 3, 'Conteudo A Menor Mat 3'),
            'a_minor_nodisc_1' => $this->insertCourseClass($planAMinorNoDisc, 1, 'Conteudo A Menor Sem Disc 1'),
            'a_major_mat_1' => $this->insertCourseClass($planAMajorMat, 1, 'Conteudo A Maior Mat 1'),
            'a_major_mat_2' => $this->insertCourseClass($planAMajorMat, 2, 'Conteudo A Maior Mat 2'),
            'a_major_mat_3' => $this->insertCourseClass($planAMajorMat, 3, 'Conteudo A Maior Mat 3'),
            'a_sparse_1' => $this->insertCourseClass($planASparse, 1, 'Conteudo Salto 1'),
            'a_sparse_3' => $this->insertCourseClass($planASparse, 3, 'Conteudo Salto 3'),
            'b_minor_mat_1' => $this->insertCourseClass($planBMinorMat, 1, 'Conteudo B Menor Mat 1'),
            'b_minor_mat_2' => $this->insertCourseClass($planBMinorMat, 2, 'Conteudo B Menor Mat 2'),
            'b_major_mat_1' => $this->insertCourseClass($planBMajorMat, 1, 'Conteudo B Maior Mat 1'),
            'b_major_mat_2' => $this->insertCourseClass($planBMajorMat, 2, 'Conteudo B Maior Mat 2'),
        ];

        // Habilidades (course_class_abilities)
        $abilities = [
            'ab_minor_1' => $this->insertAbility('GM01MA01', 'Habilidade GM Menor 1', ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO),
            'ab_minor_2' => $this->insertAbility('GM01MA02', 'Habilidade GM Menor 2', ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO),
            'ab_major_1' => $this->insertAbility('GM06MA01', 'Habilidade GM Maior 1', ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO),
            'ab_major_2' => $this->insertAbility('GM06MA02', 'Habilidade GM Maior 2', ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO),
        ];

        // Aulas no futuro (20/03/2099) sem colisao com 10/03/2020
        $futureSchedules = [
            'minor_2099' => $baseBuilder->addSchedule(
                $base['minorClassroomId'],
                ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                self::FUTURE_DAY,
                ClassDiaryDatasetBuilder::MONTH_ONE,
                self::FUTURE_YEAR,
                1,
            ),
            'major_2099' => $baseBuilder->addSchedule(
                $base['majorClassroomId'],
                ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                self::FUTURE_DAY,
                ClassDiaryDatasetBuilder::MONTH_ONE,
                self::FUTURE_YEAR,
                1,
            ),
        ];

        // Diarios gerais iniciais em schedule.diary
        $this->db->createCommand()->update('schedule', ['diary' => 'Diario geral inicial menor'], 'id = :id', [':id' => $base['schedules']['minor_d1_s1']]);
        $this->db->createCommand()->update('schedule', ['diary' => 'Diario geral inicial maior'], 'id = :id', [':id' => $base['schedules']['major_d1_s1']]);

        // Conteudos ja gravados de Teacher A e Teacher B no mesmo dia (10/03/2020)
        $this->insertClassContent(
            $base['schedules']['minor_d1_s1'],
            $courseClasses['a_minor_mat_1'],
            $base['minorClassroomId'],
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
        );
        $this->insertClassContent(
            $base['schedules']['minor_d1_s1'],
            $courseClasses['b_minor_mat_1'],
            $base['minorClassroomId'],
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
        );
        $this->insertClassContent(
            $base['schedules']['major_d1_s1'],
            $courseClasses['a_major_mat_1'],
            $base['majorClassroomId'],
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
        );
        $this->insertClassContent(
            $base['schedules']['major_d1_s1'],
            $courseClasses['b_major_mat_1'],
            $base['majorClassroomId'],
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
        );

        // Diarios por aluno iniciais (para exercitar update e delete nos cenarios de escrita)
        $this->insertClassDiary($base['schedules']['minor_d1_s1'], $base['students']['transferido_depois']['id'], 'Diario aluno inicial');
        $this->insertClassDiary($base['schedules']['minor_d1_s1'], $base['students']['outro_status']['id'], 'Diario para apagar');
        $this->insertClassDiary($base['schedules']['major_d1_s1'], $base['students']['transferido_depois']['id'], 'Diario aluno inicial maior');
        $this->insertClassDiary($base['schedules']['major_d1_s1'], $base['students']['outro_status']['id'], 'Diario para apagar maior');

        return [
            'base' => $base,
            'teacherBUserId' => $teacherBUserId,
            'teacherBInstructorId' => $teacherBInstructorId,
            'plans' => $plans,
            'courseClasses' => $courseClasses,
            'abilities' => $abilities,
            'futureSchedules' => $futureSchedules,
        ];
    }

    private function insertUser(string $username, string $name): int
    {
        $this->db->createCommand()->insert('users', [
            'name' => $name,
            'username' => $username,
            'password' => password_hash('GmTeacherB!2020', PASSWORD_BCRYPT),
            'active' => 1,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertInstructor(string $schoolInepId, int $userId, string $name): int
    {
        $nationId = (int) $this->db->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar();
        $this->db->createCommand()->insert('instructor_identification', [
            'school_inep_id_fk' => $schoolInepId,
            'name' => $name,
            'birthday_date' => '20/08/1986',
            'sex' => 2,
            'color_race' => 0,
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId > 0 ? $nationId : 76,
            'deficiency' => 0,
            'users_fk' => $userId,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertTeachingData(string $schoolInepId, int $instructorId, int $classroomId): void
    {
        $this->db->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => $schoolInepId,
            'instructor_fk' => $instructorId,
            'classroom_id_fk' => $classroomId,
            'role' => 1,
        ]);
    }

    private function insertCoursePlan(
        string $name,
        string $schoolInepId,
        int $modalityFk,
        ?int $disciplineFk,
        int $userId,
    ): int {
        $this->db->createCommand()->insert('course_plan', [
            'name' => $name,
            'school_inep_fk' => $schoolInepId,
            'modality_fk' => $modalityFk,
            'discipline_fk' => $disciplineFk,
            'users_fk' => $userId,
            'start_date' => '2020-02-01',
            'situation' => 'APROVADO',
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertCourseClass(int $coursePlanId, int $order, string $content): int
    {
        $this->db->createCommand()->insert('course_class', [
            'course_plan_fk' => $coursePlanId,
            'order' => $order,
            'content' => $content,
            'methodology' => 'Metodologia padrao',
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertAbility(string $code, string $description, int $disciplineFk, int $stageFk): int
    {
        $this->db->createCommand()->insert('course_class_abilities', [
            'code' => $code,
            'description' => $description,
            'type' => 'BNCC',
            'edcenso_discipline_fk' => $disciplineFk,
            'edcenso_stage_vs_modality_fk' => $stageFk,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertClassContent(int $scheduleId, int $courseClassId, int $classroomId, int $disciplineId): void
    {
        $this->db->createCommand()->insert('class_contents', [
            'schedule_fk' => $scheduleId,
            'course_class_fk' => $courseClassId,
            'day' => ClassDiaryDatasetBuilder::DAY_ONE,
            'month' => ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'classroom_fk' => $classroomId,
            'discipline_fk' => $disciplineId,
        ]);
    }

    private function insertClassDiary(int $scheduleId, int $studentId, string $diary): void
    {
        $this->db->createCommand()->insert('class_diaries', [
            'schedule_fk' => $scheduleId,
            'student_fk' => $studentId,
            'diary' => $diary,
        ]);
    }
}
