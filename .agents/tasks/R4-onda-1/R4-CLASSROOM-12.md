---
id: R4-CLASSROOM-12
title: "classroom (SVC-3): extrair DeleteClassroomService e deixar actionDelete magra"
release: R4
module: classroom
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-11, R4-CLASSROOM-07]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3, services) e seção 8.6 (onda 1, SVC-n)"
write_scope:
  - app/src/Classroom/Domain/ClassroomDeletionPolicy.php
  - app/src/Classroom/Application/DeleteClassroomInput.php
  - app/src/Classroom/Application/DeleteClassroomResult.php
  - app/src/Classroom/Application/DeleteClassroomService.php
  - app/src/Classroom/Application/ClassroomAuditLog.php
  - app/src/Classroom/Infrastructure/Yii/ClassroomDeletionRepository.php
  - app/src/Classroom/Infrastructure/Yii/YiiClassroomAuditLog.php
  - app/modules/classroom/controllers/DefaultController.php
  - phpstan/baseline/classroom.neon
  - tests/Unit/Classroom/Domain/ClassroomDeletionPolicyTest.php
  - tests/Unit/Classroom/Application/DeleteClassroomServiceTest.php
  - tests/Integration/Classroom/ServiceParity/DeleteClassroomParityTest.php
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/Unit/Classroom/Application/CreateClassroomServiceTest.php
  - tests/Unit/Classroom/Application/UpdateClassroomServiceTest.php
