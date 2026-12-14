<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use StudentEnrollment;
use Tag\Classroom\Domain\EnrollmentBatchKind;
use Tag\Classroom\Infrastructure\Yii\ClassroomBatchEnrollmentReader;
use Tag\Classroom\Infrastructure\Yii\EnrollmentBatchRepository;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;

use function array_keys;
use function array_map;
use function array_values;

/**
 * Repositorio e leitor dos lotes de matricula (R4-CLASSROOM-14) contra o MySQL de teste (transacao desfeita no fim de
 * cada teste). Complementa `BatchUpdateEnrollmentsParityTest`: cobre cada metodo isolado e, em especial, que o leitor
 * entrega as views os MESMOS valores e tipos que o ActiveRecord entregava (as views passam direto ao dropDownList).
 *
 * Este teste nao foi executado pelo refatorador (sem MySQL): o QA o roda.
 */
final class BatchEnrollmentInfrastructureTest extends ClassroomGoldenMasterTestCase
{
    private Builder $builder;

    /** @var array{schoolInepId: string, schoolYear: int, userId: int, calendarId: int, instructorIds: array<string, int>, gradeRuleIds: array<string, int>, labels: array<string, array<int, string>>} */
    private array $base;

    private int $classroomA;

    private int $classroomB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new Builder($this->db());
        $this->base = $this->builder->seedBase();
        $this->openSession($this->base['schoolInepId'], $this->base['userId'], $this->base['schoolYear']);

