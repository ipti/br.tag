<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Infrastructure;

use Tag\ClassDiary\Infrastructure\Yii\ClassContentQueryRepository;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\ContentDataset;
use Tag\Tests\Support\IntegrationTestCase;

/**
 * Testes de integracao de cada consulta nomeada de `ClassContentQueryRepository` contra MySQL de teste.
 */
final class ClassContentQueryRepositoryTest extends IntegrationTestCase
{
    private ?ClassDiaryWebHarness $harness = null;
    private ClassContentQueryRepository $repository;

    /**
     * @var array{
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
    private array $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dataset = (new ContentDataset($this->db()))->build();
        $base = $this->dataset['base'];
        $this->harness = new ClassDiaryWebHarness(
            db: $this->db(),
            schoolInep: $base['schoolInepId'],
            schoolYear: $base['schoolYear'],
            userId: $base['userId'],
        );
        $this->harness->mount(['admin']);

        $this->repository = new ClassContentQueryRepository();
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

    public function testNamedCourseClassesQueriesAndTotals(): void
    {
        $base = $this->dataset['base'];
        $schoolInep = $base['schoolInepId'];
        $year = $base['schoolYear'];
        $userId = $base['userId'];

        // Month named queries (4 variantes)
        $mAdminMinor = $this->repository->courseClassesForMonthAdminMinor($schoolInep, ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO, $year);
        self::assertNotEmpty($mAdminMinor);

        $mInstMinor = $this->repository->courseClassesForMonthInstructorMinor($schoolInep, ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO, $userId, $year);
        self::assertNotEmpty($mInstMinor);
        self::assertLessThan(count($mAdminMinor), count($mInstMinor));

        $mAdminMajor = $this->repository->courseClassesForMonthAdminMajor($schoolInep, ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO, ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, $year);
        self::assertNotEmpty($mAdminMajor);

        $mInstMajor = $this->repository->courseClassesForMonthInstructorMajor($schoolInep, ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO, ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, $userId, $year);
        self::assertNotEmpty($mInstMajor);

        // Day named queries (2 variantes — sem cpid na primeira query)
        $dInstMinor = $this->repository->courseClassesForDayInstructorMinor($schoolInep, ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO, $userId, $year);
        self::assertNotEmpty($dInstMinor);
        self::assertArrayNotHasKey('cpid', $dInstMinor[0]);

        $dInstMajor = $this->repository->courseClassesForDayInstructorMajor($schoolInep, ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO, ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, $userId);
        self::assertNotEmpty($dInstMajor);
        self::assertArrayNotHasKey('cpid', $dInstMajor[0]);

        // Totais e planos/habilidades
        self::assertGreaterThanOrEqual(1, $this->repository->countMonthClasses($base['minorClassroomId'], ClassDiaryDatasetBuilder::MONTH_ONE, $year, null));
        self::assertGreaterThanOrEqual(1, $this->repository->countMonthClassContents($base['minorClassroomId'], ClassDiaryDatasetBuilder::MONTH_ONE, $year, null));

        $plans = $this->repository->listCoursePlans($userId, $year, $schoolInep, ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO);
        self::assertNotEmpty($plans);

        $abilities = $this->repository->listCourseAbilities(ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO);
        self::assertNotEmpty($abilities);
    }
}
