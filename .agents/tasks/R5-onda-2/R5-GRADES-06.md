---
id: R5-GRADES-06
title: "grades (GM-2): golden master da leitura de notas por unidade (getGrades da rota default e GetStudentGradesByDisciplineUsecase)"
release: R5
module: grades
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-05, R5-GRADES-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 8.5 (notas: sempre com uma pessoa) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Grades/GoldenMaster/Flows/GetGradesGoldenMasterTest.php
  - tests/Integration/Grades/GoldenMaster/Flows/LegacyGetGradesRunner.php
  - tests/Support/Builders/GetGradesDatasetBuilder.php
  - tests/_data/grades-flows-golden-master/get-grades.snapshot.json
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
  - "composer test:integration -- --filter GetGradesGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-06 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-06: grades (GM-2): golden master da leitura de notas por unidade (getGrades da rota default e GetStudentGradesByDisciplineUsecase)

## Contexto
Segundo golden master do pacote GM do [R5-GRADES](R5-GRADES.md). Caracteriza a **leitura** que alimenta a tela "Notas": `actionGetGrades` (`app/modules/grades/controllers/DefaultController.php` ≈L578–596) e o `GetStudentGradesByDisciplineUsecase` (`app/modules/grades/usecases/GetStudentGradesByDisciplineUsecase.php`, 418 linhas, o maior usecase do módulo, mais as classes de resultado `StudentGradesResult`, `StructClassromGradeResult`, `GradeUnityResult`, `GradeByModalityResult` e `GradePartialRecoveryResult`).

O que a action faz hoje:
- Exige `classroom`, `discipline` e `unity` (`isset`, 400 "Requisição mal formada" se faltar); `stage` vazio vira a etapa da turma (carrega `activeStudentEnrollments.studentFk`); `isClassroomStage` vai direto para o construtor, que declara `int` (**ausente ou `null` é `TypeError` e 500**).
- O usecase monta, por aluno ativo, as notas por modalidade da unidade pedida, as recuperações parciais do semestre, a média da unidade, a situação e o texto dos campos (`NoActiveStudentsException` sem aluno ativo). O comentário em ≈L61 diz que `grade_results.grade_N` é gravado por `CalculateNumericGradeUsecase`: a leitura **depende de `grade_results` já calculado**.
- A resposta é `CJSON::encode($result)` (objeto com propriedades públicas e `getUnities()`), sem escape adicional.

Este card só lê; o R5-GRADES-15 (SVC-4) move o usecase para `app/src/Grades` e vira a base da consulta de notas do R5-API-02. O snapshot é o contrato da paridade.


O controller não é chamável em teste (`render`, `echo`, `CHttpException`). O padrão é o do R2-GRADES-01 (`tests/Integration/Grades/GoldenMaster/README.md`): um **runner** com a cópia literal e comentada da orquestração (sem `render` nem `echo`, devolvendo um array), o harness `mountMinimalWebHarness()` do `GradesGoldenMasterTest` (CWebApplication mínima com a `db` compartilhada, `user` com `school` e `year`, controller falso para o `TLog`), `SET SESSION big_tables = ON` no `setUp()` (a ordem de `GetGradeUnitiesByDisciplineUsecase` varia sem isso) e dados sintéticos com semente fixa. O snapshot só é reproduzível com `sql_mode=''` (como no CI).

## Objetivo
Um snapshot JSON do que `getGrades` devolve em cada configuração de estrutura e de turma, e um teste que o confere.

## Passos
1. **Harness e dataset.** Estenda o padrão do R2 sem alterar os arquivos dele (`read_only`): caso de teste, dataset sintético (semente fixa, `FakerFactory::create`, nenhum dado real) e ids do banco trocados por rótulos (`turma-1`, `aluno-A`) no snapshot, sem timestamps, chaves ordenadas, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Reuse `GradesFlowsGoldenMasterTestCase` e `GradesFlowsBaseDatasetBuilder` do card 05 (`read_only`); o dataset específico fica em `GetGradesDatasetBuilder`.
2. **Cenários:** (a) unidade comum com 2 modalidades, notas preenchidas e vazias; (b) unidade com recuperação parcial (semestre 1 e 2) e `semester` nulo; (c) unidade por conceito (`UC`) com conceitos e vazio; (d) recuperação final (`RF`) como unidade pedida; (e) turma multietapa com `isClassroomStage` 1 e 0 e `stage` enviado e vazio; (f) turma sem aluno ativo (`NoActiveStudentsException`); (g) unidade inexistente ou de outra regra; (h) faltando `unity` (400); (i) `isClassroomStage` ausente (`TypeError`); (j) matrícula transferida ou cancelada entre os alunos.
3. **Runner** `LegacyGetGradesRunner`: cópia literal de ≈L578–596 com o POST montado pelo teste, devolvendo o JSON (`CJSON::encode`) ou a exceção (classe e mensagem).
4. **Snapshot** `get-grades.snapshot.json`: por cenário, o JSON de saída com ids trocados por rótulos e a ordem dos alunos como o usecase a devolve.
5. **Teste e determinismo.** O teste recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, **só com aprovação humana registrada neste card**). Rode **duas vezes** seguidas e confira `git status --short tests/_data`.
6. **Bugs e quirks achados:** não corrija. Grave o comportamento atual no snapshot, escreva o teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e liste no Handoff cada um como **divergência aceita**, com título de issue sugerido (o card não abre issue; a pessoa abre depois da revisão).

## Fora de escopo
- Qualquer alteração em `app/**` (o service e a fachada vêm nos cards SVC).
- Corrigir bug ou mudar regra de nota (vai para uma pessoa: seção 8.5 do plano).
- A gravação (card 05), as telas de unidade e boletim (cards 07 e 09).

## Critérios de aceite
- [ ] Os dez cenários do passo 2 estão no snapshot, cada um com a regra que o motivou citada no teste.
- [ ] O teste passa duas vezes seguidas no código atual e o snapshot não muda.
- [ ] Nenhum dado real, nenhum timestamp e nenhum id gerado no snapshot.
- [ ] Cada bug ou quirk gravado aparece no Handoff como divergência aceita, com issue sugerida.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter GetGradesGoldenMaster      # esperado: verde
composer test:integration -- --filter GetGradesGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes                    # esperado: vazio (nenhum arquivo de produção mudou)
composer test:integration -- --filter GradesGoldenMaster                # esperado: o golden master do R2 segue verde
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. Notas exigem revisão humana.

## Handoff
_Preenchido por quem executar._
