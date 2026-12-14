---
id: R4-CLASSROOM-14
title: "classroom (SVC-5): extrair os lotes de matrícula (admissão, etapa e situação, transporte, rematrícula) e tirar a consulta de dentro das views"
release: R4
module: classroom
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-12, R4-CLASSROOM-08]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3, services) e seção 8.6 (onda 1, SVC-n)"
write_scope:
  - app/src/Classroom/Domain/EnrollmentBatchKind.php
  - app/src/Classroom/Domain/EnrollmentBatchPolicy.php
  - app/src/Classroom/Application/BatchUpdateEnrollmentsInput.php
  - app/src/Classroom/Application/BatchUpdateEnrollmentsResult.php
  - app/src/Classroom/Application/BatchUpdateEnrollmentsService.php
  - app/src/Classroom/Infrastructure/Yii/EnrollmentBatchRepository.php
  - app/src/Classroom/Infrastructure/Yii/ClassroomBatchEnrollmentReader.php
  - app/modules/classroom/controllers/DefaultController.php
  - app/modules/classroom/views/default/batchupdate.php
  - app/modules/classroom/views/default/batchupdatenrollment.php
  - app/modules/classroom/views/default/batchupdatetotal.php
  - app/modules/classroom/views/default/batchupdatetransport.php
  - phpstan/baseline/classroom.neon
  - tests/Unit/Classroom/Domain/EnrollmentBatchKindTest.php
  - tests/Unit/Classroom/Domain/EnrollmentBatchPolicyTest.php
  - tests/Unit/Classroom/Application/BatchUpdateEnrollmentsServiceTest.php
  - tests/Integration/Classroom/ServiceParity/BatchUpdateEnrollmentsParityTest.php
  - tests/Integration/Classroom/ServiceParity/BatchEnrollmentInfrastructureTest.php
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/_data/classroom-golden-master/batches.accepted-divergences.json
read_only:
  - app/models/StudentEnrollment.php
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
  - "composer test:integration -- --filter 'ClassroomBatchGoldenMaster|BatchUpdateEnrollmentsParity'   (golden master do card 08 sem alteração)"
  - "git grep -nE 'StudentEnrollment::model\\(\\)|CDbCriteria' -- app/modules/classroom/views   (sem resultados)"
  - "composer test:integration -- --filter ContainerServices"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-14 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-14: classroom (SVC-5): extrair os lotes de matrícula (admissão, etapa e situação, transporte, rematrícula) e tirar a consulta de dentro das views

