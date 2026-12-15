---
id: R5-GRADES-05
title: "grades (GM-1): golden master do lançamento por avaliação (saveGrades da rota default) e a base de teste dos fluxos"
release: R5
module: grades
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 8.5 (notas: sempre com uma pessoa) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Grades/GoldenMaster/Flows/GradesFlowsGoldenMasterTestCase.php
  - tests/Integration/Grades/GoldenMaster/Flows/SaveGradesGoldenMasterTest.php
  - tests/Integration/Grades/GoldenMaster/Flows/LegacySaveGradesRunner.php
  - tests/Support/Builders/GradesFlowsBaseDatasetBuilder.php
  - tests/Support/Builders/SaveGradesDatasetBuilder.php
  - tests/_data/grades-flows-golden-master/save-grades.snapshot.json
read_only:
  - app/modules/grades/controllers/DefaultController.php
  - app/modules/grades/controllers/EntryController.php
  - app/modules/grades/usecases/**
  - app/src/Grades/**
  - tests/Integration/Grades/GoldenMaster/GradesGoldenMasterTest.php
  - tests/Integration/Grades/GoldenMaster/LegacyGradesRunner.php
  - tests/Integration/Grades/GoldenMaster/README.md
  - tests/Support/Builders/GradesGoldenMasterDatasetBuilder.php
  - tests/Support/IntegrationTestCase.php
  - tests/_data/grades-golden-master/snapshot.json
  - tests/_data/schema.sql
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - phpunit.xml.dist
acceptance:
  - "composer test:integration -- --filter SaveGradesGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-05 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-05: grades (GM-1): golden master do lançamento por avaliação (saveGrades da rota default) e a base de teste dos fluxos

## Contexto
Primeiro card do pacote GM do [R5-GRADES](R5-GRADES.md), **depois** do SEC-1 (que passa a barrar matrículas e notas de outra turma). Cria a **base** que os golden masters 06 a 11 reaproveitam e caracteriza a gravação da tela "Notas" (`grades/default/grades`): `actionSaveGrades` (`app/modules/grades/controllers/DefaultController.php` ≈L490–505) e o método privado `saveGrades` (≈L507–576), seguido de `saveGradeResults` (≈L642–660, que roda `CalculateGradeResultsUsecase`).

**O que o golden master do R2 já cobre e este não repete** (`tests/Integration/Grades/GoldenMaster/`, `snapshot.json`): `actionCalculateFinalMedia`, `actionClassClosure`, `actionSaveGradesRelease`, o `saveGradeResults` chamado por eles e os cenários de cálculo (fórmulas, recuperação parcial e final, conceito). **Não cobre** a gravação por avaliação (`saveGrades`), a leitura (`getGrades`), o boletim (`saveGradesReportCard`), a rota `entry`, a estrutura nem o conceito.

O que `saveGrades` faz hoje (a gravar como está, inclusive o que parece defeito):
- Lê `students`, `discipline`, `classroom`, `stage` e `isConcept` do POST (`getPost`), conta as notas preenchidas antes (`Grade::countFilled`) e abre uma **transação**.
- Para cada nota: `Grade::findByPk($grade['id'])`; se não existe, cria com `enrollment_fk`, `discipline_fk` e `grade_unity_modality_fk`. Em modo nota, `grade = valor` ou **`0` se vazio** (≈L529); em modo conceito, `grade_concept_fk = concept` (≈L532). `isConcept` é truthy por **qualquer string não vazia exceto `'0'`**.
- Para cada recuperação parcial (`partialRecoveriesGrades`): mesma busca por id; nova sem modalidade; `grade = valor` ou **`null` se vazio** (≈L548: o vazio vira `0` nas notas e `null` nas recuperações).
- Chama `saveGradeResults($classroomId, $disciplineId, $stage)`, grava o lote em `Log::saveBatchAction` e confirma. `UndefinedRuleTypeException` vira `CHttpException(500, mensagem)` e qualquer outra `Exception` vira 500 "Erro inesperado ao salvar notas do aluno", **ambas com rollback**. O `save()` que falha só não loga: o laço segue (≈L534 e ≈L549), sem lançar.
- `echo json_encode(['valid' => true])` depois de `header('HTTP/1.1 200 OK')`.

Tabelas no esquema de teste: `grade`, `grade_results`, `grade_unity`, `grade_unity_modality`, `grade_partial_recovery`, `grade_rules`, `classroom_vs_grade_rules`, `log` e as do R2 existem em `tests/_data/schema.sql` (conferir no início).

**Pré-condição:** se o PR #1220 (bloqueio de lançamentos) for mesclado antes, `saveGrades` ganha `DiaryEntryLock::assertUnlocked` e o runner copia o controller **atual**; registre no Handoff.


O controller não é chamável em teste (`render`, `echo`, `CHttpException`). O padrão é o do R2-GRADES-01 (`tests/Integration/Grades/GoldenMaster/README.md`): um **runner** com a cópia literal e comentada da orquestração (sem `render` nem `echo`, devolvendo um array), o harness `mountMinimalWebHarness()` do `GradesGoldenMasterTest` (CWebApplication mínima com a `db` compartilhada, `user` com `school` e `year`, controller falso para o `TLog`), `SET SESSION big_tables = ON` no `setUp()` (a ordem de `GetGradeUnitiesByDisciplineUsecase` varia sem isso) e dados sintéticos com semente fixa. O snapshot só é reproduzível com `sql_mode=''` (como no CI).

## Objetivo
Um snapshot JSON do que `saveGrades` grava (`grade`, `grade_results`, `log`) e devolve em cada cenário, um teste que o confere e a base reutilizável pelos outros golden masters de fluxo.

## Passos
1. **Harness e dataset.** Estenda o padrão do R2 sem alterar os arquivos dele (`read_only`): caso de teste, dataset sintético (semente fixa, `FakerFactory::create`, nenhum dado real) e ids do banco trocados por rótulos (`turma-1`, `aluno-A`) no snapshot, sem timestamps, chaves ordenadas, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Arquivos: `GradesFlowsGoldenMasterTestCase` (abstrata, estende `IntegrationTestCase`, monta e desmonta o harness) e `GradesFlowsBaseDatasetBuilder` (escola, etapa, turma, matrículas, estrutura de notas numérica e por conceito, professor), usados pelos cards 06 a 11 **sem alteração**.
2. **Cenários** (um aluno ou turma por cenário, cada um com a regra que o motivou citada no teste): (a) nota numérica nova e nota existente atualizada por id; (b) valor vazio vira `0` na nota e `null` na recuperação parcial; (c) conceito (`isConcept = '1'`) e `isConcept = 'false'` (truthy); (d) recuperação parcial nova (sem modalidade) e existente; (e) recálculo de `grade_results` para regra numérica, por conceito e multietapa (`stage` enviado e vazio); (f) regra de cálculo indefinida (`UndefinedRuleTypeException`): 500 e **nenhuma** nota gravada (rollback); (g) exceção genérica no meio do lote: rollback do lote inteiro; (h) `save()` que falha (nota fora da faixa do model): o laço segue e o resultado é `valid: true`; (i) lista de alunos vazia.
3. **Runner** `LegacySaveGradesRunner`: cópia literal de ≈L507–576 e ≈L642–660 (sem `header` nem `echo`), com o POST montado pelo teste. Suprima warnings legados de forma escopada, como no runner do R2, e **grave** exceções em vez de deixá-las passar.
4. **Snapshot** `tests/_data/grades-flows-golden-master/save-grades.snapshot.json`: por cenário, as linhas de `grade` e de `grade_results` (situação, médias, conceito final), as linhas de `log`, o JSON ou a exceção devolvida.
5. **Teste e determinismo.** O teste recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, **só com aprovação humana registrada neste card**). Rode **duas vezes** seguidas e confira `git status --short tests/_data`.
6. **Bugs e quirks achados:** não corrija. Grave o comportamento atual no snapshot, escreva o teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e liste no Handoff cada um como **divergência aceita**, com título de issue sugerido (o card não abre issue; a pessoa abre depois da revisão).

## Fora de escopo
- Qualquer alteração em `app/**` (o service e a fachada vêm nos cards SVC).
- Corrigir bug ou mudar regra de nota (vai para uma pessoa: seção 8.5 do plano).
- A rota `entry` (cards 07 e 08), a leitura (`getGrades`, card 06) e as telas de unidade e boletim (R2 e card 07).

## Critérios de aceite
- [ ] Os nove cenários do passo 2 estão no snapshot, cada um com a regra citada no teste.
- [ ] O teste passa duas vezes seguidas no código atual e o snapshot não muda.
- [ ] Nenhum dado real, nenhum timestamp e nenhum id gerado no snapshot.
- [ ] Cada bug ou quirk gravado aparece no Handoff como divergência aceita, com issue sugerida.
- [ ] Nenhum arquivo de produção mudou.
- [ ] `GradesFlowsGoldenMasterTestCase` e o construtor-base servem aos cards 06 a 11 sem alteração (conferido no Handoff deles).

## Como verificar
```bash
composer test:integration -- --filter SaveGradesGoldenMaster      # esperado: verde
composer test:integration -- --filter SaveGradesGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes                    # esperado: vazio (nenhum arquivo de produção mudou)
composer test:integration -- --filter GradesGoldenMaster                # esperado: o golden master do R2 segue verde
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. Notas exigem revisão humana.

## Handoff
_Preenchido por quem executar._
