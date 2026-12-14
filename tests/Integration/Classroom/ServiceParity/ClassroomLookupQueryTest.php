<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use stdClass;
use Tag\Classroom\Infrastructure\Yii\ClassroomLookupQuery;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;

use function array_column;
use function array_filter;
use function array_keys;
use function array_slice;
use function array_values;
use function dirname;
use function file_get_contents;
use function get_object_vars;
use function in_array;
use function is_string;
use function sort;

/**
 * `ClassroomLookupQuery` (R4-CLASSROOM-16) contra o MySQL de teste (transacao desfeita no fim de cada teste). Complementa
 * `FormLookupsParityTest`: cobre cada consulta isolada, com o conjunto de linhas e a ordem que o legado devolvia, e confere
 * por leitura do codigo que nenhuma consulta usa `bindParam`, superglobal ou sessao do Yii.
 *
 * Nao rodado no ambiente do refatorador (sem docker): fica para a validacao do `tag-qa`.
 */
final class ClassroomLookupQueryTest extends ClassroomGoldenMasterTestCase
{
    private const string OTHER_SCHOOL = '99000003';

    private Builder $builder;

    /** @var array{schoolInepId: string, schoolYear: int, userId: int, calendarId: int, instructorIds: array<string, int>, gradeRuleIds: array<string, int>, labels: array<string, array<int, string>>} */
    private array $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new Builder($this->db());
        $this->base = $this->builder->seedBase();
        $this->openSession($this->base['schoolInepId'], $this->base['userId'], $this->base['schoolYear']);
    }

    public function testSchoolOfClassroomIsTheStoredSchoolAsText(): void
    {
        $classroom = $this->builder->createClassroom('Turma Consulta A', Builder::STAGE_EF_1_ANO);

        self::assertSame($this->base['schoolInepId'], (new ClassroomLookupQuery())->schoolOfClassroom($classroom));
    }

    public function testSchoolOfAnUnknownClassroomIsNull(): void
    {
        self::assertNull((new ClassroomLookupQuery())->schoolOfClassroom(999999999));
    }

    public function testGradeRulesOfAClassroomIgnoreTheYearAndTheirNamesAreRaw(): void
    {
        $classroom = $this->builder->createClassroom('Turma Consulta Regras', Builder::STAGE_EF_1_ANO);
        $old = $this->gradeRule('Regra <b>antiga</b> & cia', 2025);
        $this->link($classroom, $this->base['gradeRuleIds']['regra-1']);
        $this->link($classroom, $old);
        $other = $this->builder->createClassroom('Turma Consulta Sem Regras', Builder::STAGE_EF_1_ANO);

        $rules = (new ClassroomLookupQuery())->gradeRulesOfClassroom($classroom);

        $ids = array_column($rules, 'id');
        sort($ids);
        $expected = [$this->base['gradeRuleIds']['regra-1'], $old];
        sort($expected);
        self::assertSame($expected, $ids, 'a regra de 2025 entra: a consulta da turma nao filtra por ano.');
        foreach ($rules as $rule) {
            self::assertSame(['id', 'name'], array_keys($rule));
            if ($rule['id'] === $old) {
                self::assertSame('Regra <b>antiga</b> & cia', $rule['name'], 'o nome vai cru: quem escapa e o apresentador.');
            }
        }
        self::assertSame([], (new ClassroomLookupQuery())->gradeRulesOfClassroom($other));
        self::assertSame([], (new ClassroomLookupQuery())->gradeRulesOfClassroom(999999999));
    }

    public function testGradeRulesOfAYearAreOnlyThoseOfThatYearOrderedById(): void
    {
        $old = $this->gradeRule('Regra 2025', 2025);
        $new = $this->gradeRule('Regra 2026 extra', 2026);
        $query = new ClassroomLookupQuery();

        $current = array_column($query->gradeRulesOfYear(2026), 'id');

        self::assertSame([$this->base['gradeRuleIds']['regra-1'], $this->base['gradeRuleIds']['regra-2'], $new], $current);
        self::assertSame([$old], array_column($query->gradeRulesOfYear(2025), 'id'));
        self::assertSame([], $query->gradeRulesOfYear(2024));
    }

    public function testSchoolStructureOfReadsTheTwoFlagsAndIsNullWithoutRegistry(): void
    {
        $this->structure($this->base['schoolInepId'], 1, 2);
        $query = new ClassroomLookupQuery();

        $structure = $query->schoolStructureOf($this->base['schoolInepId']);

        self::assertNotNull($structure);
        self::assertSame(['complementaryActivities', 'aee'], array_keys($structure));
        self::assertEquals(1, $structure['complementaryActivities']);
        self::assertEquals(2, $structure['aee']);
        self::assertNull($query->schoolStructureOf(self::OTHER_SCHOOL));
    }

    public function testStagesAreTheWholeCatalogOrderedById(): void
    {
        $stages = (new ClassroomLookupQuery())->stages();

        $total = (int) $this->db()->createCommand('SELECT COUNT(*) FROM edcenso_stage_vs_modality')->queryScalar();
        self::assertCount($total, $stages);
        $ids = array_column($stages, 'id');
        $sorted = $ids;
        sort($sorted);
        self::assertSame($sorted, $ids, 'ordem por id, a mesma em que o MySQL devolvia pela chave primaria.');
        self::assertContains(Builder::STAGE_EF_1_ANO, $ids);
        foreach ($stages as $stage) {
            self::assertSame(['id', 'name'], array_keys($stage));
            self::assertTrue(is_string($stage['name']));
        }
    }

    public function testComplementaryActivitiesWithoutChoicesAreTheWholeCatalog(): void
    {
        $query = new ClassroomLookupQuery();

        $activities = $query->complementaryActivitiesExcept([]);

        $total = (int) $this->db()->createCommand('SELECT COUNT(*) FROM edcenso_complementary_activity_type')->queryScalar();
        self::assertCount($total, $activities);
        $ids = array_column($activities, 'id');
        $sorted = $ids;
        sort($sorted);
        self::assertSame($sorted, $ids);
        foreach (Builder::COMPLEMENTARY_ACTIVITIES as $known) {
            self::assertContains($known, $ids);
        }
    }

    public function testComplementaryActivitiesLeaveOutTheChosenOnes(): void
    {
        $query = new ClassroomLookupQuery();
        $all = array_column($query->complementaryActivitiesExcept([]), 'id');
        $chosen = array_slice(Builder::COMPLEMENTARY_ACTIVITIES, 0, 3);

        $remaining = array_column($query->complementaryActivitiesExcept([...$chosen, 999999999]), 'id');

        self::assertSame(array_values(array_filter($all, static fn (int $id): bool => !in_array($id, $chosen, true))), $remaining);
        foreach ($chosen as $id) {
            self::assertNotContains($id, $remaining);
        }
    }

    public function testShiftTimesOfReadsTheEightColumnsAndNullWhenTheColumnIsEmpty(): void
    {
        $this->db()->createCommand()->insert('school_configuration', [
            'school_inep_id_fk' => $this->base['schoolInepId'],
            'morning_initial' => '07:30:00',
            'morning_final' => '11:30:00',
            'afternoom_initial' => '13:00:00',
            'afternoom_final' => '17:00:00',
            'night_initial' => '19:00:00',
            'night_final' => null,
            'allday_initial' => '07:00:00',
            'allday_final' => '17:00:00',
        ]);
        $query = new ClassroomLookupQuery();

        $times = $query->shiftTimesOf($this->base['schoolInepId']);

        self::assertInstanceOf(stdClass::class, $times);
        self::assertSame(
            [
                'morning_initial' => '07:30:00',
                'morning_final' => '11:30:00',
                'afternoom_initial' => '13:00:00',
                'afternoom_final' => '17:00:00',
                'night_initial' => '19:00:00',
                'night_final' => null,
                'allday_initial' => '07:00:00',
                'allday_final' => '17:00:00',
            ],
            get_object_vars($times),
        );
        self::assertNull($query->shiftTimesOf(self::OTHER_SCHOOL));
    }

    public function testDisciplinesAndCalendarsOfAStageAreFilteredByStageAndYear(): void
    {
        $calendar2025 = $this->calendar('Calendario 2025', 2025);
        $this->calendarStage($this->base['calendarId'], Builder::STAGE_EF_1_ANO);
        $this->calendarStage($calendar2025, Builder::STAGE_EF_1_ANO);
        $this->calendarStage($this->base['calendarId'], Builder::STAGE_EF_6_ANO);
        $this->matrix(Builder::STAGE_EF_1_ANO, Builder::DISCIPLINE_ARTES, 2025);
        $query = new ClassroomLookupQuery();

        $disciplines = $query->disciplinesOfStage(Builder::STAGE_EF_1_ANO, 2026);
        $calendars = $query->calendarsOfStage(Builder::STAGE_EF_1_ANO, 2026);

        $ids = array_column($disciplines, 'id');
        sort($ids);
        self::assertSame([Builder::DISCIPLINE_MATEMATICA, Builder::DISCIPLINE_PORTUGUES, Builder::DISCIPLINE_ARTES], $ids);
        foreach ($disciplines as $discipline) {
            self::assertSame(['id', 'name'], array_keys($discipline));
        }
        self::assertSame([$this->base['calendarId']], array_column($calendars, 'id'));
        self::assertSame(['id', 'title'], array_keys($calendars[0]));
        self::assertSame('Calendario GM 2026', $calendars[0]['title']);

        self::assertSame([Builder::DISCIPLINE_ARTES], array_column($query->disciplinesOfStage(Builder::STAGE_EF_1_ANO, 2025), 'id'));
        self::assertSame([$calendar2025], array_column($query->calendarsOfStage(Builder::STAGE_EF_1_ANO, 2025), 'id'));
        self::assertSame([], $query->disciplinesOfStage(Builder::STAGE_EF_6_ANO, 2026));
        self::assertSame([$this->base['calendarId']], array_column($query->calendarsOfStage(Builder::STAGE_EF_6_ANO, 2026), 'id'));
        self::assertSame([], $query->disciplinesOfStage(99999, 2026));
        self::assertSame([], $query->calendarsOfStage(99999, 2026));
    }

    public function testTheQueriesUseBindValueAndNeverReadTheRequestOrTheSession(): void
    {
        $code = (string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Infrastructure/Yii/ClassroomLookupQuery.php');

        self::assertStringContainsString('bindValue(', $code);
        self::assertStringNotContainsString('bindParam(', $code, 'bindParam fica de fora: o legado usava, o card pede bindValue.');
        self::assertStringNotContainsString('$_POST', $code);
        self::assertStringNotContainsString('$_GET', $code);
        self::assertStringNotContainsString('->user->', $code, 'a escola e o ano vem do UserContext, nao da sessao.');
        self::assertStringNotContainsString('::model()', $code, 'sem ActiveRecord: as consultas sao SQL parametrizado.');
        self::assertStringNotContainsString('CDbCriteria', $code);
    }

    private function gradeRule(string $name, int $year): int
    {
        $calculationId = (int) $this->db()->createCommand('SELECT id FROM grade_calculation ORDER BY id LIMIT 1')->queryScalar();

        $this->db()->createCommand()->insert('grade_rules', [
            'name' => $name,
            'approvation_media' => 6.0,
            'final_recover_media' => 5.0,
            'grade_calculation_fk' => $calculationId,
            'has_final_recovery' => 0,
            'has_partial_recovery' => 0,
            'rule_type' => 'N',
            'school_year' => $year,
        ]);

        return (int) $this->db()->getLastInsertID();
    }

    private function link(int $classroomId, int $gradeRuleId): void
    {
        $this->db()->createCommand()->insert('classroom_vs_grade_rules', [
            'classroom_fk' => $classroomId,
            'grade_rules_fk' => $gradeRuleId,
        ]);
    }

    private function structure(string $inepId, int $complementaryActivities, int $aee): void
    {
        $this->db()->createCommand()->insert('school_structure', [
            'school_inep_id_fk' => $inepId,
            'complementary_activities' => $complementaryActivities,
            'aee' => $aee,
        ]);
    }

    private function calendar(string $title, int $year): int
    {
        $this->db()->createCommand()->insert('calendar', [
            'title' => $title,
            'start_date' => $year . '-02-03',
            'end_date' => $year . '-12-12',
            'school_year' => $year,
        ]);

        return (int) $this->db()->getLastInsertID();
    }

    private function calendarStage(int $calendarId, int $stageId): void
    {
        $this->db()->createCommand()->insert('calendar_stages', [
            'calendar_fk' => $calendarId,
            'stage_fk' => $stageId,
        ]);
    }

    private function matrix(int $stageId, int $disciplineId, int $year): void
    {
        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => $stageId,
            'discipline_fk' => $disciplineId,
            'workload' => 200,
            'credits' => 5,
            'school_year' => $year,
        ]);
    }
}
