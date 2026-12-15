---
id: R5-GRADES-07
title: "grades (GM-3): golden master do salvamento do boletim (saveGradesReportCard nas rotas default e entry)"
release: R5
module: grades
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-05, R5-GRADES-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 8.5 (notas: sempre com uma pessoa) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Grades/GoldenMaster/Flows/SaveGradesReportCardGoldenMasterTest.php
  - tests/Integration/Grades/GoldenMaster/Flows/LegacySaveGradesReportCardRunner.php
  - tests/Support/Builders/SaveGradesReportCardDatasetBuilder.php
  - tests/_data/grades-flows-golden-master/save-grades-report-card.snapshot.json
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
  - "composer test:integration -- --filter SaveGradesReportCardGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-07 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-07: grades (GM-3): golden master do salvamento do boletim (saveGradesReportCard nas rotas default e entry)

## Contexto
Terceiro golden master do pacote GM do [R5-GRADES](R5-GRADES.md). Cobre o **boletim** ("Lançamento de Notas" por trimestre, `FEAT_DIARY_GRADES_BUZIOS`): o R4-GRADES-01 só migrou o JS e o R2 não cobriu esta gravação. **Há duas implementações diferentes**, uma em cada rota:
- **`default`** (`DefaultController::actionSaveGradesReportCard` ≈L258–313): lê `discipline`, `students` e `rule` do POST; por aluno, carrega ou cria `GradeResults`; grava `grade_1..3` (ou `grade_concept_1..3`), `grade_faults_N`, `given_classes_N` e o conceito final; com regra `C`, `situation = 'APROVADO'` só se as três e o conceito final estiverem preenchidos, **senão `''`**; senão `final_media = floor((g1 + g2 + 2*g3) / 4 * 10) / 10` (**pesos 1, 1 e 2 e divisor 4 fixos no código, três unidades fixas**). Se `validate()` falha, `die(print_r($gradeResult->getErrors()))` (resposta 200 com texto). Grava o log só se `classroom` vier no POST. Responde `{"valid": true}`.
- **`entry`** (`EntryController::actionSaveGradesReportCard` ≈L148–209): usa `GetStudentGradesResultUsecase`, grava `rec_final` e as três notas, valida com `CHttpException(400)`, e **quando todas as notas estão preenchidas** chama `CalculateFinalMediaUsecase` e, se a matrícula está ativa, `new ChageStudentStatusByGradeUsecase($gradeResult, $gradeRules, count(...))` com **3 argumentos** (o construtor exige 4): **hipótese de `ArgumentCountError`** (o SEC-2 deveria ter confirmado; confira o Handoff do R5-GRADES-02).

Os dois runners vão para o mesmo arquivo; o snapshot tem uma seção por rota. A tela chama só a rota `default` (o `report-card.js` do R4-GRADES-01 usa `DEFAULT_SAVEGRADESREPORTCARD`).


O controller não é chamável em teste (`render`, `echo`, `CHttpException`). O padrão é o do R2-GRADES-01 (`tests/Integration/Grades/GoldenMaster/README.md`): um **runner** com a cópia literal e comentada da orquestração (sem `render` nem `echo`, devolvendo um array), o harness `mountMinimalWebHarness()` do `GradesGoldenMasterTest` (CWebApplication mínima com a `db` compartilhada, `user` com `school` e `year`, controller falso para o `TLog`), `SET SESSION big_tables = ON` no `setUp()` (a ordem de `GetGradeUnitiesByDisciplineUsecase` varia sem isso) e dados sintéticos com semente fixa. O snapshot só é reproduzível com `sql_mode=''` (como no CI).

## Objetivo
Um snapshot JSON do que as duas versões de `saveGradesReportCard` gravam em `grade_results` e devolvem, e um teste que o confere.

## Passos
1. **Harness e dataset.** Estenda o padrão do R2 sem alterar os arquivos dele (`read_only`): caso de teste, dataset sintético (semente fixa, `FakerFactory::create`, nenhum dado real) e ids do banco trocados por rótulos (`turma-1`, `aluno-A`) no snapshot, sem timestamps, chaves ordenadas, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Reuse a base do card 05.
2. **Cenários, por rota:** (a) regra numérica com as três notas (confira o `floor` e os pesos 1, 1, 2); (b) notas parciais (a média é calculada mesmo assim na rota `default`); (c) regra por conceito completa (`APROVADO`) e incompleta (`''`); (d) falhas e aulas dadas por trimestre; (e) aluno novo (sem `grade_results`) e existente; (f) valor fora da faixa (validação): `die(print_r)` no `default` e 400 no `entry`; (g) `entry` com todas as notas e matrícula ativa (o `ArgumentCountError` da hipótese), e com matrícula inativa; (h) `classroom` ausente (sem log) no `default`.
3. **Runners:** `LegacySaveGradesReportCardRunner` com a cópia literal das duas versões (substitua `die(print_r(...))` por uma captura do texto, sem `die`; registre a substituição em comentário) e grava exceções como dado.
4. **Snapshot** `save-grades-report-card.snapshot.json`: linhas de `grade_results` por aluno, `student_enrollment.status` quando mudar, log e a resposta ou exceção.
5. **Teste e determinismo.** O teste recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, **só com aprovação humana registrada neste card**). Rode **duas vezes** seguidas e confira `git status --short tests/_data`.
6. **Bugs e quirks achados:** não corrija. Grave o comportamento atual no snapshot, escreva o teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e liste no Handoff cada um como **divergência aceita**, com título de issue sugerido (o card não abre issue; a pessoa abre depois da revisão). Candidatos: pesos e divisor fixos (e `count($std['grades'])` ignorado no `default`), `die(print_r(...))`, `entry` com `ArgumentCountError`, conceito final sem validação.

## Fora de escopo
- Qualquer alteração em `app/**` (o service e a fachada vêm nos cards SVC).
- Corrigir bug ou mudar regra de nota (vai para uma pessoa: seção 8.5 do plano).
- O JS do boletim (R4-GRADES-01) e a decisão de manter ou remover a rota `entry` (pergunta 7 do épico).

## Critérios de aceite
- [ ] Os cenários (a) a (h) estão no snapshot, uma seção por rota.
- [ ] O Handoff diz se o `entry` quebra, com a classe do erro, e propõe a issue.
- [ ] O teste passa duas vezes seguidas no código atual e o snapshot não muda.
- [ ] Nenhum dado real, nenhum timestamp e nenhum id gerado no snapshot.
- [ ] Cada bug ou quirk gravado aparece no Handoff como divergência aceita, com issue sugerida.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter SaveGradesReportCardGoldenMaster      # esperado: verde
composer test:integration -- --filter SaveGradesReportCardGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes                    # esperado: vazio (nenhum arquivo de produção mudou)
composer test:integration -- --filter GradesGoldenMaster                # esperado: o golden master do R2 segue verde
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. Notas exigem revisão humana.

## Handoff
_Preenchido por quem executar._
