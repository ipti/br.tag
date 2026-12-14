<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use CDbConnection;
use CHttpException;
use Faker\Generator;
use ReflectionMethod;
use RuntimeException;
use stdClass;
use Tag\Classroom\Application\ReorderEnrollmentsInput;
use Tag\Classroom\Application\ReorderEnrollmentsService;
use Tag\Classroom\Infrastructure\Yii\EnrollmentOrderRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Infrastructure\Yii\ContainerFactory;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Integration\Classroom\GoldenMaster\LegacyDailyOrderRunner;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;
use Tag\Tests\Support\Builders\FakerFactory;
use Throwable;
use Yii;

use function array_key_exists;
use function array_keys;
use function array_merge;
use function dirname;
use function file_get_contents;
use function in_array;
use function is_array;
use function json_decode;
use function json_encode;
use function ksort;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function substr;

use const E_DEPRECATED;
use const E_USER_DEPRECATED;
use const JSON_THROW_ON_ERROR;

/**
 * Paridade do `ReorderEnrollmentsService` (R4-CLASSROOM-15) com o golden master da ordem diaria (R4-CLASSROOM-08), grupos
 * k (`actionUpdateDailyOrder`, 16 cenarios) e l (`actionChangeEnrollments`, 11 cenarios) do `batches.snapshot.json`
 * (somente leitura).
 *
 * O resultado precisa ser IGUAL ao snapshot, exceto o que esta em `batches.accepted-divergences.json`: os cenarios da ordem
 * ALFABETICA com nomes iguais e/ou com acento (k1, k2, k14 e k15), que o service corrige (collation pt-BR e posicoes
 * distintas, decisao do usuario em 2026-12-11; issues #1457 e #1458). A ordem escolhida (grupo l) nao muda.
 *
 * Monta o MESMO dataset do `ClassroomBatchGoldenMasterTest` (mesma semente e mesma ordem de insercao; copiado porque o
 * dataset daquele teste e privado e o golden master nao pode ser alterado), roda o service com os mesmos pedidos,
 * serializa o que foi gravado com as funcoes do `LegacyDailyOrderRunner` (chamadas por reflexao) e compara, cenario a
 * cenario. A resposta passa por `json_encode`/`json_decode`, como o `echo json_encode($result->toArray())` da action.
 *
 * Reproduz o que a action faz em volta do service: le `list` do POST e traduz 404, 403 e 400 em `CHttpException`.
 *
 * O `IntegrationTestCase` mantem uma transacao aberta e o `YiiTransactionManager` a reaproveita (nao desfaz). Por isso o
 * teste usa um `TransactionManager` sobre SAVEPOINT, que desfaz de verdade quando o trabalho lanca excecao.
 *
 * Rodado pelo QA contra o MySQL 8.0 de teste (`sql_mode=''`): passa, duas vezes, em ordem normal e invertida.
 */
final class ReorderEnrollmentsParityTest extends ClassroomGoldenMasterTestCase
{
    private const string SNAPSHOT = 'tests/_data/classroom-golden-master/batches.snapshot.json';

    private const string DIVERGENCES = 'tests/_data/classroom-golden-master/batches.accepted-divergences.json';

    private const string INVALID_REQUEST = 'Requisição inválida.';

    private const string SAVEPOINT = 'gm_reorder_parity';

    private const string TRANSACTION_SAVEPOINT = 'gm_reorder_parity_tx';

    private const int SEED = 20260405;

    private const string OTHER_SCHOOL_INEP_ID = '99000003';

    /** Grupos de cenarios do golden master que este card cobre. */
    private const array LETTERS = ['k', 'l'];

    /** @var array<int, string> id da matricula => rotulo */
    private array $labels = [];

    /** @var array<string, int> rotulo curto (m1..m8) => id da matricula */
    private array $enrollmentIds = [];

    /** @var array<string, int> t1, t2 (escola da sessao) e t3 (outra escola) => id da turma */
    private array $classroomIds = [];

    private int $studentSequence = 0;

