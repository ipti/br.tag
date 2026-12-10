<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Infrastructure;

use Tag\ClassDiary\Infrastructure\Yii\DiaryClassroomRepository;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\IntegrationTestCase;

use function array_map;

/**
 * Testes de integracao de `DiaryClassroomRepository` contra MySQL de teste.
 */
final class DiaryClassroomRepositoryTest extends IntegrationTestCase
{
    private ?ClassDiaryWebHarness $harness = null;
    private DiaryClassroomRepository $repository;

    /**
     * @var array{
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
    private array $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dataset = (new ClassDiaryDatasetBuilder($this->db()))->build();
        $this->harness = new ClassDiaryWebHarness(
            db: $this->db(),
            schoolInep: $this->dataset['schoolInepId'],
            schoolYear: $this->dataset['schoolYear'],
            userId: $this->dataset['userId'],
        );
        $this->harness->mount(['admin']);

        $this->repository = new DiaryClassroomRepository();
    }

    protected function tearDown(): void
    {
        try {
            $this->harness?->tearDown();
            $this->harness = null;
        } finally {
            parent::tearDown();
        }
    }

    public function testFiltersBySchoolYearAndHandlesMultipleTeachingRows(): void
    {
        $school = $this->dataset['schoolInepId'];
        $year = $this->dataset['schoolYear'];
        $userId = $this->dataset['userId'];

        // Turma em outro ano na mesma escola nao deve aparecer
        $this->db()->createCommand()->insert('classroom', [
            'register_type' => '20',
            'school_inep_fk' => $school,
            'name' => 'TURMA OUTRO ANO GM',
            'school_year' => $year - 1,
            'edcenso_stage_vs_modality_fk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            'turn' => 'M',
            'initial_hour' => '07',
            'initial_minute' => '00',
            'final_hour' => '11',
            'final_minute' => '00',
            'week_days_monday' => 1,
            'week_days_tuesday' => 1,
            'week_days_wednesday' => 1,
            'week_days_thursday' => 1,
            'week_days_friday' => 1,
            'calendar_fk' => $this->dataset['calendarId'],
        ]);

        // Matriz curricular para etapa maior + disciplina Matematica
        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'discipline_fk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'workload' => 100,
            'credits' => 4,
            'school_year' => $year,
        ]);
        $matrixId = (int) $this->db()->getLastInsertID();

        $teachingMajorId = (int) $this->db()->createCommand(
            'SELECT id FROM instructor_teaching_data WHERE instructor_fk = :i AND classroom_id_fk = :c LIMIT 1',
        )->queryScalar([
            ':i' => $this->dataset['instructorId'],
            ':c' => $this->dataset['majorClassroomId'],
        ]);
        $this->db()->createCommand()->insert('teaching_matrixes', [
            'teaching_data_fk' => $teachingMajorId,
            'curricular_matrix_fk' => $matrixId,
        ]);

        // Segunda linha de lecionacao do mesmo professor na mesma turma (minor)
        $this->db()->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => $school,
            'instructor_fk' => $this->dataset['instructorId'],
            'classroom_id_fk' => $this->dataset['minorClassroomId'],
            'role' => 9,
            'contract_type' => 1,
            'register_type' => '51',
        ]);

        // Page lists: apenas ano e escola da sessao
        $adminPages = $this->repository->findPageClassroomsForNonInstructor($school, $year);
        $adminNames = array_map(static fn ($o): string => $o->name, $adminPages);
        self::assertSame(['TURMA 1 ANO MENOR GM', 'TURMA 6 ANO MAIOR GM'], $adminNames);

        $instPages = $this->repository->findPageClassroomsForInstructor($userId, $school, $year);
        self::assertNotEmpty($instPages);
        self::assertNotContains('TURMA OUTRO ANO GM', array_map(static fn ($o): string => $o->name, $instPages));
        self::assertNotContains('TURMA OUTRA ESCOLA GM', array_map(static fn ($o): string => $o->name, $instPages));

        // Home non-instructor: filtra por escola e ano
        $nonInstMajor = $this->repository->findHomeMajorClassroomsForNonInstructor($school, $year, null);
        self::assertCount(1, $nonInstMajor);
        self::assertSame($this->dataset['majorClassroomId'], $nonInstMajor[0]->id);

        $nonInstMinor = $this->repository->findHomeMinorClassroomsForNonInstructor($school, $year);
        self::assertCount(1, $nonInstMinor);
        self::assertSame($this->dataset['minorClassroomId'], $nonInstMinor[0]->id);

        // Disciplinas do professor
        $disciplines = $this->repository->findInstructorDisciplines($userId, $year);
        self::assertSame([ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA => 'Matemática'], $disciplines);
    }
}
