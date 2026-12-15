---
id: R5-GRADES-08
title: "grades (GM-4): golden master da tela plana da rota entry (getGrades, saveGrades e calculateFinalMedia)"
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
  - tests/Integration/Grades/GoldenMaster/Flows/EntryGradesGoldenMasterTest.php
  - tests/Integration/Grades/GoldenMaster/Flows/LegacyEntryGradesRunner.php
  - tests/Support/Builders/EntryGradesDatasetBuilder.php
  - tests/_data/grades-flows-golden-master/entry-grades.snapshot.json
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
  - js/enrollment/grades/_initialization.js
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
  - "composer test:integration -- --filter EntryGradesGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-08 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-08: grades (GM-4): golden master da tela plana da rota entry (getGrades, saveGrades e calculateFinalMedia)

## Contexto
Quarto golden master do pacote GM do [R5-GRADES](R5-GRADES.md). Cobre o que **só existe na rota `entry`** e decide se ela pode sair (pergunta 7 do épico): a tela "Notas" plana de `js/enrollment/grades/`.
- `EntryController::actionGetGrades` (`app/modules/grades/controllers/EntryController.php` ≈L269–347): lista as matrículas da turma por nome (inclui todas, não só as ativas), as **modalidades de todas as unidades da etapa** (`grade_unity_modality` por `edcenso_stage_vs_modality_fk`), as colunas (`unityColumns` com `colspan`, `modalityColumns`), `isUnityConcept` (pelo **tipo da primeira unidade**), e por aluno a nota e o conceito por modalidade, `finalMedia` (só se não for conceito) e `situation`. Respostas de erro como dado: sem alunos e sem estrutura (`valid: false` com mensagem).
- `EntryController::actionSaveGrades` (≈L211–267): `isConcept` só é verdadeiro se o POST for exatamente `'1'`; grava por `findByAttributes(enrollment, discipline, modalidade)`; em modo nota `str_replace(',', '.')` e vazio vira `null`, em modo conceito zera `grade`; **nenhum recálculo de `grade_results`**; transação, `CHttpException(400)` se o `save` falhar (mensagem de validação), `Log::saveBatchAction`.
- `EntryController::actionCalculateFinalMedia` (≈L349–385): para cada matrícula ativa, calcula a frequência (`FormsRepository::contentsPerDisciplineCalculate`) e chama `new ChageStudentStatusByGradeUsecase($enrollment->id, $disciplineId, (int)$numUnities, $frequency)`: **passa o id onde o construtor espera o `GradeResults`** (hipótese de erro em `exec()`).

Diferenças em relação à rota `default` (a registrar, não corrigir): leitura e gravação planas contra por unidade (card 05 e 06), vazio `null` contra `0`, sem recálculo contra com recálculo, `str_replace` da vírgula só aqui.


O controller não é chamável em teste (`render`, `echo`, `CHttpException`). O padrão é o do R2-GRADES-01 (`tests/Integration/Grades/GoldenMaster/README.md`): um **runner** com a cópia literal e comentada da orquestração (sem `render` nem `echo`, devolvendo um array), o harness `mountMinimalWebHarness()` do `GradesGoldenMasterTest` (CWebApplication mínima com a `db` compartilhada, `user` com `school` e `year`, controller falso para o `TLog`), `SET SESSION big_tables = ON` no `setUp()` (a ordem de `GetGradeUnitiesByDisciplineUsecase` varia sem isso) e dados sintéticos com semente fixa. O snapshot só é reproduzível com `sql_mode=''` (como no CI).

## Objetivo
Um snapshot JSON do que `entry/getGrades`, `entry/saveGrades` e `entry/calculateFinalMedia` devolvem e gravam, e um teste que o confere.

## Passos
1. **Harness e dataset.** Estenda o padrão do R2 sem alterar os arquivos dele (`read_only`): caso de teste, dataset sintético (semente fixa, `FakerFactory::create`, nenhum dado real) e ids do banco trocados por rótulos (`turma-1`, `aluno-A`) no snapshot, sem timestamps, chaves ordenadas, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Reuse a base do card 05.
2. **Cenários:** (a) `getGrades` com estrutura de uma unidade e de várias, nota e conceito; (b) sem alunos; sem estrutura; (c) `saveGrades` com nota com vírgula (`7,5`), vazio, conceito, `isConcept` `'1'` contra `'true'`; (d) `saveGrades` com falha de validação (400) e rollback; (e) `calculateFinalMedia` com e sem matrícula ativa e com `ChageStudentStatusByGradeUsecase` falhando (registre a exceção); (f) turma de etapa sem unidade numérica.
3. **Runner** `LegacyEntryGradesRunner`: cópia literal das três actions (sem `echo`), com o POST montado pelo teste, gravando exceções.
4. **Snapshot** `entry-grades.snapshot.json` (uma seção por action).
5. **Teste e determinismo.** O teste recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, **só com aprovação humana registrada neste card**). Rode **duas vezes** seguidas e confira `git status --short tests/_data`.
6. **Bugs e quirks achados:** não corrija. Grave o comportamento atual no snapshot, escreva o teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e liste no Handoff cada um como **divergência aceita**, com título de issue sugerido (o card não abre issue; a pessoa abre depois da revisão). Se `calculateFinalMedia` de `entry` quebra, grave a classe do erro e proponha a issue.

## Fora de escopo
- Qualquer alteração em `app/**` (o service e a fachada vêm nos cards SVC).
- Corrigir bug ou mudar regra de nota (vai para uma pessoa: seção 8.5 do plano).
- Decidir o destino da rota `entry` (pergunta 7) e o JS dela (card 26).

## Critérios de aceite
- [ ] Os cenários (a) a (f) estão no snapshot.
- [ ] O Handoff diz se `entry/calculateFinalMedia` funciona, com a evidência.
- [ ] O teste passa duas vezes seguidas no código atual e o snapshot não muda.
- [ ] Nenhum dado real, nenhum timestamp e nenhum id gerado no snapshot.
- [ ] Cada bug ou quirk gravado aparece no Handoff como divergência aceita, com issue sugerida.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter EntryGradesGoldenMaster      # esperado: verde
composer test:integration -- --filter EntryGradesGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes                    # esperado: vazio (nenhum arquivo de produção mudou)
composer test:integration -- --filter GradesGoldenMaster                # esperado: o golden master do R2 segue verde
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. Notas exigem revisão humana.

## Handoff
_Preenchido por quem executar._
