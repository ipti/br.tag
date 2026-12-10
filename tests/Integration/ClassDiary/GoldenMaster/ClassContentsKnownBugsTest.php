<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\GoldenMaster;

use CException;
use ClassesController;
use DefaultController;
use GetCourseClasses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\ContentDataset;
use Tag\Tests\Support\ClassDiary\LegacyClassDiaryRunner;

use Tag\Tests\Support\IntegrationTestCase;

use function json_decode;
use function sprintf;

use function str_contains;

use const JSON_THROW_ON_ERROR;

/**
 * Caracterizacao e especificacao dos 6 bugs conhecidos no conteudo ministrado (R4-CLASSDIARY-09).
 *
 * Os testes `*CurrentBehavior` confirmam o comportamento atual do legado (verdes).
 * Os testes `*ExpectedBehavior` registram o comportamento desejado com `markTestIncomplete`
 * para futura decisao de produto e abertura de issues.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ClassContentsKnownBugsTest extends IntegrationTestCase
{
    private ?ClassDiaryWebHarness $harness = null;
    private LegacyClassDiaryRunner $runner;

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

        $this->runner = new LegacyClassDiaryRunner();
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

    // --- Bug (a): hasNewClassContent = "false" e truthy no PHP e aciona SaveNewClassContent ---

    public function testHasNewClassContentStringFalseTriggersNewClassBranchCurrentBehavior(): void
    {
        $base = $this->dataset['base'];
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        $captured = $this->runner->run(DefaultController::class, 'actionSaveClassContents', [
            'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            'date' => $dateBr,
            'disciplineFk' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'classroomFk' => (string) $base['minorClassroomId'],
            'classContent' => [$this->dataset['courseClasses']['a_minor_mat_2']],
            'hasNewClassContent' => 'false',
            'coursePlanId' => '',
            'content' => '',
            'methodology' => '',
        ]);

        // Mesmo com hasNewClassContent="false", o PHP trata a string como truthy e entra no ramo de nova aula,
        // disparando authorizeCoursePlan("") -> http-400 (issue #1397 segue aberta).
        self::assertSame('http-400', $captured->outcome);
    }

    public function testHasNewClassContentStringFalseShouldBeTreatedAsFalseExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1397 (https://github.com/ipti/br.tag/issues/1397): jQuery serializa hasNewClassContent=false como string "false", que e truthy no PHP, acionando SaveNewClassContent em gravacoes normais.'
        );
    }

    // --- Bug (b): $courseClasses indefinido para nao professor em ClassesService::getClassContents ---

    public function testCourseClassesUndefinedForNonInstructorCurrentBehavior(): void
    {
        $base = $this->dataset['base'];
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        $captured = $this->runner->run(
            DefaultController::class,
            'actionGetClassesContents',
            [],
            [],
            [$base['minorClassroomId'], ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO, $dateBr, ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA],
        );

        $hasUndefinedWarning = false;
        foreach ($captured->warnings as $w) {
            if (str_contains($w, 'Undefined variable $courseClasses')) {
                $hasUndefinedWarning = true;
                break;
            }
        }
        self::assertTrue($hasUndefinedWarning);
        /** @var array{courseClasses: mixed} $decoded */
        $decoded = json_decode($captured->output, true, 512, JSON_THROW_ON_ERROR);
        self::assertNull($decoded['courseClasses']);
    }

    public function testCourseClassesShouldBeInitializedForNonInstructorExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1398 (https://github.com/ipti/br.tag/issues/1398): ClassesService::getClassContents so inicializa $courseClasses dentro do if (isInstructor), emitindo Undefined variable e retornando null para nao professores.'
        );
    }

    // --- Bug (c): ClassesService::saveClassContents insere duplicatas (ClassesController nao duplica) ---

    public function testDefaultSaveClassContentsAllowsDuplicatesCurrentBehavior(): void
    {
        $base = $this->dataset['base'];
        $ccId = $this->dataset['courseClasses']['a_minor_mat_2'];
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        $this->runner->run(DefaultController::class, 'actionSaveClassContents', [
            'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            'date' => $dateBr,
            'disciplineFk' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'classroomFk' => (string) $base['minorClassroomId'],
            'classContent' => [$ccId, $ccId],
        ]);

        $count = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM class_contents WHERE schedule_fk = :s AND course_class_fk = :cc'
        )->queryScalar([
            ':s' => $base['schedules']['minor_d1_s1'],
            ':cc' => $ccId,
        ]);
        self::assertSame(2, $count);
    }

    public function testSaveClassContentsShouldDeduplicateConsistentlyExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1399 (https://github.com/ipti/br.tag/issues/1399): ClassesController::saveSchedule evita duplicatas em class_contents, mas ClassesService::saveClassContents insere toda a lista recebida sem checar duplicidade.'
        );
    }

    // --- Bug (d): schedule.diary e gravado por ClassesController mas nao por DefaultController ---

    public function testDefaultSaveClassContentsDoesNotTouchScheduleDiaryCurrentBehavior(): void
    {
        $base = $this->dataset['base'];
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        $this->runner->run(DefaultController::class, 'actionSaveClassContents', [
            'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            'date' => $dateBr,
            'disciplineFk' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'classroomFk' => (string) $base['minorClassroomId'],
            'classContent' => [$this->dataset['courseClasses']['a_minor_mat_2']],
            'diary' => 'Tentativa de diario geral',
        ]);

        $diary = $this->db()->createCommand('SELECT diary FROM schedule WHERE id = :id')
            ->queryScalar([':id' => $base['schedules']['minor_d1_s1']]);
        self::assertSame('Diario geral inicial menor', $diary);
    }

    public function testScheduleDiarySupportShouldBeAlignedBetweenScreensExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1400 (https://github.com/ipti/br.tag/issues/1400): schedule.diary (diario geral do dia) e gravado por ClassesController::actionSaveClassContents mas ignorado por DefaultController::actionSaveClassContents.'
        );
    }

    // --- Bug (e): GetCourseClasses imprime direto e le propriedade inexistente CourseClass::$objective ---

    public function testGetCourseClassesThrowsOnMissingObjectivePropertyCurrentBehavior(): void
    {
        $this->expectException(CException::class);
        $this->expectExceptionMessage('objective');

        (new GetCourseClasses())->exec($this->dataset['plans']['a_sparse']);
    }

    public function testGetCourseClassesShouldReturnListInsteadOfEchoingSparseObjectExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1401 (https://github.com/ipti/br.tag/issues/1401): CourseClassService::getCourseClasses faz echo json_encode direto em vez de retornar array, le propriedade inexistente CourseClass::$objective e usa indice ($order - 1).'
        );
    }

    // --- Bug (f): delete filtra por dono do plano, mas duplicata olha todos os donos ---

    public function testDuplicateCheckLooksAcrossAllOwnersWhileDeleteFiltersByOwnerCurrentBehavior(): void
    {
        $base = $this->dataset['base'];
        $ccB = $this->dataset['courseClasses']['b_minor_mat_1'];

        // Teacher A tenta salvar um course_class pertencente a Teacher B que ja esta em class_contents
        $this->runner->run(ClassesController::class, 'actionSaveClassContents', [
            'classroom' => (string) $base['minorClassroomId'],
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'discipline' => '',
            'classContents' => [[
                'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                'diary' => 'Diario',
                'contents' => [$ccB],
                'students' => [],
            ]],
        ]);

        // Nao duplicou porque a checagem olha todos os donos, mas Teacher A tambem nao deveria poder manipular plano de B
        $count = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM class_contents WHERE schedule_fk = :s AND course_class_fk = :cc'
        )->queryScalar([
            ':s' => $base['schedules']['minor_d1_s1'],
            ':cc' => $ccB,
        ]);
        self::assertSame(1, $count);
    }

    public function testClassContentsOwnershipShouldBeConsistentBetweenDeleteAndInsertExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1402 (https://github.com/ipti/br.tag/issues/1402): ClassesController::saveSchedule apaga class_contents filtrando coursePlanFk.users_fk, mas a verificacao de duplicata e a insercao nao validam propriedade do plano.'
        );
    }
}
