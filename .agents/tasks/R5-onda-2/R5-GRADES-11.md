---
id: R5-GRADES-11
title: "grades (GM-7): golden master de copiar e excluir estrutura de notas"
release: R5
module: grades
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-10]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 8.5 (notas: sempre com uma pessoa) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Grades/GoldenMaster/Structure/CopyDeleteStructureGoldenMasterTest.php
  - tests/Integration/Grades/GoldenMaster/Structure/LegacyCopyDeleteStructureRunner.php
  - tests/Support/Builders/GradesCopyDeleteDatasetBuilder.php
  - tests/_data/grades-structure-golden-master/copy-delete.snapshot.json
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
  - tests/Integration/Grades/GoldenMaster/Structure/GradesStructureGoldenMasterTestCase.php
  - tests/Support/Builders/GradesStructureDatasetBuilder.php
  - app/modules/grades/controllers/StructureController.php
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
  - "composer test:integration -- --filter CopyDeleteStructureGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-11 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-11: grades (GM-7): golden master de copiar e excluir estrutura de notas

## Contexto
Sétimo e último golden master do pacote GM do [R5-GRADES](R5-GRADES.md). Caracteriza `StructureController::actionCopy` (`app/modules/grades/controllers/StructureController.php` ≈L465–480, com `CopyGradeStructUsecase`, 202 linhas) e `actionDelete` (≈L103–155, com `deletePartialRecoveries` e `deleteUnities`), depois do SEC-3 (POST e 404 para id inexistente).
- **`copy`:** copia a estrutura (regra, unidades, modalidades, recuperações e pesos) para o ano `year` (cai no ano da sessão se ausente), grava flash "Estrutura copiada com sucesso!" e redireciona ao índice; `CHttpException` é relançada, qualquer outra `Exception` vira o flash "Erro ao copiar estrutura." (a causa se perde). Sem transação (confirmar no usecase).
- **`delete`:** recusa (flash de erro, sem apagar) se há nota em unidade ou em recuperação parcial (`grade IS NOT NULL and grade != 0`: **nota zero não conta**), se há turma vinculada (`classroom_vs_grade_rules`) ou se a regra foi criada **antes de 2025** (`created_at`); senão, em transação, apaga vínculos de etapa, recuperações (e as notas delas), unidades e modalidades (e as notas, que são só `0` ou nulas) e a regra. Qualquer erro: rollback e flash "Erro ao apagar estrutura.".


O controller não é chamável em teste (`render`, `echo`, `CHttpException`). O padrão é o do R2-GRADES-01 (`tests/Integration/Grades/GoldenMaster/README.md`): um **runner** com a cópia literal e comentada da orquestração (sem `render` nem `echo`, devolvendo um array), o harness `mountMinimalWebHarness()` do `GradesGoldenMasterTest` (CWebApplication mínima com a `db` compartilhada, `user` com `school` e `year`, controller falso para o `TLog`), `SET SESSION big_tables = ON` no `setUp()` (a ordem de `GetGradeUnitiesByDisciplineUsecase` varia sem isso) e dados sintéticos com semente fixa. O snapshot só é reproduzível com `sql_mode=''` (como no CI).

## Objetivo
Um snapshot JSON de copiar e excluir estrutura em cada cenário, com as linhas que sobram e os flashes.

## Passos
1. **Harness e dataset.** Estenda o padrão do R2 sem alterar os arquivos dele (`read_only`): caso de teste, dataset sintético (semente fixa, `FakerFactory::create`, nenhum dado real) e ids do banco trocados por rótulos (`turma-1`, `aluno-A`) no snapshot, sem timestamps, chaves ordenadas, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Reuse o caso de teste e o construtor do card 10.
2. **Cenários de `copy`:** (a) regra numérica completa para outro ano; (b) com recuperações parciais e pesos; (c) por conceito (com conceito final); (d) para o mesmo ano; (e) `year` ausente; (f) id inexistente; (g) falha no meio (registre o estado parcial).
3. **Cenários de `delete`:** (a) estrutura sem notas nem turma (apaga tudo); (b) com nota `> 0` (recusa); (c) só com nota `0` (apaga e remove as notas zeradas); (d) com nota só na recuperação parcial; (e) vinculada a turma; (f) criada antes de 2025; (g) erro no meio (rollback).
4. **Runner** `LegacyCopyDeleteStructureRunner`: cópia literal das duas actions (o `redirect` vira o registro `redirect => 'index'` e o flash vira um campo) e grava exceções.
5. **Snapshot** `copy-delete.snapshot.json`: por cenário, as linhas por tabela antes e depois (ordenadas, rótulos no lugar dos ids), o flash e o destino.
6. **Teste e determinismo.** O teste recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, **só com aprovação humana registrada neste card**). Rode **duas vezes** seguidas e confira `git status --short tests/_data`.
7. **Bugs e quirks achados:** não corrija. Grave o comportamento atual no snapshot, escreva o teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e liste no Handoff cada um como **divergência aceita**, com título de issue sugerido (o card não abre issue; a pessoa abre depois da revisão). Candidatos: nota zero não impede excluir, ano da cópia não validado, mensagem única para qualquer erro de cópia.

## Fora de escopo
- Qualquer alteração em `app/**` (o service e a fachada vêm nos cards SVC).
- Corrigir bug ou mudar regra de nota (vai para uma pessoa: seção 8.5 do plano).
- Salvar e ler estrutura (card 10).

## Critérios de aceite
- [ ] Os cenários de `copy` (a)-(g) e de `delete` (a)-(g) estão no snapshot, cada um com a regra citada no teste.
- [ ] O teste passa duas vezes seguidas no código atual e o snapshot não muda.
- [ ] Nenhum dado real, nenhum timestamp e nenhum id gerado no snapshot.
- [ ] Cada bug ou quirk gravado aparece no Handoff como divergência aceita, com issue sugerida.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter CopyDeleteStructureGoldenMaster      # esperado: verde
composer test:integration -- --filter CopyDeleteStructureGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes                    # esperado: vazio (nenhum arquivo de produção mudou)
composer test:integration -- --filter GradesGoldenMaster                # esperado: o golden master do R2 segue verde
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. Notas exigem revisão humana.

## Handoff
_Preenchido por quem executar._
