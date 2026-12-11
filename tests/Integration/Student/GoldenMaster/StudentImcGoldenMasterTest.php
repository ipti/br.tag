<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use CActiveRecord;
use CDbConnection;
use CDbException;
use CDbTransaction;
use CInlineAction;
use CModel;
use CWebApplication;
use CWebModule;
use PDO;
use StudentFoodAllergy;
use Tag\Tests\Support\Builders\StudentImcGoldenMasterDatasetBuilder;
use Throwable;
use Yii;

use function is_array;
use function property_exists;

/**
 * Golden master do acompanhamento de saude (`StudentIMCController`, R4-STUDENT-09).
 *
 * Caracteriza `actionCreate`, `actionUpdate`, `actionIndex` e `actionDelete` (pos R4-STUDENT-01),
 * incluindo classificacao por idade/sexo nas fronteiras (4, 5, 18, 19 anos), alergias alimentares,
 * rollback de transacao no create, gravacao parcial sem transacao no update e `index` sem IMC.
 */
final class StudentImcGoldenMasterTest extends StudentGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/student-golden-master/imc/snapshot.json';

    private ?object $proxyDb = null;

    protected function tearDown(): void
    {
        CActiveRecord::$db = null;
        parent::tearDown();
    }

    public function testStudentImcControllerMatchesGoldenMasterSnapshot(): void
    {
        $builder = new StudentImcGoldenMasterDatasetBuilder($this->db());
        $d = $builder->seedImcDataset();

        $this->mountStudentWebHarness($d['schoolInepId'], $d['schoolYear'], $d['userId']);
        $this->installSavepointAwareDbComponent();

        $s = $d['students'];
        $imcIds = $d['imcIds'];

        $results = [
            '01_create_crianca_masc_8_anos' => $this->runCreateCase($s['criancaMasc8'], [
                'StudentImc' => ['height' => '130', 'weight' => '25.35', 'IMC' => '15.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
            ]),
            '02_create_crianca_fem_8_anos' => $this->runCreateCase($s['criancaFem8'], [
                'StudentImc' => ['height' => '130', 'weight' => '30.42', 'IMC' => '18.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
            ]),
            '03_create_fronteira_idade_4' => $this->runCreateCase($s['idade4'], [
                'StudentImc' => ['height' => '105', 'weight' => '19.85', 'IMC' => '18.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
            ]),
            '04_create_fronteira_idade_5' => $this->runCreateCase($s['idade5'], [
                'StudentImc' => ['height' => '110', 'weight' => '21.78', 'IMC' => '18.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
            ]),
            '05_create_fronteira_idade_18' => $this->runCreateCase($s['idade18'], [
                'StudentImc' => ['height' => '165', 'weight' => '70.79', 'IMC' => '26.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
            ]),
            '06_create_fronteira_idade_19' => $this->runCreateCase($s['idade19'], [
                'StudentImc' => ['height' => '170', 'weight' => '75.14', 'IMC' => '26.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
            ]),
            '07_create_adulto_25_anos' => $this->runCreateCase($s['adulto25'], [
                'StudentImc' => ['height' => '175', 'weight' => '94.94', 'IMC' => '31.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
            ]),
            '08_create_alergias_nenhuma_marcada' => $this->runCreateCase($s['criancaMasc8'], [
                'StudentImc' => ['height' => '130', 'weight' => '25.35', 'IMC' => '15.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
                'food_allergy_types' => [StudentFoodAllergy::TYPE_MILK],
            ]),
            '09_create_alergias_validas_outras_com_descricao_e_invalido' => $this->runCreateCase($s['criancaMasc8'], [
                'StudentImc' => ['height' => '130', 'weight' => '25.35', 'IMC' => '15.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '1'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
                'food_allergy_types' => [StudentFoodAllergy::TYPE_MILK, StudentFoodAllergy::TYPE_OTHER, 'TIPO_INVALIDO'],
                'food_allergy_other' => 'Corante artificial',
            ]),
            '10_create_alergias_outras_sem_descricao' => $this->runCreateCase($s['criancaMasc8'], [
                'StudentImc' => ['height' => '130', 'weight' => '25.35', 'IMC' => '15.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '1'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
                'food_allergy_types' => [StudentFoodAllergy::TYPE_EGG, StudentFoodAllergy::TYPE_OTHER],
                'food_allergy_other' => '   ',
            ]),
            '11_create_validacao_falha' => $this->runCreateCase($s['criancaMasc8'], [
                'StudentImc' => ['height' => '130', 'weight' => 'invalido', 'IMC' => '15.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['deficiency_type_autism' => '0'],
            ]),
            '12_create_excecao_rollback' => $this->runCreateCase($s['adulto25'], [
                'StudentImc' => ['height' => '175', 'weight' => '94.94', 'IMC' => '31.00'],
                'StudentDisorder' => ['tdah' => '1', 'food_allergies' => '1'],
                'StudentIdentification' => ['deficiency_type_autism' => '1'],
                'food_allergy_types' => [StudentFoodAllergy::TYPE_MILK],
            ], true),
            '13_create_deficiency_type_autism_presente' => $this->runCreateCase($s['criancaMasc8'], [
                'StudentImc' => ['height' => '130', 'weight' => '25.35', 'IMC' => '15.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['deficiency_type_autism' => '1'],
            ]),
            '14_create_deficiency_type_autism_ausente' => $this->runCreateCase($s['criancaMasc8'], [
                'StudentImc' => ['height' => '130', 'weight' => '25.35', 'IMC' => '15.00'],
                'StudentDisorder' => ['tdah' => '0', 'food_allergies' => '0'],
                'StudentIdentification' => ['name' => 'Aluno IMC Masc 8'],
            ]),
            '15_update_sucesso_sem_atualizar_student_disorder' => $this->runUpdateCase($imcIds['paraUpdate'], $s['umImc'], [
                'StudentImc' => ['height' => '142', 'weight' => '42.00', 'IMC' => '20.83'],
                'StudentDisorderHistory' => ['tdah' => '1', 'food_allergies' => '1'],
                'StudentIdentification' => ['deficiency_type_autism' => '1'],
                'food_allergy_types' => [StudentFoodAllergy::TYPE_PEANUT],
            ]),
            '16_update_falha_parcial_sem_transacao' => $this->runUpdateCase($imcIds['paraUpdate'], $s['umImc'], [
                'StudentImc' => ['height' => '145', 'weight' => '45.00', 'IMC' => '21.40'],
                'StudentDisorderHistory' => ['tdah' => '1', 'food_allergies' => '0'],
                'StudentIdentification' => ['name' => '', 'deficiency_type_autism' => '0'],
            ]),
            '17_index_zero_imc' => $this->runIndexCase($s['semImc']),
            '18_index_um_imc' => $this->runIndexCase($s['umImc']),
            '19_index_varios_imc' => $this->runIndexCase($s['variosImc']),
            '20_delete_imc' => $this->runDeleteCase($imcIds['paraDelete'], $s['variosImc']),
        ];

        $this->assertMatchesSnapshot(self::SNAPSHOT_RELATIVE_PATH, $results);
    }

    /**
     * Envolve a conexao compartilhada com suporte a `beginTransaction()` aninhado via SAVEPOINT
     * para que `StudentIMCController::actionCreate()` rode dentro da transacao do `IntegrationTestCase`.
     */
    private function installSavepointAwareDbComponent(): void
    {
        $realDb = $this->db();
        $proxyDb = new class ($realDb) extends CDbConnection {
            public bool $failNextCommit = false;
            private CDbConnection $inner;
            private int $savepointDepth = 0;

            public function __construct(CDbConnection $inner)
            {
                $this->inner = $inner;
                $this->connectionString = $inner->connectionString;
                $this->username = $inner->username;
                $this->password = $inner->password;
            }

            public function getActive(): bool
            {
                return $this->inner->getActive();
            }

            /** @param bool $value */
            public function setActive($value): void
            {
                $this->inner->setActive($value);
            }

            public function getPdoInstance(): ?PDO
            {
                return $this->inner->getPdoInstance();
            }

            public function getSchema()
            {
                return $this->inner->getSchema();
            }

            public function getLastInsertID($sequenceName = '')
            {
                return $this->inner->getLastInsertID($sequenceName);
            }

            public function getCurrentTransaction()
            {
                return $this->inner->getCurrentTransaction();
            }

            public function beginTransaction(): CDbTransaction
            {
                $this->savepointDepth++;
                $name = 'gm_imc_inner_tx_' . $this->savepointDepth;
                $this->inner->createCommand('SAVEPOINT ' . $name)->execute();

                $shouldFailCommit = $this->failNextCommit;
                $this->failNextCommit = false;

                return new class ($this->inner, $name, $shouldFailCommit) extends CDbTransaction {
                    private CDbConnection $conn;
                    private string $spName;
                    private bool $shouldFailCommit;
                    private bool $isActive = true;

                    public function __construct(CDbConnection $conn, string $spName, bool $shouldFailCommit)
                    {
                        parent::__construct($conn);
                        $this->conn = $conn;
                        $this->spName = $spName;
                        $this->shouldFailCommit = $shouldFailCommit;
                    }

                    public function commit(): void
                    {
                        if ($this->shouldFailCommit) {
                            throw new CDbException('Simulated DB failure during IMC transaction commit');
                        }
                        if ($this->isActive) {
                            $this->conn->createCommand('RELEASE SAVEPOINT ' . $this->spName)->execute();
                            $this->isActive = false;
                        }
                    }

                    public function rollback(): void
                    {
                        if ($this->isActive) {
                            $this->conn->createCommand('ROLLBACK TO SAVEPOINT ' . $this->spName)->execute();
                            $this->conn->createCommand('RELEASE SAVEPOINT ' . $this->spName)->execute();
                            $this->isActive = false;
                        }
                    }

                    public function getActive(): bool
                    {
                        return $this->isActive;
                    }
                };
            }
        };

        $app = Yii::app();
        if ($app instanceof CWebApplication) {
            $app->setComponent('db', $proxyDb);
        }
        CActiveRecord::$db = $proxyDb;
        $this->proxyDb = $proxyDb;
    }

    private function createTestableImcController(string $actionId): TestableStudentImcController
    {
        $module = new class ('student', null) extends CWebModule {
        };
        $controller = new TestableStudentImcController('studentimc', $module);
        $controller->setAction(new CInlineAction($controller, $actionId));

        $app = Yii::app();
        if ($app instanceof CWebApplication) {
            $app->setController($controller);
        }

        return $controller;
    }

    /**
     * @param array<string, mixed> $postPayload
     *
     * @return array<string, mixed>
     */
    private function runCreateCase(int $studentId, array $postPayload, bool $failNextCommit = false): array
    {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_imc_case')->execute();

        if ($this->proxyDb !== null && property_exists($this->proxyDb, 'failNextCommit')) {
            $this->proxyDb->failNextCommit = $failNextCommit;
        }

        try {
            $this->clearRecordedFlashes();
            $_POST = $postPayload;
            $_GET = [];

            $controller = $this->createTestableImcController('create');
            $caught = $this->executeAndCapture(static function () use ($controller, $studentId): void {
                $controller->actionCreate($studentId);
            });

            return [
                'outcome' => $caught ?? $this->normalizeOutcome($controller, $studentId),
                'flashes' => $this->getRecordedFlashes(),
                'state' => $this->collectStudentHealthState($studentId),
            ];
        } finally {
            if ($this->proxyDb !== null && property_exists($this->proxyDb, 'failNextCommit')) {
                $this->proxyDb->failNextCommit = false;
            }
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_imc_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_imc_case')->execute();
        }
    }

    /**
     * @param array<string, mixed> $postPayload
     *
     * @return array<string, mixed>
     */
    private function runUpdateCase(int $imcId, int $studentId, array $postPayload): array
    {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_imc_case')->execute();

        try {
            $this->clearRecordedFlashes();
            $_POST = $postPayload;
            $_GET = [];

            $controller = $this->createTestableImcController('update');
            $caught = $this->executeAndCapture(static function () use ($controller, $imcId): void {
                $controller->actionUpdate($imcId);
            });

            return [
                'outcome' => $caught ?? $this->normalizeOutcome($controller, $studentId),
                'flashes' => $this->getRecordedFlashes(),
                'state' => $this->collectStudentHealthState($studentId),
            ];
        } finally {
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_imc_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_imc_case')->execute();
        }
    }

    /** @return array<string, mixed> */
    private function runIndexCase(int $studentId): array
    {
        $this->clearRecordedFlashes();
        $_POST = [];
        $_GET = [];

        $controller = $this->createTestableImcController('index');
        $caught = $this->executeAndCapture(static function () use ($controller, $studentId): void {
            $controller->actionIndex($studentId);
        });

        if ($caught !== null) {
            return ['outcome' => $caught];
        }

        $renderData = is_array($controller->lastRender['data'] ?? null) ? $controller->lastRender['data'] : [];

        return [
            'view' => $controller->lastRender['view'] ?? null,
            'highest' => $renderData['highest'] !== null ? (string) $renderData['highest'] : null,
            'lowest' => $renderData['lowest'] !== null ? (string) $renderData['lowest'] : null,
            'variationRate' => $renderData['variationRate'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function runDeleteCase(int $imcId, int $studentId): array
    {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_imc_case')->execute();

        try {
            $before = (int) $db->createCommand('SELECT COUNT(*) FROM student_imc WHERE student_fk = :id')
                ->queryScalar([':id' => $studentId]);

            $this->clearRecordedFlashes();
            $_POST = [];
            $_GET = [];

            $controller = $this->createTestableImcController('delete');
            $caught = $this->executeAndCapture(static function () use ($controller, $imcId): void {
                $controller->actionDelete($imcId);
            });

            $after = (int) $db->createCommand('SELECT COUNT(*) FROM student_imc WHERE student_fk = :id')
                ->queryScalar([':id' => $studentId]);

            return [
                'outcome' => $caught ?? $this->normalizeOutcome($controller, $studentId),
                'imc_count_before' => $before,
                'imc_count_after' => $after,
            ];
        } finally {
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_imc_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_imc_case')->execute();
        }
    }

    /** @return array<string, mixed>|null */
    private function executeAndCapture(callable $fn): ?array
    {
        try {
            $this->runTerminableAction($fn);

            return null;
        } catch (Throwable $e) {
            return [
                'type' => 'exception',
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ];
        }
    }

    /** @return array<string, mixed> */
    private function collectStudentHealthState(int $studentId): array
    {
        $db = $this->db();

        /** @var array<string, mixed>|false $student */
        $student = $db->createCommand(
            'SELECT name, deficiency, deficiency_type_autism FROM student_identification WHERE id = :id'
        )->queryRow(true, [':id' => $studentId]);

        /** @var list<array<string, mixed>> $imcs */
        $imcs = $db->createCommand(
            'SELECT height, weight, IMC, student_imc_classification_fk FROM student_imc WHERE student_fk = :id ORDER BY id ASC'
        )->queryAll(true, [':id' => $studentId]);

        $normalizedImcs = [];
        foreach ($imcs as $row) {
            $normalizedImcs[] = [
                'height' => (float) $row['height'],
                'weight' => (float) $row['weight'],
                'IMC' => (float) $row['IMC'],
                'classification_fk' => (int) $row['student_imc_classification_fk'],
            ];
        }

        /** @var array<string, mixed>|false $disorder */
        $disorder = $db->createCommand(
            'SELECT tdah, food_allergies FROM student_disorder WHERE student_fk = :id ORDER BY id ASC LIMIT 1'
        )->queryRow(true, [':id' => $studentId]);

        /** @var list<array<string, mixed>> $histories */
        $histories = $db->createCommand(
            'SELECT tdah, food_allergies FROM student_disorder_history WHERE student_fk = :id ORDER BY id ASC'
        )->queryAll(true, [':id' => $studentId]);

        $normalizedHistories = [];
        foreach ($histories as $row) {
            $normalizedHistories[] = [
                'tdah' => $row['tdah'] !== null ? (int) $row['tdah'] : null,
                'food_allergies' => $row['food_allergies'] !== null ? (int) $row['food_allergies'] : null,
            ];
        }

        /** @var list<array<string, mixed>> $allergies */
        $allergies = $db->createCommand(
            'SELECT allergy_type, description FROM student_food_allergy WHERE student_fk = :id ORDER BY allergy_type ASC'
        )->queryAll(true, [':id' => $studentId]);

        $normalizedAllergies = [];
        foreach ($allergies as $row) {
            $normalizedAllergies[] = [
                'allergy_type' => (string) $row['allergy_type'],
                'description' => $row['description'] !== null ? (string) $row['description'] : null,
            ];
        }

        return [
            'student' => $student === false ? null : [
                'name' => (string) $student['name'],
                'deficiency' => (int) $student['deficiency'],
                'deficiency_type_autism' => $student['deficiency_type_autism'] !== null ? (int) $student['deficiency_type_autism'] : null,
            ],
            'imcs' => $normalizedImcs,
            'disorder' => $disorder === false ? null : [
                'tdah' => (int) $disorder['tdah'],
                'food_allergies' => $disorder['food_allergies'] !== null ? (int) $disorder['food_allergies'] : null,
            ],
            'disorder_histories' => $normalizedHistories,
            'food_allergies' => $normalizedAllergies,
        ];
    }

    /** @return array<string, mixed> */
    private function normalizeOutcome(TestableStudentImcController $controller, int $studentId): array
    {
        if ($controller->lastRedirect !== null) {
            $url = $controller->lastRedirect['url'];
            if (is_array($url) && isset($url['studentId']) && (int) $url['studentId'] === $studentId) {
                $url['studentId'] = '<student>';
            }

            return [
                'type' => 'redirect',
                'statusCode' => $controller->lastRedirect['statusCode'],
                'url' => $url,
            ];
        }

        if ($controller->lastRender !== null) {
            $modelErrors = [];
            $data = $controller->lastRender['data'];
            if (is_array($data)) {
                foreach (['model', 'disorder', 'studentIdentification'] as $key) {
                    if (isset($data[$key]) && $data[$key] instanceof CModel) {
                        $errors = $data[$key]->getErrors();
                        if ($errors !== []) {
                            $modelErrors[$key] = $errors;
                        }
                    }
                }
            }

            return [
                'type' => 'render',
                'view' => $controller->lastRender['view'],
                'errors' => $modelErrors,
            ];
        }

        return ['type' => 'none'];
    }
}
