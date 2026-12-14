---
id: R4-CLASSROOM-15
title: "classroom (SVC-6): extrair a ordem diária das matrículas (ordem alfabética e ordem escolhida) para ReorderEnrollmentsService"
release: R4
module: classroom
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-andamento
depends_on: [R4-CLASSROOM-14, R4-CLASSROOM-08]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3, services) e seção 8.6 (onda 1, SVC-n)"
write_scope:
  - app/src/Classroom/Domain/DailyOrderPolicy.php
  - app/src/Classroom/Application/ReorderEnrollmentsInput.php
  - app/src/Classroom/Application/ReorderEnrollmentsResult.php
  - app/src/Classroom/Application/ReorderEnrollmentsService.php
  - app/src/Classroom/Infrastructure/Yii/EnrollmentOrderRepository.php
  - app/modules/classroom/controllers/DefaultController.php
  - phpstan/baseline/classroom.neon
  - tests/Unit/Classroom/Domain/DailyOrderPolicyTest.php
  - tests/Unit/Classroom/Application/ReorderEnrollmentsServiceTest.php
  - tests/Integration/Classroom/ServiceParity/ReorderEnrollmentsParityTest.php
  - tests/_data/classroom-golden-master/batches.accepted-divergences.json
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/Integration/Classroom/ServiceParity/EnrollmentOrderInfrastructureTest.php
  - tests/Integration/Classroom/ServiceParity/BatchUpdateEnrollmentsParityTest.php
read_only:
  - app/src/Classroom/Application/BatchUpdateEnrollmentsService.php
  - app/models/StudentEnrollment.php
  - js/classroom/form/_initialization.js
  - js/classroom/form/functions.js
  - tests/Integration/Classroom/GoldenMaster/**
  - tests/_data/classroom-golden-master/batches.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Classroom/GoldenMaster/**
  - tests/_data/classroom-golden-master/batches.snapshot.json
acceptance:
  - "composer lint && composer analyse   (app/src/Classroom no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Classroom"
  - "composer test:integration -- --filter 'ClassroomBatchGoldenMaster|ReorderEnrollmentsParity'   (golden master do card 08 sem alteração)"
  - "composer test:integration -- --filter ContainerServices"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-15 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-15: classroom (SVC-6): extrair a ordem diária das matrículas (ordem alfabética e ordem escolhida) para ReorderEnrollmentsService

## Contexto
Sexto card SVC do [R4-CLASSROOM](R4-CLASSROOM.md). Duas actions pequenas de `app/modules/classroom/controllers/DefaultController.php` (linhas da árvore sem a integração com o SEDSP, depreciada no PR #1354), as únicas chamadas por AJAX do JS da aba "Ordem diária" (`js/classroom/form/_initialization.js` ≈L80–116 e `functions.js` ≈L461–498), já protegidas pelo SEC-4 ([R4-CLASSROOM-04](R4-CLASSROOM-04.md): lista de inteiros, todas as matrículas de uma turma da escola) e caracterizadas no [R4-CLASSROOM-08](R4-CLASSROOM-08.md):
- `actionUpdateDailyOrder` (≈L823–855): carrega as matrículas por `findAllByPk`, ordena os **nomes** com `sort()` (ordem de bytes: acento vai depois), atribui `daily_order = posição + 1` por `array_search` do nome (**nomes iguais ficam com a mesma posição**), chama `$enrollment->save()` (retorno ignorado) e devolve `[{id, name, daily_order}]` ordenado por `daily_order`.
- `actionChangeEnrollments` (≈L857–882): reordena as matrículas carregadas pela posição do id na lista postada, grava `daily_order = i + 1` e devolve a lista na **mesma** ordem.

O contrato com o JS é o JSON acima, lido com `JSON.parse` (a resposta sai sem cabeçalho de tipo): **não mude o formato**.

Regra pura: a atribuição de posições (as duas variantes, com os defeitos). Persistência: o repositório carrega e grava; o service é a orquestração.

## Objetivo
As duas actions só montam o `Input`, chamam o `ReorderEnrollmentsService` e respondem o mesmo JSON; a regra de posição é pura e testada; a ordem passa a ser gravada numa transação.

## Passos
1. **Confirme a rede:** `ClassroomBatchGoldenMaster` verde, duas vezes, no código atual.
2. **`Domain/DailyOrderPolicy`:** `alphabetical(array<int, string> $namesById): array<int, int>` (reproduz `sort()` + `array_search`, inclusive nomes iguais na mesma posição) e `explicit(list<int> $ids, list<int> $loaded): array<int, int>`. Testes com nomes `Ana`, `ana`, `Álvaro`, `Zeca`, dois `João Silva` e ids repetidos, ausentes e fora de ordem.
3. **`Application/`:** `ReorderEnrollmentsInput::fromArray(mode, list)` (inteiros, sem vazio), `ReorderEnrollmentsResult` (lista `{id, name, daily_order}`), `ReorderEnrollmentsService::handle(Input, UserContext)`: valida o conjunto pela política do SEC-4 e grava dentro de `TransactionManager::transactional`.
4. **`Infrastructure/Yii/EnrollmentOrderRepository`:** carrega as matrículas com o nome do aluno (sem N+1 se for simples, mantendo a ordem de retorno de hoje) e grava `daily_order`. **Preserve** que uma matrícula que não salva não interrompe o lote e não vira erro (hoje o `save()` ignora o retorno); registre no Handoff quantas falhas o golden master mostra.
5. **Actions:** `Input`, service e o mesmo `echo json_encode($result)`; erros pelo `ExceptionMapper` (400/403/404, como definidos no card 04).
6. **Testes:** unitário do service (porta falsa e `FakeTransactionManager`) e **paridade** `ReorderEnrollmentsParityTest` contra `batches.snapshot.json` (só leitura), exceto o registrado em `batches.accepted-divergences.json` (a transação pode mudar o estado após falha no meio; só com a decisão da pergunta 3).
7. **Baseline do PHPStan:** apague as entradas que deixaram de existir.

## Fora de escopo
- Corrigir a ordem de bytes com acento e a posição repetida de nomes iguais (decisão de produto, issue do card 08).
- O JS da aba (cards de JS) e a aba em si.
- Lotes de matrícula (card 14).

## Critérios de aceite
- [ ] As duas actions não carregam nem gravam matrícula.
- [ ] O golden master do card 08 passa sem alteração; a paridade passa.
- [ ] Os defeitos (nomes iguais, ordem de bytes) seguem presentes e cobertos por teste de caracterização e por teste de bug incompleto.
- [ ] `Domain` e `Application` limpos; PHPStan máximo sem baseline; cobertura de pelo menos 80% no código novo.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Classroom
composer test:integration -- --filter "ClassroomBatchGoldenMaster|ReorderEnrollmentsParity"   # esperado: verde
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/Classroom/GoldenMaster tests/_data/classroom-golden-master/batches.snapshot.json   # esperado: vazio
```
Com a mesma turma de teste, chame `updateDailyOrder` e `changeEnrollments` por POST (com o token) antes e depois do PR e compare o JSON devolvido: idêntico. Navegador (aba "Ordem diária"): `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
