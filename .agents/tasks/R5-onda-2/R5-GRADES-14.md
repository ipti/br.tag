---
id: R5-GRADES-14
title: "grades (SVC-3): criar o SaveGradesService do lançamento por avaliação (saveGrades) com transação e recálculo"
release: R5
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-13, R5-GRADES-05]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, piloto grades) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Grades/**
  - app/modules/grades/controllers/DefaultController.php
  - app/modules/grades/usecases/CalculateGradeResultsUsecase.php
  - tests/Unit/Grades/**
  - tests/Integration/Grades/Services/**
  - tests/Integration/Grades/Security/**
  - phpstan/baseline/grades.neon
read_only:
  - app/src/Shared/**
  - app/modules/grades/usecases/**
  - app/components/utils/TagUtils.php
  - app/modules/api/**
  - app/modules/grades/GradesRoutes.php
  - tests/Integration/Grades/GoldenMaster/**
  - tests/Integration/Shared/ContainerServicesTest.php
  - tests/Support/**
  - tests/_data/grades-golden-master/snapshot.json
  - tests/_data/grades-flows-golden-master/**
  - tests/_data/grades-structure-golden-master/**
  - app/modules/grades/components/GradesClassroomGuard.php
  - app/modules/grades/views/default/grades.php
  - app/modules/grades/resources/legacy/grades/_initialization.js
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/config/api.php
acceptance:
  - "composer analyse (app/src/Grades no nível máximo, sem baseline novo; `phpstan/baseline/grades.neon` só diminui)"
  - "composer test:integration -- --filter 'SaveGradesGoldenMaster|GradesGoldenMaster' (o snapshot não muda; nenhuma regravação)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "composer test:unit -- --filter Grades (cobertura das regras novas de pelo menos 80%)"
  - "git grep -nE '\\$_(POST|GET|REQUEST|SESSION)|Yii::app\\(\\)->user' -- app/src/Grades (vazio: service não lê superglobal nem sessão)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-14 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-14: grades (SVC-3): criar o SaveGradesService do lançamento por avaliação (saveGrades) com transação e recálculo

## Contexto
Terceiro card SVC do [R5-GRADES](R5-GRADES.md). Move para `app/src/Grades/Application` a gravação da tela "Notas": `DefaultController::actionSaveGrades` (≈L490–505) e o privado `saveGrades` (≈L507–576), mais o `saveGradeResults` estático (≈L642–660), cuja assinatura pública é chamada hoje só por `saveGrades` (conferir com `git grep saveGradeResults`; o runner do R2 e o `ClassroomClosureRepository` têm cópias próprias). O comportamento a preservar está descrito no [R5-GRADES-05](R5-GRADES-05.md) e no snapshot dele: nota vazia `0`, recuperação parcial vazia `null`, `isConcept` por truthiness, transação com rollback em `UndefinedRuleTypeException` (500 com a mensagem) e em qualquer outra `Exception` (500 "Erro inesperado ao salvar notas do aluno"), `save()` que falha ignorado, log em lote antes e depois.

**Pré-condição:** se o PR #1220 já estiver mesclado, o service inclui o bloqueio de lançamento (`DiaryEntryLock`) **antes** da gravação, como o R5-API-02 espera; confira a base antes de começar.


**Alinhamento com o R5-API-02:** o [R5-API-02](R5-API-02.md) (consulta e lançamento de notas para o app) deve **usar** o service deste card em vez de reimplementar. O `Input` e o `Result` daqui são o contrato; o R5-API-02 só os chama (com `UserContext` do token) e mapeia `UndefinedRuleTypeException` para 422. Isso exige `depends_on` do R5-API-02 neste card (ligação na consolidação do R5-REFINE-01) e a escolha do segundo a mergear rebasar no primeiro, porque os dois declaram `app/src/Grades/**`.

## Objetivo
`saveGrades` fica magro: monta o `SaveGradesInput`, chama o `SaveGradesService` (transação, gravação, recálculo, log) e responde o mesmo JSON; o `SaveGradesGoldenMaster` passa sem regravar.

## Passos
1. **Input e Result:** `SaveGradesInput::fromArray()` com `students` (cada aluno com `enrollmentId`, `grades[]` com `id`, `modalityId`, `value` e `concept`, e `partialRecoveriesGrades[]`), `disciplineId`, `classroomId`, `stage` e `isConcept`, preservando a leitura de `isConcept` do legado; `SaveGradesResult` com `valid`.
2. **Service:** o laço de notas e de recuperações em `TransactionManager::transactional()`; chamada ao recálculo por um **service de recálculo** (`RecalculateGradeResultsService`, que encapsula o `CalculateGradeResultsUsecase`/calculadores dos cards 12 e 13 e é reaproveitado pelo `ClassroomClosureRepository` no mesmo PR ou em card seguinte, registrando no Handoff); o log em lote por uma porta (`GradesAuditLog`, adaptador em `Infrastructure/Yii` que chama `Log::saveBatchAction` e `Grade::auditInfo`). Erros: manter as duas exceções e as duas mensagens (`CHttpException` 500) no adaptador HTTP, e uma exceção de domínio para regra indefinida que o R5-API-02 mapeia para 422.
3. **Repositório** `GradeRepository` (`Infrastructure/Yii`): `findById`, criar e salvar `Grade`, contar preenchidas (`Grade::countFilled`). Nenhum ActiveRecord sai dele.
4. **Action:** `actionSaveGrades` continua com o guarda do SEC-1 (turma e matrículas) e passa a só chamar o service e responder `{valid: true}`; remova o método privado `saveGrades` e o estático `saveGradeResults` **só se** `git grep` não achar mais chamador (senão, fachada).
5. **Testes:** unitários do domínio e do service com repositórios em memória e `FakeTransactionManager`; um teste de **paridade** (`tests/Integration/Grades/Services/`) que roda o legado e o service sobre o dataset do golden master e compara; o golden master não é regravado.
6. **Baseline do PHPStan:** apague as entradas que deixaram de existir (`reportUnmatchedIgnoredErrors` ligado). **Rebase antes do PR**: `phpstan/baseline/grades.neon` e `app/src/Grades/**` são compartilhados com o R5-API-02.

## Fora de escopo
- Mudar qualquer regra de nota, arredondamento, situação ou mensagem (divergência do golden master vai para uma pessoa).
- Corrigir os bugs do R2-GRADES-08 e os registrados nos golden masters (ficam preservados).
- A leitura (card 15), o boletim (card 16) e o `entry` (cards 20 e 26).
- O endpoint da API (R5-API-02).
- Nenhum arquivo em `app/models/**` muda (arquivo com dono): se a extração exigir mudar um model, pare e abra card de contrato.

## Critérios de aceite
- [ ] O golden master do R2 e o do card de origem seguem verdes, com o snapshot **sem alteração**.
- [ ] Nenhuma superglobal, sessão ou `Yii::app()->user` em `app/src/Grades`.
- [ ] A action tem poucas linhas (montar `Input`, chamar o service, responder) e não tem consulta nem regra.
- [ ] Cobertura de pelo menos 80% nas regras novas e `composer analyse` sem baseline novo.
- [ ] `SaveGradesGoldenMaster` segue verde **sem regravar**, incluindo rollback em regra indefinida e em exceção genérica.
- [ ] O JSON e o código HTTP que a tela `grades` lê não mudaram (conferência com o spec do R5-GRADES-21 ou manual com aprovação).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter 'SaveGradesGoldenMaster'                 # esperado: verde, snapshot sem alteração
composer test:integration -- --filter GradesGoldenMaster      # esperado: verde
git status --short tests/_data                                # esperado: vazio
git grep -nE '\$_(POST|GET|REQUEST|SESSION)|Yii::app\(\)->user' -- app/src/Grades   # esperado: vazio
php scripts/inventory-actions.php --module=grades             # esperado: actions do card sem SQL cru nem superglobal
```
Requer os contêineres `tag-app` e `mysql-test`. Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
