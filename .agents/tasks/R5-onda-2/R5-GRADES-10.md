---
id: R5-GRADES-10
title: "grades (GM-6): golden master de salvar e carregar a estrutura de notas (saveunities e getunities)"
release: R5
module: grades
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-05, R5-GRADES-03]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 8.5 (notas: sempre com uma pessoa) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Grades/GoldenMaster/Structure/GradesStructureGoldenMasterTestCase.php
  - tests/Integration/Grades/GoldenMaster/Structure/SaveStructureGoldenMasterTest.php
  - tests/Integration/Grades/GoldenMaster/Structure/LegacySaveStructureRunner.php
  - tests/Support/Builders/GradesStructureDatasetBuilder.php
  - tests/_data/grades-structure-golden-master/save-structure.snapshot.json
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
  - app/modules/grades/controllers/StructureController.php
  - js/admin/grades-structure.js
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
  - "composer test:integration -- --filter SaveStructureGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-10 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-10: grades (GM-6): golden master de salvar e carregar a estrutura de notas (saveunities e getunities)

## Contexto
Sexto golden master do pacote GM do [R5-GRADES](R5-GRADES.md), o mais pesado: a **estrutura de notas**. Caracteriza `StructureController::actionSaveunities` (`app/modules/grades/controllers/StructureController.php` ≈L319–377, mais `handleFinalConcept` ≈L379–422 e `handleFinalRecovery` ≈L424–459) e `actionGetunities` (≈L185–264, mais `buildPartialRecoveryResult`, `unityHasGrade` e `recoveryHasGrade`), que delegam aos usecases `UpdateGradeStructUsecase`, `UpdateGradeRulesUsecase`, `UpdateGradeJustOneStructUsecase` e `UpdateGradePartialRecoveryUsecase` (`app/modules/grades/usecases/`, ≈123, 93, 133 e 114 linhas).

O que `saveunities` faz hoje:
- Lê 12 campos do POST (`grade_rules_id`, `grade_rules_name`, `reply`, `stage`, `unities`, médias, fórmula, `ruleType`, `hasFinalRecovery`, `hasPartialRecovery`, `partialRecoveries`, `finalRecovery`), com `set_time_limit(0)` e `ignore_user_abort()`.
- `UpdateGradeStructUsecase` cria ou atualiza a regra e **replica** a estrutura conforme `reply`: `''` só a etapa atual, `'A'` todas as etapas, `'S'` as etapas da mesma modalidade (`getMatrixesForAllModalities`/`getAllMatrixes`, por `Yii::app()->user->year`: **a regra lê o ano da sessão**).
- Depois: `school_year` da sessão se vazio, `handleFinalConcept` (cria a unidade "CONCEITO FINAL" na regra `C` ou apaga unidade, modalidade e notas do conceito final na regra `N`), `handleFinalRecovery` (cria ou atualiza a unidade `RF` e a modalidade "Avaliação/Prova") ou, com `hasFinalRecovery=false` e `finalRecovery.operation = 'delete'` em regra `N`, **apaga a unidade `RF` sem apagar, no código, a modalidade nem as notas dela (depende de FK em cascata: conferir)**.
- Resposta `{valid: true, gradeRules: id}`; erro é relançado (500). Sem transação.

`getunities` devolve o JSON que o JS de `js/admin/grades-structure.js` consome: unidades (tipo `U`, `UC`, `UR`) com modalidades (normais antes das de recuperação) e `hasGrades`, `final_recovery`, etapas, médias, fórmula, `ruleType`, `ruleName`, `hasFinalRecovery`, `partialRecoveries` (com pesos e unidades). **Quebra com regra sem unidade `RF`** (`$finalRecovery->attributes` sobre `null`, ≈L225).


O controller não é chamável em teste (`render`, `echo`, `CHttpException`). O padrão é o do R2-GRADES-01 (`tests/Integration/Grades/GoldenMaster/README.md`): um **runner** com a cópia literal e comentada da orquestração (sem `render` nem `echo`, devolvendo um array), o harness `mountMinimalWebHarness()` do `GradesGoldenMasterTest` (CWebApplication mínima com a `db` compartilhada, `user` com `school` e `year`, controller falso para o `TLog`), `SET SESSION big_tables = ON` no `setUp()` (a ordem de `GetGradeUnitiesByDisciplineUsecase` varia sem isso) e dados sintéticos com semente fixa. O snapshot só é reproduzível com `sql_mode=''` (como no CI).

