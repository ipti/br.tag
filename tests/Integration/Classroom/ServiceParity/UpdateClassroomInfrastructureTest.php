<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use StudentEnrollment;
use Tag\Classroom\Application\TeachingAssignmentInput;
use Tag\Classroom\Infrastructure\Yii\ClassroomEnrollmentReader;
use Tag\Classroom\Infrastructure\Yii\ClassroomGradeRulesRepository;
use Tag\Classroom\Infrastructure\Yii\ClassroomWriteRepository;
use Tag\Classroom\Infrastructure\Yii\TeachingDataWriteRepository;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;
use Tag\Tests\Support\Builders\FakerFactory;

use function array_column;
use function array_map;

/**
 * Repositorios de `Infrastructure/Yii` ampliados pelo R4-CLASSROOM-11 (e o leitor de matriculas), contra o MySQL de
 * teste (transacao desfeita no fim de cada teste). Complementa `UpdateClassroomParityTest`: cobre o que o golden master
 * nao exercita diretamente (estado efetivo da turma com o formulario atribuido, validacao dos vinculos com a turma ja
 * gravada, substituicao dos vinculos e a lista de matriculas da tela).
 *
 * Este teste nao foi executado pelo refatorador (sem MySQL): o QA o roda.
 */
final class UpdateClassroomInfrastructureTest extends ClassroomGoldenMasterTestCase
{
    /** @var array{schoolInepId: string, schoolYear: int, userId: int, calendarId: int, instructorIds: array<string, int>, gradeRuleIds: array<string, int>, labels: array<string, array<int, string>>} */
    private array $base;

