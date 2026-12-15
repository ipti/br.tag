<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use CApplicationComponent;
use CDbConnection;
use CHttpException;
use Classroom;
use CLogger;
use Faker\Generator;
use ReflectionMethod;
use stdClass;
use Tag\Classroom\Application\DeleteClassroomInput;
use Tag\Classroom\Application\DeleteClassroomService;
use Tag\Classroom\Infrastructure\Yii\ClassroomDeletionRepository;
use Tag\Classroom\Infrastructure\Yii\YiiClassroomAuditLog;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Infrastructure\Yii\ContainerFactory;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Integration\Classroom\GoldenMaster\LegacyDeleteClassroomRunner;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;
use Tag\Tests\Support\Builders\FakerFactory;
use Throwable;
use Yii;

use function array_key_exists;
use function array_keys;
use function array_replace;
use function array_slice;
use function count;
use function ctype_digit;
use function dirname;
use function file_get_contents;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function ksort;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;

use const E_DEPRECATED;
use const E_USER_DEPRECATED;
use const JSON_THROW_ON_ERROR;

/**
 * Paridade do `DeleteClassroomService` (R4-CLASSROOM-12) com o golden master de excluir turma (R4-CLASSROOM-07).
 *
 * Sem divergência aceita: a exclusão já era atômica e local, e o service não muda comportamento (inclusive os defeitos
 * #1451 a #1454). Por isso NÃO existe `delete.accepted-divergences.json`: o resultado do service precisa ser IGUAL ao
 * `delete.snapshot.json` (somente leitura).
 *
 * Monta o MESMO dataset do `ClassroomDeleteGoldenMasterTest` (mesma semente e mesma ordem de inserção; copiado porque o
 * dataset daquele teste é privado e o golden master não pode ser alterado), roda o service com os mesmos pedidos,
 * serializa o que foi gravado com as funções do `LegacyDeleteClassroomRunner` (chamadas por reflexão, sem duplicá-las nem
 * alterá-lo) e compara, cenário a cenário.
 *
 * Reproduz o que a action faz em volta do service: `loadClassroomOfSession` (400 e 404), 404 do `NotFoundException`, o
 * `Yii::log` do erro e o JSON `{valid, message}`.
 *
 * Como o commit e o rollback aparecem: o `IntegrationTestCase` mantém uma transação aberta e o `YiiTransactionManager` a
 * reaproveita (não confirma nem desfaz). Como o runner do golden master, o teste troca o `TransactionManager` por um que
 * abre um SAVEPOINT: `RELEASE` ao terminar o trabalho ("committed") e `ROLLBACK TO` quando o trabalho lança exceção
 * ("rolled_back", a exceção segue para o service). Sem chamada ao gerenciador, "not_started".
 *
 * O MySQL de teste roda com `sql_mode=''` (como o CI). Este teste não foi executado pelo refatorador (sem MySQL): o QA o roda.
 */
final class DeleteClassroomParityTest extends ClassroomGoldenMasterTestCase
{
    private const string SNAPSHOT = 'tests/_data/classroom-golden-master/delete.snapshot.json';

    private const string ACCEPTED_DIVERGENCES = 'tests/_data/classroom-golden-master/delete.accepted-divergences.json';

    private const int SEED = 20260404;

    private const string OTHER_SCHOOL_INEP_ID = '99000003';

    private const string ERROR_LOG_CATEGORY = 'system.controllers.ClassroomController';

    /** @var array<string, array<int, string>> */
    private array $labels = [];

    /** @var array<string, int> */
    private array $instructorIds = [];

    private int $studentSequence = 0;

    private object $authManager;

    protected function setUp(): void
    {
        parent::setUp();

        // `TagModel::delete()` consulta o papel `reader` no authManager: o papel e decidido pelo cenario (como no golden master).
        $this->authManager = new class () extends CApplicationComponent {
            public bool $reader = false;

            /**
             * @param array<string, mixed> $params
             */
            public function checkAccess(string $itemName, mixed $userId, array $params = []): bool
            {
                return $itemName === 'reader' && $this->reader;
            }
        };
        Yii::app()->setComponent('authManager', $this->authManager);
    }