    public function testServiceMatchesTheGoldenMasterExceptAcceptedDivergences(): void
    {
        $this->seedDataset();
        $runner = new LegacyDailyOrderRunner($this->labels);

        $expected = $this->expectedWithAcceptedDivergences();

        $actual = [];
        foreach ($this->dailyOrderScenarios() as $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $actual[$key] = $this->runScenario($runner, $scenario);
        }
        ksort($actual);

        self::assertSame(array_keys($expected), array_keys($actual), 'Os cenarios do service precisam ser os dos grupos k e l do snapshot.');
        self::assertCount(27, $actual, 'Sao 27 cenarios da ordem diaria (16 da ordem alfabetica e 11 da ordem escolhida).');
        foreach ($expected as $key => $expectedScenario) {
            $normalized = $this->normalize($actual[$key]);
            // O texto da regra e do cenario (o snapshot descreve o comportamento antigo; o arquivo de divergencias, o novo).
            $normalized['rule'] = $expectedScenario['rule'];
            self::assertSame($expectedScenario, $normalized, "Divergencia nao aceita no cenario {$key}.");
        }
    }

    public function testEveryAcceptedDivergenceIsDocumentedAndIsAnAlphabeticalOrderScenario(): void
    {
        $snapshot = $this->readJson(self::SNAPSHOT);
        $accepted = $this->readJson(self::DIVERGENCES)['divergences'] ?? null;
        self::assertIsArray($accepted);
        self::assertNotSame([], $accepted);

        foreach ($accepted as $key => $divergence) {
            self::assertArrayHasKey($key, $snapshot, "A divergencia {$key} nao existe no snapshot.");
            self::assertStringStartsWith('k', (string) $key, 'So a ordem alfabetica (grupo k) diverge: a ordem escolhida (grupo l) nao muda.');
            self::assertIsArray($divergence);
            self::assertNotEmpty($divergence['reason'] ?? null, "A divergencia {$key} precisa de motivo.");
            self::assertNotEmpty($divergence['oldBehavior'] ?? null, "A divergencia {$key} precisa do comportamento antigo.");
            self::assertNotEmpty($divergence['newBehavior'] ?? null, "A divergencia {$key} precisa do comportamento novo.");
            self::assertSame(['#1457', '#1458'], $divergence['issues'] ?? null, "A divergencia {$key} precisa das issues.");
            self::assertStringContainsString('decisão do usuário em 2026-12-11, pergunta 3 do épico R4-CLASSROOM', (string) ($divergence['decision'] ?? ''), "A divergencia {$key} precisa registrar a decisao.");
            self::assertIsArray($divergence['newResult'] ?? null, "A divergencia {$key} precisa do resultado novo.");
        }
    }

    public function testAFailureInTheMiddleOfTheOrderRollsEveryPositionBack(): void
    {
        $this->seedDataset();
        $m = $this->enrollmentIds;
        $runner = new LegacyDailyOrderRunner($this->labels);
        $before = $this->callRunner($runner, 'enrollmentRows');

        $transactions = new stdClass();
        $transactions->outcome = 'not_started';
        $failing = new class () extends EnrollmentOrderRepository {
            public int $writes = 0;

            public function updateDailyOrder(int $enrollmentId, int $position): bool
            {
                if (++$this->writes === 3) {
                    throw new RuntimeException('falha de banco simulada na terceira linha');
                }

                return parent::updateDailyOrder($enrollmentId, $position);
            }
        };
        $service = new ReorderEnrollmentsService($failing, $this->savepointTransactions($transactions));

        try {
            $service->handle(ReorderEnrollmentsInput::fromArray(ReorderEnrollmentsInput::ALPHABETICAL, [$m['m1'], $m['m2'], $m['m3'], $m['m4']]), $this->user());
            self::fail('A falha da terceira linha precisa subir.');
        } catch (RuntimeException $exception) {
            self::assertSame('falha de banco simulada na terceira linha', $exception->getMessage());
        }

        self::assertSame('rolled_back', $transactions->outcome);
        self::assertSame($before, $this->callRunner($runner, 'enrollmentRows'), 'Nenhuma posicao do lote fica gravada.');
    }