    private Builder $builder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new Builder($this->db());
        $this->base = $this->builder->seedBase();
        $this->openSession($this->base['schoolInepId'], $this->base['userId'], $this->base['schoolYear']);
    }

    // ---- ClassroomWriteRepository ----

    public function testStateForUpdateOfAnUnknownClassroomIsNull(): void
    {
        self::assertNull((new ClassroomWriteRepository())->stateForUpdate(999999999, []));
    }

    public function testStateForUpdateReadsTheStoredValuesWhenTheFormDoesNotPostThem(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Estado', Builder::STAGE_EF_1_ANO, ['aee' => 1, 'schooling' => 0]);

        $state = (new ClassroomWriteRepository())->stateForUpdate($id, []);

        self::assertNotNull($state);
        self::assertSame($this->base['schoolInepId'], $state['school']);
        self::assertSame('Turma Infra Estado', $state['name']);
        self::assertSame($this->base['calendarId'], (int) $state['calendarFk']);
        self::assertTrue($state['aee']);
        self::assertFalse($state['complementaryActivity']);
        self::assertFalse($state['schooling']);
        self::assertSame((string) Builder::STAGE_EF_1_ANO, (string) $state['stageFk']);
        self::assertTrue($state['hasWeekDay']);
    }

    public function testStateForUpdateAppliesThePostedFormOverTheStoredValuesWithoutSavingAnything(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Form', Builder::STAGE_EF_1_ANO, ['aee' => 1]);
        $form = [
            'name' => 'Turma Infra Form Nova',
            'aee' => 0,
            'complementary_activity' => 1,
            'schooling' => 0,
            'edcenso_stage_vs_modality_fk' => (string) Builder::STAGE_EF_6_ANO,
            'week_days_monday' => 0,
            'week_days_tuesday' => 0,
            'week_days_wednesday' => 0,
            'week_days_thursday' => 0,
            'week_days_friday' => 0,
        ];

        $state = (new ClassroomWriteRepository())->stateForUpdate($id, $form);

        self::assertNotNull($state);
        self::assertSame('Turma Infra Form Nova', $state['name']);
        self::assertFalse($state['aee']);
        self::assertTrue($state['complementaryActivity']);
        self::assertSame((string) Builder::STAGE_EF_6_ANO, (string) $state['stageFk']);
        self::assertFalse($state['hasWeekDay'], 'Todos os dias da semana postados zerados.');
        self::assertSame('Turma Infra Form', $this->classroomColumn($id, 'name'), 'stateForUpdate nao grava.');
        self::assertSame('1', (string) $this->classroomColumn($id, 'aee'));
    }

    public function testStateForUpdateKeepsTheStoredCalendarForTheChangeLog(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Calendario', Builder::STAGE_EF_1_ANO);

        $state = (new ClassroomWriteRepository())->stateForUpdate($id, []);

        self::assertNotNull($state);
        self::assertSame($this->base['calendarId'], (int) $state['calendarFk']);
    }

    public function testValidateUpdateReturnsErrorsByFieldAndNeverSaves(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Valida', Builder::STAGE_EF_1_ANO);
        $repository = new ClassroomWriteRepository();

        $errors = $repository->validateUpdate($id, ['name' => ''], []);

        self::assertArrayHasKey('name', $errors);
        self::assertContainsOnly('string', $errors['name']);
        self::assertSame('Turma Infra Valida', $this->classroomColumn($id, 'name'));
        self::assertSame([], $repository->validateUpdate($id, ['name' => 'Outro Nome'], []));
        self::assertSame('Turma Infra Valida', $this->classroomColumn($id, 'name'), 'validateUpdate nao grava nem com dados validos.');
        self::assertSame([], $repository->validateUpdate(999999999, ['name' => 'x'], []), 'Turma inexistente: nada a validar.');
    }

    public function testUpdateSavesTheFormAndTheComputedColumnsAndRefusesInvalidOrMissingClassrooms(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Grava', Builder::STAGE_EF_1_ANO);
        $repository = new ClassroomWriteRepository();

        self::assertFalse($repository->update($id, ['name' => ''], []), 'Turma invalida nao e gravada.');
        self::assertSame('Turma Infra Grava', $this->classroomColumn($id, 'name'));

        self::assertTrue($repository->update($id, ['name' => 'Turma Infra Gravada', 'turn' => 'T'], ['assistance_type' => 4, 'discipline_arts' => null]));
        self::assertSame('Turma Infra Gravada', $this->classroomColumn($id, 'name'));
        self::assertSame('T', $this->classroomColumn($id, 'turn'));
        self::assertSame('4', (string) $this->classroomColumn($id, 'assistance_type'));
        self::assertNull($this->classroomColumn($id, 'discipline_arts'));
        self::assertSame($this->base['schoolInepId'], $this->classroomColumn($id, 'school_inep_fk'), 'A escola gravada nao muda.');

        self::assertFalse($repository->update(999999999, ['name' => 'x'], []));
    }

    // ---- ClassroomGradeRulesRepository ----

    public function testFirstRuleOfReturnsTheFirstLinkedRuleOrNull(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Primeira Regra', Builder::STAGE_EF_1_ANO);
        $repository = new ClassroomGradeRulesRepository($this->db());
        $rule1 = $this->base['gradeRuleIds']['regra-1'];

        self::assertNull($repository->firstRuleOf($id), 'Sem vinculo, sem regra.');

        $repository->replace($id, (string) Builder::STAGE_EF_1_ANO, (string) $rule1, []);

        self::assertSame($rule1, (int) $repository->firstRuleOf($id));
    }

    // ---- TeachingDataWriteRepository ----

    public function testValidateForUpdateUsesTheStoredClassroomAndStopsAtTheFirstInvalidAssignment(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Valida Vinculos', Builder::STAGE_EF_1_ANO);
        $instructor = $this->base['instructorIds']['professor-A'];
        $valid = new TeachingAssignmentInput($instructor, 1, 1, 1, [], '000000000001');
        $invalid = new TeachingAssignmentInput($instructor, null, 1, 0, [], '000000000001');
        $notReached = new TeachingAssignmentInput($instructor, null, 1, 0, []);

        $errors = (new TeachingDataWriteRepository())->validateForUpdate($id, $this->base['schoolInepId'], [$valid, $invalid, $notReached]);

        self::assertCount(3, $errors);
        self::assertSame([], $errors[0]);
        self::assertArrayHasKey('role', $errors[1]);
        self::assertSame([], $errors[2], 'Como no legado, a validacao para no primeiro vinculo invalido.');
        self::assertSame(0, $this->teachingCount($id), 'Validar nao grava.');
    }

    public function testValidateForUpdateIncludesTheClassroomIdInTheValidation(): void
    {
        // Sem o `classroom_id_fk` (criacao) o mesmo vinculo valida; com a turma gravada o campo obrigatorio vem preenchido.
        $id = $this->builder->createClassroom('Turma Infra Valida Turma', Builder::STAGE_EF_1_ANO);
        $assignment = new TeachingAssignmentInput($this->base['instructorIds']['professor-B'], 1, 2, 0, []);

        $errors = (new TeachingDataWriteRepository())->validateForUpdate($id, $this->base['schoolInepId'], [$assignment]);

        self::assertSame([[]], $errors);
    }

    public function testReplaceAllDropsTheOldLinksAndWritesTheNewOnesWithInepAndMatrixLines(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Substitui', Builder::STAGE_EF_1_ANO);
        $repository = new TeachingDataWriteRepository();
        $a = $this->base['instructorIds']['professor-A'];
        $b = $this->base['instructorIds']['professor-B'];
        $c = $this->base['instructorIds']['professor-C'];

        self::assertTrue($repository->replaceAll($id, $this->base['schoolInepId'], (string) Builder::STAGE_EF_1_ANO, $this->base['schoolYear'], [
            new TeachingAssignmentInput($a, 1, 1, 1, [Builder::DISCIPLINE_MATEMATICA], '000000000001'),
            new TeachingAssignmentInput($b, 1, 2, 0, [Builder::DISCIPLINE_ARTES], '000000000002'),
        ]));
        self::assertSame(2, $this->teachingCount($id));

        self::assertTrue($repository->replaceAll($id, $this->base['schoolInepId'], (string) Builder::STAGE_EF_1_ANO, $this->base['schoolYear'], [
            new TeachingAssignmentInput($c, 1, 1, 1, [Builder::DISCIPLINE_MATEMATICA, Builder::DISCIPLINE_PORTUGUES], '000000000003'),
        ]));

        $rows = $this->db()->createCommand('SELECT instructor_fk, instructor_inep_id, role, contract_type, regent, school_inep_id_fk FROM instructor_teaching_data WHERE classroom_id_fk = :id')
            ->queryAll(true, [':id' => $id]);
        self::assertCount(1, $rows, 'Os vinculos antigos saem.');
        self::assertSame($c, (int) $rows[0]['instructor_fk']);
        self::assertSame('000000000003', $rows[0]['instructor_inep_id'], 'A atualizacao grava o INEP do professor.');
        self::assertSame($this->base['schoolInepId'], $rows[0]['school_inep_id_fk']);
        self::assertSame(
            2,
            (int) $this->db()->createCommand(
                'SELECT COUNT(*) FROM teaching_matrixes tm INNER JOIN instructor_teaching_data itd ON itd.id = tm.teaching_data_fk WHERE itd.classroom_id_fk = :id',
            )->queryScalar([':id' => $id]),
            'As linhas de matriz antigas saem junto e as novas sao gravadas.',
        );
    }

    public function testReplaceAllWithoutAssignmentsJustRemovesTheLinks(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Remove', Builder::STAGE_EF_1_ANO);
        $repository = new TeachingDataWriteRepository();
        $assignment = new TeachingAssignmentInput($this->base['instructorIds']['professor-A'], 1, 1, 1, []);
        self::assertTrue($repository->replaceAll($id, $this->base['schoolInepId'], (string) Builder::STAGE_EF_1_ANO, $this->base['schoolYear'], [$assignment]));

        self::assertTrue($repository->replaceAll($id, $this->base['schoolInepId'], (string) Builder::STAGE_EF_1_ANO, $this->base['schoolYear'], []));

        self::assertSame(0, $this->teachingCount($id));
    }

    public function testSaveAllOfTheCreationStillIgnoresTheInep(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Criacao Sem Inep', Builder::STAGE_EF_1_ANO);
        $assignment = new TeachingAssignmentInput($this->base['instructorIds']['professor-A'], 1, 1, 1, [], '000000000001');

        self::assertTrue((new TeachingDataWriteRepository())->saveAll($id, $this->base['schoolInepId'], (string) Builder::STAGE_EF_1_ANO, $this->base['schoolYear'], [$assignment]));

        self::assertNull(
            $this->db()->createCommand('SELECT instructor_inep_id FROM instructor_teaching_data WHERE classroom_id_fk = :id')->queryScalar([':id' => $id]) ?: null,
            'A criacao nunca gravou o INEP do professor (comportamento preservado).',
        );
    }

    // ---- ClassroomEnrollmentReader ----

    public function testReaderReturnsTheArrayTheFormReadsInDailyOrderThenStudentName(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Matriculas', Builder::STAGE_EF_1_ANO);
        $third = $this->enroll($id, 3, 1);
        $first = $this->enroll($id, 1, 2);
        $second = $this->enroll($id, 2, 3);

        $rows = (new ClassroomEnrollmentReader())->read($id);

        self::assertCount(3, $rows);
        self::assertSame(['enrollmentId', 'studentId', 'studentName', 'dailyOrder', 'status'], array_map('strval', array_keys($rows[0])));
        self::assertSame([$first['enrollment'], $second['enrollment'], $third['enrollment']], array_map('intval', array_column($rows, 'enrollmentId')));
        self::assertSame($first['student'], (int) $rows[0]['studentId']);
        self::assertSame($first['name'], $rows[0]['studentName']);
        self::assertSame(1, (int) $rows[0]['dailyOrder']);
        self::assertSame(StudentEnrollment::STATUS_ACTIVE, $rows[0]['status']);
    }

    public function testReaderOfAClassroomWithoutEnrollmentsOrUnknownIsEmpty(): void
    {
        $id = $this->builder->createClassroom('Turma Infra Sem Matriculas', Builder::STAGE_EF_1_ANO);
        $reader = new ClassroomEnrollmentReader();

        self::assertSame([], $reader->read($id));
        self::assertSame([], $reader->read(999999999));
    }

    // ---- helpers ----

    private function classroomColumn(int $classroomId, string $column): mixed
    {
        $value = $this->db()->createCommand("SELECT {$column} FROM classroom WHERE id = :id")->queryScalar([':id' => $classroomId]);

        return $value === false ? null : $value;
    }

    private function teachingCount(int $classroomId): int
    {
        return (int) $this->db()->createCommand('SELECT COUNT(*) FROM instructor_teaching_data WHERE classroom_id_fk = :id')->queryScalar([':id' => $classroomId]);
    }

    /**
     * @return array{enrollment: int, student: int, name: string}
     */
    private function enroll(int $classroomId, int $dailyOrder, int $sequence): array
    {
        $faker = FakerFactory::create(Builder::SEED + $sequence);
        $name = $faker->name();
        $nationId = (int) ($this->db()->createCommand('SELECT id FROM edcenso_nation WHERE id = 76')->queryScalar()
            ?: $this->db()->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar());

        $this->db()->createCommand()->insert('student_identification', [
            'school_inep_id_fk' => Builder::SCHOOL_INEP_ID,
            'name' => $name,
            'birthday' => '01/01/2016',
            'sex' => 1,
            'color_race' => 0,
            'filiation' => 0,
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId,
            'deficiency' => 0,
            'send_year' => Builder::SCHOOL_YEAR,
        ]);
        $studentId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => Builder::SCHOOL_INEP_ID,
            'student_fk' => $studentId,
            'classroom_fk' => $classroomId,
            'edcenso_stage_vs_modality_fk' => Builder::STAGE_EF_1_ANO,
            'status' => 1,
            'daily_order' => $dailyOrder,
        ]);

        return ['enrollment' => (int) $this->db()->getLastInsertID(), 'student' => $studentId, 'name' => $name];
    }
}
