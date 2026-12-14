---
id: R4-CLASSROOM-15
title: "classroom (SVC-6): extrair a ordem diária das matrículas (ordem alfabética e ordem escolhida) para ReorderEnrollmentsService"
release: R4
module: classroom
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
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
- [x] As duas actions não carregam nem gravam matrícula.
- [x] O golden master do card 08 passa sem alteração; a paridade passa.
- [x] Os defeitos (nomes iguais, ordem de bytes) seguem presentes e cobertos por teste de caracterização e por teste de bug incompleto.
- [x] `Domain` e `Application` limpos; PHPStan máximo sem baseline; cobertura de pelo menos 80% no código novo.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Classroom
composer test:integration -- --filter "ClassroomBatchGoldenMaster|ReorderEnrollmentsParity"   # esperado: verde
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/Classroom/GoldenMaster tests/_data/classroom-golden-master/batches.snapshot.json   # esperado: vazio
```
Com a mesma turma de teste, chame `updateDailyOrder` e `changeEnrollments` por POST (com o token) antes e depois do PR e compare o JSON devolvido: idêntico. Navegador (aba "Ordem diária"): `.agents/rules/e2e-testing.md`.

## Handoff
- **Feito:**
  - `Domain/DailyOrderPolicy` (posições da ordem alfabética e da ordem escolhida, com a colação pt_BR por tabela própria de acentos, sem `intl`), `Application/ReorderEnrollmentsInput`, `ReorderEnrollmentsResult` e `ReorderEnrollmentsService::handle()` (valida tudo, depois grava em `TransactionManager::transactional`) e `Infrastructure/Yii/EnrollmentOrderRepository` (uma consulta com JOIN e binds; grava com `update(['daily_order','updated_at'])`).
  - Controller: `actionUpdateDailyOrder` e `actionChangeEnrollments` só delegam ao helper `reorderEnrollments`; o `echo json_encode` sem cabeçalho de tipo e o `nosemgrep` foram preservados; `readEnrollmentIdList` e `loadEnrollmentsOfOneClassroom` saíram.
  - Testes: `DailyOrderPolicyTest`, `ReorderEnrollmentsServiceTest` (inclui o contrato do JSON), `ReorderEnrollmentsParityTest` (27 cenários k e l; rollback por SAVEPOINT), `EnrollmentOrderInfrastructureTest` e `ClassroomAccessRulesTest` reapontado.
- **Decisões (do usuário, 2026-12-11 e hoje):**
  - **Ordem alfabética corrigida no service** (#1457 e #1458): posições distintas de 1 a N, desempate por id da matrícula, caixa e acento ignorados (Álvaro, Ana, ana, João, João, Zeca = 1 a 6). O legado dava Ana=1, João=2, João=2, Zeca=4, ana=5, Álvaro=6. As 4 divergências (k1, k2, k14, k15) estão em `batches.accepted-divergences.json`, recalculadas pelo QA contra o snapshot; o golden master e o snapshot não mudaram. `changeEnrollments` (ordem escolhida) não mudou.
  - **Gravação transacional** (#1459): falha de `update()` desfaz o lote inteiro (`BusinessRuleException`).
  - **`update()` com colunas no lugar de `save()`:** não revalida a matrícula inteira (o `save()` legado ignorava o retorno e deixava o JSON com a posição só em memória); `updated_at` continua carimbado (teste de infra). Igual ao repositório do card 14.
  - **Ampliações do `write_scope` aprovadas pelo usuário:** `ClassroomAccessRulesTest`, `EnrollmentOrderInfrastructureTest` (novo) e `BatchUpdateEnrollmentsParityTest` (do card 14: saiu só o teste que afirmava a inexistência de `batches.accepted-divergences.json`, que agora existe com cenários do grupo k).
  - Contrato SEC-4 preservado: 400 (formato), 404 (id inexistente), 403 (mais de uma turma), 404 (turma de outra escola), tudo antes de gravar; lista vazia devolve `[]` sem transação.
  - Quantas falhas de `save()` o golden master mostra: **nenhuma** (nenhum cenário do snapshot tem matrícula que deixe de salvar).
- **Gates (QA, MySQL 8.0 descartável):**
  | Comando | Resultado |
  |---|---|
  | Integration do GM de lotes + paridades + infra + `ClassroomAccessRules` | OK, 68 testes, 4 incompletos (bugs do GM, #1457, #1458 e #1459 já corrigidos no service) |
  | GM, paridade e infra de create, update e delete + `ContainerServices` | OK, 48 testes |
  | Unit completa | OK, 1007 testes |
  | Integration completa (2x, e 1x em ordem reversa) | OK, 431 testes, 2 skipped, sem efeito de ordem |
  | PHPStan `phpstan.src.neon` (máximo, sem baseline) | OK (a 1ª rodada achou 3 erros, corrigidos); legacy só com ruído `C:\` do sedsp |
  | php-cs-fixer src e dist | limpo no QA; depois dele, 2 imports sem uso e 1 faltando (`is_array`) foram acertados à mão, **sem rerodar o fixer (confira no CI)** |
  | `check-task-scope` | OK, 14 arquivos |
  | Diff do GM e do snapshot contra a base | vazio |
  | Cobertura pcov | `DailyOrderPolicy` 100% (Unit), `ReorderEnrollmentsService`, `Input` e `Result` 100%, repositório 100% |
  | JSON antes x depois (lógica literal da base, ActiveRecord real) | idêntico byte a byte em turma sem empate nem acento e em `changeEnrollments`; `id` sai `int` nos dois; com empate e acento, exatamente o previsto |
  | Guardião | APROVADO COM RESSALVAS (a ressalva, o import faltando, foi corrigida) |
- **Pendências e issues:** nenhuma issue nova. #1457, #1458 e #1459 ficam resolvidas no service; os 4 testes de bug do golden master seguem `markTestIncomplete` (o arquivo é intocável: decisão humana se quiser retirá-los). Os docblocks de `EnrollmentBatchKind.php` (card 14) citam `!empty()`; fora do escopo.
- **Riscos:**
  - **Revisão humana obrigatória (matrícula):** `DailyOrderPolicy` (tabela de acentos e desempate), `ReorderEnrollmentsService` (ordem 400/404/403/404 e validar antes de gravar), `EnrollmentOrderRepository::updateDailyOrder` e o arquivo de divergências.
  - **Mudança visível ao usuário:** a ordem alfabética muda (acento, caixa, nomes iguais).
  - **Falha de gravação vira HTTP 500:** o controller não captura `BusinessRuleException` (o `ExceptionMapper` só é usado em classdiary e grades), então cai no `errorHandler` do Yii e o AJAX mostra o erro genérico; antes o legado respondia 200. Igual ao card 14. Decisão humana: manter ou mapear para 422.
  - Limites da colação: nome em NFD, pontuação, dígitos e letras fora da tabela latina não seguem o ICU.
  - Não verificado: E2E no navegador (aba "Ordem diária"), resposta HTTP real do controller (cabeçalhos e status), dados reais de produção (apóstrofo, hífen). Uma consulta por matrícula antes do `update` (N+1, como no legado).