        $this->classroomA = $this->builder->createClassroom('Turma Infra Lote A', Builder::STAGE_EF_1_ANO);
        $this->classroomB = $this->builder->createClassroom('Turma Infra Lote B', Builder::STAGE_EF_1_ANO);
    }

    // ---- EnrollmentBatchRepository ----

    public function testSchoolOfClassroomIsTheStoredSchoolAsText(): void
    {
        self::assertSame($this->base['schoolInepId'], (new EnrollmentBatchRepository())->schoolOfClassroom($this->classroomA));
    }

    public function testSchoolOfAnUnknownClassroomIsNull(): void
    {
        self::assertNull((new EnrollmentBatchRepository())->schoolOfClassroom(999999999));
    }

    public function testClassroomsOfReturnsOnlyTheExistingEnrollmentsWithTheirClassroom(): void
    {
        $one = $this->enroll($this->classroomA, 'Aluno Um');
        $two = $this->enroll($this->classroomB, 'Aluno Dois');

        $found = (new EnrollmentBatchRepository())->classroomsOf([$one, $two, 999999999]);

        self::assertSame([$one => $this->classroomA, $two => $this->classroomB], $found);
    }

    public function testClassroomsOfAnEmptyListIsEmpty(): void
    {
        self::assertSame([], (new EnrollmentBatchRepository())->classroomsOf([]));
    }

    public function testUpdateWritesOnlyTheGivenColumns(): void
    {
        $id = $this->enroll($this->classroomA, 'Aluno Colunas', ['admission_type' => 1, 'current_stage_situation' => 0, 'status' => 1, 'reenrollment' => 0]);

        self::assertTrue((new EnrollmentBatchRepository())->update($id, ['admission_type' => '4', 'current_stage_situation' => '2']));

        $row = $this->row($id);
        self::assertSame('4', (string) $row['admission_type']);
        self::assertSame('2', (string) $row['current_stage_situation']);
        self::assertSame('1', (string) $row['status'], 'o que nao esta na lista nao muda.');
        self::assertSame('0', (string) $row['reenrollment']);
    }

    public function testUpdateWritesExplicitNullInTransportColumns(): void
    {
        $id = $this->enroll($this->classroomA, 'Aluno Transporte', ['public_transport' => 1, 'transport_responsable_government' => 2, 'vehicle_type_bus' => 1]);

        self::assertTrue((new EnrollmentBatchRepository())->update($id, ['public_transport' => '0', 'transport_responsable_government' => null, 'vehicle_type_bus' => null]));

        $row = $this->row($id);
        self::assertSame('0', (string) $row['public_transport']);
        self::assertNull($row['transport_responsable_government']);
        self::assertNull($row['vehicle_type_bus']);
    }

    public function testUpdateOfAnUnknownEnrollmentIsFalse(): void
    {
        self::assertFalse((new EnrollmentBatchRepository())->update(999999999, ['reenrollment' => '1']));
    }

    // ---- ClassroomBatchEnrollmentReader ----

    public function testEnrollmentsAreOrderedByStudentNameThenEnrollmentId(): void
    {
        $zeca = $this->enroll($this->classroomA, 'Zeca');
        $joaoA = $this->enroll($this->classroomA, 'Joao Silva');
        $joaoB = $this->enroll($this->classroomA, 'Joao Silva');
        $ana = $this->enroll($this->classroomA, 'Ana');
        $this->enroll($this->classroomB, 'Aluno de outra turma');

        $rows = (new ClassroomBatchEnrollmentReader())->enrollmentsOf($this->classroomA);

        self::assertSame([$ana, $joaoA, $joaoB, $zeca], array_map(static fn (array $row): int => (int) $row['id'], $rows));
        self::assertSame(['Ana', 'Joao Silva', 'Joao Silva', 'Zeca'], array_map(static fn (array $row): mixed => $row['studentName'], $rows));
    }

    public function testAClassroomWithoutEnrollmentsHasAnEmptyList(): void
    {
        self::assertSame([], (new ClassroomBatchEnrollmentReader())->enrollmentsOf($this->classroomB));
    }

    public function testRowsCarryTheSameValuesAndTypesTheActiveRecordGave(): void
    {
        $id = $this->enroll($this->classroomA, 'Aluno Tipos', [
            'admission_type' => 3,
            'current_stage_situation' => 2,
            'status' => 6,
            'public_transport' => 1,
            'reenrollment' => null,
        ]);

        $rows = (new ClassroomBatchEnrollmentReader())->enrollmentsOf($this->classroomA);
        self::assertCount(1, $rows);
        $row = $rows[0];

        $model = StudentEnrollment::model()->findByPk($id);
        self::assertInstanceOf(StudentEnrollment::class, $model);
        self::assertSame($model->getAttribute('id'), $row['id']);
        self::assertSame($model->getAttribute('admission_type'), $row['admissionType']);
        self::assertSame($model->getAttribute('current_stage_situation'), $row['currentStageSituation']);
        self::assertSame($model->getAttribute('edcenso_stage_vs_modality_fk'), $row['stageId']);
        self::assertSame($model->getAttribute('status'), $row['status']);
        self::assertSame($model->getAttribute('public_transport'), $row['publicTransport']);
        self::assertSame($model->getAttribute('reenrollment'), $row['reenrollment']);
        self::assertNull($row['reenrollment']);
        self::assertSame($model->getRelated('studentFk')->getAttribute('name'), $row['studentName']);
    }

    public function testStageOptionsAreTheFixedListInIdOrderWithTheirNames(): void
    {
        $options = (new ClassroomBatchEnrollmentReader())->stageOptions();

        self::assertSame(EnrollmentBatchKind::STAGE_OPTION_IDS, array_keys($options), 'mesma lista e mesma ordem (por id) do SELECT fixo do legado.');

        $names = $this->db()->createCommand('SELECT id, name FROM edcenso_stage_vs_modality WHERE id IN (1, 2, 14, 15, 16, 17, 18, 19, 20, 21, 39, 40, 41, 69, 70) ORDER BY id')->queryAll();
        self::assertSame(array_map(static fn (array $row): mixed => $row['name'], $names), array_values($options));
    }

    // ---- Domain x model ----

    public function testTheStatusListOfTheKindIsTheOneOfTheModel(): void
    {
        self::assertSame(
            array_map('strval', array_keys(StudentEnrollment::getListStatus())),
            EnrollmentBatchKind::STATUS_IDS,
            'a lista de situacoes do Domain precisa acompanhar StudentEnrollment::getListStatus().',
        );
    }

    /**
     * @param array<string, int|null> $columns
     */
    private function enroll(int $classroom, string $name, array $columns = []): int
    {
        $nationId = (int) ($this->db()->createCommand('SELECT id FROM edcenso_nation WHERE id = 76')->queryScalar()
            ?: $this->db()->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar());

        $this->db()->createCommand()->insert('student_identification', [
            'school_inep_id_fk' => Builder::SCHOOL_INEP_ID,
            'name' => $name,
            'birthday' => '10/10/2015',
            'sex' => 1,
            'color_race' => 0,
            'filiation' => 0,
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId,
            'deficiency' => 0,
            'send_year' => Builder::SCHOOL_YEAR,
        ]);
        $studentId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('student_enrollment', $columns + [
            'school_inep_id_fk' => Builder::SCHOOL_INEP_ID,
            'student_fk' => $studentId,
            'classroom_fk' => $classroom,
            'edcenso_stage_vs_modality_fk' => Builder::STAGE_EF_1_ANO,
            'status' => 1,
        ]);

        return (int) $this->db()->getLastInsertID();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->db()->createCommand('SELECT * FROM student_enrollment WHERE id = :id')->queryRow(true, [':id' => $id]);

        return $row;
    }
}