    public function testARefusedWriteIsABusinessRuleErrorAndRollsEveryPositionBack(): void
    {
        $this->seedDataset();
        $m = $this->enrollmentIds;
        $runner = new LegacyDailyOrderRunner($this->labels);
        $before = $this->callRunner($runner, 'enrollmentRows');

        $transactions = new stdClass();
        $transactions->outcome = 'not_started';
        $refusing = new class () extends EnrollmentOrderRepository {
            public int $writes = 0;

            public function updateDailyOrder(int $enrollmentId, int $position): bool
            {
                if (++$this->writes === 2) {
                    return false;
                }

                return parent::updateDailyOrder($enrollmentId, $position);
            }
        };
        $service = new ReorderEnrollmentsService($refusing, $this->savepointTransactions($transactions));

        try {
            $service->handle(ReorderEnrollmentsInput::fromArray(ReorderEnrollmentsInput::EXPLICIT, [$m['m4'], $m['m1'], $m['m3']]), $this->user());
            self::fail('A gravacao recusada precisa falhar o lote.');
        } catch (BusinessRuleException) {
            self::assertSame('rolled_back', $transactions->outcome);
        }

        self::assertSame($before, $this->callRunner($runner, 'enrollmentRows'), 'Nenhuma posicao do lote fica gravada.');
    }

    public function testTheContainerResolvesTheService(): void
    {
        self::assertInstanceOf(ReorderEnrollmentsService::class, ContainerFactory::create()->get(ReorderEnrollmentsService::class));
    }

    /**
     * @param array<string, mixed> $scenario
     *
     * @return array<string, mixed>
     */
    private function runScenario(LegacyDailyOrderRunner $runner, array $scenario): array
    {
        /** @var string $action */
        $action = $scenario['action'];
        /** @var array<array-key, mixed> $post */
        $post = $scenario['post'];

        $db = Yii::app()->db;
        $db->createCommand('SAVEPOINT ' . self::SAVEPOINT)->execute();

        /** @var array<string, array<string, int|null>> $before */
        $before = $this->callRunner($runner, 'enrollmentRows');
        $originalPost = $_POST;
        $_POST = $post;

        $status = 200;
        $error = null;
        $response = null;
        $warnings = [];

        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return true;
            }
            $warnings[] = $message;

