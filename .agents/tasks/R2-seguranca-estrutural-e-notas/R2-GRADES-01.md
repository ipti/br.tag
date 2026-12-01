---
id: R2-GRADES-01
title: "Montar o golden master do cálculo de notas e da situação do aluno"
release: R2
module: grades
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-TEST-01]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, passo 1 do piloto) e seção 4 (golden master antes de refatorar)"
write_scope:
  - tests/Integration/Grades/GoldenMaster/**
  - tests/_data/grades-golden-master/**
  - tests/Support/Builders/**
read_only:
  - app/modules/grades/**
  - app/models/**
  - app/components/utils/TLog.php
  - tests/providers/CustomProvider.php
forbidden:
  - app/**
  - composer.json
  - phpunit.xml.dist
  - themes/**
acceptance:
  - "composer test:integration -- --filter GradesGoldenMaster"
  - "Rodar duas vezes seguidas gera o mesmo resultado (determinístico) e o snapshot não muda"
  - "composer lint"
---

# R2-GRADES-01: Montar o golden master do cálculo de notas e da situação do aluno

## Contexto
Todos os cards de extração (R2-GRADES-02 a 07) só podem começar com este golden master verde sobre o código **atual**. O `tag-qa` não altera código de produção: se algo impedir o teste, registre como pendência para o `tag-refactorer`.

O fluxo que será gravado, com o código lido em `app/modules/grades`:
- **Cálculo por unidade:** `CalculateGradeResultsUsecase` (≈L21–58) escolhe a regra da turma por join em `classroom_vs_grade_rules` e `grade_rules_vs_edcenso_stage_vs_modality`. `rule_type` `N` vai para `CalculateNumericGradeUsecase` e `C` para `CalculateConceptGradeUsecase`.
- **Média final:** `CalculateFinalMediaUsecase` (≈L24–100) decide pelo **nome** da fórmula (`Média Semestral`, `Peso`, outras) e aplica a recuperação final (≈L65–98) via `ApplyFormulaOnGradesUsecase`.
- **Situação:** `ChageStudentStatusByGradeUsecase` (≈L87–124) grava `APROVADO`, `REPROVADO` ou `RECUPERAÇÃO` e chama `ChangeEnrollmentStatusUsecase`.
- **Orquestração:** `DefaultController::actionCalculateFinalMedia` (≈L765–827), `actionClassClosure` (≈L681–747) e `actionSaveGradesRelease` (≈L299–409). Esta última chama o usecase de situação com a frequência na posição de `$stage` (≈L379–386), então a frequência é ignorada. O teste deve **gravar esse comportamento**, não corrigi-lo.

Riscos do ambiente:
- `TLog` (`app/components/utils/TLog.php` ≈L8–11) lê `Yii::app()->controller->module->id` e `->action->id`. Numa `CConsoleApplication`, `Yii::app()->controller` lança `CException`. Os usecases chamam `TLog` o tempo todo. Resolva no harness (aplicação web mínima com controller falso); se não der, registre a pendência.
- `TagModel::save()` (`app/models/TagModel.php` ≈L19–31) e `delete()` consultam `Yii::app()->user` fora do console.
- Os timestamps (`CONVERT_TZ(NOW(), ...)`) e os ids mudam a cada execução, então ficam fora do snapshot.

## Objetivo
Um teste de integração que recalcula, com o código atual, uma turma por regra mais os casos-limite e compara com um snapshot JSON versionado.

## Passos
1. Monte o dataset anonimizado (builders em `tests/Support/Builders`, Faker pt_BR com semente fixa, `CustomProvider`). Nenhum dado real. Uma turma por regra, com 2 a 3 alunos cada:
   - **Média** (`OP_MEDIA`, 4 unidades) e, em turmas pequenas, **Soma**, **Maior** e **Menor**;
   - **Peso**, com uma unidade de peso nulo (que o código trata como 1, ≈L55);
   - **Média Semestral** com recuperação parcial por semestre;
   - **Peso** com recuperação parcial `Subistituir Menor Nota` (≈L211–243);
   - **Recuperação final** nas três variantes: Média, Peso (`weight_final_recovery` e `weight_final_media`) e `Médias dos Semestres` (≈L75);
   - **Conceito** (`rule_type` `C`).
2. Casos-limite, cada um num aluno próprio:
   - nota nula, zero e máxima;
   - pesos somando zero (o `ApplyFormulaOnGradesUsecase` ≈L69 divide por zero; o `CalculateNumericGradeUsecase` ≈L349 devolve 0);
   - arredondamento (`floor(x*10)/10` na média final contra `round(x, 1)` na unidade), por exemplo 6.95;
   - frequência 0%, nula e 100%, e o 0 como `int`, `float` e `'0'` (o `$frequency == null` do usecase trata os dois primeiros como "sem frequência");
   - recuperação maior e menor que a média;
   - aluno transferido, inativo e com unidades incompletas (≈L43–47);
   - regra com recuperação final e sem unidade `RF`.
3. Escreva o `LegacyGradesRunner`, uma **cópia literal e comentada** (com as linhas de origem) da orquestração dos três métodos do controller. Nenhuma lógica nova. Rode os usecases atuais e capture os campos de `grade_results` (notas, recuperações, médias semestrais, `rec_final`, `final_media`, `situation`, conceitos) e o `status` da matrícula. Capture também exceção: `{"exception": "<classe>", "message": "..."}`.
4. Grave `tests/_data/grades-golden-master/snapshot.json`, ordenado por cenário, aluno e disciplina, sem ids, datas ou timestamps.
5. Escreva `GradesGoldenMasterTest`: carrega o dataset numa transação desfeita ao fim, roda o runner e compara com o snapshot. Regravar exige `GM_UPDATE=1` e **aprovação humana registrada neste card**.
6. Escreva `tests/Integration/Grades/GoldenMaster/README.md` com como rodar, como regravar e a lista dos cenários.
7. Os comportamentos errados viram, em arquivo separado, testes do comportamento esperado com `markTestIncomplete('Bug: R2-GRADES-08')`.

## Fora de escopo
- Qualquer alteração em `app/**` (inclusive o `TLog`) e em `phpunit.xml.dist`.
- Corrigir bugs: os quatro da seção 2 do plano ficam para o R2-GRADES-08.
- Os endpoints HTTP: o golden master roda os usecases, não o controller.

## Critérios de aceite
- [x] Cada regra do passo 1 e cada caso-limite do passo 2 tem cenário e linha no snapshot.
- [x] O teste passa no código atual e duas execuções seguidas dão o mesmo snapshot.
- [x] O snapshot registra a exceção (por exemplo `DivisionByZeroError`) onde o código atual a lança.
- [x] Nenhum arquivo de `app/**` foi alterado.
- [x] O README descreve como rodar e como regravar.
- [x] As pendências para o `tag-refactorer` (TLog, se for o caso) estão no Handoff.

## Como verificar
```bash
composer test:integration -- --filter GradesGoldenMaster
composer test:integration -- --filter GradesGoldenMaster   # segunda vez: mesmo resultado
git status --short app   # esperado: vazio
composer lint
```
- Confirmar: tipos que `studentEnrolmentFrequencyPerDiscipline()` e `totalStudentEnrolmentFrequency()` devolvem (`StudentEnrollment.php` ≈L345 e L434), porque o `$frequency == null` depende do tipo.
- Confirmar: se `grade_rules.edcenso_stage_vs_modality_fk` é a coluna que o `actionSaveGradesRelease` usa (≈L316) para achar a regra, enquanto os outros fluxos usam o join.

## Handoff
- **Branch:** `task/R2-GRADES-01` (baseada em `docs/plano-modernizacao`).
- **Arquivos criados (100% dentro do `write_scope`; `app/**` intacto):**
  - `tests/Support/Builders/GradesGoldenMasterDatasetBuilder.php` — builder determinístico (Faker `pt_BR` com semente fixa `20260401`, `StudentDataBuilder`, `ClassroomDataBuilder`, zero dados reais) montando **24 cenários** dentro da transação isolada do `IntegrationTestCase`.
  - `tests/Integration/Grades/GoldenMaster/LegacyGradesRunner.php` — cópia literal e comentada da orquestração de `DefaultController::actionCalculateFinalMedia` (L764–825) + `saveGradeResults` (L827–845), `actionClassClosure` (L684–746) e `actionSaveGradesRelease` (L307–415), mais invocação direta de `ChageStudentStatusByGradeUsecase` para variantes de tipo de `$frequency` e matrículas inativas/incompletas.
  - `tests/Integration/Grades/GoldenMaster/GradesGoldenMasterTest.php` — teste principal com harness web mínimo para `TLog` e comparação estrita (`assertSame`) com o snapshot (suporta `GM_UPDATE=1` apenas mediante aprovação humana registrada no card).
  - `tests/Integration/Grades/GoldenMaster/GradesKnownBugsTest.php` — 5 testes do comportamento esperado marcados com `markTestIncomplete('Bug: R2-GRADES-08 — ...')`.
  - `tests/Integration/Grades/GoldenMaster/README.md` — instruções de execução, regravação, harness e lista completa dos 24 cenários.
  - `tests/_data/grades-golden-master/snapshot.json` — snapshot JSON versionado (921 linhas, ordenado por cenário, aluno e disciplina, sem IDs auto-incremento nem timestamps, registrando `DivisionByZeroError` em `14b_edge_zero_weights_rf_division_by_zero`).
- **Confirmações pedidas na seção "Como verificar":**
  1. **Retorno de frequência em `StudentEnrollment.php`:** `totalStudentEnrolmentFrequency()` (L345, via `frequencyMiddleSchool()` L391 e `frequencyMinorEducation()` L431) e `studentEnrolmentFrequencyPerDiscipline()` (L434, L453) retornam **`float`** (`round(...)`), inclusive **`0.0`** quando 100% de faltas ou 0 aulas em `schedule`. Em PHP 8.3, `0.0 == null` e `0 == null` avaliam como `true`, então `ChageStudentStatusByGradeUsecase` (L103, L105) trata frequência 0% numérica como "sem frequência" e **aprova** o aluno; apenas string `'0'` (`'0' == null` é `false`) reprova. Tudo caracterizado em `16_edge_frequency_database`, `17_edge_frequency_no_schedules` e `18_edge_frequency_explicit_types`.
  2. **Lookup de `grade_rules` em `actionSaveGradesRelease`:** confirmado em `DefaultController.php:322-324` que o método usa `GradeRules::model()->findByAttributes(['edcenso_stage_vs_modality_fk' => $classroom->edcenso_stage_vs_modality_fk])` (coluna direta), enquanto `CalculateGradeResultsUsecase`, `actionCalculateFinalMedia` e `actionClassClosure` usam o join via `grade_rules_vs_edcenso_stage_vs_modality` + `classroom_vs_grade_rules`. Caracterizado em `23_flow_save_grades_release`.
- **Harness e contornos de ambiente (sem alterar `app/**`):**
  - **`TLog` e `TagModel::save()`:** na `CConsoleApplication` padrão da suite `Integration`, `Yii::app()->controller` é `null` (gerando warnings em `TLog.php:8-10`). `GradesGoldenMasterTest::mountMinimalWebHarness()` monta uma `CWebApplication` mínima compartilhando a mesma `CDbConnection` (com a transação aberta), um `controller` falso (`grades/default/goldenMaster`), um `user` com `isGuest = true` (evitando bloqueio em `TagModel::save()`) e precarregamento de `CAfterSaveBehavior`; o `tearDown()` restaura a `CConsoleApplication` antes do rollback.
  - **MySQL 8.0 `GROUP BY gu.id` sem `ORDER BY`:** `GetGradeUnitiesByDisciplineUsecase` (L38) define `group = 'gu.id'` sem `order`, fazendo o motor `TempTable`/`MEMORY` do MySQL 8.0 devolver unidades em ordem não determinística (chegando a desalinhar `grade_1..N` vs pesos em `05_rule_peso_null_weight`). No harness, `setUp()` aplica `SET SESSION big_tables = ON` (InnoDB B-Tree em `gu.id ASC`) e restaura `OFF` no `tearDown()`.
  - **Warnings/deprecations legados:** `LegacyGradesRunner` suprime de forma escopada `E_DEPRECATED`/`E_WARNING` durante a chamada dos usecases legados (preservando exceções/erros `Throwable`), por causa dos bugs pré-existentes listados abaixo.
- **Pendências registradas para o `tag-refactorer` e para o `R2-GRADES-08`:**
  1. **`TLog` em modo console/CLI:** `app/components/utils/TLog.php:8-10` assume `Yii::app()->controller` não nulo; em `R2-GRADES-05`+, mover logging para logger injetado nos services de `app/src` ou proteger `TLog` contra `controller === null`.
  2. **Bug `GetGradeUnitiesByDisciplineUsecase:38` (novo achado):** ausência de `ORDER BY gu.id ASC` torna a ordem das unidades não determinística no MySQL 8.0 (diferente de `CalculateConceptGradeUsecase:158`, que faz `usort` por `id`). Tratar na extração do repositório (`R2-GRADES-05`) / issue em `R2-GRADES-08`.
  3. **Bugs conhecidos de notas (`GradesKnownBugsTest.php` / `R2-GRADES-08`):**
     - `DefaultController::actionSaveGradesRelease:386-391` passa `$frequency` na posição de `$stage` (ignora frequência).
     - `ChageStudentStatusByGradeUsecase:103,105` usa `$frequency == null` (trata `0` e `0.0` como `null`), L28 cria propriedade dinâmica `$this->$stage = $stage` (`E_DEPRECATED` no PHP 8.3), e `ChangeEnrollmentStatusUsecase:39` acessa `$this->gradeResult->status` inexistente (`E_WARNING`).
     - `ApplyFormulaOnGradesUsecase:69` lança `DivisionByZeroError` quando pesos somam `0` (ex.: RF por peso `0/0`), enquanto `CalculateNumericGradeUsecase:349` retorna `0` e `CalculateFinalMediaUsecase:55` converte `weight = 0` das unidades em `1` via `!= null`.
     - `ApplyFormulaOnGradesUsecase:73` trunca (`floor(x*10)/10`) enquanto `CalculateNumericGradeUsecase:59,146` arredonda (`round(x, 1)`); `CalculateFinalMediaUsecase:131-135` inverte `[weight_final_recovery, weight_final_media]` aplicados a `[finalMedia, rfGrade]`; e `has_final_recovery = 1` sem unidade `RF` (L75, L125) gera warnings e cai no `default: OP_SUM`.
- **Verificações executadas:**
  - `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run --diff` (exit 0) + `php -l` nos 4 novos arquivos PHP (0 erros).
  - `./vendor/bin/phpunit` completo (`Tests: 127, Assertions: 358, Incomplete: 5`, exit 0).
  - `./vendor/bin/phpunit --testsuite Integration --filter GradesGoldenMaster` executado duas vezes seguidas: mesmo resultado determinístico, `snapshot.json` inalterado.
  - `git status --short app` (vazio).
  - `scripts/check-task-scope --validate-cards` (123 cards OK) e `ScopeChecker` nos 6 arquivos criados (0 violações).
  - *(Nota local: `composer ci:lint` em paralelo teve I/O error transitório no virtiofs do Docker Desktop no Windows; todos os 4 arquivos novos passaram `php -l` e `.php-cs-fixer.src.php` com exit 0, e o CI em Linux revalida `ci:lint` completo no PR.)*