    public function testServiceMatchesTheGoldenMasterSnapshotWithOnlyAcceptedDivergences(): void
    {
        $scenarios = $this->buildScenarios();

        $serializer = new LegacyDeleteClassroomRunner(Builder::SCHOOL_INEP_ID, $this->labels, static function (bool $reader): void {
        });

        $actual = [];
        foreach ($scenarios as $index => $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $actual[$key] = $this->runScenario($serializer, $scenario, sprintf('turma-%d', $index + 1));
        }
        ksort($actual);

        $expected = $this->readSnapshot();
        $accepted = $this->readAcceptedDivergences();

        self::assertSame(array_keys($expected), array_keys($actual), 'Os cenarios do service precisam ser os do snapshot.');
        foreach ($expected as $key => $expectedScenario) {
            if (isset($accepted[$key])) {
                /** @var array<string, mixed> $div */
                $div = $accepted[$key];
                if (isset($div['newResult']) && is_array($div['newResult'])) {
                    /** @var array<string, mixed> $resultBlock */
                    $resultBlock = $expectedScenario['result'];
                    $expectedScenario['result'] = array_replace($resultBlock, $div['newResult']);
                }
                if (isset($div['newAfter']) && is_array($div['newAfter'])) {
                    /** @var array<string, mixed> $afterBlock */
                    $afterBlock = $expectedScenario['after'];
                    $expectedScenario['after'] = array_replace($afterBlock, $div['newAfter']);
                }
            }
            self::assertSame($expectedScenario, $this->normalize($actual[$key]), "Divergencia nao aceita no cenario {$key}.");
        }
    }

    public function testEveryAcceptedDivergenceExistsInTheSnapshotAndRecordsReasonAndDecision(): void
    {
        $snapshot = $this->readSnapshot();
        $accepted = $this->readAcceptedDivergences();

        foreach ($accepted as $key => $divergence) {
            self::assertArrayHasKey($key, $snapshot, "A divergencia {$key} nao existe no snapshot.");
            self::assertIsArray($divergence);
            self::assertNotEmpty($divergence['reason'] ?? null, "A divergencia {$key} precisa de motivo.");
            self::assertStringContainsString('decisão do usuário', (string) ($divergence['decision'] ?? ''), "A divergencia {$key} precisa registrar a decisao.");
            self::assertIsArray($divergence['newResult'] ?? null, "A divergencia {$key} precisa do resultado novo.");
        }
    }

    public function testTheContainerResolvesTheService(): void
    {
        self::assertInstanceOf(DeleteClassroomService::class, ContainerFactory::create()->get(DeleteClassroomService::class));
    }

    /**
     * @param array<string, mixed> $scenario
     *
     * @return array<string, mixed>
     */
    private function runScenario(LegacyDeleteClassroomRunner $serializer, array $scenario, string $classroomLabel): array
    {
        /** @var int $classroomId */
        $classroomId = $scenario['classroomId'];
        $requestId = array_key_exists('requestId', $scenario) ? (string) $scenario['requestId'] : (string) $classroomId;
        $siblingId = array_key_exists('siblingClassroomId', $scenario) ? (int) $scenario['siblingClassroomId'] : null;

        $this->authManager->reader = (bool) ($scenario['reader'] ?? false);

        $user = Yii::app()->user;
        $user->recordedFlashes = [];

        $before = $this->callSerializer($serializer, 'tables', $classroomId, $classroomLabel);
        $siblingBefore = $siblingId === null ? null : $this->callSerializer($serializer, 'aeeRows', $siblingId, 'turma-irma');
        $errorLogsBefore = count($this->errorLogs($serializer));

        $transactions = new stdClass();
        $transactions->outcome = 'not_started';
        $output = null;
        $exception = null;
        $warnings = [];

        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return true;
            }
            $warnings[] = $message;

