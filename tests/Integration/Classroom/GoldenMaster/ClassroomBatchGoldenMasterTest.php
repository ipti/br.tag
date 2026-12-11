<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\GoldenMaster;

use Faker\Generator;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;
use Tag\Tests\Support\Builders\FakerFactory;

use function array_keys;
use function count;
use function ksort;
use function preg_match;
use function sprintf;
use function substr;

/**
 * Golden master dos lotes de matricula e da ordem diaria do modulo `classroom` (R4-CLASSROOM-08).
 *
 * Grava e verifica o comportamento ATUAL (depois do SEC-4) de `actionBatchupdate`, `actionBatchUpdateTotal`,
 * `actionBatchUpdateTransport`, `actionBatchupdatEnrollment`, `actionUpdateDailyOrder` e `actionChangeEnrollments`:
 * as colunas gravadas em `student_enrollment` por matricula, o status HTTP (200, 400, 403 ou 404), o JSON devolvido e a
 * lista que cada tela mostra. Inclui o que parece defeito (nomes iguais com a mesma posicao, ordem de bytes com
 * acento, transporte desmarcado atribuindo texto vazio, gravacao em laco sem transacao).
 *
 * Dados sinteticos (semente fixa 20260405) isolados na transacao do `IntegrationTestCase`; cada cenario roda dentro de
 * um SAVEPOINT desfeito (os runners). O snapshot nao tem ids do banco nem timestamps.
 * Regravar exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 *
 * Ambiente: o MySQL de teste roda com `sql_mode=''` (como o CI) e o schema de `tests/_data/schema.sql`.
 */
