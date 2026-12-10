<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Infrastructure;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tag\ClassDiary\Infrastructure\Yii\CalendarRepository;
use Tag\ClassDiary\Infrastructure\Yii\DiaryClassroomRepository;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\IntegrationTestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CalendarRepositoryTest extends IntegrationTestCase
{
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

    private CalendarRepository $calendarRepository;
    private DiaryClassroomRepository $classroomRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dataset = (new ClassDiaryDatasetBuilder($this->db()))->build();
        $this->calendarRepository = new CalendarRepository();
        $this->classroomRepository = new DiaryClassroomRepository();
    }

    public function testFindClassroomCalendarRangeReturnsImmutableDatesOrNull(): void
    {
        $range = $this->calendarRepository->findClassroomCalendarRange($this->dataset['majorClassroomId']);
        self::assertNotNull($range);
        self::assertSame('2020-02-01', $range['startDate']->format('Y-m-d'));
        self::assertSame('2020-12-20', $range['endDate']->format('Y-m-d'));

        // Turma sem calendario
        $this->db()->createCommand()->insert('classroom', [
            'school_inep_fk' => $this->dataset['schoolInepId'],
            'name' => 'TURMA SEM CALENDARIO REPO',
            'edcenso_stage_vs_modality_fk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'school_year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'calendar_fk' => null,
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
        $noCalId = (int) $this->db()->getLastInsertID();

        self::assertNull($this->calendarRepository->findClassroomCalendarRange($noCalId));
        self::assertNull($this->calendarRepository->findClassroomCalendarRange(99999999));
    }

    public function testFindClassroomNavigationInfoAndDisciplineName(): void
    {
        $minor = $this->calendarRepository->findClassroomNavigationInfo($this->dataset['minorClassroomId']);
        self::assertSame([
            'id' => $this->dataset['minorClassroomId'],
            'name' => 'TURMA 1 ANO MENOR GM',
            'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            'isMinor' => true,
        ], $minor);

        $major = $this->calendarRepository->findClassroomNavigationInfo($this->dataset['majorClassroomId']);
        self::assertSame([
            'id' => $this->dataset['majorClassroomId'],
            'name' => 'TURMA 6 ANO MAIOR GM',
            'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'isMinor' => false,
        ], $major);

        self::assertNull($this->calendarRepository->findClassroomNavigationInfo(99999999));
        self::assertSame(
            'Matemática',
            $this->calendarRepository->findDisciplineName(ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA),
        );
        self::assertNull($this->calendarRepository->findDisciplineName(99999999));
    }

    public function testFindClassroomAndStageDisciplines(): void
    {
        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'discipline_fk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'workload' => 100,
            'credits' => 4,
            'school_year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
        ]);
        $matMatrixId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'discipline_fk' => ClassDiaryDatasetBuilder::DISCIPLINE_CIENCIAS,
            'workload' => 80,
            'credits' => 3,
            'school_year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
        ]);

        $teachingId = (int) $this->db()->createCommand(
            'SELECT id FROM instructor_teaching_data WHERE instructor_fk = :i AND classroom_id_fk = :c LIMIT 1',
        )->queryScalar([
            ':i' => $this->dataset['instructorId'],
            ':c' => $this->dataset['majorClassroomId'],
        ]);
        $this->db()->createCommand()->insert('teaching_matrixes', [
            'teaching_data_fk' => $teachingId,
            'curricular_matrix_fk' => $matMatrixId,
        ]);

        self::assertSame(
            [['id' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, 'name' => 'Matemática']],
            $this->classroomRepository->findClassroomDisciplinesForInstructor(
                $this->dataset['userId'],
                $this->dataset['majorClassroomId'],
            ),
        );

        self::assertSame(
            [
                ['id' => ClassDiaryDatasetBuilder::DISCIPLINE_CIENCIAS, 'name' => 'Ciências'],
                ['id' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, 'name' => 'Matemática'],
            ],
            $this->classroomRepository->findStageDisciplinesForYear(
                (string) ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
                ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            ),
        );
    }
}
