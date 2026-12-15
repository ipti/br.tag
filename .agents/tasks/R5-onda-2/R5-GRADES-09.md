---
id: R5-GRADES-09
title: "grades (GM-5): golden master dos leitores do lançamento por unidade e do boletim e das consultas de disciplina, unidade e etapa"
release: R5
module: grades
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-05, R5-GRADES-02]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 8.5 (notas: sempre com uma pessoa) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Grades/GoldenMaster/Flows/GradesLookupsGoldenMasterTest.php
  - tests/Integration/Grades/GoldenMaster/Flows/LegacyGradesLookupsRunner.php
  - tests/Support/Builders/GradesLookupsDatasetBuilder.php
  - tests/_data/grades-flows-golden-master/lookups.snapshot.json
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
  - tests/Integration/Grades/GoldenMaster/Flows/GradesFlowsGoldenMasterTestCase.php
  - tests/Support/Builders/GradesFlowsBaseDatasetBuilder.php
  - app/components/ClassroomHelper.php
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
  - "composer test:integration -- --filter GradesLookupsGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-09 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-09: grades (GM-5): golden master dos leitores do lançamento por unidade e do boletim e das consultas de disciplina, unidade e etapa

## Contexto
Quinto golden master do pacote GM do [R5-GRADES](R5-GRADES.md). Cobre as **consultas que montam as telas** e que o R5-API-02 precisa reaproveitar (disciplinas por turma e unidades): `DefaultController` `actionGetDisciplines` (≈L139–172), `actionGetUnities` (≈L174–206), `actionGetClassroomStages` (≈L108–137), `actionGetGradesRelease` (≈L411–488), `actionGetReportCardGrades` (≈L331–409) e `actionClassClosureList` (≈L612–621), mais `EntryController::actionGetDisciplines` (≈L113–146).
- **`getDisciplines`:** instrutor recebe as disciplinas que **ele** leciona na turma (`teaching_matrixes` + `instructor_teaching_data`, com `requires_exam = 1` no `default`); os demais, as da matriz curricular da etapa e do ano (`requires_exam = 1`). A saída é HTML (`<option>`), no `default` com a opção "Selecione..." e `htmlspecialchars` sobre a tag inteira. **A versão `entry` difere** (sem `requires_exam`, "Selecione..." só para não instrutor; issue #1351).
- **`getUnities`:** com `stage` (turma multietapa) filtra por `grade_rules_vs_edcenso_stage_vs_modality`; sem `stage`, pela etapa da turma. JSON `{id: nome}`.
- **`getClassroomStages`:** primeiro a etapa da turma (`data-classroom-stage="1"`), depois as etapas das matrículas (`group by stages.name`).
- **`getGradesRelease` e `getReportCardGrades`:** JSON com `students` (matrícula, nome, ordem, notas por unidade, faltas, aulas dadas, média, recuperação final, conceito final, situação), `unities`, `rule`, `concepts` e, só no primeiro, `hasRecovery`. **Diferenças:** o boletim fixa 3 unidades (laço de 0 a 2) e o lançamento por unidade usa as unidades da etapa (`foreach ($unities as $key => ...)`); ambos relêem `unities` e `GradeRules` **dentro do laço por aluno** (N consultas) e assumem `$rules` não nulo (turma sem regra: erro). Sem alunos: `valid: false`.
- **`classClosureList`:** JSON das turmas abertas, não AEE, da escola e do ano da sessão, **com todos os atributos** do model.


O controller não é chamável em teste (`render`, `echo`, `CHttpException`). O padrão é o do R2-GRADES-01 (`tests/Integration/Grades/GoldenMaster/README.md`): um **runner** com a cópia literal e comentada da orquestração (sem `render` nem `echo`, devolvendo um array), o harness `mountMinimalWebHarness()` do `GradesGoldenMasterTest` (CWebApplication mínima com a `db` compartilhada, `user` com `school` e `year`, controller falso para o `TLog`), `SET SESSION big_tables = ON` no `setUp()` (a ordem de `GetGradeUnitiesByDisciplineUsecase` varia sem isso) e dados sintéticos com semente fixa. O snapshot só é reproduzível com `sql_mode=''` (como no CI).

## Objetivo
Um snapshot JSON de cada consulta em cada cenário, com a diferença entre `default` e `entry` explícita, e um teste que o confere.

## Passos
1. **Harness e dataset.** Estenda o padrão do R2 sem alterar os arquivos dele (`read_only`): caso de teste, dataset sintético (semente fixa, `FakerFactory::create`, nenhum dado real) e ids do banco trocados por rótulos (`turma-1`, `aluno-A`) no snapshot, sem timestamps, chaves ordenadas, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Reuse a base do card 05.
2. **Cenários:** (a) `getDisciplines` instrutor com e sem vínculo, e não instrutor, nas duas rotas (a diferença do #1351 no snapshot); (b) `getUnities` com `stage` e sem; (c) `getClassroomStages` em turma regular e multietapa; (d) `getGradesRelease` e `getReportCardGrades` com regra numérica, por conceito, com e sem recuperação final, sem alunos e **sem regra de nota** (erro registrado); (e) matrícula transferida; (f) `classClosureList` com turma aberta, fechada e AEE.
3. **Runner** `LegacyGradesLookupsRunner`: cópia literal das actions (sem `echo`, devolvendo string ou array) e grava exceções.
4. **Snapshot** `lookups.snapshot.json` (uma seção por action e rota).
5. **Teste e determinismo.** O teste recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, **só com aprovação humana registrada neste card**). Rode **duas vezes** seguidas e confira `git status --short tests/_data`.
6. **Bugs e quirks achados:** não corrija. Grave o comportamento atual no snapshot, escreva o teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e liste no Handoff cada um como **divergência aceita**, com título de issue sugerido (o card não abre issue; a pessoa abre depois da revisão). Candidatos: `getDisciplines` divergente (#1351), N consultas por aluno, `$rules` nulo, JSON de `classClosureList` com todos os atributos.

## Fora de escopo
- Qualquer alteração em `app/**` (o service e a fachada vêm nos cards SVC).
- Corrigir bug ou mudar regra de nota (vai para uma pessoa: seção 8.5 do plano).
- O JS das telas (R4-GRADES-01 já migrou as duas que usam estas consultas).

## Critérios de aceite
- [ ] Os cenários (a) a (f) estão no snapshot, com as duas rotas lado a lado em `getDisciplines`.
- [ ] O teste passa duas vezes seguidas no código atual e o snapshot não muda.
- [ ] Nenhum dado real, nenhum timestamp e nenhum id gerado no snapshot.
- [ ] Cada bug ou quirk gravado aparece no Handoff como divergência aceita, com issue sugerida.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter GradesLookupsGoldenMaster      # esperado: verde
composer test:integration -- --filter GradesLookupsGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes                    # esperado: vazio (nenhum arquivo de produção mudou)
composer test:integration -- --filter GradesGoldenMaster                # esperado: o golden master do R2 segue verde
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. Notas exigem revisão humana.

## Handoff
_Preenchido por quem executar._
