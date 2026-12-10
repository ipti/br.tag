<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Infrastructure;

use Tag\ClassDiary\Infrastructure\Yii\FrequencyAuditLogger;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\IntegrationTestCase;

/**
 * Testes de integracao do `FrequencyRepository` e `FrequencyAuditLogger` contra MySQL de teste.
 */
final class FrequencyRepositoryTest extends IntegrationTestCase
{
    private ?ClassDiaryWebHarness $harness = null;
    private FrequencyRepository $repository;
    private FrequencyAuditLogger $logger;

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

        $this->repository = new FrequencyRepository();
        $this->logger = new FrequencyAuditLogger();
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

    public function testFindClassroomSchedulesAndEnrollments(): void
    {
        $minor = $this->repository->findClassroom($this->dataset['minorClassroomId']);
        self::assertNotNull($minor);
        self::assertTrue($minor['isMinor']);
        self::assertSame('TURMA 1 ANO MENOR GM', $minor['name']);

        $major = $this->repository->findClassroom($this->dataset['majorClassroomId']);
        self::assertNotNull($major);
        self::assertFalse($major['isMinor']);

        self::assertNull($this->repository->findClassroom(999999999));

        $daySchedules = $this->repository->findSchedulesForDay(
            $this->dataset['minorClassroomId'],
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            ClassDiaryDatasetBuilder::SCHOOL_YEAR,
        );
        self::assertCount(2, $daySchedules);

        $single = $this->repository->findSchedule(
            $this->dataset['majorClassroomId'],
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            2,
        );
        self::assertNotNull($single);
        self::assertSame(ClassDiaryDatasetBuilder::DISCIPLINE_CIENCIAS, $single['disciplineFk']);

        $enrollments = $this->repository->findEnrollments($this->dataset['minorClassroomId']);
        self::assertCount(7, $enrollments);
    }

    public function testFaultCrudAndAuditLogging(): void
    {
        $scheduleId = $this->dataset['schedules']['major_d1_s1'];
        $studentId = $this->dataset['students']['matriculado_antes']['id'];

        self::assertFalse($this->repository->hasFault($scheduleId, $studentId));

        $this->repository->insertFault($scheduleId, $studentId);
        self::assertTrue($this->repository->hasFault($scheduleId, $studentId));

        $this->repository->deleteStudentFaults($scheduleId, $studentId);
        self::assertFalse($this->repository->hasFault($scheduleId, $studentId));

        $this->repository->insertFault($scheduleId, $studentId);
        $this->repository->deleteAllScheduleFaults($scheduleId);
        self::assertFalse($this->repository->hasFault($scheduleId, $studentId));

        self::assertSame('ALUNO 01 MATRICULADO ANTES', $this->repository->findStudentName($studentId));
        self::assertNull($this->repository->findStudentName(999999999));

        $logIdBefore = (int) $this->db()->createCommand('SELECT COALESCE(MAX(id), 0) FROM log')->queryScalar();
        $this->logger->log(
            classroomId: $this->dataset['majorClassroomId'],
            classroomName: 'TURMA 6 ANO MAIOR GM',
            isMinor: false,
            disciplineFk: ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            day: 10,
            month: 3,
            year: 2020,
            studentLabel: 'ALUNO 01 MATRICULADO ANTES',
            crud: 'C',
        );

        /** @var array{reference: string, crud: string, additional_info: string}|false $logRow */
        $logRow = $this->db()->createCommand('SELECT reference, crud, additional_info FROM log WHERE id > :id ORDER BY id DESC LIMIT 1')
            ->queryRow(true, [':id' => $logIdBefore]);
        self::assertIsArray($logRow);
        self::assertSame('frequency', $logRow['reference']);
        self::assertSame('C', $logRow['crud']);
        self::assertSame('TURMA 6 ANO MAIOR GM|Matemática|10/03/2020|ALUNO 01 MATRICULADO ANTES', $logRow['additional_info']);
    }

    public function testReadMethodsForGetFrequencyService(): void
    {
        // Etapa menor: agrupa por dia (2 aulas no mesmo dia colapsam em 1 registro)
        $minorMonth = $this->repository->findSchedulesForMonth(
            classroomId: $this->dataset['minorClassroomId'],
            year: ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            month: ClassDiaryDatasetBuilder::MONTH_ONE,
            disciplineId: null,
            isMinor: true,
            substituteFilter: null,
        );
        self::assertCount(1, $minorMonth);
        self::assertSame(ClassDiaryDatasetBuilder::DAY_ONE, $minorMonth[0]['day']);

        // Etapa maior: filtra por disciplina e nao agrupa por dia
        $majorMonth = $this->repository->findSchedulesForMonth(
            classroomId: $this->dataset['majorClassroomId'],
            year: ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            month: ClassDiaryDatasetBuilder::MONTH_ONE,
            disciplineId: ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            isMinor: false,
            substituteFilter: false,
        );
        self::assertNotEmpty($majorMonth);

        // Consulta por dia (etapa menor devolve 1 aula)
        $minorDate = $this->repository->findSchedulesForDate(
            classroomId: $this->dataset['minorClassroomId'],
            day: ClassDiaryDatasetBuilder::DAY_ONE,
            month: ClassDiaryDatasetBuilder::MONTH_ONE,
            disciplineId: null,
            isMinor: true,
        );
        self::assertCount(1, $minorDate);

        // Matriculas ordenadas por nome do aluno com status e statusLabel
        $orderedEnrollments = $this->repository->findEnrollmentsOrderedByStudentName($this->dataset['minorClassroomId']);
        self::assertCount(7, $orderedEnrollments);
        self::assertSame('ALUNO 01 MATRICULADO ANTES', $orderedEnrollments[0]['studentName']);
        self::assertSame(1, $orderedEnrollments[0]['status']);
        self::assertNotSame('', $orderedEnrollments[0]['statusLabel']);

        // Carga em lote de faltas preserva justificativa e null
        $scheduleId = $this->dataset['schedules']['major_d1_s1'];
        $studentA = $this->dataset['students']['matriculado_antes']['id'];
        $studentB = $this->dataset['students']['transferido_depois']['id'];
        $this->db()->createCommand()->insert('class_faults', [
            'schedule_fk' => $scheduleId,
            'student_fk' => $studentA,
            'justification' => null,
        ]);
        $this->db()->createCommand()->insert('class_faults', [
            'schedule_fk' => $scheduleId,
            'student_fk' => $studentB,
            'justification' => 'Atestado',
        ]);

        $faultsMap = $this->repository->findFaultsBySchedules([$scheduleId]);
        self::assertArrayHasKey($scheduleId, $faultsMap);
        self::assertArrayHasKey($studentA, $faultsMap[$scheduleId]);
        self::assertNull($faultsMap[$scheduleId][$studentA]);
        self::assertSame('Atestado', $faultsMap[$scheduleId][$studentB]);
        self::assertSame([], $this->repository->findFaultsBySchedules([]));

        // Professor titular nao e substituto
        self::assertFalse($this->repository->isSubstituteInstructor(
            $this->dataset['userId'],
            $this->dataset['majorClassroomId'],
        ));
    }
}