read_only:
  - app/src/Classroom/Application/UpdateClassroomService.php
  - app/src/Shared/Db/TransactionManager.php
  - app/models/Classroom.php
  - tests/Integration/Classroom/GoldenMaster/**
  - tests/_data/classroom-golden-master/delete.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Classroom/GoldenMaster/**
  - tests/_data/classroom-golden-master/delete.snapshot.json
acceptance:
  - "composer lint && composer analyse   (app/src/Classroom no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Classroom"
  - "composer test:integration -- --filter 'ClassroomDeleteGoldenMaster|DeleteClassroomParity'   (golden master do card 07 sem alteração)"
  - "composer test:integration -- --filter ContainerServices"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-12 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-12: classroom (SVC-3): extrair DeleteClassroomService e deixar actionDelete magra

## Contexto
Terceiro card SVC do [R4-CLASSROOM](R4-CLASSROOM.md). Extrai `actionDelete` (`app/modules/classroom/controllers/DefaultController.php` ≈L677–709, árvore sem a integração com o SEDSP, depreciada no PR #1354). O golden master do [R4-CLASSROOM-07](R4-CLASSROOM-07.md) é o árbitro; o SEC-3 ([R4-CLASSROOM-03](R4-CLASSROOM-03.md)) já exige POST, papel e escola.

Hoje (conferido no código): a action carrega a turma e os vínculos de professor (≈L679–680), abre a transação (≈L681) e, dentro dela, recusa a exclusão se houver matrículas (≈L683–687) e depois se houver professores vinculados (≈L689–691), apaga os `StudentAeeRecord` da turma (≈L693), apaga a turma, grava o log `'D'` e confirma (≈L695–698), e responde JSON `{valid, message}`. Qualquer exceção desfaz a transação e vira `valid=false` com a mensagem (≈L702–708). Não há chamada externa: a regra é toda local e já é atômica, então este card **não muda comportamento**.

## Objetivo
`actionDelete` só monta o `Input`, chama o `DeleteClassroomService` e responde o mesmo JSON; as regras de exclusão têm testes.

## Passos
1. **Confirme a rede:** o golden master do card 07 verde, duas vezes, no código atual.
2. **`Domain/ClassroomDeletionPolicy`:** decide, a partir da contagem de matrículas e de vínculos de professor, a recusa e a **mensagem exata** (`Não foi possível excluir a turma porque existem alunos matriculados.` primeiro; `Não se pode remover turma com professores vinculados.` depois). Teste unitário com as quatro combinações.
3. **`Application/`:** `DeleteClassroomInput` (id inteiro), `DeleteClassroomResult` (`valid`, `message`), `DeleteClassroomService::handle(Input, UserContext)`. Falha de qualquer etapa devolve `valid=false` com a mensagem de hoje (`Falha ao excluir a turma.` ou a da regra); **nenhum `catch` engole o erro e responde sucesso**.
4. **`Infrastructure/Yii/ClassroomDeletionRepository`:** contagens (por `findAllByAttributes`, sem concatenar SQL), `StudentAeeRecord` por turma, apagar a turma; usa `YiiClassroomAuditLog` (`'D'`, ampliando a porta do card 10).
5. **Transação:** o service chama `TransactionManager::transactional` em volta de conferir, apagar os registros de AEE, apagar a turma e gravar o log, como hoje.
6. **Action:** `loadClassroomOfSession` (SEC), `Input`, service, `ExceptionMapper` e o mesmo `echo json_encode(['valid' => ..., 'message' => ...])` (o `afterDelete` de `index.php`, ≈L130–135, lê `data.valid` e `data.message`). Mantenha o `Yii::log(..., 'system.controllers.ClassroomController')` do erro.
7. **Testes:** unitário do service com repositório falso e `FakeTransactionManager` (os cenários (a) a (f) do card 07); **paridade** `DeleteClassroomParityTest` contra `delete.snapshot.json`, **sem divergência aceita** (a regra não muda).
8. **Baseline do PHPStan:** apague as entradas que deixaram de existir.

## Fora de escopo
- Mudar a regra, a mensagem ou o formato do JSON; o JS e o `CGridView`.
- `app/models/**`.

## Critérios de aceite
- [x] `actionDelete` não abre transação e não toca o banco.
- [x] O golden master do card 07 passa sem alteração; a paridade passa sem divergência.
- [x] `Domain` e `Application` limpos; PHPStan máximo sem baseline; cobertura de pelo menos 80% no código novo.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Classroom
composer test:integration -- --filter "ClassroomDeleteGoldenMaster|DeleteClassroomParity"   # esperado: verde
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/Classroom/GoldenMaster tests/_data/classroom-golden-master/delete.snapshot.json   # esperado: vazio
```
Na base de desenvolvimento: excluir uma turma `ZZ-SMOKE-*` sem matrículas pela lista e conferir `valid:true`, a linha de `log` e o desaparecimento da turma; repetir com matrícula (mensagem de recusa). Navegador: `.agents/rules/e2e-testing.md`.

## Handoff
- **Feito:**
  - `Domain/ClassroomDeletionPolicy`: decide a recusa pela contagem de matrículas e de vínculos de professor, com as mensagens exatas (matrículas primeiro).
  - `Application`: `DeleteClassroomInput`, `DeleteClassroomResult`, `DeleteClassroomService::handle()`; a porta `ClassroomAuditLog` ganhou `deleted()` (log `'D'`).
  - `Infrastructure/Yii`: `ClassroomDeletionRepository` (`countByAttributes` com bind, apagar AEE só da turma, `delete()` do model; faz o `Yii::import` do módulo `aeerecord`, que só o `ClassroomModule::init()` importa) e `YiiClassroomAuditLog::deleted`.
  - `actionDelete` magra: `loadClassroomOfSession`, `Input`, service, `Yii::log` do erro e o mesmo JSON `{valid, message}`; `postOnly + delete` e `accessControl` intactos; não abre transação nem toca o banco. Baseline `classroom.neon` só diminuiu (saiu a entrada de `isset($transaction)`).
  - Testes: unitários da Policy (4 combinações) e do service (fakes e `FakeTransactionManager`), `DeleteClassroomParityTest`; dublês anônimos da porta do log em `CreateClassroomServiceTest` e `UpdateClassroomServiceTest` ganharam o método `deleted()` vazio (sem mudar asserção); `ClassroomAccessRulesTest` reapontado.
- **Decisões:**
  - O card **não muda comportamento**: sem `delete.accepted-divergences.json` (o teste de paridade afirma que ele não existe); `delete.snapshot.json` e `tests/Integration/Classroom/GoldenMaster/**` intactos.
  - **Bugs preservados de propósito:** #1451 (turma com regra de nota não exclui por FK), #1452 (mensagem crua do banco no JSON), #1453 (AEE apagado sem aviso nem log), #1454 (só a primeira recusa). O service captura `\Exception` como o legado e devolve `valid=false` com `getMessage()` cru; nenhum catch responde sucesso.
  - **Transação:** contagens, AEE, delete e log dentro de `TransactionManager::transactional`; toda recusa lança dentro. A paridade captura `committed`/`rolled_back` com um `TransactionManager` de teste com `SAVEPOINT` (o `YiiTransactionManager` reaproveita a transação externa do `IntegrationTestCase`), a mesma técnica do runner do card 07.
  - Sem `ExceptionMapper` na action: o legado respondia sempre JSON `{valid, message}`; só o `NotFoundException` do service (corrida entre o load e o service) vira `CHttpException(404)`.
  - `countByAttributes` no lugar do `findAllByAttributes` do card (mesmo resultado, sem carregar linhas).
  - O log de auditoria segue por parâmetro opcional (issue #1499).
  - **Ampliações do `write_scope` aprovadas pelo usuário:** `ClassroomAccessRulesTest` (o teste de `actionDelete` lia o corpo antigo por texto; reapontado mantendo POST, papel e escola da sessão, com asserções a mais), `CreateClassroomServiceTest` e `UpdateClassroomServiceTest` (só o método `deleted()` no dublê).
- **Gates (QA, MySQL 8.0 descartável, PHP 8.3.13):**
  | Comando | Resultado |
  |---|---|
  | `ClassroomDeleteGoldenMaster\|DeleteClassroomParity` | OK, 8 testes (4 incompletos: #1451 a #1454); paridade verde na primeira execução |
  | `Classroom\|ContainerServices` (GM, paridade e infra de create e update, regras de acesso) | OK, 111 testes, 0 falhas |
  | Unit completa | OK, 875 testes |
  | Integration completa 2x | OK, 390 testes, 0 falhas (2 skipped preexistentes) |
  | PHPStan `phpstan.src.neon` e `phpstan.legacy.neon` | OK (legacy: só ruído de caminhos `C:\` do sedsp) |
  | `git grep` de `Yii::app()` e superglobais em Domain e Application | vazio |
  | php-cs-fixer src e dist nos arquivos alterados | limpo |
  | `check-task-scope` | OK, 16 arquivos no `write_scope` |
  | Cobertura pcov | Policy, Input e Result 100%; Service 100% (Unit) e 95,24% (Integration); Repository 93,33% (Integration) |
  | Diff do GM e do snapshot contra a base | vazio |
  | Guardião | APROVADO COM RESSALVAS (sem bloqueante) |
- **Pendências e issues:** nenhuma issue nova; #1499 (contrato do log de auditoria) segue valendo. Próximos: cards 14 e 15 (lotes e ordem diária, com a correção decidida pelo usuário).
- **Riscos:**
  - O controller mudou de forma: **revisão humana do diff obrigatória** (`actionDelete`: `loadClassroomOfSession` antes do service com retorno descartado de propósito; `Yii::log` só quando `!valid`; JSON idêntico para o `afterDelete` de `index.php`; `catch (NotFoundException)`).
  - A paridade não executa o controller: reproduz o que a action faz em volta do service (`loadClassroomOfSession` copiado), então um desvio entre a cópia e a action real só seria visto por teste estático (`ClassroomAccessRulesTest`) ou por smoke. Não verificado: smoke na base de desenvolvimento (turma `ZZ-SMOKE-*` sem matrículas: `valid:true`, linha em `log`, turma sumindo; repetir com matrícula: mensagem de recusa) e E2E no navegador.
  - Baixo: `ClassroomDeletionRepository::delete()` relê a turma com `findByPk` (uma leitura a mais, dentro da transação); o `id` do log `'D'` passou de string para int (a coluna aceita).
