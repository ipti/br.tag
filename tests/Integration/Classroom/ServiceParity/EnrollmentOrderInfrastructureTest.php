<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use Tag\Classroom\Infrastructure\Yii\EnrollmentOrderRepository;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;

use function array_keys;

/**
 * Repositorio da ordem diaria (R4-CLASSROOM-15) contra o MySQL de teste (transacao desfeita no fim de cada teste).
 * Complementa `ReorderEnrollmentsParityTest`: cobre cada metodo isolado.
 *
 * Rodado pelo QA contra o MySQL 8.0 de teste (`sql_mode=''`): passa, duas vezes, em ordem normal e invertida.
 */
final class EnrollmentOrderInfrastructureTest extends ClassroomGoldenMasterTestCase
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

        $this->classroomA = $this->builder->createClassroom('Turma Infra Ordem A', Builder::STAGE_EF_1_ANO);
        $this->classroomB = $this->builder->createClassroom('Turma Infra Ordem B', Builder::STAGE_EF_1_ANO);
    }

    public function testSchoolOfClassroomIsTheStoredSchoolAsText(): void
    {
        self::assertSame($this->base['schoolInepId'], (new EnrollmentOrderRepository())->schoolOfClassroom($this->classroomA));
    }

    public function testSchoolOfAnUnknownClassroomIsNull(): void
    {
        self::assertNull((new EnrollmentOrderRepository())->schoolOfClassroom(999999999));
    }

    public function testEnrollmentsOfReturnsNameAndClassroomOnlyForTheExistingOnes(): void
    {
        $one = $this->enroll($this->classroomA, 'Aluno Um');
        $two = $this->enroll($this->classroomB, 'Álvaro Dois');

        $found = (new EnrollmentOrderRepository())->enrollmentsOf([$one, $two, 999999999]);

        self::assertSame([$one, $two], array_keys($found));
        self::assertSame(['name' => 'Aluno Um', 'classroom' => $this->classroomA], $found[$one]);
        self::assertSame(['name' => 'Álvaro Dois', 'classroom' => $this->classroomB], $found[$two]);
    }

    public function testEnrollmentsOfAnEmptyListIsEmptyAndRunsNoQuery(): void
    {
        self::assertSame([], (new EnrollmentOrderRepository())->enrollmentsOf([]));
    }

    public function testEnrollmentsOfTheSameNameKeepOneEntryPerEnrollment(): void
    {
        $a = $this->enroll($this->classroomA, 'Joao Silva');
        $b = $this->enroll($this->classroomA, 'Joao Silva');

        $found = (new EnrollmentOrderRepository())->enrollmentsOf([$b, $a]);

        self::assertSame([$a, $b], array_keys($found), 'a chave e o id da matricula, na ordem do id');
        self::assertSame('Joao Silva', $found[$a]['name']);
        self::assertSame('Joao Silva', $found[$b]['name']);
    }

    public function testUpdateDailyOrderWritesOnlyThePosition(): void
    {
        $id = $this->enroll($this->classroomA, 'Aluno Ordem', ['daily_order' => 9, 'status' => 1, 'reenrollment' => 0]);

        self::assertTrue((new EnrollmentOrderRepository())->updateDailyOrder($id, 3));

        $row = $this->row($id);
        self::assertSame('3', (string) $row['daily_order']);
        self::assertSame('1', (string) $row['status'], 'o que nao e a ordem nao muda.');
        self::assertSame('0', (string) $row['reenrollment']);
    }

    public function testUpdateDailyOrderStampsUpdatedAtLikeTheLegacySave(): void
    {
        $id = $this->enroll($this->classroomA, 'Aluno Carimbo', ['updated_at' => null]);
        self::assertNull($this->row($id)['updated_at']);

        self::assertTrue((new EnrollmentOrderRepository())->updateDailyOrder($id, 1));

        self::assertNotNull($this->row($id)['updated_at'], 'o save() do legado carimbava updated_at (CTimestampBehavior); o update() com colunas tambem.');
    }

    public function testUpdateDailyOrderOfAnUnknownEnrollmentIsFalse(): void
    {
        self::assertFalse((new EnrollmentOrderRepository())->updateDailyOrder(999999999, 1));
    }

    /**
     * @param array<string, int|string|null> $columns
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