## Objetivo
Um snapshot JSON de cada combinação de salvar estrutura (e de ler de volta) com as linhas de `grade_rules`, `grade_unity`, `grade_unity_modality`, `grade_partial_recovery` e pesos que ela produz.

## Passos
1. **Harness e dataset.** Estenda o padrão do R2 sem alterar os arquivos dele (`read_only`): caso de teste, dataset sintético (semente fixa, `FakerFactory::create`, nenhum dado real) e ids do banco trocados por rótulos (`turma-1`, `aluno-A`) no snapshot, sem timestamps, chaves ordenadas, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Crie `GradesStructureGoldenMasterTestCase` (estende o caso do card 05 e fixa o ano da sessão) e `GradesStructureDatasetBuilder` (etapas, matriz curricular por etapa e ano, regras existentes com e sem notas).
2. **Cenários de `saveunities`:** (a) regra numérica nova com 2 unidades e 2 modalidades e fórmula `Média`; (b) fórmula `Peso` com pesos; (c) regra por conceito (cria o conceito final); (d) trocar `C` para `N` (apaga o conceito final e as notas dele); (e) recuperação final `Média` e `Peso` (cria e depois remove, com e sem notas na `RF`); (f) recuperação parcial por semestre e por peso; (g) `reply` `''`, `'A'` e `'S'` (as linhas por etapa); (h) atualizar regra existente (renomear, adicionar e remover unidade e modalidade) com e sem notas lançadas; (i) validação inválida (`CHttpException 400`) e exceção no meio (sem transação: o estado parcial gravado).
3. **Cenários de `getunities`:** a estrutura de cada cenário acima lida de volta; regra sem `RF` (erro); `hasGrades` verdadeiro e falso.
4. **Runner** `LegacySaveStructureRunner`: cópia literal de `actionSaveunities` e seus privados e de `actionGetunities` e seus privados (sem `echo` nem `Yii::app()->end()`), chamando os usecases reais; grava exceções.
5. **Snapshot** `save-structure.snapshot.json`: por cenário, as linhas das tabelas citadas (ordenadas, com rótulos no lugar dos ids) e o JSON de `getunities`.
6. **Teste e determinismo.** O teste recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, **só com aprovação humana registrada neste card**). Rode **duas vezes** seguidas e confira `git status --short tests/_data`.
7. **Bugs e quirks achados:** não corrija. Grave o comportamento atual no snapshot, escreva o teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e liste no Handoff cada um como **divergência aceita**, com título de issue sugerido (o card não abre issue; a pessoa abre depois da revisão). Candidatos: apagar `RF` sem apagar modalidade e notas no código, ausência de transação, `getunities` quebrando sem `RF`, `Yii::app()->user->year` dentro do usecase.

## Fora de escopo
- Qualquer alteração em `app/**` (o service e a fachada vêm nos cards SVC).
- Corrigir bug ou mudar regra de nota (vai para uma pessoa: seção 8.5 do plano).
- Copiar e excluir estrutura (card 11).
- Trocar a tela de estrutura (cards de JS).

## Critérios de aceite
- [ ] Os cenários (a) a (i) de `saveunities` e os de `getunities` estão no snapshot, cada um com a regra citada no teste.
- [ ] Os valores de `reply` `''`, `'A'` e `'S'` geram snapshots distintos e conferidos.
- [ ] O teste passa duas vezes seguidas no código atual e o snapshot não muda.
- [ ] Nenhum dado real, nenhum timestamp e nenhum id gerado no snapshot.
- [ ] Cada bug ou quirk gravado aparece no Handoff como divergência aceita, com issue sugerida.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter SaveStructureGoldenMaster      # esperado: verde
composer test:integration -- --filter SaveStructureGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes                    # esperado: vazio (nenhum arquivo de produção mudou)
composer test:integration -- --filter GradesGoldenMaster                # esperado: o golden master do R2 segue verde
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. Notas exigem revisão humana.

## Handoff
_Preenchido por quem executar._
