<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\GoldenMaster;

use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder;

use function array_keys;
use function count;
use function preg_match;
use function substr;

/**
 * Golden master de `actionCreate` do modulo `classroom` (R4-CLASSROOM-05).
 *
 * Grava e verifica o comportamento ATUAL da criacao de turma (depois do SEC-2: a escola vem da sessao e o JSON de
 * `disciplines`/`teachingData` e validado antes de gravar), inclusive o que parece defeito: nada roda em transacao,
 * o `->id` sobre `null` quando falta matriz curricular, o `assistance_type` nulo e o `setDisciplines` que roda antes
 * dos atributos (as discipline_* nunca ficam nulas na criacao).
 *
 * Os dados sao sinteticos (semente fixa) e isolados na transacao do `IntegrationTestCase`. O snapshot nao tem ids do
 * banco nem timestamps. Regravar exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 *
 * Ambiente: o MySQL de teste roda com `sql_mode=''` (como o CI). No cenario (e) o `assistance_type` nulo e omitido do
 * INSERT e a coluna NOT NULL cai no padrao implicito 0; em modo estrito a mesma entrada daria erro de banco.
 */
final class ClassroomCreateGoldenMasterTest extends ClassroomGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/classroom-golden-master/create.snapshot.json';

    /** Os nove cenarios do card, pela letra (prefixo da chave no snapshot). */
    private const array EXPECTED_SCENARIO_LETTERS = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'];

    public function testLegacyCreateClassroomMatchesGoldenMasterSnapshot(): void
    {
        $dataset = (new ClassroomGoldenMasterDatasetBuilder($this->db()))->buildCreateDataset();
        $this->openSession($dataset['schoolInepId'], $dataset['userId'], $dataset['schoolYear']);

        $runner = new LegacyCreateClassroomRunner($dataset['schoolInepId'], $dataset['labels']);
        $actual = $runner->runAll($dataset['scenarios']);

        $letters = [];
        foreach (array_keys($actual) as $key) {
            $letters[substr($key, 0, 1)] = true;
            self::assertSame(1, preg_match('/^[a-i]-[a-z0-9-]+$/', $key), 'Chave de cenario fora do padrao: ' . $key);
        }
        self::assertSame(self::EXPECTED_SCENARIO_LETTERS, array_keys($letters), 'Os nove cenarios (a a i) precisam estar no snapshot.');
        self::assertCount(count($dataset['scenarios']), $actual, 'Cada cenario precisa ter uma chave propria.');

        $this->assertMatchesSnapshot(
            self::SNAPSHOT_RELATIVE_PATH,
            $actual,
            'Divergencia no golden master de criar turma! Nao regrave o snapshot sem aprovacao humana no card.'
        );
    }
}