final class ClassroomBatchGoldenMasterTest extends ClassroomGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/classroom-golden-master/batches.snapshot.json';

    private const int SEED = 20260405;

    private const string OTHER_SCHOOL_INEP_ID = '99000003';

    /** Grupos de cenarios (letra do prefixo da chave no snapshot). */
    private const array EXPECTED_SCENARIO_LETTERS = ['a', 'b', 'c', 'd', 'e', 'k', 'l', 'z'];

    /** @var array<int, string> id da matricula => rotulo */
    private array $labels = [];

    /** @var array<string, int> rotulo curto (m1..m8) => id da matricula */
    private array $enrollmentIds = [];

    /** @var array<string, int> t1, t2 (escola da sessao) e t3 (outra escola) => id da turma */
    private array $classroomIds = [];

    private int $studentSequence = 0;

    public function testLegacyBatchesAndDailyOrderMatchGoldenMasterSnapshot(): void
    {
        $this->seedDataset();

        $batch = new LegacyBatchEnrollmentsRunner($this->labels);
        $daily = new LegacyDailyOrderRunner($this->labels);

        $batchScenarios = $this->batchScenarios();
        $dailyScenarios = $this->dailyOrderScenarios();

        $actual = $batch->runAll($batchScenarios) + $daily->runAll($dailyScenarios);
        ksort($actual);

        $letters = [];
        foreach (array_keys($actual) as $key) {
            $letters[substr($key, 0, 1)] = true;
            self::assertSame(1, preg_match('/^[a-z]\d{1,2}-[a-z0-9-]+$/', $key), 'Chave de cenario fora do padrao: ' . $key);
        }
        ksort($letters);
        self::assertSame(self::EXPECTED_SCENARIO_LETTERS, array_keys($letters), 'Os grupos de cenarios (a, b, c, d, e, k, l e z) precisam estar no snapshot.');
        self::assertCount(count($batchScenarios) + count($dailyScenarios), $actual, 'Cada cenario precisa ter uma chave propria.');

        $this->assertMatchesSnapshot(
            self::SNAPSHOT_RELATIVE_PATH,
            $actual,
            'Divergencia no golden master dos lotes de matricula e da ordem diaria! Nao regrave o snapshot sem aprovacao humana no card.'
        );
    }

    // ------------------------------------------------------------------
    // Comportamento ESPERADO dos defeitos achados (o snapshot acima mantem o comportamento atual).
    // Nao corrigimos: so registramos, com a issue sugerida, para o card que corrigir.
    // ------------------------------------------------------------------

    public function testDailyOrderShouldGiveDistinctPositionsToEqualNames(): void
    {
        // Cenarios (k1) e (k15): `array_search` devolve a PRIMEIRA posicao do nome, entao dois alunos de mesmo nome
        // recebem o mesmo daily_order (ex.: dois "Joao Silva" ficam ambos com 2) e a posicao seguinte e pulada.
        // Esperado: posicoes distintas e consecutivas (desempate decidido pelo produto, por exemplo por id).
        $this->markTestIncomplete('Bug: issue sugerida "classroom: ordem diaria (updateDailyOrder) da a mesma posicao a alunos com nome igual e pula a seguinte".');
    }

    public function testDailyOrderShouldSortNamesRespectingAccentsAndCase(): void
    {
        // Cenarios (k1) e (k14): `sort()` compara bytes: "Zeca" vem antes de "ana" (maiuscula antes de minuscula) e
        // "Alvaro" com acento ("Á" = 0xC3 0x81) vai depois de todos os nomes sem acento. A tela de lote ordena pelo
        // MySQL (collation case e accent insensitive), entao as duas ordens divergem.
        // Esperado: ordenar como a collation do banco ou com `Collator` pt_BR.
        $this->markTestIncomplete('Bug: issue sugerida "classroom: ordem diaria ordena nomes por bytes (acento e maiuscula fora do lugar) e diverge da ordem das telas".');
    }

    public function testBatchesShouldBeAllOrNothingAtWriteTime(): void
    {
        // O SEC-4 valida tudo antes de gravar, mas as quatro actions de lote e as de ordem diaria chamam `update()` /
        // `save()` em laco, sem transacao: se uma gravacao falhar no meio (conexao, deadlock, trigger), o lote fica pela
        // metade, e `save()` na ordem diaria nem tem o resultado verificado (o JSON devolve a posicao calculada mesmo
        // se a gravacao falhar).
        // Esperado: uma transacao em volta do laco e erro propagado.
        $this->markTestIncomplete('Bug: issue sugerida "classroom: lotes de matricula e ordem diaria gravam em laco sem transacao e ignoram falha de save()".');
    }

    public function testTransportUncheckedShouldWriteExplicitNullInsteadOfEmptyText(): void
    {
        // Cenarios (c2) e (c3): transporte desmarcado ATRIBUI '' a transport_responsable_government e vehicle_type_bus
        // (colunas numericas e anulaveis). O banco acaba com NULL porque o typecast do Yii (CDbColumnSchema) troca ''
        // por null em coluna anulavel; o snapshot grava esse resultado. O defeito e so de intencao: a action depende de
        // um efeito colateral do framework e o objeto em memoria fica com texto vazio ate o `update()`.
        // Esperado: atribuir `null` explicitamente (o service do card 14 deve manter NULL no banco).
        $this->markTestIncomplete('Bug (baixa gravidade): issue sugerida "classroom: lote de transporte desmarcado atribui texto vazio em vez de null e depende do typecast do Yii".');
    }

    // ------------------------------------------------------------------
    // Cenarios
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
     * @return list<array<string, mixed>>
     */
    private function dailyOrderScenarios(): array
    {
        $m = $this->enrollmentIds;
        $s = [];

        // (k) actionUpdateDailyOrder: ordena os NOMES por bytes e da a posicao do nome (primeira ocorrencia).
        $s[] = $this->daily('k1-turma-toda-nomes-repetidos-e-acentuados', 'updatedailyorder', 'Turma 1 inteira (Ana, ana, Alvaro com acento, Zeca, dois Joao Silva): ordem de bytes (maiuscula antes de minuscula, acento por ultimo); os dois Joao Silva recebem a MESMA posicao e a posicao seguinte e pulada', [$m['m1'], $m['m2'], $m['m3'], $m['m4'], $m['m5'], $m['m6']]);
        $s[] = $this->daily('k2-subconjunto-fora-de-ordem-e-id-repetido', 'updatedailyorder', 'Subconjunto com ids fora de ordem e um id repetido: o repetido conta uma vez, so os postados sao gravados', [$m['m4'], $m['m1'], $m['m4'], $m['m3']]);
        $s[] = $this->daily('k3-lista-vazia', 'updatedailyorder', 'Lista vazia (array vazio): 200 com JSON [], nada gravado', []);
        $s[] = $this->daily('k4-lista-ausente', 'updatedailyorder', 'POST sem list: 400', null);
        $s[] = $this->daily('k5-lista-escalar', 'updatedailyorder', 'list escalar (nao array): 400', '5');
        $s[] = $this->daily('k6-item-nao-numerico', 'updatedailyorder', 'Item "1abc" na lista: 400', [$m['m1'], '1abc']);
        $s[] = $this->daily('k7-item-zero', 'updatedailyorder', 'Item 0 na lista: 400', [$m['m1'], 0]);
        $s[] = $this->daily('k8-item-negativo', 'updatedailyorder', 'Item "-1" na lista: 400', [$m['m1'], '-1']);
        $s[] = $this->daily('k9-item-array', 'updatedailyorder', 'Item array dentro da lista: 400', [$m['m1'], [1]]);
        $s[] = $this->daily('k10-matriculas-de-duas-turmas', 'updatedailyorder', 'Matricula da turma 1 e da turma 2 (mesma escola): 403, nada gravado', [$m['m1'], $m['m7']]);
        $s[] = $this->daily('k11-turma-de-outra-escola', 'updatedailyorder', 'Matricula de turma de OUTRA escola: 404 (loadClassroomOfSession), nada gravado', [$m['m8']]);
        $s[] = $this->daily('k12-id-inexistente', 'updatedailyorder', 'Id inexistente depois de uma matricula valida: 404, nada gravado', [$m['m1'], 999999999]);
        $s[] = $this->daily('k13-turma-da-sessao-e-de-outra-escola', 'updatedailyorder', 'Matricula da turma 1 e de turma de outra escola: 403 (mais de uma turma), nada gravado', [$m['m1'], $m['m8']]);
        $s[] = $this->daily('k14-acento-e-maiuscula', 'updatedailyorder', 'So Ana, ana e Alvaro com acento: "Ana" 1, "ana" 2, "Alvaro" 3 (a tela de lote mostraria Alvaro, Ana, ana)', [$m['m3'], $m['m2'], $m['m1']]);
        $s[] = $this->daily('k15-so-nomes-iguais', 'updatedailyorder', 'So os dois Joao Silva: ambos recebem daily_order 1', [$m['m5'], $m['m6']]);
        $s[] = $this->daily('k16-turma-de-um-aluno', 'updatedailyorder', 'Turma 2 com um aluno: daily_order 1', [$m['m7']]);

        // (l) actionChangeEnrollments: daily_order = posicao na lista postada.
        $s[] = $this->daily('l1-ids-fora-de-ordem', 'changeenrollments', 'Turma 1 inteira em ordem arbitraria: daily_order = posicao na lista; o JSON sai na ordem da lista', [$m['m4'], $m['m6'], $m['m2'], $m['m5'], $m['m1'], $m['m3']]);
        $s[] = $this->daily('l2-ids-repetidos', 'changeenrollments', 'Ids repetidos: vale a primeira posicao de cada id; o repetido conta uma vez', [$m['m3'], $m['m1'], $m['m3'], $m['m2']]);
        $s[] = $this->daily('l3-ids-ausentes', 'changeenrollments', 'So 2 das 6 matriculas na lista: as demais mantem o daily_order', [$m['m5'], $m['m2']]);
        $s[] = $this->daily('l4-lista-vazia', 'changeenrollments', 'Lista vazia: 200 com JSON [], nada gravado', []);
        $s[] = $this->daily('l5-lista-ausente', 'changeenrollments', 'POST sem list: 400', null);
        $s[] = $this->daily('l6-lista-escalar', 'changeenrollments', 'list escalar: 400', '5');
        $s[] = $this->daily('l7-item-invalido', 'changeenrollments', 'Item "abc": 400', [$m['m1'], 'abc']);
        $s[] = $this->daily('l8-matriculas-de-duas-turmas', 'changeenrollments', 'Matriculas de duas turmas da mesma escola: 403, nada gravado', [$m['m2'], $m['m7']]);
        $s[] = $this->daily('l9-turma-de-outra-escola', 'changeenrollments', 'Matricula de turma de OUTRA escola: 404', [$m['m8']]);
        $s[] = $this->daily('l10-id-inexistente', 'changeenrollments', 'Id inexistente: 404, nada gravado', [999999999, $m['m1']]);
        $s[] = $this->daily('l11-uma-matricula', 'changeenrollments', 'Uma so matricula: daily_order 1', [$m['m3']]);

        // (z) sem cenario de lista aqui: as listas das telas ficam no grupo z dos lotes.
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

    /**
     * @param array<int|string, mixed>|string|null $list `null` = POST sem `list`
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
    // Dataset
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