            return true;
        });

        try {
            $output = $this->action($action);
            /** @var list<array<string, mixed>> $decoded */
            $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
            $response = [];
            foreach ($decoded as $item) {
                $item['id'] = $this->callRunner($runner, 'label', (int) $item['id']);
                ksort($item);
                $response[] = $item;
            }
        } catch (CHttpException $e) {
            $status = $e->statusCode;
            $error = $e->getMessage();
        } catch (Throwable $e) {
            throw new RuntimeException(sprintf('Cenario %s: %s', (string) $scenario['key'], $e->getMessage()), 0, $e);
        } finally {
            restore_error_handler();
            $_POST = $originalPost;
        }

        /** @var array<string, array<string, int|null>> $after */
        $after = $this->callRunner($runner, 'enrollmentRows');
        $db->createCommand('ROLLBACK TO SAVEPOINT ' . self::SAVEPOINT)->execute();
        $db->createCommand('RELEASE SAVEPOINT ' . self::SAVEPOINT)->execute();

        $changed = [];
        foreach ($after as $label => $row) {
            if ($row !== $before[$label]) {
                $changed[] = $label;
            }
        }

        return [
            'rule' => $scenario['rule'],
            'action' => $action,
            'result' => [
                'error' => $error,
                'response' => $response,
                'status' => $status,
                'warnings' => $warnings,
            ],
            'before' => $before,
            'after' => $after,
            'changed' => $changed,
        ];
    }

    /**
     * O que `reorderEnrollments` (as duas actions) faz em volta do service: le `list` do POST, chama o service e traduz as
     * excecoes; devolve o corpo da resposta (`json_encode($result->toArray())`).
     */
    private function action(string $action): string
    {
        $mode = match ($action) {
            'updatedailyorder' => ReorderEnrollmentsInput::ALPHABETICAL,
            'changeenrollments' => ReorderEnrollmentsInput::EXPLICIT,
            default => throw new RuntimeException('Action desconhecida: ' . $action),
        };

        $service = new ReorderEnrollmentsService(new EnrollmentOrderRepository(), $this->savepointTransactions(new stdClass()));
        try {
            $result = $service->handle(ReorderEnrollmentsInput::fromArray($mode, Yii::app()->request->getPost('list')), $this->user());
        } catch (NotFoundException) {
            throw new CHttpException(404, 'The requested page does not exist.');
        } catch (AccessDeniedException) {
            throw new CHttpException(403, 'Acesso negado.');
        } catch (ValidationFailedException) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        return json_encode($result->toArray(), JSON_THROW_ON_ERROR);
    }

    private function user(): UserContext
    {
        return new UserContext(0, false, Builder::SCHOOL_INEP_ID, Builder::SCHOOL_YEAR, ['admin'], []);
    }

    /**
     * Um `TransactionManager` sobre SAVEPOINT (a transacao do teste ja esta aberta e o MySQL nao aninha transacoes):
     * `RELEASE` quando o trabalho termina, `ROLLBACK TO` quando lanca (a excecao segue adiante). Grava o desfecho.
     */
    private function savepointTransactions(stdClass $state): TransactionManager
    {
        return new class (Yii::app()->db, $state, self::TRANSACTION_SAVEPOINT) implements TransactionManager {
            public function __construct(private readonly CDbConnection $db, private readonly stdClass $state, private readonly string $savepoint)
            {
            }

            public function transactional(callable $work): mixed
            {
                $this->state->outcome = 'open';
                $this->db->createCommand('SAVEPOINT ' . $this->savepoint)->execute();

                try {
                    $result = $work();
                } catch (Throwable $exception) {
                    $this->db->createCommand('ROLLBACK TO SAVEPOINT ' . $this->savepoint)->execute();
                    $this->db->createCommand('RELEASE SAVEPOINT ' . $this->savepoint)->execute();
                    $this->state->outcome = 'rolled_back';

                    throw $exception;
                }

                $this->db->createCommand('RELEASE SAVEPOINT ' . $this->savepoint)->execute();
                $this->state->outcome = 'committed';

                return $result;
            }
        };
    }

    private function callRunner(LegacyDailyOrderRunner $runner, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($runner, $method))->invoke($runner, ...$arguments);
    }

    /**
     * Os cenarios k e l do snapshot, com `newResult` de cada divergencia aceita por cima (chave a chave, no primeiro nivel).
     *
     * @return array<string, array<string, mixed>>
     */
    private function expectedWithAcceptedDivergences(): array
    {
        $expected = [];
        foreach ($this->readJson(self::SNAPSHOT) as $key => $scenario) {
            if (in_array(substr($key, 0, 1), self::LETTERS, true)) {
                /** @var array<string, mixed> $scenario */
                $expected[$key] = $scenario;
            }
        }

        $accepted = $this->readJson(self::DIVERGENCES)['divergences'] ?? [];
        self::assertIsArray($accepted);
        foreach ($accepted as $key => $divergence) {
            self::assertIsArray($divergence);
            self::assertTrue(array_key_exists($key, $expected), "A divergencia {$key} nao e de um cenario k ou l do snapshot.");
            $newResult = $divergence['newResult'] ?? null;
            self::assertIsArray($newResult);
            $expected[$key] = array_merge($expected[$key], $newResult);
        }
        ksort($expected);

        return $expected;
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $relativePath): array
    {
        $contents = file_get_contents(dirname(__DIR__, 4) . '/' . $relativePath);
        self::assertIsString($contents, 'Arquivo ausente: ' . $relativePath);
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue(is_array($decoded));

        /** @var array<string, mixed> $decoded */
        return $decoded;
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
    // Cenarios (copia do ClassroomBatchGoldenMasterTest: grupos k e l)
    // ------------------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    private function dailyOrderScenarios(): array
    {
        $m = $this->enrollmentIds;
        $s = [];

        // (k) actionUpdateDailyOrder.
        $s[] = $this->daily('k1-turma-toda-nomes-repetidos-e-acentuados', 'updatedailyorder', 'Turma 1 inteira', [$m['m1'], $m['m2'], $m['m3'], $m['m4'], $m['m5'], $m['m6']]);
        $s[] = $this->daily('k2-subconjunto-fora-de-ordem-e-id-repetido', 'updatedailyorder', 'Subconjunto fora de ordem com id repetido', [$m['m4'], $m['m1'], $m['m4'], $m['m3']]);
        $s[] = $this->daily('k3-lista-vazia', 'updatedailyorder', 'Lista vazia', []);
        $s[] = $this->daily('k4-lista-ausente', 'updatedailyorder', 'POST sem list', null);
        $s[] = $this->daily('k5-lista-escalar', 'updatedailyorder', 'list escalar', '5');
        $s[] = $this->daily('k6-item-nao-numerico', 'updatedailyorder', 'Item "1abc"', [$m['m1'], '1abc']);
        $s[] = $this->daily('k7-item-zero', 'updatedailyorder', 'Item 0', [$m['m1'], 0]);
        $s[] = $this->daily('k8-item-negativo', 'updatedailyorder', 'Item "-1"', [$m['m1'], '-1']);
        $s[] = $this->daily('k9-item-array', 'updatedailyorder', 'Item array', [$m['m1'], [1]]);
        $s[] = $this->daily('k10-matriculas-de-duas-turmas', 'updatedailyorder', 'Duas turmas', [$m['m1'], $m['m7']]);
        $s[] = $this->daily('k11-turma-de-outra-escola', 'updatedailyorder', 'Outra escola', [$m['m8']]);
        $s[] = $this->daily('k12-id-inexistente', 'updatedailyorder', 'Id inexistente', [$m['m1'], 999999999]);
        $s[] = $this->daily('k13-turma-da-sessao-e-de-outra-escola', 'updatedailyorder', 'Sessao e outra escola', [$m['m1'], $m['m8']]);
        $s[] = $this->daily('k14-acento-e-maiuscula', 'updatedailyorder', 'Ana, ana e Alvaro', [$m['m3'], $m['m2'], $m['m1']]);
        $s[] = $this->daily('k15-so-nomes-iguais', 'updatedailyorder', 'Dois Joao Silva', [$m['m5'], $m['m6']]);
        $s[] = $this->daily('k16-turma-de-um-aluno', 'updatedailyorder', 'Um aluno', [$m['m7']]);

        // (l) actionChangeEnrollments.
        $s[] = $this->daily('l1-ids-fora-de-ordem', 'changeenrollments', 'Turma inteira em ordem arbitraria', [$m['m4'], $m['m6'], $m['m2'], $m['m5'], $m['m1'], $m['m3']]);
        $s[] = $this->daily('l2-ids-repetidos', 'changeenrollments', 'Ids repetidos', [$m['m3'], $m['m1'], $m['m3'], $m['m2']]);
        $s[] = $this->daily('l3-ids-ausentes', 'changeenrollments', 'So 2 matriculas', [$m['m5'], $m['m2']]);
        $s[] = $this->daily('l4-lista-vazia', 'changeenrollments', 'Lista vazia', []);
        $s[] = $this->daily('l5-lista-ausente', 'changeenrollments', 'POST sem list', null);
        $s[] = $this->daily('l6-lista-escalar', 'changeenrollments', 'list escalar', '5');
        $s[] = $this->daily('l7-item-invalido', 'changeenrollments', 'Item "abc"', [$m['m1'], 'abc']);
        $s[] = $this->daily('l8-matriculas-de-duas-turmas', 'changeenrollments', 'Duas turmas', [$m['m2'], $m['m7']]);
        $s[] = $this->daily('l9-turma-de-outra-escola', 'changeenrollments', 'Outra escola', [$m['m8']]);
        $s[] = $this->daily('l10-id-inexistente', 'changeenrollments', 'Id inexistente', [999999999, $m['m1']]);
        $s[] = $this->daily('l11-uma-matricula', 'changeenrollments', 'Uma matricula', [$m['m3']]);

        return $s;
    }

    /**
     * @param array<int|string, mixed>|string|null $list `null` = POST sem `list`
     *
     * @return array<string, mixed>
     */
    private function daily(string $key, string $action, string $rule, array|string|null $list): array
    {
        return [
            'key' => $key,
            'rule' => $rule,
            'action' => $action,
            'post' => $list === null ? [] : ['list' => $list],
        ];
    }

    // ------------------------------------------------------------------
    // Dataset (copia do ClassroomBatchGoldenMasterTest, que e somente leitura)
    // ------------------------------------------------------------------

    /**
     * Duas escolas, tres turmas (t1 e t2 na escola da sessao, t3 na outra) e oito matriculas. Rotulos `mN-nome`: N segue a
     * ordem de criacao (= ordem dos ids), o que torna o desempate por id legivel.
     */
    private function seedDataset(): void
    {
        $builder = new Builder($this->db());
        $base = $builder->seedBase();
        $this->openSession($base['schoolInepId'], $base['userId'], $base['schoolYear']);
        $this->seedOtherSchool();

        $faker = FakerFactory::create(self::SEED);
        $stage = Builder::STAGE_EF_1_ANO;

        $this->classroomIds = [
            't1' => $builder->createClassroom('Turma GM Lote 1', $stage),
            't2' => $builder->createClassroom('Turma GM Lote 2', $stage),
            't3' => $builder->createClassroom('Turma GM Lote 3 Outra Escola', $stage, ['school_inep_fk' => self::OTHER_SCHOOL_INEP_ID]),
        ];

        //                                        classe  nome            adm cur stage status pub resp bus reenr ordem
        $this->enroll($faker, 'm1', 't1', 'Ana', 'ana-maiuscula', 1, 0, 14, 1, 0, null, null, 0, 3);
        $this->enroll($faker, 'm2', 't1', 'ana', 'ana-minuscula', 0, 1, 15, 1, 1, 2, 1, 1, 1);
        $this->enroll($faker, 'm3', 't1', "\u{00C1}lvaro", 'alvaro-acento', 3, 2, 16, 2, 0, null, null, null, 6);
        $this->enroll($faker, 'm4', 't1', 'Zeca', 'zeca', 4, 1, 14, 3, 1, 2, 1, 1, null);
        $this->enroll($faker, 'm5', 't1', "Jo\u{00E3}o Silva", 'joao-silva-a', 1, 0, 2, 1, 0, null, null, 0, 2);
        $this->enroll($faker, 'm6', 't1', "Jo\u{00E3}o Silva", 'joao-silva-b', null, null, 1, 4, 1, 2, 1, 1, 5);
        $this->enroll($faker, 'm7', 't2', 'Beto', 'beto', 1, 0, 14, 1, 0, null, null, 0, 1);
        $this->enroll($faker, 'm8', 't3', 'Carla', 'carla', 1, 1, 14, 1, 1, 2, 1, 1, 1, self::OTHER_SCHOOL_INEP_ID);
    }

    /** A outra escola da rede, para a turma "de outra escola". */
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

    private function enroll(
        Generator $faker,
        string $short,
        string $classroom,
        string $name,
        string $slug,
        ?int $admissionType,
        ?int $currentStageSituation,
        int $stageId,
        int $status,
        int $publicTransport,
        ?int $transportResponsible,
        ?int $vehicleBus,
        ?int $reenrollment,
        ?int $dailyOrder,
        string $schoolInepId = Builder::SCHOOL_INEP_ID
    ): void {
        $this->studentSequence++;
        $nationId = (int) ($this->db()->createCommand('SELECT id FROM edcenso_nation WHERE id = 76')->queryScalar()
            ?: $this->db()->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar());

        $birthday = sprintf('%02d/%02d/%d', $faker->numberBetween(1, 28), $faker->numberBetween(1, 12), $faker->numberBetween(2012, 2018));

        $this->db()->createCommand()->insert('student_identification', [
            'school_inep_id_fk' => $schoolInepId,
            'name' => $name,
            'birthday' => $birthday,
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
            'school_inep_id_fk' => $schoolInepId,
            'student_fk' => $studentId,
            'classroom_fk' => $this->classroomIds[$classroom],
            'edcenso_stage_vs_modality_fk' => $stageId,
            'admission_type' => $admissionType,
            'current_stage_situation' => $currentStageSituation,
            'status' => $status,
            'public_transport' => $publicTransport,
            'transport_responsable_government' => $transportResponsible,
            'vehicle_type_bus' => $vehicleBus,
            'reenrollment' => $reenrollment,
            'daily_order' => $dailyOrder,
        ]);
        $enrollmentId = (int) $this->db()->getLastInsertID();

        $this->labels[$enrollmentId] = $short . '-' . $slug;
        $this->enrollmentIds[$short] = $enrollmentId;
    }
}