## Contexto
Quinto card SVC do [R4-CLASSROOM](R4-CLASSROOM.md) e primeiro a mexer em **matrícula** depois do SEC-4 ([R4-CLASSROOM-04](R4-CLASSROOM-04.md), que já valida chaves, turma e escola, e é a versão que o golden master do [R4-CLASSROOM-08](R4-CLASSROOM-08.md) caracteriza). Quatro actions de `app/modules/classroom/controllers/DefaultController.php` (linhas da árvore sem a integração com o SEDSP, depreciada no PR #1354) são a mesma regra com campos diferentes:
- `actionBatchupdate` (≈L280–297): `admission_type` e `current_stage_situation`;
- `actionBatchUpdateTotal` (≈L299–323): `edcenso_stage_vs_modality_fk` e `status`; o `SELECT` fixo das etapas (≈L313–318, ids 1, 2, 14 a 21, 39 a 41, 69 e 70) é **um dos seis pontos de SQL cru do inventário**;
- `actionBatchUpdateTransport` (≈L325–351): marcado grava `'1'`, `'2'` e `'1'` em `public_transport`, `transport_responsable_government` e `vehicle_type_bus`; desmarcado grava `'0'` e `''`, `''`;
- `actionBatchupdatEnrollment` (≈L353–389): `reenrollment` `'1'` ou `'0'`; a lista usa `JOIN student_identification` ordenada por `s.name` (outro ponto cru, já parametrizado pelo R0-SQL-08).

As **views consultam o banco**: `batchupdate.php`, `batchupdatetotal.php` e `batchupdatetransport.php` montam um `CDbCriteria` (≈L30–38 de cada) e chamam `StudentEnrollment::model()->findAll($criteria)`; `batchupdatenrollment.php` recebe `$enrollments` do action. O contrato desejado é o da `.agents/rules/php-standards.md`: a view só renderiza.

Regra pura: o mapa campo-por-tipo de lote e os valores de transporte; a verificação "todas as matrículas pertencem à turma e a turma à escola" que o SEC-4 pôs no controller passa a política.

## Objetivo
Um `BatchUpdateEnrollmentsService` aplica os quatro lotes (validando tudo antes de gravar, numa transação), um leitor entrega às views as matrículas da turma, e as views não consultam mais o banco.

## Passos
1. **Confirme a rede:** `ClassroomBatchGoldenMaster` verde, duas vezes, no código atual.
2. **`Domain/`:** `EnrollmentBatchKind` (enum com os campos e os valores aceitos de cada tipo, incluindo o mapa de transporte) e `EnrollmentBatchPolicy` (matrículas da turma e da escola; ids inteiros; valor dentro das opções). Testes de provider de dados com cada campo e as rejeições (400, 403, 404) do card 08.
3. **`Application/`:** `BatchUpdateEnrollmentsInput::fromArray(kind, classroomId, array $post)` descarta chaves que não são inteiras (`YII_CSRF_TOKEN`) e valida o formato; `BatchUpdateEnrollmentsResult` (matrículas alteradas); `BatchUpdateEnrollmentsService::handle(Input, UserContext)` valida **tudo** antes de gravar e grava dentro de `TransactionManager::transactional`.
4. **`Infrastructure/Yii/`:** `EnrollmentBatchRepository` (carrega as matrículas por ids e turma, grava por atributo com `update([...])` como hoje) e `ClassroomBatchEnrollmentReader` (as matrículas da turma com o nome do aluno, ordem `s.name`, em DTO). As opções de etapa de `batchUpdateTotal` viram constante do `Domain` e consulta por `IN` parametrizado; **mantenha a ordem** que o `SELECT` sem `ORDER BY` devolvia (por id; confirme no golden master).
5. **Views:** receba a lista pelo action e imprima com `CHtml::encode` (o SEC-4 já escapou); sem `CDbCriteria`, sem `findAll`. A estrutura HTML e as classes ficam iguais (o CSS é de outro card).
6. **Actions:** `loadClassroomOfSession`, `Input`, service, `ExceptionMapper`; o `render` passa `modelClassroom`, `enrollments` e, no total, `optionsStage`. Os códigos de erro e o redirecionamento ficam como no card 04.
7. **Testes:** unitário do service (fake de repositório e `FakeTransactionManager`: nada é gravado se uma linha é inválida) e **paridade** `BatchUpdateEnrollmentsParityTest` contra `batches.snapshot.json`, exceto o registrado em `batches.accepted-divergences.json` (por exemplo, falha de `update()` no meio do lote, que agora desfaz tudo; só com a decisão da pergunta 3).
8. **Baseline do PHPStan:** apague as entradas que deixaram de existir.

## Fora de escopo
- `updateDailyOrder` e `changeEnrollments` (R4-CLASSROOM-15).
- CSS e `style=` das telas de lote (R4-CLASSROOM-21); remover `actionBatchupdate` (pergunta 4 do épico).
- Regras de matrícula do model, situação da matrícula e `StudentEnrollment` (`app/models/**`).
- O `FEAT_CLASSROOM_UPDATE_*_ENROLLMENT_BATCH` do RBAC (pergunta 1).

## Critérios de aceite
- [x] As quatro views não têm `StudentEnrollment::model()` nem `CDbCriteria`.
- [x] O golden master do card 08 passa sem alteração; a paridade passa, com as divergências (se houver) registradas e aprovadas.
- [x] Linha inválida ou de fora da turma não grava **nenhuma** linha do lote.
- [x] `Domain` e `Application` limpos; PHPStan máximo sem baseline; cobertura de pelo menos 80% no código novo.
- [x] O HTML das quatro telas é idêntico ao de antes para a mesma turma (comparação por `diff`).
- [x] A pessoa responsável revisou o diff (matrícula).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Classroom
composer test:integration -- --filter "ClassroomBatchGoldenMaster|BatchUpdateEnrollmentsParity"   # esperado: verde
git grep -nE "StudentEnrollment::model\(\)|CDbCriteria" -- app/modules/classroom/views   # esperado: sem resultados
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/Classroom/GoldenMaster tests/_data/classroom-golden-master/batches.snapshot.json   # esperado: vazio
```
Salve o HTML de `?r=classroom/default/batchUpdateTotal&id=<turma>` (e dos outros três lotes) antes e depois com o mesmo usuário: `diff` vazio. Navegador: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação).

## Handoff
- **Feito:**
  - `Domain`: `EnrollmentBatchKind` (campos, valores aceitos e valores gravados de cada lote, inclusive o mapa de transporte e as constantes `STAGE_OPTION_IDS` e `STATUS_IDS`) e `EnrollmentBatchPolicy` (existência, turma e valores, nessa ordem).
  - `Application`: `BatchUpdateEnrollmentsInput` (descarta chaves não inteiras, como `YII_CSRF_TOKEN`), `BatchUpdateEnrollmentsResult` e `BatchUpdateEnrollmentsService::handle()` (valida tudo, depois grava em `TransactionManager::transactional`).
  - `Infrastructure/Yii`: `EnrollmentBatchRepository` (relê por pk e `update([colunas])`, preservando o `CTimestampBehavior`) e `ClassroomBatchEnrollmentReader` (lista das telas e opções de etapa por `IN` parametrizado).
  - Controller: as 4 actions de lote magras (`applyEnrollmentBatch`); `collectBatchEnrollments` saiu. Views: `batchupdate`, `batchupdatetotal` e `batchupdatetransport` deixaram de consultar o banco (sem `CDbCriteria` nem `StudentEnrollment::model()`); as 4 telas só imprimem a lista entregue pela action (`enrollments`, array por linha com `id`, `studentName` e o campo do lote; o total recebe também `optionsStage`), mantendo o `CHtml::encode`.
  - Testes: unitários de Kind e Policy (providers de cada campo e das rejeições 400/403/404) e do service (fakes e `FakeTransactionManager`: nada grava se uma linha é inválida), `BatchUpdateEnrollmentsParityTest` (44 cenários = 71 do snapshot menos os 27 da ordem diária, que são do card 15), `BatchEnrollmentInfrastructureTest` e `ClassroomAccessRulesTest` reapontado.
- **Decisões:**
  - **Transação (decisão do usuário em 2026-12-11):** o lote grava dentro de `transactional` (fecha a parte dos lotes da issue #1459); a validação continua toda antes de gravar. Não muda nenhum cenário do snapshot (falha real de `update()` no meio do lote não estava coberta): **sem `batches.accepted-divergences.json`**, e o teste de paridade afirma que ele não existe. Um teste novo prova que falha na 3ª linha desfaz o lote inteiro (SAVEPOINT).
  - **Contrato SEC-4 preservado (aprovado pelo usuário):** 404 (existência), depois 403 (turma), depois 400 (valores); lote com item inválido não grava nada; chaves não inteiras ignoradas; mensagens e códigos iguais aos do legado (`The requested page does not exist.`, `Acesso negado.`, `Requisição inválida.`).
  - **Transporte desmarcado grava NULL explícito** nas duas colunas (o legado atribuía `''` e o typecast do Yii convertia em NULL; mesmo resultado no banco; issue #1460). O card dizia "texto vazio", impreciso.
  - `isChecked` reproduz o `!empty()` do legado (`'0'`, `''`, `0`, `false`, `null`, `[]` e campo ausente são desmarcados; `'on'` e `'false'` são marcados); `empty()` é proibido pelo PHPStan em `app/src`.
  - `STATUS_IDS` duplica as chaves de `StudentEnrollment::getListStatus()` (o Domain não importa o model); `BatchEnrollmentInfrastructureTest` confere que as duas listas são iguais.
  - O service ainda confere a escola da turma contra a da sessão (404), defesa extra além do `loadModel` da action.
  - A lista das telas usa `ORDER BY s.name, e.id` (o legado era só `s.name`, com empate indeterminado; o desempate por id é o que o golden master do card 08 fixou). As opções de etapa saem de `IN` parametrizado sem `ORDER BY`, como o `SELECT` fixo antigo (ordem por id na prática).
  - Sem DTO dedicado: `enrollments` é array por linha, como o `ClassroomEnrollmentReader` do card 11 (o `write_scope` não tinha arquivo de DTO).
  - **Ampliações do `write_scope` aprovadas pelo usuário:** `ClassroomAccessRulesTest` (os testes do SEC-4 liam por texto os corpos das actions de lote; reapontados para action, `Input`, `Policy`, service, views e leitor, mantendo e reforçando as garantias; os de `updateDailyOrder` e `changeEnrollments` ficaram intactos) e `BatchEnrollmentInfrastructureTest` (novo).
  - `updateDailyOrder` e `changeEnrollments` não foram tocados (card 15).
- **Gates (QA, MySQL 8.0 descartável, PHP 8.3.13):**
  | Comando | Resultado |
  |---|---|
  | `ClassroomBatchGoldenMaster\|BatchUpdateEnrollmentsParity\|BatchEnrollmentInfrastructure\|ClassroomAccessRules` | OK, 51 testes (4 incompletos: bugs preservados do golden master); paridade verde na primeira execução, sem divergência |
  | GM, paridade e infra de create, update e delete + `ContainerServices` | OK, 130 testes, 0 falhas |
  | Unit completa | OK, 948 testes |
  | Integration completa 2x | OK, 410 testes, 0 falhas (2 skipped preexistentes) |
  | HTML das 4 telas, antes x depois | **idêntico**: 12 páginas por versão (turma de 6 matrículas com `Álvaro`, `Ana`, `ana`, dois `João Silva`, `Zeca` e NULLs; turma de 1; turma vazia), renderizadas com `CController::renderInternal` na `CWebApplication` mínima do teste (views antigas da base consultando o banco x views novas com `ClassroomBatchEnrollmentReader`); `diff -r` vazio byte a byte |
  | PHPStan `phpstan.src.neon` e `phpstan.legacy.neon` | OK (legacy: só ruído de caminhos `C:\` do sedsp); `classroom.neon` não mudou |
  | `git grep` de `Yii::app()` e superglobais em Domain e Application; de `StudentEnrollment::model()` e `CDbCriteria` nas views | vazio |
  | php-cs-fixer src e dist (controller e 4 views) | limpo |
  | `check-task-scope` | OK, 19 arquivos no `write_scope` |
  | Cobertura pcov | 100% de linhas em Kind, Policy, Input, Result, Service (Unit), Repository e Reader (Integration) |
  | Diff do GM e do snapshot contra a base | vazio |
  | Guardião | APROVADO COM RESSALVAS (sem bloqueante) |
- **Pendências e issues:** nenhuma issue nova; #1459 (transação nos lotes) fica resolvida só na parte dos lotes de matrícula (a ordem diária é do card 15); #1460 coberta. Próximo: card 15 (ordem diária e `changeEnrollments`, com a correção decidida pelo usuário: posições distintas para nomes iguais e ordenação por collation pt_BR; issues #1457 e #1458).
- **Riscos:**
  - **Revisão humana do diff obrigatória (matrícula):** `EnrollmentBatchKind::valuesToWrite` (NULL do transporte e `isChecked` x `!empty`), `EnrollmentBatchPolicy` e o service (ordem 404/403/400; que `classroomsOf` cobre todos os ids antes da validação), `EnrollmentBatchRepository::update` (que o `updated_at` continua carimbado) e a ordem de empate das telas.
  - A transação muda o efeito de uma falha tardia: antes as linhas anteriores ficavam gravadas, agora o lote todo é desfeito.
  - Falha de `update()` (antes ignorada em silêncio) agora lança `BusinessRuleException`, que a action não captura e sobe como erro 500 (o `ErrorHandler` não foi rastreado); o `StudentEnrollment` só tem o `CTimestampBehavior`, que não recusa, então é praticamente inatingível.
  - A paridade não executa o controller: a ligação action → service só é garantida pelo `ClassroomAccessRulesTest` (texto) e pela revisão humana. Não verificado: E2E no navegador, smoke HTTP na base de desenvolvimento, layout e assets via HTTP, e o estado depois de um POST real fora do golden master.
  - Baixo: os docblocks de `EnrollmentBatchKind` citam `!empty()` por extenso; cada linha do lote relê a matrícula por pk (uma consulta a mais por linha).
