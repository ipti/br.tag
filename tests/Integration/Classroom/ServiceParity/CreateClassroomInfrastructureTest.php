<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use Tag\Classroom\Application\TeachingAssignmentInput;
use Tag\Classroom\Infrastructure\Yii\ClassroomGradeRulesRepository;
use Tag\Classroom\Infrastructure\Yii\ClassroomWriteRepository;
use Tag\Classroom\Infrastructure\Yii\TeachingDataWriteRepository;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;
use Tag\Tests\Support\Builders\FakerFactory;

use function array_column;
use function array_filter;
use function array_keys;
use function array_map;
use function is_array;
use function restore_error_handler;
use function set_error_handler;
use function sort;

use const E_ALL;
use const E_DEPRECATED;
use const E_NOTICE;
use const E_USER_WARNING;
use const E_WARNING;

/**
 * Repositorios de `Infrastructure/Yii` criados pelo R4-CLASSROOM-10, contra o MySQL de teste (transacao desfeita no
 * fim de cada teste). Complementa a paridade: cobre as bordas que o golden master nao exercita (regra por etapa de
 * turma multietapa com matriculas, validacao parada no primeiro vinculo invalido, devolucao de erros por campo).
 */
final class CreateClassroomInfrastructureTest extends ClassroomGoldenMasterTestCase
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

    public function testReplaceDropsThePreviousLinksAndLinksTheMainRule(): void
    {
        $classroomId = $this->builder->createClassroom('Turma Infra Regra', Builder::STAGE_EF_1_ANO);
        $repository = new ClassroomGradeRulesRepository($this->db());
        $rule1 = $this->base['gradeRuleIds']['regra-1'];
        $rule2 = $this->base['gradeRuleIds']['regra-2'];

        $repository->replace($classroomId, (string) Builder::STAGE_EF_1_ANO, (string) $rule1, []);
        self::assertSame([$rule1], $this->linkedRules($classroomId));

        $repository->replace($classroomId, (string) Builder::STAGE_EF_1_ANO, (string) $rule2, []);
        self::assertSame([$rule2], $this->linkedRules($classroomId), 'O vinculo anterior e apagado e recriado.');
    }

    public function testReplaceIgnoresAMissingMainRuleInsteadOfFailing(): void
    {
        $classroomId = $this->builder->createClassroom('Turma Infra Sem Regra', Builder::STAGE_EF_1_ANO);
        $repository = new ClassroomGradeRulesRepository($this->db());
        $repository->replace($classroomId, (string) Builder::STAGE_EF_1_ANO, (string) $this->base['gradeRuleIds']['regra-1'], []);

        $repository->replace($classroomId, (string) Builder::STAGE_EF_1_ANO, null, []);

        self::assertSame([], $this->linkedRules($classroomId), 'O vinculo antigo sai e o novo, sem regra, e recusado em silencio.');
    }

    public function testReplaceLinksTheRulePerEnrollmentStageOnlyForMultiStageClassrooms(): void
    {
        $rule1 = $this->base['gradeRuleIds']['regra-1'];
        $rule2 = $this->base['gradeRuleIds']['regra-2'];
        $repository = new ClassroomGradeRulesRepository($this->db());

        $multi = $this->builder->createClassroom('Turma Infra Multi', Builder::STAGE_EF_MULTI);
        $this->enroll($multi, Builder::STAGE_EF_1_ANO, 1);
        $this->enroll($multi, Builder::STAGE_EF_6_ANO, 2);

        $repository->replace(
            $multi,
            (string) Builder::STAGE_EF_MULTI,
            (string) $rule1,
            [Builder::STAGE_EF_1_ANO => (string) $rule1, Builder::STAGE_EF_6_ANO => (string) $rule2],
        );
        $linked = $this->linkedRules($multi);
        sort($linked);
        $expected = [$rule1, $rule1, $rule2];
        sort($expected);
        self::assertSame($expected, $linked, 'Regra principal mais uma por etapa das matriculas.');

        $single = $this->builder->createClassroom('Turma Infra Simples', Builder::STAGE_EF_1_ANO);
        $this->enroll($single, Builder::STAGE_EF_1_ANO, 3);
        $repository->replace($single, (string) Builder::STAGE_EF_1_ANO, (string) $rule1, [Builder::STAGE_EF_1_ANO => (string) $rule2]);
        self::assertSame([$rule1], $this->linkedRules($single), 'Fora da multietapa, as regras por etapa sao ignoradas.');
    }

    public function testSelectedRuleByStageReturnsTheLinkedRuleOrNullPerStage(): void
    {
        $classroomId = $this->builder->createClassroom('Turma Infra Selecionada', Builder::STAGE_EF_1_ANO);
        $repository = new ClassroomGradeRulesRepository($this->db());
        $rule1 = $this->base['gradeRuleIds']['regra-1'];
        $repository->replace($classroomId, (string) Builder::STAGE_EF_1_ANO, (string) $rule1, []);

        self::assertSame(
            [Builder::STAGE_EF_1_ANO => $rule1, Builder::STAGE_EF_6_ANO => null],
            $repository->selectedRuleByStage($classroomId, [Builder::STAGE_EF_1_ANO, Builder::STAGE_EF_6_ANO]),
        );
        self::assertSame([], $repository->selectedRuleByStage($classroomId, []));
        self::assertSame(
            [Builder::STAGE_EF_1_ANO => null],
            $repository->selectedRuleByStage(null, [Builder::STAGE_EF_1_ANO]),
            'Sem turma (formulario novo) nao ha regra escolhida.',
        );
    }

    public function testClassroomWriteRepositoryValidatesWithoutSavingAndReturnsErrorsByField(): void
    {
        $repository = new ClassroomWriteRepository();
        $countBefore = $this->classroomCount();

        $errors = $repository->validate([], []);

        self::assertArrayHasKey('name', $errors);
        self::assertContainsOnly('string', $errors['name']);
        self::assertNotSame([], $errors['name']);
        self::assertSame($countBefore, $this->classroomCount(), 'validate() nao grava.');

        [$form, $computed] = $this->validClassroom();
        self::assertSame([], $repository->validate($form, $computed));
        self::assertSame($countBefore, $this->classroomCount(), 'validate() nao grava nem com dados validos.');
    }

    public function testClassroomWriteRepositoryCreateReturnsTheIdOrNull(): void
    {
        $repository = new ClassroomWriteRepository();
        $countBefore = $this->classroomCount();

        self::assertNull($repository->create([], []), 'Turma invalida nao e gravada.');
        self::assertSame($countBefore, $this->classroomCount());

        [$form, $computed] = $this->validClassroom();
        $id = $repository->create($form, $computed);

        self::assertIsInt($id);
        self::assertSame($countBefore + 1, $this->classroomCount());
        self::assertSame($this->base['schoolInepId'], $this->db()->createCommand('SELECT school_inep_fk FROM classroom WHERE id = :id')->queryScalar([':id' => $id]));
    }

    public function testWeekDaysRequiredErrorsAreKeyedByTheFirstWeekDayField(): void
    {
        $errors = (new ClassroomWriteRepository())->weekDaysRequiredErrors();

        self::assertSame(['week_days_sunday'], array_map('strval', array_keys($errors)));
        self::assertCount(1, $errors['week_days_sunday']);
        self::assertNotSame('', $errors['week_days_sunday'][0]);
    }

    public function testTeachingValidationStopsAtTheFirstInvalidAssignmentAndSaveAllRefusesIt(): void
    {
        $repository = new TeachingDataWriteRepository();
        $instructor = $this->base['instructorIds']['professor-A'];
        $valid = new TeachingAssignmentInput($instructor, 1, 1, 1, []);
        $invalid = new TeachingAssignmentInput($instructor, null, 1, 0, []);
        $notReached = new TeachingAssignmentInput($instructor, null, 1, 0, []);

        $errors = $repository->validate($this->base['schoolInepId'], [$valid, $invalid, $notReached]);

        self::assertCount(3, $errors);
        self::assertSame([], $errors[0]);
        self::assertArrayHasKey('role', $errors[1]);
        self::assertSame([], $errors[2], 'Como no legado, a validacao para no primeiro vinculo invalido.');

        $classroomId = $this->builder->createClassroom('Turma Infra Professores', Builder::STAGE_EF_1_ANO);
        self::assertFalse($repository->saveAll($classroomId, $this->base['schoolInepId'], Builder::STAGE_EF_1_ANO, $this->base['schoolYear'], [$valid, $invalid, $valid]));
        self::assertSame(
            1,
            (int) $this->db()->createCommand('SELECT COUNT(*) FROM instructor_teaching_data WHERE classroom_id_fk = :id')->queryScalar([':id' => $classroomId]),
            'So o primeiro vinculo foi gravado: ao falhar, para de gravar.',
        );
    }

    public function testTeachingSaveAllWritesTheMatrixLinesOfEachDiscipline(): void
    {
        $repository = new TeachingDataWriteRepository();
        $classroomId = $this->builder->createClassroom('Turma Infra Matriz', Builder::STAGE_EF_1_ANO);
        $assignment = new TeachingAssignmentInput(
            $this->base['instructorIds']['professor-B'],
            1,
            2,
            0,
            [Builder::DISCIPLINE_MATEMATICA, Builder::DISCIPLINE_ARTES],
        );

        self::assertTrue($repository->saveAll($classroomId, $this->base['schoolInepId'], Builder::STAGE_EF_1_ANO, $this->base['schoolYear'], [$assignment]));

        self::assertSame(
            2,
            (int) $this->db()->createCommand(
                'SELECT COUNT(*) FROM teaching_matrixes tm INNER JOIN instructor_teaching_data itd ON itd.id = tm.teaching_data_fk WHERE itd.classroom_id_fk = :id',
            )->queryScalar([':id' => $classroomId]),
        );
    }

    public function testComponentWithoutCurricularMatrixEmitsTheSameWarningTextAsTheLegacyAsAUserWarning(): void
    {
        $captured = $this->saveComponentWithoutMatrix();

        self::assertSame([['severity' => E_USER_WARNING, 'message' => 'Attempt to read property "id" on null']], $captured);
    }

    /**
     * Comportamento esperado (bug de emulacao, sugerida a issue "classroom: o aviso emulado do componente sem matriz
     * derruba a criacao de turma com YII_DEBUG ligado"): o legado emitia o aviso nativo E_WARNING, que o `config.php`
     * em modo YII_DEBUG tira do `error_reporting` (`E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED`). O `trigger_error`
     * com E_USER_WARNING NAO esta nessa mascara: o `CApplication::handleError` do Yii o trata como erro da requisicao
     * (loga, renderiza a pagina de erro e chama `end(1)`), e a criacao deixa de concluir em desenvolvimento e homologacao.
     */
    public function testComponentWithoutCurricularMatrixShouldNotBeReportedByTheDevErrorReportingMask(): void
    {
        self::markTestIncomplete('Bug: o aviso emulado (E_USER_WARNING) passa pela mascara de error_reporting do modo YII_DEBUG e aborta a requisicao; o aviso nativo (E_WARNING) era silenciado. Issue sugerida no relatorio do QA do R4-CLASSROOM-10.');

        $devMask = E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED;
        $reported = array_filter(
            $this->saveComponentWithoutMatrix(),
            static fn (array $error): bool => ($error['severity'] & $devMask) !== 0,
        );

        self::assertSame([], $reported);
    }

    /**
     * @return list<array{severity: int, message: string}>
     */
    private function saveComponentWithoutMatrix(): array
    {
        $classroomId = $this->builder->createClassroom('Turma Infra Sem Matriz', Builder::STAGE_EF_1_ANO);
        $assignment = new TeachingAssignmentInput($this->base['instructorIds']['professor-C'], 1, 1, 0, [Builder::DISCIPLINE_SEM_MATRIZ]);

        $captured = [];
        set_error_handler(static function (int $severity, string $message) use (&$captured): bool {
            $captured[] = ['severity' => $severity, 'message' => $message];

            return true;
        });
        try {
            $saved = (new TeachingDataWriteRepository())->saveAll($classroomId, $this->base['schoolInepId'], Builder::STAGE_EF_1_ANO, $this->base['schoolYear'], [$assignment]);
        } finally {
            restore_error_handler();
        }
        self::assertTrue($saved, 'O vinculo e gravado; so a linha de matriz e recusada.');

        return $captured;
    }

    /**
     * @return list<int>
     */
    private function linkedRules(int $classroomId): array
    {
        $rows = $this->db()->createCommand('SELECT grade_rules_fk FROM classroom_vs_grade_rules WHERE classroom_fk = :id ORDER BY id')->queryAll(true, [':id' => $classroomId]);

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'grade_rules_fk'));
    }

    private function classroomCount(): int
    {
        return (int) $this->db()->createCommand('SELECT COUNT(*) FROM classroom')->queryScalar();
    }

    private function enroll(int $classroomId, int $stageId, int $sequence): void
    {
        $faker = FakerFactory::create(Builder::SEED + $sequence);
        $nationId = (int) ($this->db()->createCommand('SELECT id FROM edcenso_nation WHERE id = 76')->queryScalar()
            ?: $this->db()->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar());

        $this->db()->createCommand()->insert('student_identification', [
            'school_inep_id_fk' => Builder::SCHOOL_INEP_ID,
            'name' => $faker->name(),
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
            'edcenso_stage_vs_modality_fk' => $stageId,
            'status' => 1,
            'daily_order' => $sequence,
        ]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} atributos do formulario e colunas calculadas
     */
    private function validClassroom(): array
    {
        $form = [
            'name' => 'Turma Infra Valida',
            'initial_hour' => '07',
            'initial_minute' => '30',
            'final_hour' => '11',
            'final_minute' => '30',
            'week_days_sunday' => 0,
            'week_days_monday' => 1,
            'week_days_tuesday' => 1,
            'week_days_wednesday' => 1,
            'week_days_thursday' => 1,
            'week_days_friday' => 1,
            'week_days_saturday' => 0,
            'edcenso_stage_vs_modality_fk' => (string) Builder::STAGE_EF_1_ANO,
            'school_year' => Builder::SCHOOL_YEAR,
            'pedagogical_mediation_type' => 1,
            'modality' => 1,
        ];
        $computed = [
            'school_inep_fk' => $this->base['schoolInepId'],
            'calendar_fk' => $this->base['calendarId'],
            'assistance_type' => 0,
        ];

        return [$form, $computed];
    }
}