            return true;
        });

        try {
            $output = $this->action($requestId, $transactions);
        } catch (Throwable $e) {
            $exception = ['class' => $e::class, 'message' => $this->maskMessage($serializer, $e->getMessage())];
            if ($e instanceof CHttpException) {
                $exception['status'] = $e->statusCode;
            }
        } finally {
            restore_error_handler();
        }

        $response = null;
        if (is_string($output)) {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
            if (isset($decoded['message']) && is_string($decoded['message'])) {
                $decoded['message'] = $this->maskMessage($serializer, $decoded['message']);
            }
            ksort($decoded);
            $response = $decoded;
        }

        $loggedErrors = [];
        foreach (array_slice($this->errorLogs($serializer), $errorLogsBefore) as $message) {
            $loggedErrors[] = $this->maskMessage($serializer, $message);
        }

        $flash = $user->recordedFlashes;
        ksort($flash);

        return [
            'rule' => $scenario['rule'],
            'result' => [
                'exception' => $exception,
                'flash' => $flash,
                'logged_errors' => $loggedErrors,
                'response' => $response,
                'transaction' => $transactions->outcome,
                'warnings' => $warnings,
            ],
            'before' => $before,
            'after' => $this->callSerializer($serializer, 'tables', $classroomId, $classroomLabel),
            'sibling_classroom_aee_records' => $siblingId === null ? null : [
                'before' => $siblingBefore,
                'after' => $this->callSerializer($serializer, 'aeeRows', $siblingId, 'turma-irma'),
            ],
        ];
    }

    /**
     * O que `DefaultController::actionDelete` faz em volta do service, devolvendo o JSON que ela imprimiria.
     */
    private function action(string $id, stdClass $transactions): string
    {
        $this->loadClassroomOfSession($id);

        $service = new DeleteClassroomService(
            new ClassroomDeletionRepository(),
            $this->savepointTransactions($transactions),
            new YiiClassroomAuditLog(),
        );
        $user = new UserContext(0, false, Builder::SCHOOL_INEP_ID, Builder::SCHOOL_YEAR, ['admin'], []);

        try {
            $result = $service->handle(new DeleteClassroomInput((int) $id), $user);
        } catch (NotFoundException) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        if (!$result->valid) {
            $logMessage = $result->errorDetail ?? $result->message;
            Yii::log("Exception: {$logMessage}", CLogger::LEVEL_ERROR, self::ERROR_LOG_CATEGORY);
        }

        return json_encode(['valid' => $result->valid, 'message' => $result->message], JSON_THROW_ON_ERROR);
    }

    /** Igual a `DefaultController::loadClassroomOfSession`: 400 para id malformado, 404 para turma ausente ou de outra escola. */
    private function loadClassroomOfSession(mixed $id): void
    {
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            throw new CHttpException(400, 'Requisição inválida.');
        }

        $classroom = Classroom::model()->findByPk((int) $id);
        if ($classroom === null || (string) $classroom->school_inep_fk !== (string) Yii::app()->user->school) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }
    }

    /**
     * Um `TransactionManager` sobre SAVEPOINT (a transacao do teste ja esta aberta e o MySQL nao aninha transacoes):
     * `RELEASE` quando o trabalho termina, `ROLLBACK TO` quando lanca (a excecao segue adiante). Grava o desfecho.
     */
    private function savepointTransactions(stdClass $state): TransactionManager
    {
        return new class (Yii::app()->db, $state) implements TransactionManager {
            public function __construct(private readonly CDbConnection $db, private readonly stdClass $state)
            {
            }

            public function transactional(callable $work): mixed
            {
                $this->state->outcome = 'open';
                $this->db->createCommand('SAVEPOINT gm_delete_classroom')->execute();

                try {
                    $result = $work();
                } catch (Throwable $exception) {
                    $this->db->createCommand('ROLLBACK TO SAVEPOINT gm_delete_classroom')->execute();
                    $this->db->createCommand('RELEASE SAVEPOINT gm_delete_classroom')->execute();
                    $this->state->outcome = 'rolled_back';

                    throw $exception;
                }

                $this->db->createCommand('RELEASE SAVEPOINT gm_delete_classroom')->execute();
                $this->state->outcome = 'committed';

                return $result;
            }
        };
    }

    private function callSerializer(LegacyDeleteClassroomRunner $serializer, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($serializer, $method))->invoke($serializer, ...$arguments);
    }

    /**
     * @return list<string>
     */
    private function errorLogs(LegacyDeleteClassroomRunner $serializer): array
    {
        /** @var list<string> $logs */
        $logs = $this->callSerializer($serializer, 'errorLogs');

        return $logs;
    }

    private function maskMessage(LegacyDeleteClassroomRunner $serializer, string $message): string
    {
        return (string) $this->callSerializer($serializer, 'maskMessage', $message);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readSnapshot(): array
    {
        $contents = file_get_contents(dirname(__DIR__, 4) . '/' . self::SNAPSHOT);
        self::assertIsString($contents, 'Snapshot ausente: ' . self::SNAPSHOT);
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, array<string, mixed>> $decoded */
        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function readAcceptedDivergences(): array
    {
        $contents = file_get_contents(dirname(__DIR__, 4) . '/' . self::ACCEPTED_DIVERGENCES);
        self::assertIsString($contents, 'Divergencias ausentes: ' . self::ACCEPTED_DIVERGENCES);
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertIsArray($decoded['divergences'] ?? null);

        /** @var array<string, mixed> $divergences */
        $divergences = $decoded['divergences'];

        return $divergences;
    }

    /**
     * Passa pelo JSON para ficar no mesmo formato do snapshot lido do arquivo.
     *
     * @param array<string, mixed> $scenario
     *
     * @return array<string, mixed>
     */
    private function normalize(array $scenario): array
    {
        /** @var array<string, mixed> $normalized */
        $normalized = json_decode(json_encode($scenario, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        return $normalized;
    }

    // ------------------------------------------------------------------
    // Dataset (copia do ClassroomDeleteGoldenMasterTest, que e somente leitura)
    // ------------------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    private function buildScenarios(): array
    {
        $builder = new Builder($this->db());
        $base = $builder->seedBase();
        $this->openSession($base['schoolInepId'], $base['userId'], $base['schoolYear']);

        $this->labels = $base['labels'];
        $this->instructorIds = $base['instructorIds'];
        $this->labels['student'] = [];

        $this->seedOtherSchool();

        $faker = FakerFactory::create(self::SEED);
        $stage = Builder::STAGE_EF_1_ANO;
        $a = $this->instructorIds['professor-A'];
        $b = $this->instructorIds['professor-B'];
        $rule1 = $base['gradeRuleIds']['regra-1'];

        $scenarios = [];

        $id = $builder->createClassroom('Turma GM Exclusao A1', $stage);
        $scenarios[] = $this->scenario('a1-sem-matriculas-e-sem-professores', 'Sem matriculas e sem professores: exclui a turma e grava o log D; transacao confirmada', $id);

        $id = $builder->createClassroom('Turma GM Exclusao A2', $stage);
        $this->gradeRuleLink($id, $rule1);
        $scenarios[] = $this->scenario('a2-com-regra-de-nota', 'Turma com regra de nota (como toda turma criada pelo formulario): a FK sem cascata barra o delete(); erro de banco vai cru no JSON, transacao desfeita, sem log', $id);

        $id = $builder->createClassroom('Turma GM Exclusao B1', $stage);
        $this->enroll($faker, $id, $stage, 1, 1);
        $scenarios[] = $this->scenario('b1-com-matricula-ativa', 'Com matricula ativa: "existem alunos matriculados", transacao desfeita, nada muda', $id);

        $id = $builder->createClassroom('Turma GM Exclusao B2', $stage);
        $this->enroll($faker, $id, $stage, 1, 2);
        $scenarios[] = $this->scenario('b2-com-matricula-nao-ativa', 'So com matricula de status 2 (nao ativa): a checagem conta qualquer status e barra do mesmo jeito', $id);

        $id = $builder->createClassroom('Turma GM Exclusao C', $stage);
        $this->link($id, $a, 1, 1, 1);
        $this->link($id, $b, 1, 2, 0);
        $scenarios[] = $this->scenario('c-com-professores', 'Com professores vinculados e sem matriculas: "turma com professores vinculados", transacao desfeita', $id);

        $id = $builder->createClassroom('Turma GM Exclusao D', $stage);
        $this->enroll($faker, $id, $stage, 1, 1);
        $this->link($id, $a, 1, 1, 1);
        $scenarios[] = $this->scenario('d-com-matriculas-e-professores', 'Com matriculas e professores: vale a mensagem das matriculas (a dos professores nunca e avaliada)', $id);

        $id = $builder->createClassroom('Turma GM Exclusao E1', $stage);
        $this->aee($faker, $id, $a, 'Necessidade E1 aluno 1', 'Caracterizacao E1 aluno 1');
        $this->aee($faker, $id, $b, 'Necessidade E1 aluno 2', 'Caracterizacao E1 aluno 2');
        $scenarios[] = $this->scenario('e1-com-registros-de-aee', 'Com 2 registros de AEE e sem matriculas: os registros de AEE sao apagados junto, so a turma ganha o log D', $id);

        $id = $builder->createClassroom('Turma GM Exclusao E2', $stage);
        $sibling = $builder->createClassroom('Turma GM Exclusao E2 Irma', $stage);
        $this->aee($faker, $id, $a, 'Necessidade E2 alvo', 'Caracterizacao E2 alvo');
        $this->aee($faker, $sibling, $a, 'Necessidade E2 irma', 'Caracterizacao E2 irma');
        $scenario = $this->scenario('e2-aee-de-outra-turma-preservado', 'Registros de AEE de outra turma da mesma escola nao sao tocados', $id);
        $scenario['siblingClassroomId'] = $sibling;
        $scenarios[] = $scenario;

        $id = $builder->createClassroom('Turma GM Exclusao F', $stage);
        $this->aee($faker, $id, $a, 'Necessidade F', 'Caracterizacao F');
        $scenario = $this->scenario('f-falha-no-delete', 'delete() falso (usuario com papel reader): "Falha ao excluir a turma.", flash de erro, registros de AEE ja apagados voltam pelo rollback, sem log', $id);
        $scenario['reader'] = true;
        $scenarios[] = $scenario;

        $otherId = $builder->createClassroom('Turma GM Exclusao G1 Outra Escola', $stage, ['school_inep_fk' => self::OTHER_SCHOOL_INEP_ID]);
        $scenarios[] = $this->scenario('g1-turma-de-outra-escola', 'Turma de outra escola: 404 (nao revela que existe), sem transacao, nada muda', $otherId);

        $id = $builder->createClassroom('Turma GM Exclusao G2', $stage);
        $scenario = $this->scenario('g2-id-invalido', 'Id nao numerico: 400 "Requisicao invalida", sem transacao, a turma intacta', $id);
        $scenario['requestId'] = '12abc';
        $scenarios[] = $scenario;

        return $scenarios;
    }

    /**
     * @return array<string, mixed>
     */
    private function scenario(string $key, string $rule, int $classroomId): array
    {
        return ['key' => $key, 'rule' => $rule, 'classroomId' => $classroomId];
    }

    private function seedOtherSchool(): void
    {
        /** @var array{id: string|int, edcenso_city_fk: string|int} $district */
        $district = $this->db()->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district LIMIT 1')->queryRow();
        $ufId = (int) $this->db()->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')
            ->queryScalar([':id' => (int) $district['edcenso_city_fk']]);

        $this->db()->createCommand()->insert('school_identification', [
            'inep_id' => self::OTHER_SCHOOL_INEP_ID,
            'name' => 'Escola Sintetica Golden Master Outra',
            'cep' => '49000000',
            'address' => 'Rua Sintetica, 300',
            'edcenso_uf_fk' => $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
        ]);
    }

    private function gradeRuleLink(int $classroomId, int $gradeRuleId): void
    {
        $this->db()->createCommand()->insert('classroom_vs_grade_rules', [
            'classroom_fk' => $classroomId,
            'grade_rules_fk' => $gradeRuleId,
        ]);
    }

    private function link(int $classroomId, int $instructorId, int $role, int $contractType, int $regent): void
    {
        $this->db()->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => Builder::SCHOOL_INEP_ID,
            'instructor_fk' => $instructorId,
            'classroom_id_fk' => $classroomId,
            'role' => $role,
            'contract_type' => $contractType,
            'regent' => $regent,
        ]);
    }

    /** Insere um aluno sintetico (rotulo `aluno-N`) e devolve o id. */
    private function student(Generator $faker): int
    {
        $this->studentSequence++;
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
        $this->labels['student'][$studentId] = sprintf('aluno-%d', $this->studentSequence);

        return $studentId;
    }

    private function enroll(Generator $faker, int $classroomId, int $stageId, int $dailyOrder, int $status): void
    {
        $studentId = $this->student($faker);

        $this->db()->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => Builder::SCHOOL_INEP_ID,
            'student_fk' => $studentId,
            'classroom_fk' => $classroomId,
            'edcenso_stage_vs_modality_fk' => $stageId,
            'status' => $status,
            'daily_order' => $dailyOrder,
        ]);
    }

    private function aee(Generator $faker, int $classroomId, int $instructorId, string $learningNeeds, string $characterization): void
    {
        $studentId = $this->student($faker);

        $this->db()->createCommand()->insert('student_aee_record', [
            'learning_needs' => $learningNeeds,
            'characterization' => $characterization,
            'student_fk' => $studentId,
            'school_fk' => Builder::SCHOOL_INEP_ID,
            'classroom_fk' => $classroomId,
            'instructor_fk' => $instructorId,
        ]);
    }
}
