<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\GoldenMaster;

use CApplicationComponent;
use Faker\Generator;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;
use Tag\Tests\Support\Builders\FakerFactory;
use Yii;

use function array_keys;
use function count;
use function preg_match;
use function sprintf;
use function substr;

/**
 * Golden master de `actionDelete` do modulo `classroom` (R4-CLASSROOM-07).
 *
 * Grava e verifica o comportamento ATUAL da exclusao de turma (depois do SEC-3: `postOnly` e controle de acesso ficam
 * nos filtros do controller, fora da action; a escola da sessao vem de `loadClassroomOfSession`), inclusive o que parece
 * defeito: a turma com regra de nota (todas as turmas criadas pelo formulario) nao e excluida porque a action nao apaga
 * `classroom_vs_grade_rules` e a FK nao tem cascata, e a mensagem crua do MySQL vai para o usuario; os registros de AEE
 * somem sem aviso e sem log.
 *
 * Os dados sao sinteticos (semente fixa 20260404) e isolados na transacao do `IntegrationTestCase`; a transacao da
 * action vira um savepoint (ver `LegacyDeleteClassroomRunner`). O snapshot nao tem ids do banco nem timestamps.
 * Regravar exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 *
 * Ambiente: o MySQL de teste roda com `sql_mode=''` (como o CI) e o schema de `tests/_data/schema.sql`.
 */
