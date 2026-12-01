<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Grades\Infrastructure;

use GradeUnity;
use RuntimeException;
use Tag\Grades\Domain\CalculationKind;
use Tag\Grades\Domain\ClassroomStageContext;
use Tag\Grades\Domain\GradeFormula;
use Tag\Grades\Domain\GradeRulesData;
use Tag\Grades\Infrastructure\Yii\GradeRulesRepository;
use Tag\Tests\Support\IntegrationTestCase;

/**
 * Testes de integração de `GradeRulesRepository` contra o MySQL de teste (`IntegrationTestCase`).
 *
 * Confirma consulta parametrizada por turma/etapa, contexto de turma (multietapa/anos iniciais)
 * e garantia de que apenas DTOs `readonly` (nunca ActiveRecord) saem de `Infrastructure/Yii`.
 */
final class GradeRulesRepositoryTest extends IntegrationTestCase
{
    private const string SCHOOL_INEP = '99050001';
    private const int SCHOOL_YEAR = 2026;
    private const int STAGE_MINOR = 14;
    private const int STAGE_MAJOR = 19;
    private const int STAGE_MULTISTAGE = 22;

    private GradeRulesRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new GradeRulesRepository();
        $this->seedSchool();
    }

    public function testFindClassroomContextReturnsPureDtoForRegularMinorAndMultistage(): void
    {
        $regularId = $this->insertClassroom('Turma 6o Ano Repo', self::STAGE_MAJOR);
        $minorId = $this->insertClassroom('Turma 1o Ano Repo', self::STAGE_MINOR);
        $multiId = $this->insertClassroom('Turma Multietapa Repo', self::STAGE_MULTISTAGE);

        $regular = $this->repository->findClassroomContext($regularId);
        self::assertInstanceOf(ClassroomStageContext::class, $regular);
        self::assertSame($regularId, $regular->classroomId);
        self::assertSame(self::STAGE_MAJOR, $regular->classroomStageId);
        self::assertFalse($regular->isMultiStage);
        self::assertFalse($regular->isMinorEducation);

        $minor = $this->repository->findClassroomContext($minorId);
        self::assertInstanceOf(ClassroomStageContext::class, $minor);
        self::assertFalse($minor->isMultiStage);
        self::assertTrue($minor->isMinorEducation);

        $multi = $this->repository->findClassroomContext($multiId);
        self::assertInstanceOf(ClassroomStageContext::class, $multi);
        self::assertTrue($multi->isMultiStage);

        self::assertNull($this->repository->findClassroomContext(999999999));
    }

    public function testForClassroomStageLoadsWeightedRuleUnitiesPartialRecoveryAndRfAsPureDto(): void
    {
        $classroomId = $this->insertClassroom('Turma Peso RF Repo', self::STAGE_MAJOR);
        $pesoCalcId = $this->calcIdByName('Peso');
        $mediaCalcId = $this->calcIdByName('Média');

        $this->db()->createCommand()->insert('grade_rules', [
            'name' => 'Regra Peso Integracao',
            'edcenso_stage_vs_modality_fk' => null,
            'approvation_media' => 6.0,
            'final_recover_media' => 5.0,
            'grade_calculation_fk' => $pesoCalcId,
            'has_final_recovery' => 1,
            'has_partial_recovery' => 1,
            'rule_type' => 'N',
            'school_year' => self::SCHOOL_YEAR,
        ]);
        $ruleId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('grade_rules_vs_edcenso_stage_vs_modality', [
            'grade_rules_fk' => $ruleId,
            'edcenso_stage_vs_modality_fk' => self::STAGE_MAJOR,
        ]);
        $this->db()->createCommand()->insert('classroom_vs_grade_rules', [
            'classroom_fk' => $classroomId,
            'grade_rules_fk' => $ruleId,
        ]);

        $this->db()->createCommand()->insert('grade_partial_recovery', [
            'name' => 'Rec Sem 1',
            'order_partial_recovery' => 1,
            'grade_calculation_fk' => $mediaCalcId,
            'grade_rules_fk' => $ruleId,
            'semester' => 1,
        ]);
        $partialRecId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('grade_unity', [
            'name' => 'Unidade 1',
            'type' => GradeUnity::TYPE_UNITY,
            'grade_calculation_fk' => $mediaCalcId,
            'grade_rules_fk' => $ruleId,
            'weight' => 2,
            'semester' => 1,
            'parcial_recovery_fk' => $partialRecId,
        ]);
        $this->db()->createCommand()->insert('grade_unity', [
            'name' => 'Unidade 2',
            'type' => GradeUnity::TYPE_UNITY_WITH_RECOVERY,
            'grade_calculation_fk' => $mediaCalcId,
            'grade_rules_fk' => $ruleId,
            'weight' => null,
            'semester' => 2,
            'parcial_recovery_fk' => null,
        ]);
        $this->db()->createCommand()->insert('grade_unity', [
            'name' => 'Recuperacao Final',
            'type' => GradeUnity::TYPE_FINAL_RECOVERY,
            'grade_calculation_fk' => $pesoCalcId,
            'grade_rules_fk' => $ruleId,
            'weight' => null,
            'weight_final_recovery' => 2,
            'weight_final_media' => 3,
            'final_recovery_avarage_formula' => 'Média Anual',
        ]);
        $rfUnityId = (int) $this->db()->getLastInsertID();

        $dto = $this->repository->forClassroomStage($classroomId, self::STAGE_MAJOR);

        self::assertInstanceOf(GradeRulesData::class, $dto);
        self::assertSame($ruleId, $dto->id);
        self::assertSame('N', $dto->ruleType);
        self::assertSame(CalculationKind::Weighted, $dto->calculationKind);
        self::assertSame(GradeFormula::WeightedAverage, $dto->formula);
        self::assertSame(6.0, $dto->approvationMedia);
        self::assertSame(5.0, $dto->finalRecoverMedia);
        self::assertTrue($dto->hasFinalRecovery);
        self::assertSame(2, $dto->countUnities);
        self::assertCount(2, $dto->unitSpecs);
        self::assertSame(1, $dto->unitSpecs[0]['semester']);
        self::assertSame(1, $dto->unitSpecs[0]['partialRecoveryOrder']);
        self::assertSame('2', (string) $dto->unitSpecs[0]['weight']);
        self::assertSame(2, $dto->unitSpecs[1]['semester']);
        self::assertNull($dto->unitSpecs[1]['weight']);
        self::assertNull($dto->unitSpecs[1]['partialRecoveryOrder']);
        self::assertCount(3, $dto->ruleUnitWeights);

        self::assertNotNull($dto->finalRecovery);
        self::assertSame($rfUnityId, $dto->finalRecovery['unityId']);
        self::assertSame(CalculationKind::Weighted, $dto->finalRecovery['calculationKind']);
        self::assertSame(GradeFormula::WeightedAverage, $dto->finalRecovery['formula']);
        self::assertSame('Média Anual', $dto->finalRecovery['averageFormula']);
        self::assertSame('2', (string) $dto->finalRecovery['weightFinalRecovery']);
        self::assertSame('3', (string) $dto->finalRecovery['weightFinalMedia']);

        // Etapa diferente sem vinculo devolve null.
        self::assertNull($this->repository->forClassroomStage($classroomId, self::STAGE_MINOR));
    }

    public function testForStageDirectLegacyReadsRuleByDirectStageColumnIndependentlyOfClassroomJoin(): void
    {
        $mediaCalcId = $this->calcIdByName('Média');
        $stageDirectOnly = 21; // 8o ano — sem vinculo na tabela de join classroom_vs_grade_rules
        $classroomId = $this->insertClassroom('Turma Sem Join Regra Direta', $stageDirectOnly);

        $this->db()->createCommand()->insert('grade_rules', [
            'name' => 'Regra Direta Legada SaveGradesRelease',
            'edcenso_stage_vs_modality_fk' => $stageDirectOnly,
            'approvation_media' => 6.0,
            'final_recover_media' => 5.0,
            'grade_calculation_fk' => $mediaCalcId,
            'has_final_recovery' => 0,
            'has_partial_recovery' => 0,
            'rule_type' => 'N',
            'school_year' => self::SCHOOL_YEAR,
        ]);
        $ruleId = (int) $this->db()->getLastInsertID();

        $dto = $this->repository->forStageDirectLegacy($stageDirectOnly);
        self::assertInstanceOf(GradeRulesData::class, $dto);
        self::assertSame($ruleId, $dto->id);
        self::assertSame('N', $dto->ruleType);
        self::assertSame(6.0, $dto->approvationMedia);

        // Prova o contraste: forClassroomStage exige o join classroom_vs_grade_rules e devolve null.
        self::assertNull($this->repository->forClassroomStage($classroomId, $stageDirectOnly));

        // Etapa sem registro na coluna direta devolve null.
        self::assertNull($this->repository->forStageDirectLegacy(999999));
    }

    private function seedSchool(): void
    {
        $exists = (int) $this->db()->createCommand('SELECT COUNT(*) FROM classroom_status WHERE id = 2')->queryScalar();
        if ($exists === 0) {
            $this->db()->createCommand()->insert('classroom_status', [
                'id' => 2,
                'name' => 'ATIVA',
            ]);
        }

        /** @var array{id: string|int, edcenso_city_fk: string|int}|false $district */
        $district = $this->db()->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district LIMIT 1')->queryRow();
        if ($district === false) {
            throw new RuntimeException('Tabela edcenso_district vazia no banco de teste.');
        }

        $ufId = (int) $this->db()->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')
            ->queryScalar([':id' => (int) $district['edcenso_city_fk']]);

        $this->db()->createCommand()->insert('school_identification', [
            'inep_id' => self::SCHOOL_INEP,
            'name' => 'Escola Integracao GradeRulesRepo',
            'cep' => '49000000',
            'address' => 'Rua Teste, 50',
            'edcenso_uf_fk' => $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
        ]);
    }

    private function insertClassroom(string $name, int $stageId): int
    {
        $this->db()->createCommand()->insert('classroom', [
            'school_inep_fk' => self::SCHOOL_INEP,
            'name' => $name,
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
            'assistance_type' => 0,
            'edcenso_stage_vs_modality_fk' => (string) $stageId,
            'school_year' => self::SCHOOL_YEAR,
            'pedagogical_mediation_type' => 1,
            'modality' => 1,
            'aee' => 0,
            'is_closed' => 0,
        ]);

        return (int) $this->db()->getLastInsertID();
    }

    private function calcIdByName(string $name): int
    {
        $id = $this->db()->createCommand('SELECT id FROM grade_calculation WHERE name = :name LIMIT 1')
            ->queryScalar([':name' => $name]);
        if ($id === false || $id === null) {
            throw new RuntimeException("Formula {$name} ausente em grade_calculation.");
        }

        return (int) $id;
    }
}
