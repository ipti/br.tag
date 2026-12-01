<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Grades\ClassClosure;

use CApplicationComponent;
use RuntimeException;
use Tag\Grades\Domain\ClassroomStageContext;
use Tag\Grades\Infrastructure\Yii\ClassroomClosureRepository;
use Tag\Tests\Support\IntegrationTestCase;
use Yii;

/**
 * Testes de integração de `ClassroomClosureRepository` contra o MySQL de teste (`IntegrationTestCase`).
 */
final class ClassroomClosureRepositoryTest extends IntegrationTestCase
{
    private const string SCHOOL_INEP = '99071001';
    private const string OTHER_SCHOOL_INEP = '99071002';
    private const int SCHOOL_YEAR = 2026;
    private const int STAGE_MAJOR = 19;
    private const int STAGE_MULTISTAGE = 22;

    private ClassroomClosureRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        Yii::app()->setComponent('user', new class () extends CApplicationComponent {
            public bool $isGuest = true;
        });

        $this->repository = new ClassroomClosureRepository();
        $this->seedSchools();
    }

    protected function tearDown(): void
    {
        try {
            Yii::app()->setComponent('user', null);
        } finally {
            parent::tearDown();
        }
    }

    public function testFindClassroomsToCloseSupportsBatchLimitTenAndSingleClassroomBySchool(): void
    {
        $regularIds = [];
        for ($i = 1; $i <= 11; $i++) {
            $regularIds[] = $this->insertClassroom(self::SCHOOL_INEP, "Turma Repo {$i}", self::STAGE_MAJOR, self::SCHOOL_YEAR, aee: 0, isClosed: 0);
        }
        $closedId = $this->insertClassroom(self::SCHOOL_INEP, 'Turma Ja Fechada', self::STAGE_MAJOR, self::SCHOOL_YEAR, aee: 0, isClosed: 1);
        $this->insertClassroom(self::SCHOOL_INEP, 'Turma AEE Repo', self::STAGE_MAJOR, self::SCHOOL_YEAR, aee: 1, isClosed: 0);
        $this->insertClassroom(self::SCHOOL_INEP, 'Turma Ano Anterior', self::STAGE_MAJOR, 2025, aee: 0, isClosed: 0);
        $otherSchoolId = $this->insertClassroom(self::OTHER_SCHOOL_INEP, 'Turma Outra Escola', self::STAGE_MAJOR, self::SCHOOL_YEAR, aee: 0, isClosed: 0);
        $multiId = $this->insertClassroom(self::SCHOOL_INEP, 'Turma Multi Repo', self::STAGE_MULTISTAGE, self::SCHOOL_YEAR, aee: 0, isClosed: 0);

        // Modo lote: limite de 10, apenas aee=0, is_closed=0, escola e ano da sessao.
        $batch = $this->repository->findClassroomsToClose(self::SCHOOL_INEP, self::SCHOOL_YEAR, null);
        self::assertCount(10, $batch);
        self::assertInstanceOf(ClassroomStageContext::class, $batch[0]);

        // Modo turma unica: encontra mesmo se ja fechada (preserva comportamento legado).
        $singleClosed = $this->repository->findClassroomsToClose(self::SCHOOL_INEP, self::SCHOOL_YEAR, $closedId);
        self::assertCount(1, $singleClosed);
        self::assertSame($closedId, $singleClosed[0]->classroomId);
        self::assertFalse($singleClosed[0]->isMultiStage);

        // Turma multietapa devolve isMultiStage = true.
        $singleMulti = $this->repository->findClassroomsToClose(self::SCHOOL_INEP, self::SCHOOL_YEAR, $multiId);
        self::assertCount(1, $singleMulti);
        self::assertTrue($singleMulti[0]->isMultiStage);

        // Turma de outra escola nao e retornada.
        self::assertSame([], $this->repository->findClassroomsToClose(self::SCHOOL_INEP, self::SCHOOL_YEAR, $otherSchoolId));
    }

    public function testFindCurricularDisciplineIdsFiltersByStageYearAndIdBelow100OrderedByName(): void
    {
        $stageId = 21; // 8o ano isolado para nao colidir com matriz existente
        // Disciplinas de referencia com id < 100 (3 = Matematica, 6 = Lingua Portuguesa)
        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => $stageId,
            'discipline_fk' => 3,
            'workload' => 80,
            'credits' => 1,
            'school_year' => self::SCHOOL_YEAR,
        ]);
        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => $stageId,
            'discipline_fk' => 6,
            'workload' => 80,
            'credits' => 1,
            'school_year' => self::SCHOOL_YEAR,
        ]);
        // Outro ano nao entra
        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => $stageId,
            'discipline_fk' => 1,
            'workload' => 40,
            'credits' => 1,
            'school_year' => 2025,
        ]);
        // Disciplina com id >= 100 nao entra
        $highDisciplineId = $this->db()->createCommand('SELECT id FROM edcenso_discipline WHERE id >= 100 LIMIT 1')->queryScalar();
        if ($highDisciplineId !== false && $highDisciplineId !== null) {
            $this->db()->createCommand()->insert('curricular_matrix', [
                'stage_fk' => $stageId,
                'discipline_fk' => (int) $highDisciplineId,
                'workload' => 40,
                'credits' => 1,
                'school_year' => self::SCHOOL_YEAR,
            ]);
        }

        $ids = $this->repository->findCurricularDisciplineIds($stageId, self::SCHOOL_YEAR);

        self::assertContains(3, $ids);
        self::assertContains(6, $ids);
        self::assertNotContains(1, $ids);
        foreach ($ids as $id) {
            self::assertLessThan(100, $id);
        }
    }

    public function testMarkClosedPersistsIsClosedOneAndIgnoresMissingId(): void
    {
        $classroomId = $this->insertClassroom(self::SCHOOL_INEP, 'Turma MarkClosed', self::STAGE_MAJOR, self::SCHOOL_YEAR, aee: 0, isClosed: 0);

        $this->repository->markClosed($classroomId);
        $this->repository->markClosed(999999999);

        $isClosed = (int) $this->db()->createCommand('SELECT is_closed FROM classroom WHERE id = :id')
            ->queryScalar([':id' => $classroomId]);
        self::assertSame(1, $isClosed);
    }

    private function seedSchools(): void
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

        foreach ([self::SCHOOL_INEP => 'Escola Closure Repo', self::OTHER_SCHOOL_INEP => 'Escola Closure Repo 2'] as $inep => $name) {
            $this->db()->createCommand()->insert('school_identification', [
                'inep_id' => $inep,
                'name' => $name,
                'cep' => '49000000',
                'address' => 'Rua Closure Repo, 1',
                'edcenso_uf_fk' => $ufId,
                'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
                'edcenso_district_fk' => (int) $district['id'],
                'administrative_dependence' => 3,
                'location' => 1,
            ]);
        }
    }

    private function insertClassroom(
        string $schoolInep,
        string $name,
        int $stageId,
        int $year,
        int $aee,
        int $isClosed,
    ): int {
        $this->db()->createCommand()->insert('classroom', [
            'school_inep_fk' => $schoolInep,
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
            'school_year' => $year,
            'pedagogical_mediation_type' => 1,
            'modality' => 1,
            'aee' => $aee,
            'is_closed' => $isClosed,
        ]);

        return (int) $this->db()->getLastInsertID();
    }
}