final class ClassroomDeleteGoldenMasterTest extends ClassroomGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/classroom-golden-master/delete.snapshot.json';

    private const int SEED = 20260404;

    private const string OTHER_SCHOOL_INEP_ID = '99000003';

    /** Os sete cenarios do card, pela letra (prefixo da chave no snapshot). */
    private const array EXPECTED_SCENARIO_LETTERS = ['a', 'b', 'c', 'd', 'e', 'f', 'g'];

    /** @var array<string, array<int, string>> */
    private array $labels = [];

    /** @var array<string, int> */
    private array $instructorIds = [];

    private int $studentSequence = 0;

    private object $authManager;

    protected function setUp(): void
    {
        parent::setUp();

        // `TagModel::delete()` consulta o papel `reader` no authManager (o `save()` so consulta fora do guest).
        // Dubla o authManager para que o papel seja decidido pelo cenario e nao por arquivo de ambiente.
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

    public function testLegacyDeleteClassroomMatchesGoldenMasterSnapshot(): void
    {
        $scenarios = $this->buildScenarios();

        $runner = new LegacyDeleteClassroomRunner(
            Builder::SCHOOL_INEP_ID,
            $this->labels,
            function (bool $reader): void {
                $this->authManager->reader = $reader;
            }
        );
        $actual = $runner->runAll($scenarios);

        $letters = [];
        foreach (array_keys($actual) as $key) {
            $letters[substr($key, 0, 1)] = true;
            self::assertSame(1, preg_match('/^[a-g]\d?-[a-z0-9-]+$/', $key), 'Chave de cenario fora do padrao: ' . $key);
        }
        self::assertSame(self::EXPECTED_SCENARIO_LETTERS, array_keys($letters), 'Os sete cenarios (a a g) precisam estar no snapshot.');
        self::assertCount(count($scenarios), $actual, 'Cada cenario precisa ter uma chave propria.');

        $this->assertMatchesSnapshot(
            self::SNAPSHOT_RELATIVE_PATH,
            $actual,
            'Divergencia no golden master de excluir turma! Nao regrave o snapshot sem aprovacao humana no card.'
        );
    }

    // ------------------------------------------------------------------
    // Comportamento ESPERADO dos defeitos achados (o snapshot acima mantem o comportamento atual).
    // Nao corrigimos: so registramos, com a issue sugerida, para o card que corrigir.
    // ------------------------------------------------------------------

    public function testDeleteShouldRemoveClassroomThatHasGradeRules(): void
    {
        // Cenario (a2): toda turma criada pelo formulario tem linha em classroom_vs_grade_rules (actionCreate grava), a
        // action nao a apaga e a FK `classroom_vs_grade_rules_fk_classroom` nao tem ON DELETE CASCADE. O `delete()` estoura
        // CDbException, a transacao desfaz e o usuario ve a mensagem crua do MySQL. Na pratica so se exclui turma sem
        // regra de nota. O mesmo vale para outras tabelas filhas sem cascata (aulas, frequencia, diario).
        // Esperado: apagar os vinculos de regra de nota (e tratar os demais filhos) na mesma transacao.
        $this->markTestIncomplete('Bug: issue sugerida "classroom: excluir turma com regra de nota falha por FK (classroom_vs_grade_rules sem cascata) e a action nao apaga o vinculo".');
    }

    public function testDeleteShouldNotExposeDatabaseErrorToUser(): void
    {
        // Cenario (a2): o catch devolve `$e->getMessage()` de qualquer Exception; quando vem do banco, o JSON traz
        // "CDbCommand failed to execute the SQL statement: SQLSTATE[23000]..." com nomes de tabela, constraint e SQL.
        // Esperado: mensagem amigavel ao usuario e o detalhe so no log.
        $this->markTestIncomplete('Bug: issue sugerida "classroom: excluir turma devolve a mensagem crua da excecao de banco no JSON (vaza tabela, constraint e SQL)".');
    }

    public function testDeleteShouldWarnAndLogWhenAeeRecordsAreRemoved(): void
    {
        // Cenarios (e1) e (e2): `StudentAeeRecord::deleteAllByAttributes` apaga os registros de AEE (historico
        // pedagogico) sem avisar o usuario e sem gravar log; so a turma ganha o log `D`.
        // Esperado: confirmar com o usuario (ou bloquear) e registrar o log da remocao de cada registro de AEE.
        $this->markTestIncomplete('Bug: issue sugerida "classroom: excluir turma apaga registros de AEE sem aviso e sem log".');
    }

    public function testDeleteShouldReportAllBlockersAtOnce(): void
    {
        // Cenario (d): com matriculas E professores so a mensagem das matriculas sai (a segunda checagem nunca roda), e
        // o usuario so descobre os professores depois de remover os alunos.
        // Esperado: listar todos os impedimentos na mesma resposta.
        $this->markTestIncomplete('Bug: issue sugerida "classroom: excluir turma com alunos e professores informa so o primeiro impedimento".');
    }

    // ------------------------------------------------------------------
    // Dataset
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

        // (a1) sem matriculas e sem professores: exclui e grava o log D.
        $id = $builder->createClassroom('Turma GM Exclusao A1', $stage);
        $scenarios[] = $this->scenario('a1-sem-matriculas-e-sem-professores', 'Sem matriculas e sem professores: exclui a turma e grava o log D; transacao confirmada', $id);

        // (a2) com regra de nota (o caso comum): a FK sem cascata barra o delete().
        $id = $builder->createClassroom('Turma GM Exclusao A2', $stage);
        $this->gradeRuleLink($id, $rule1);
        $scenarios[] = $this->scenario('a2-com-regra-de-nota', 'Turma com regra de nota (como toda turma criada pelo formulario): a FK sem cascata barra o delete(); erro de banco vai cru no JSON, transacao desfeita, sem log', $id);

        // (b1) com matricula ativa.
        $id = $builder->createClassroom('Turma GM Exclusao B1', $stage);
        $this->enroll($faker, $id, $stage, 1, 1);
        $scenarios[] = $this->scenario('b1-com-matricula-ativa', 'Com matricula ativa: "existem alunos matriculados", transacao desfeita, nada muda', $id);

        // (b2) so com matricula de aluno transferido: a checagem conta qualquer matricula, qualquer status.
        $id = $builder->createClassroom('Turma GM Exclusao B2', $stage);
        $this->enroll($faker, $id, $stage, 1, 2);
        $scenarios[] = $this->scenario('b2-com-matricula-nao-ativa', 'So com matricula de status 2 (nao ativa): a checagem conta qualquer status e barra do mesmo jeito', $id);

        // (c) com professores e sem matriculas.
        $id = $builder->createClassroom('Turma GM Exclusao C', $stage);
        $this->link($id, $a, 1, 1, 1);
        $this->link($id, $b, 1, 2, 0);
        $scenarios[] = $this->scenario('c-com-professores', 'Com professores vinculados e sem matriculas: "turma com professores vinculados", transacao desfeita', $id);

        // (d) com matriculas e professores: vale a mensagem das matriculas.
        $id = $builder->createClassroom('Turma GM Exclusao D', $stage);
        $this->enroll($faker, $id, $stage, 1, 1);
        $this->link($id, $a, 1, 1, 1);
        $scenarios[] = $this->scenario('d-com-matriculas-e-professores', 'Com matriculas e professores: vale a mensagem das matriculas (a dos professores nunca e avaliada)', $id);

        // (e1) com registros de AEE e sem matriculas: os registros somem junto.
        $id = $builder->createClassroom('Turma GM Exclusao E1', $stage);
        $this->aee($faker, $id, $a, 'Necessidade E1 aluno 1', 'Caracterizacao E1 aluno 1');
        $this->aee($faker, $id, $b, 'Necessidade E1 aluno 2', 'Caracterizacao E1 aluno 2');
        $scenarios[] = $this->scenario('e1-com-registros-de-aee', 'Com 2 registros de AEE e sem matriculas: os registros de AEE sao apagados junto, so a turma ganha o log D', $id);

        // (e2) AEE de outra turma da mesma escola fica intacto.
        $id = $builder->createClassroom('Turma GM Exclusao E2', $stage);
        $sibling = $builder->createClassroom('Turma GM Exclusao E2 Irma', $stage);
        $this->aee($faker, $id, $a, 'Necessidade E2 alvo', 'Caracterizacao E2 alvo');
        $this->aee($faker, $sibling, $a, 'Necessidade E2 irma', 'Caracterizacao E2 irma');
        $scenario = $this->scenario('e2-aee-de-outra-turma-preservado', 'Registros de AEE de outra turma da mesma escola nao sao tocados', $id);
        $scenario['siblingClassroomId'] = $sibling;
        $scenarios[] = $scenario;

        // (f) falha do delete(): usuario com papel `reader` (TagModel::delete devolve false) depois dos registros de AEE
        // ja apagados: a transacao desfaz e os registros voltam.
        $id = $builder->createClassroom('Turma GM Exclusao F', $stage);
        $this->aee($faker, $id, $a, 'Necessidade F', 'Caracterizacao F');
        $scenario = $this->scenario('f-falha-no-delete', 'delete() falso (usuario com papel reader): "Falha ao excluir a turma.", flash de erro, registros de AEE ja apagados voltam pelo rollback, sem log', $id);
        $scenario['reader'] = true;
        $scenarios[] = $scenario;

        // (g1) turma de outra escola: 404 do loadClassroomOfSession, nada muda.
        $otherId = $builder->createClassroom('Turma GM Exclusao G1 Outra Escola', $stage, ['school_inep_fk' => self::OTHER_SCHOOL_INEP_ID]);
        $scenarios[] = $this->scenario('g1-turma-de-outra-escola', 'Turma de outra escola: 404 (nao revela que existe), sem transacao, nada muda', $otherId);

        // (g2) id malformado: 400 antes de qualquer consulta.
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

    /** A outra escola da rede, so para o cenario "turma de outra escola". */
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
