---
id: R4-CLASSROOM-12
title: "classroom (SVC-3): extrair DeleteClassroomService e deixar actionDelete magra"
release: R4
module: classroom
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-andamento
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
- [ ] `actionDelete` não abre transação e não toca o banco.
- [ ] O golden master do card 07 passa sem alteração; a paridade passa sem divergência.
- [ ] `Domain` e `Application` limpos; PHPStan máximo sem baseline; cobertura de pelo menos 80% no código novo.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Classroom
composer test:integration -- --filter "ClassroomDeleteGoldenMaster|DeleteClassroomParity"   # esperado: verde
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/Classroom/GoldenMaster tests/_data/classroom-golden-master/delete.snapshot.json   # esperado: vazio
```
Na base de desenvolvimento: excluir uma turma `ZZ-SMOKE-*` sem matrículas pela lista e conferir `valid:true`, a linha de `log` e o desaparecimento da turma; repetir com matrícula (mensagem de recusa). Navegador: `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
