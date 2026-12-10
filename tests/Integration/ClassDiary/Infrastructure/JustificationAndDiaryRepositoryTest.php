<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Infrastructure;

use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\ClassDiary\Infrastructure\Yii\JustificationRepository;
use Tag\ClassDiary\Infrastructure\Yii\StudentDiaryRepository;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\IntegrationTestCase;

use function str_repeat;

/**
 * Testes de integracao de `JustificationRepository`, `StudentDiaryRepository`
 * e dos novos metodos de leitura de `FrequencyRepository` contra MySQL de teste.
 */
final class JustificationAndDiaryRepositoryTest extends IntegrationTestCase
{
    private ?ClassDiaryWebHarness $harness = null;
    private FrequencyRepository $frequencyRepository;
    private JustificationRepository $justificationRepository;
    private StudentDiaryRepository $diaryRepository;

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

        $this->frequencyRepository = new FrequencyRepository();
        $this->justificationRepository = new JustificationRepository();
        $this->diaryRepository = new StudentDiaryRepository();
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

    public function testJustificationRepositoryCrudAndSilentLengthLimit(): void
    {
        $scheduleId = $this->dataset['schedules']['major_d1_s1'];
        $studentId = $this->dataset['students']['matriculado_antes']['id'];

        // Sem falta previa
        self::assertNull($this->justificationRepository->findFaultId($scheduleId, $studentId));
        self::assertSame(
            ['found' => false, 'saved' => false],
            $this->justificationRepository->updateJustification($scheduleId, $studentId, 'Texto'),
        );

        // Cria falta e grava justificativa valida
        $this->frequencyRepository->insertFault($scheduleId, $studentId);
        self::assertNotNull($this->justificationRepository->findFaultId($scheduleId, $studentId));
        self::assertSame(
            ['found' => true, 'saved' => true],
            $this->justificationRepository->updateJustification($scheduleId, $studentId, 'Atestado valido'),
        );

        // Limite silencioso de 200 caracteres (201 chars -> found: true, saved: false)
        self::assertSame(
            ['found' => true, 'saved' => false],
            $this->justificationRepository->updateJustification($scheduleId, $studentId, str_repeat('A', 201)),
        );

        // Limpa para null
        self::assertSame(
            ['found' => true, 'saved' => true],
            $this->justificationRepository->updateJustification($scheduleId, $studentId, null),
        );
    }

    public function testStudentDiaryRepositoryCreateUpdateDeleteAndScheduleLookups(): void
    {
        $schedule = $this->frequencyRepository->findFirstAvailableScheduleForDate(
            classroomId: $this->dataset['minorClassroomId'],
            day: ClassDiaryDatasetBuilder::DAY_ONE,
            month: ClassDiaryDatasetBuilder::MONTH_ONE,
            disciplineId: null,
            isMinor: true,
            orderBySchedule: false,
        );
        self::assertNotNull($schedule);

        $faultSchedule = $this->frequencyRepository->findAvailableScheduleForFault(
            classroomId: $this->dataset['majorClassroomId'],
            day: ClassDiaryDatasetBuilder::DAY_ONE,
            month: ClassDiaryDatasetBuilder::MONTH_ONE,
            disciplineId: ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            scheduleNumber: 1,
            isMinor: false,
        );
        self::assertNotNull($faultSchedule);

        $dayWithoutYear = $this->frequencyRepository->findSchedulesForDayWithoutYear(
            $this->dataset['minorClassroomId'],
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
        );
        self::assertCount(2, $dayWithoutYear);

        $singleWithoutYear = $this->frequencyRepository->findScheduleWithoutYear(
            $this->dataset['majorClassroomId'],
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            1,
        );
        self::assertNotNull($singleWithoutYear);

        $studentId = $this->dataset['students']['matriculado_antes']['id'];
        self::assertSame('', $this->diaryRepository->findDiaryText($schedule['id'], $studentId));

        $created = $this->diaryRepository->saveDiary($schedule['id'], $studentId, 'Observacao 1');
        self::assertSame(['saved' => true, 'errors' => []], $created);
        self::assertSame('Observacao 1', $this->diaryRepository->findDiaryText($schedule['id'], $studentId));

        $updated = $this->diaryRepository->saveDiary($schedule['id'], $studentId, 'Observacao 2');
        self::assertSame(['saved' => true, 'errors' => []], $updated);
        self::assertSame('Observacao 2', $this->diaryRepository->findDiaryText($schedule['id'], $studentId));

        $this->diaryRepository->deleteDiary($schedule['id'], $studentId);
        self::assertSame('', $this->diaryRepository->findDiaryText($schedule['id'], $studentId));
    }
}
