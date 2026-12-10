<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Infrastructure;

use Tag\ClassDiary\Infrastructure\Yii\ClassContentAuditLogger;
use Tag\ClassDiary\Infrastructure\Yii\ClassContentRepository;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\ContentDataset;
use Tag\Tests\Support\IntegrationTestCase;

use function array_values;

/**
 * Testes de integracao de `ClassContentRepository` e `ClassContentAuditLogger` contra MySQL de teste.
 */
final class ClassContentRepositoryTest extends IntegrationTestCase
{
    private ?ClassDiaryWebHarness $harness = null;
    private ClassContentRepository $repository;
    private ClassContentAuditLogger $auditLogger;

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

        $this->repository = new ClassContentRepository();
        $this->auditLogger = new ClassContentAuditLogger();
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

    public function testScheduleLookupsDiariesAndOwnerScopedDeletion(): void
    {
        $base = $this->dataset['base'];
        $minorId = $base['minorClassroomId'];

        $classroom = $this->repository->findClassroom($minorId);
        self::assertNotNull($classroom);
        self::assertTrue($classroom['isMinor']);

        $monthSchedules = $this->repository->findMonthSchedules(
            $minorId,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            null,
            true,
        );
        self::assertNotEmpty($monthSchedules);

        $daySchedule = $this->repository->findDaySchedule(
            $minorId,
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            null,
            true,
        );
        self::assertNotNull($daySchedule);

        // Diario do dia e do aluno
        $this->repository->updateScheduleDiary($daySchedule['id'], 'Diario atualizado');
        $studentId = $base['students']['matriculado_antes']['id'];
        $this->repository->upsertStudentDiary($daySchedule['id'], $studentId, 'Obs aluno');
        $this->repository->deleteStudentDiary($daySchedule['id'], $studentId);

        // Exclusao por dono: apagar conteudos do teacherA nao remove os do teacherB
        $deletedA = $this->repository->deleteUserClassContentsForSchedule($daySchedule['id'], $base['userId']);
        self::assertGreaterThanOrEqual(1, $deletedA);

        $remaining = $this->repository->findLinkedCourseClassIdsForSchedule($daySchedule['id']);
        self::assertContains($this->dataset['courseClasses']['b_minor_mat_1'], $remaining);
        self::assertNotContains($this->dataset['courseClasses']['a_minor_mat_1'], $remaining);

        // Inserir novamente e conferir contagem
        $this->repository->insertClassContent(
            scheduleId: $daySchedule['id'],
            courseClassId: $this->dataset['courseClasses']['a_minor_mat_2'],
            day: $daySchedule['day'],
            month: $daySchedule['month'],
            year: $daySchedule['year'],
            classroomId: $daySchedule['classroomId'],
            disciplineFk: $daySchedule['disciplineFk'],
        );
        self::assertSame(
            1,
            $this->repository->countTeacherDayContents(
                $minorId,
                $daySchedule['day'],
                $daySchedule['month'],
                $daySchedule['year'],
                $base['userId'],
            ),
        );
        self::assertGreaterThanOrEqual(
            2,
            $this->repository->countClassroomMonthContents(
                $minorId,
                $daySchedule['month'],
                $daySchedule['year'],
                null,
            ),
        );
    }

    public function testCreateCourseClassIncrementsOrderAndAuditLogsBatch(): void
    {
        $base = $this->dataset['base'];
        $planId = $this->dataset['plans']['a_minor_mat'];
        $abilityId = array_values($this->dataset['abilities'])[0];

        $createdId = $this->repository->createCourseClass(
            coursePlanId: $planId,
            content: 'Aula criada no teste de integracao',
            methodology: 'Pratica',
            abilityIds: [$abilityId],
        );
        self::assertNotNull($createdId);

        $order = (int) $this->db()->createCommand('SELECT `order` FROM course_class WHERE id = :id')
            ->queryScalar([':id' => $createdId]);
        self::assertGreaterThanOrEqual(3, $order);

        $abilityCount = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM course_class_has_class_ability WHERE course_class_fk = :cc AND course_class_ability_fk = :ab',
        )->queryScalar([':cc' => $createdId, ':ab' => $abilityId]);
        self::assertSame(1, $abilityCount);

        // Falha silenciosa quando campos obrigatorios estao vazios -> retorna null
        $failedId = $this->repository->createCourseClass($planId, '', '', []);
        self::assertNull($failedId);

        // Auditoria em lote
        $logIdBefore = (int) $this->db()->createCommand('SELECT COALESCE(MAX(id), 0) FROM log')->queryScalar();
        $this->auditLogger->logDayBatch(
            classroomId: $base['minorClassroomId'],
            classroomName: 'TURMA 1 ANO MENOR GM',
            isMinor: true,
            disciplineId: null,
            dateBr: '10/03/2020',
            before: 0,
            after: 1,
        );
        $crud = $this->db()->createCommand('SELECT crud FROM log WHERE id > :id ORDER BY id DESC LIMIT 1')
            ->queryScalar([':id' => $logIdBefore]);
        self::assertSame('C', $crud);
    }
}
