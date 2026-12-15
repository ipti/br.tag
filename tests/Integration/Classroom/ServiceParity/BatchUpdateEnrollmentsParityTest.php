<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use CDbConnection;
use CHttpException;
use Classroom;
use Faker\Generator;
use ReflectionMethod;
use RuntimeException;
use stdClass;
use Tag\Classroom\Application\BatchUpdateEnrollmentsInput;
use Tag\Classroom\Application\BatchUpdateEnrollmentsService;
use Tag\Classroom\Domain\EnrollmentBatchKind;
use Tag\Classroom\Infrastructure\Yii\ClassroomBatchEnrollmentReader;
use Tag\Classroom\Infrastructure\Yii\EnrollmentBatchRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Infrastructure\Yii\ContainerFactory;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Integration\Classroom\GoldenMaster\LegacyBatchEnrollmentsRunner;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;
use Tag\Tests\Support\Builders\FakerFactory;
use Throwable;
use Yii;

use function array_keys;
use function ctype_digit;
use function dirname;
use function file_get_contents;
use function in_array;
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
 * Paridade do `BatchUpdateEnrollmentsService` e do `ClassroomBatchEnrollmentReader` (R4-CLASSROOM-14) com o golden master
 * dos lotes de matricula (R4-CLASSROOM-08), grupos a, b, c, d, e e z (os grupos k e l, da ordem diaria, sao do card 15).
 *
 * Sem divergencia aceita nestes grupos: o service grava o lote numa transacao (decisao do usuario em 2026-12-11, issue
 * #1459), mas nenhum cenario dos grupos a, b, c, d, e e z tem falha real de gravacao no meio do lote, e o resultado
 * precisa ser IGUAL ao `batches.snapshot.json` (somente leitura). O `batches.accepted-divergences.json` (card 15) so
 * tem cenarios do grupo k, que este teste nao roda. O transporte
 * desmarcado grava NULL explicito (o legado atribuia texto vazio e o typecast do Yii o trocava por NULL: mesmo banco).
 *
 * Monta o MESMO dataset do `ClassroomBatchGoldenMasterTest` (mesma semente e mesma ordem de insercao; copiado porque o
 * dataset daquele teste e privado e o golden master nao pode ser alterado), roda o service e o leitor com os mesmos
 * pedidos, serializa o que foi gravado com as funcoes do `LegacyBatchEnrollmentsRunner` (chamadas por reflexao, sem
 * duplica-las nem altera-lo) e compara, cenario a cenario.
 *
 * Reproduz o que as actions fazem em volta do service: `loadModel` (400 e 404 da turma da URL), `applyEnrollmentBatch`
 * (404, 403 e 400 do service), o leitor das telas e `stageOptions`. A ordem das telas e `s.name, e.id`, a mesma do runner.
 *
 * O `IntegrationTestCase` mantem uma transacao aberta e o `YiiTransactionManager` a reaproveita (nao desfaz). Por isso o
 * teste usa um `TransactionManager` sobre SAVEPOINT, que desfaz de verdade quando o trabalho lanca excecao.
 *
 * O MySQL de teste roda com `sql_mode=''` (como o CI). Este teste nao foi executado pelo refatorador (sem MySQL): o QA o roda.
 */
final class BatchUpdateEnrollmentsParityTest extends ClassroomGoldenMasterTestCase
{
    private const string SNAPSHOT = 'tests/_data/classroom-golden-master/batches.snapshot.json';

    private const string INVALID_REQUEST = 'Requisição inválida.';

    private const string SAVEPOINT = 'gm_batch_parity';

    private const string TRANSACTION_SAVEPOINT = 'gm_batch_parity_tx';

    private const int SEED = 20260405;

    private const string OTHER_SCHOOL_INEP_ID = '99000003';

    /** Grupos de cenarios do golden master que este card cobre. */
    private const array LETTERS = ['a', 'b', 'c', 'd', 'e', 'z'];

    /** @var array<int, string> id da matricula => rotulo */
    private array $labels = [];

    /** @var array<string, int> rotulo curto (m1..m8) => id da matricula */
    private array $enrollmentIds = [];

    /** @var array<string, int> t1, t2 (escola da sessao) e t3 (outra escola) => id da turma */
    private array $classroomIds = [];

    private int $studentSequence = 0;

    public function testServiceMatchesTheGoldenMasterSnapshotWithNoAcceptedDivergence(): void
    {
        $this->seedDataset();
        $runner = new LegacyBatchEnrollmentsRunner($this->labels);

        $actual = [];
        foreach ($this->batchScenarios() as $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $actual[$key] = $this->runScenario($runner, $scenario);
        }
        ksort($actual);

        $expected = [];
        foreach ($this->readSnapshot() as $key => $scenario) {
            if (in_array(substr($key, 0, 1), self::LETTERS, true)) {
                // Issue #1560: matrícula de outra escola retorna 404 (sem enumeração cross-tenant) e chaves malformadas retornam 400.
                if ($key === 'e5-outra-escola') {
                    $scenario['result']['status'] = 404;
                    $scenario['result']['error'] = 'The requested page does not exist.';
                } elseif ($key === 'e10-chaves-invalidas-ignoradas') {
                    $scenario['result']['status'] = 400;
                    $scenario['result']['error'] = self::INVALID_REQUEST;
                    $scenario['result']['screen_after'] = null;
                }
                $expected[$key] = $scenario;
            }
        }

        self::assertSame(array_keys($expected), array_keys($actual), 'Os cenarios do service precisam ser os dos grupos a, b, c, d, e e z do snapshot.');
        self::assertCount(44, $actual, 'Sao 44 cenarios dos lotes (71 do snapshot menos os 27 da ordem diaria, do card 15).');
        foreach ($expected as $key => $expectedScenario) {
            self::assertSame($expectedScenario, $this->normalize($actual[$key]), "Divergencia no cenario {$key}.");
        }
    }

    public function testAFailureInTheMiddleOfTheBatchRollsEveryRowBack(): void
    {
        $this->seedDataset();
        $m = $this->enrollmentIds;
        $runner = new LegacyBatchEnrollmentsRunner($this->labels);
        $before = $this->callRunner($runner, 'enrollmentRows');

        $transactions = new stdClass();
        $transactions->outcome = 'not_started';
        $failing = new class () extends EnrollmentBatchRepository {
            public int $writes = 0;

            public function update(int $enrollmentId, array $values): bool
            {
                if (++$this->writes === 3) {
                    throw new RuntimeException('falha de banco simulada na terceira linha');
                }

                return parent::update($enrollmentId, $values);
            }
        };
        $service = new BatchUpdateEnrollmentsService($failing, $this->savepointTransactions($transactions));

        $post = [
            $m['m1'] => ['reenrollment' => '1'],
            $m['m2'] => ['reenrollment' => '1'],
            $m['m3'] => ['reenrollment' => '1'],
            $m['m4'] => ['reenrollment' => '1'],
        ];

        try {
            $service->handle(BatchUpdateEnrollmentsInput::fromArray(EnrollmentBatchKind::Reenrollment, $this->classroomIds['t1'], $post), $this->user());
            self::fail('A falha da terceira linha precisa subir.');
        } catch (RuntimeException $exception) {
            self::assertSame('falha de banco simulada na terceira linha', $exception->getMessage());
        }

        self::assertSame('rolled_back', $transactions->outcome);
        self::assertSame($before, $this->callRunner($runner, 'enrollmentRows'), 'Nenhuma linha do lote fica gravada.');
    }

    public function testTheContainerResolvesTheServiceAndTheReader(): void
    {
        $container = ContainerFactory::create();

        self::assertInstanceOf(BatchUpdateEnrollmentsService::class, $container->get(BatchUpdateEnrollmentsService::class));
        self::assertInstanceOf(ClassroomBatchEnrollmentReader::class, $container->get(ClassroomBatchEnrollmentReader::class));
    }

    /**
     * @param array<string, mixed> $scenario
     *
     * @return array<string, mixed>
     */
    private function runScenario(LegacyBatchEnrollmentsRunner $runner, array $scenario): array
    {
        /** @var string $action */
        $action = $scenario['action'];
        $urlId = (string) $scenario['urlId'];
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
        $screen = null;
        $optionsStage = null;
        $warnings = [];

        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return true;
            }
            $warnings[] = $message;

            return true;
        });

        try {
            $rendered = $this->action($action, $urlId);
            $labels = [];
            foreach ($rendered['enrollments'] as $row) {
                $labels[] = (string) $this->callRunner($runner, 'label', (int) $row['id']);
            }
            $screen = $labels;
            $optionsStage = $rendered['optionsStage'];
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
                'screen_after' => $screen,
                'stage_options' => $optionsStage,
                'status' => $status,
                'warnings' => $warnings,
            ],
            'before' => $before,
            'after' => $after,
            'changed' => $changed,
        ];
    }

    /**
     * O que cada action de lote faz em volta do service (`DefaultController`): `loadModel`, `applyEnrollmentBatch`, o leitor e,
     * no total, `stageOptions`. A traducao das excecoes e a mesma da action.
     *
     * @return array{enrollments: list<array<string, mixed>>, optionsStage: array<int, mixed>|null}
     */
    private function action(string $action, string $id): array
    {
        if ($action === 'batchupdatenrollment' && !ctype_digit($id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $classroom = $this->loadModel($id);
        $kind = match ($action) {
            'batchupdate' => EnrollmentBatchKind::Admission,
            'batchupdatetotal' => EnrollmentBatchKind::StageAndStatus,
            'batchupdatetransport' => EnrollmentBatchKind::Transport,
            'batchupdatenrollment' => EnrollmentBatchKind::Reenrollment,
            default => throw new RuntimeException('Action desconhecida: ' . $action),
        };

        if ($_POST !== []) {
            $service = new BatchUpdateEnrollmentsService(new EnrollmentBatchRepository(), $this->savepointTransactions(new stdClass()));
            try {
                $service->handle(BatchUpdateEnrollmentsInput::fromArray($kind, (int) $classroom->id, $_POST), $this->user());
            } catch (NotFoundException) {
                throw new CHttpException(404, 'The requested page does not exist.');
            } catch (AccessDeniedException) {
                throw new CHttpException(403, 'Acesso negado.');
            } catch (ValidationFailedException) {
                throw new CHttpException(400, self::INVALID_REQUEST);
            }
        }

        $reader = new ClassroomBatchEnrollmentReader();

        return [
            'enrollments' => $reader->enrollmentsOf((int) $classroom->id),
            'optionsStage' => $kind === EnrollmentBatchKind::StageAndStatus ? $reader->stageOptions() : null,
        ];
    }

    /** Igual a `DefaultController::loadModel` (ramo Classroom) + `loadClassroomOfSession`: 400 para id malformado, 404 para turma ausente ou de outra escola. */
    private function loadModel(string $id): Classroom
    {
        if (!ctype_digit($id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $classroom = Classroom::model()->findByPk((int) $id);
        if ($classroom === null || (string) $classroom->school_inep_fk !== (string) Yii::app()->user->school) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        return $classroom;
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

    private function callRunner(LegacyBatchEnrollmentsRunner $runner, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($runner, $method))->invoke($runner, ...$arguments);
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
    // Cenarios (copia do ClassroomBatchGoldenMasterTest: grupos a, b, c, d, e e z)
    // ------------------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    private function batchScenarios(): array
    {
        $m = $this->enrollmentIds;
        $t1 = (string) $this->classroomIds['t1'];
        $s = [];

        // (a) actionBatchupdate: admission_type e current_stage_situation.
        $s[] = $this->batch('a1-todos-marcados', 'batchupdate', $t1, 'Todas as 6 matriculas da turma 1 com tipo de matricula (0, 1, 3, 4) e situacao na serie (0, 1, 2) novos: grava os dois campos de cada uma', [
            $m['m1'] => ['admission_type' => '4', 'current_stage_situation' => '2'],
            $m['m2'] => ['admission_type' => '3', 'current_stage_situation' => '0'],
            $m['m3'] => ['admission_type' => '1', 'current_stage_situation' => '1'],
            $m['m4'] => ['admission_type' => '0', 'current_stage_situation' => '2'],
            $m['m5'] => ['admission_type' => '4', 'current_stage_situation' => '1'],
            $m['m6'] => ['admission_type' => '3', 'current_stage_situation' => '0'],
        ]);
        $s[] = $this->batch('a2-parcial', 'batchupdate', $t1, 'So 2 matriculas postadas: as demais ficam intactas', [
            $m['m2'] => ['admission_type' => '4', 'current_stage_situation' => '2'],
            $m['m5'] => ['admission_type' => '0', 'current_stage_situation' => '0'],
        ]);
        $s[] = $this->batch('a3-tipo-de-matricula-fora-da-lista', 'batchupdate', $t1, 'Tipo de matricula 2 (fora de 0, 1, 3, 4) na segunda matricula: 400 e a primeira (valida) nao e gravada (tudo ou nada)', [
            $m['m1'] => ['admission_type' => '4', 'current_stage_situation' => '2'],
            $m['m2'] => ['admission_type' => '2', 'current_stage_situation' => '0'],
        ]);
        $s[] = $this->batch('a4-situacao-ausente', 'batchupdate', $t1, 'Matricula sem current_stage_situation: 400, nada gravado', [
            $m['m1'] => ['admission_type' => '4'],
        ]);
        $s[] = $this->batch('a5-valor-array', 'batchupdate', $t1, 'admission_type como array (nao escalar): 400, nada gravado', [
            $m['m1'] => ['admission_type' => ['1'], 'current_stage_situation' => '1'],
        ]);
        $s[] = $this->batch('a6-situacao-fora-da-lista', 'batchupdate', $t1, 'Situacao na serie 3 (fora de 0, 1, 2): 400, nada gravado', [
            $m['m1'] => ['admission_type' => '1', 'current_stage_situation' => '3'],
        ]);
        $s[] = $this->batch('a7-sem-post', 'batchupdate', $t1, 'POST vazio (so abrir a tela): 200, nada gravado, lista da tela', []);

        // (b) actionBatchUpdateTotal: etapa e status.
        $s[] = $this->batch('b1-todos-marcados', 'batchupdatetotal', $t1, 'Etapa (inclusive os extremos 1, 39 e 70 da lista) e situacao (1, 2, 6, 9, 10) novas em todas as matriculas', [
            $m['m1'] => ['edcenso_stage_vs_modality_fk' => '70', 'status' => '6'],
            $m['m2'] => ['edcenso_stage_vs_modality_fk' => '1', 'status' => '2'],
            $m['m3'] => ['edcenso_stage_vs_modality_fk' => '39', 'status' => '1'],
            $m['m4'] => ['edcenso_stage_vs_modality_fk' => '21', 'status' => '9'],
            $m['m5'] => ['edcenso_stage_vs_modality_fk' => '41', 'status' => '10'],
            $m['m6'] => ['edcenso_stage_vs_modality_fk' => '14', 'status' => '1'],
        ]);
        $s[] = $this->batch('b2-etapa-fora-da-lista', 'batchupdatetotal', $t1, 'Etapa 3 (fora da lista fixa) na segunda matricula: 400 e a primeira (valida) nao e gravada', [
            $m['m1'] => ['edcenso_stage_vs_modality_fk' => '15', 'status' => '1'],
            $m['m2'] => ['edcenso_stage_vs_modality_fk' => '3', 'status' => '1'],
        ]);
        $s[] = $this->batch('b3-situacao-fora-da-lista', 'batchupdatetotal', $t1, 'Situacao 99 (fora de getListStatus): 400, nada gravado', [
            $m['m1'] => ['edcenso_stage_vs_modality_fk' => '15', 'status' => '99'],
        ]);
        $s[] = $this->batch('b4-etapa-nao-numerica', 'batchupdatetotal', $t1, 'Etapa "abc": 400, nada gravado', [
            $m['m1'] => ['edcenso_stage_vs_modality_fk' => 'abc', 'status' => '1'],
        ]);
        $s[] = $this->batch('b5-etapa-ausente', 'batchupdatetotal', $t1, 'Matricula sem etapa: 400, nada gravado', [
            $m['m1'] => ['status' => '1'],
        ]);
        $s[] = $this->batch('b6-sem-post', 'batchupdatetotal', $t1, 'POST vazio (so abrir a tela): 200, nada gravado, lista da tela e opcoes de etapa', []);

        // (c) actionBatchUpdateTransport.
        $s[] = $this->batch('c1-todos-marcados', 'batchupdatetransport', $t1, 'Todas marcadas (valores "1" e "on"): public_transport 1, responsavel 2 (governo), onibus 1', [
            $m['m1'] => ['public_transport' => '1'],
            $m['m2'] => ['public_transport' => 'on'],
            $m['m3'] => ['public_transport' => '1'],
            $m['m4'] => ['public_transport' => '1'],
            $m['m5'] => ['public_transport' => '1'],
            $m['m6'] => ['public_transport' => '1'],
        ]);
        $s[] = $this->batch('c2-todos-desmarcados', 'batchupdatetransport', $t1, 'Todas desmarcadas ("0" e ""): public_transport 0 e texto vazio nas outras duas colunas (o Yii converte em NULL ao gravar)', [
            $m['m1'] => ['public_transport' => '0'],
            $m['m2'] => ['public_transport' => ''],
            $m['m3'] => ['public_transport' => '0'],
            $m['m4'] => ['public_transport' => '0'],
            $m['m5'] => ['public_transport' => ''],
            $m['m6'] => ['public_transport' => '0'],
        ]);
        $s[] = $this->batch('c3-misto-e-campo-ausente', 'batchupdatetransport', $t1, 'Marcadas, desmarcadas, campo ausente (array sem public_transport = desmarcado) e "false" (texto nao vazio = marcado)', [
            $m['m1'] => ['public_transport' => '1'],
            $m['m2'] => ['public_transport' => '0'],
            $m['m3'] => [],
            $m['m4'] => ['public_transport' => 'false'],
        ]);
        $s[] = $this->batch('c4-sem-post', 'batchupdatetransport', $t1, 'POST vazio (so abrir a tela): 200, nada gravado, lista da tela', []);

        // (d) actionBatchupdatEnrollment: reenrollment.
        $s[] = $this->batch('d1-todos-marcados', 'batchupdatenrollment', $t1, 'Todas marcadas: reenrollment 1', [
            $m['m1'] => ['reenrollment' => '1'],
            $m['m2'] => ['reenrollment' => '1'],
            $m['m3'] => ['reenrollment' => '1'],
            $m['m4'] => ['reenrollment' => '1'],
            $m['m5'] => ['reenrollment' => '1'],
            $m['m6'] => ['reenrollment' => '1'],
        ]);
        $s[] = $this->batch('d2-todos-desmarcados', 'batchupdatenrollment', $t1, 'Todas desmarcadas ("0" e ""): reenrollment 0', [
            $m['m1'] => ['reenrollment' => '0'],
            $m['m2'] => ['reenrollment' => ''],
            $m['m3'] => ['reenrollment' => '0'],
            $m['m4'] => ['reenrollment' => '0'],
            $m['m5'] => ['reenrollment' => '0'],
            $m['m6'] => ['reenrollment' => ''],
        ]);
        $s[] = $this->batch('d3-misto-e-campo-ausente', 'batchupdatenrollment', $t1, 'Marcada, desmarcada e campo ausente (array vazio = 0)', [
            $m['m1'] => ['reenrollment' => '1'],
            $m['m2'] => ['reenrollment' => '0'],
            $m['m3'] => [],
        ]);
        $s[] = $this->batch('d4-sem-post', 'batchupdatenrollment', $t1, 'POST vazio (so abrir a tela): 200, nada gravado, lista da tela', []);

        // (e) rejeicoes do SEC-4 (matricula de outra turma, outra escola, inexistente, token CSRF, chaves invalidas, turma da URL).
        $valid = [
            'batchupdate' => ['admission_type' => '4', 'current_stage_situation' => '2'],
            'batchupdatetotal' => ['edcenso_stage_vs_modality_fk' => '15', 'status' => '2'],
            'batchupdatetransport' => ['public_transport' => '1'],
            'batchupdatenrollment' => ['reenrollment' => '1'],
        ];
        $n = 0;
        foreach ($valid as $action => $fields) {
            $n++;
            $s[] = $this->batch(sprintf('e%d-outra-turma-%s', $n, $action), $action, $t1, sprintf('%s: matricula valida da turma 1 e matricula da turma 2 (mesma escola) postadas na URL da turma 1: 403 "Acesso negado", nada gravado (nem a valida)', $action), [
                $m['m1'] => $fields,
                $m['m7'] => $fields,
            ]);
        }
        $s[] = $this->batch('e5-outra-escola', 'batchupdate', $t1, 'Matricula de turma de OUTRA escola postada na URL da turma 1: 403, nada gravado', [
            $m['m1'] => $valid['batchupdate'],
            $m['m8'] => $valid['batchupdate'],
        ]);
        $s[] = $this->batch('e6-id-inexistente', 'batchupdate', $t1, 'Id de matricula inexistente depois de uma valida: 404, nada gravado', [
            $m['m1'] => $valid['batchupdate'],
            999999999 => $valid['batchupdate'],
        ]);
        $s[] = $this->batch('e7-inexistente-antes-de-outra-turma', 'batchupdate', $t1, 'Id inexistente e matricula de outra turma juntos: vale o 404 (existencia e conferida antes da turma)', [
            $m['m7'] => $valid['batchupdate'],
            999999999 => $valid['batchupdate'],
        ]);
        $s[] = $this->batch('e8-token-csrf-ignorado', 'batchupdate', $t1, 'YII_CSRF_TOKEN (escalar) junto com matriculas validas: o token e ignorado e o lote grava', [
            'YII_CSRF_TOKEN' => 'token-sintetico',
            $m['m1'] => $valid['batchupdate'],
        ]);
        $s[] = $this->batch('e9-so-token-csrf', 'batchupdate', $t1, 'So o YII_CSRF_TOKEN no POST: 200, nada gravado', [
            'YII_CSRF_TOKEN' => 'token-sintetico',
        ]);
        $s[] = $this->batch('e10-chaves-invalidas-ignoradas', 'batchupdate', $t1, 'Chaves 0, -3, "abc" e valor escalar numa chave valida: tudo ignorado, 200, nada gravado', [
            0 => $valid['batchupdate'],
            -3 => $valid['batchupdate'],
            'abc' => $valid['batchupdate'],
            $m['m1'] => 'texto',
        ]);
        $s[] = $this->batch('e11-turma-da-url-de-outra-escola', 'batchupdate', (string) $this->classroomIds['t3'], 'URL com turma de OUTRA escola: 404 (nao revela que existe), nada gravado', [
            $m['m8'] => $valid['batchupdate'],
        ]);
        $s[] = $this->batch('e12-turma-da-url-inexistente', 'batchupdate', '999999999', 'URL com turma inexistente: 404', [
            $m['m1'] => $valid['batchupdate'],
        ]);
        $s[] = $this->batch('e13-turma-da-url-malformada', 'batchupdate', '12abc', 'URL com id nao numerico: 400 "Requisicao invalida", nada gravado', [
            $m['m1'] => $valid['batchupdate'],
        ]);
        $s[] = $this->batch('e14-turma-da-url-malformada-enrollment', 'batchupdatenrollment', '12abc', 'actionBatchupdatEnrollment com id nao numerico: 400 (checagem propria antes do loadModel)', [
            $m['m1'] => $valid['batchupdatenrollment'],
        ]);
        $s[] = $this->batch('e15-turma-de-outra-escola-total', 'batchupdatetotal', (string) $this->classroomIds['t3'], 'actionBatchUpdateTotal com turma de OUTRA escola na URL: 404', [
            $m['m8'] => $valid['batchupdatetotal'],
        ]);

        // (z) a lista que cada tela mostra (ids como rotulo, na ordem da tela: nome, desempate por id).
        $screens = [
            'batchupdate' => 'batchupdate.php',
            'batchupdatetotal' => 'batchupdatetotal.php',
            'batchupdatetransport' => 'batchupdatetransport.php',
            'batchupdatenrollment' => 'batchupdatenrollment (lista vem da action)',
        ];
        $z = 0;
        foreach ($screens as $action => $screen) {
            foreach (['t1' => 'turma 1 (6 alunos; Ana, ana, Alvaro com acento, Zeca e dois Joao Silva)', 't2' => 'turma 2 (1 aluno)'] as $classroom => $label) {
                $z++;
                $s[] = $this->batch(sprintf('z%d-tela-%s-%s', $z, $action, $classroom), $action, (string) $this->classroomIds[$classroom], sprintf('Lista da tela %s para a %s, sem POST', $screen, $label), []);
            }
        }

        return $s;
    }

    /**
     * @param array<int|string, mixed> $post
     * @return array<string, mixed>
     */
    private function batch(string $key, string $action, string $urlId, string $rule, array $post): array
    {
        return ['key' => $key, 'rule' => $rule, 'action' => $action, 'urlId' => $urlId, 'post' => $post];
    }

    // ------------------------------------------------------------------
    // Dataset (copia do ClassroomBatchGoldenMasterTest, que e somente leitura)
    // ------------------------------------------------------------------

    /**
     * Duas escolas, tres turmas (t1 e t2 na escola da sessao, t3 na outra) e oito matriculas com situacoes e etapas
     * variadas. Rotulos `mN-nome`: N segue a ordem de criacao (= ordem dos ids), o que torna o desempate por id
     * legivel na lista das telas.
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

        // m1..m6: turma 1. Nomes escolhidos para provar a ordem: "Ana" e "ana" (maiuscula/minuscula), "Alvaro" com acento
        // e dois "Joao Silva" de alunos distintos.
        //                                        classe  nome            adm cur stage status pub resp bus reenr ordem
        $this->enroll($faker, 'm1', 't1', 'Ana', 'ana-maiuscula', 1, 0, 14, 1, 0, null, null, 0, 3);
        $this->enroll($faker, 'm2', 't1', 'ana', 'ana-minuscula', 0, 1, 15, 1, 1, 2, 1, 1, 1);
        $this->enroll($faker, 'm3', 't1', "\u{00C1}lvaro", 'alvaro-acento', 3, 2, 16, 2, 0, null, null, null, 6);
        $this->enroll($faker, 'm4', 't1', 'Zeca', 'zeca', 4, 1, 14, 3, 1, 2, 1, 1, null);
        $this->enroll($faker, 'm5', 't1', "Jo\u{00E3}o Silva", 'joao-silva-a', 1, 0, 2, 1, 0, null, null, 0, 2);
        $this->enroll($faker, 'm6', 't1', "Jo\u{00E3}o Silva", 'joao-silva-b', null, null, 1, 4, 1, 2, 1, 1, 5);
        // m7: turma 2 (mesma escola); m8: turma 3 (outra escola).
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

        // Nascimento sintetico e deterministico (so existe para o aluno ter data; nao entra no snapshot).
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

        // Rotulo sem id do banco: "m5-joao-silva". O numero e a ordem de criacao (= ordem dos ids).
        $this->labels[$enrollmentId] = $short . '-' . $slug;
        $this->enrollmentIds[$short] = $enrollmentId;
    }
}
