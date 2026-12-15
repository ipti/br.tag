---
id: R5-SCHOOL-14
title: "school (SVC-4): SchoolRoomService (criar, atualizar e excluir sala) em app/src/School"
release: R5
module: school
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-13, R5-SCHOOL-09]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/School/Application/SaveSchoolRoomInput.php
  - app/src/School/Application/SaveSchoolRoomResult.php
  - app/src/School/Application/SchoolRoomService.php
  - app/src/School/Infrastructure/Yii/SchoolRoomRepository.php
  - tests/Unit/School/Application/SchoolRoomServiceTest.php
  - tests/Integration/School/ServiceParity/SchoolRoomParityTest.php
  - tests/_data/school-golden-master/rooms.accepted-divergences.json
  - app/modules/school/controllers/SchoolController.php
  - phpstan/baseline/school.neon
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
read_only:
  - tests/_data/school-golden-master/rooms.snapshot.json
  - app/models/SchoolIdentification.php
  - app/models/SchoolStructure.php
  - app/models/ManagerIdentification.php
  - app/models/SchoolStages.php
  - app/models/SchoolRoom.php
  - app/models/Log.php
  - tests/Integration/School/GoldenMaster/**
  - tests/_data/school-golden-master/**
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - .agents/skills/tag-extract-service/SKILL.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/School/GoldenMaster/**
  - tests/_data/school-golden-master/*.snapshot.json
acceptance:
  - "composer lint && composer analyse   (app/src/School no nível máximo, sem baseline)"
  - "composer test:unit -- --filter School"
  - "composer test:integration -- --filter 'SchoolRoomGoldenMaster|SchoolRoomParity'   (golden master do card 09 sem alteração)"
  - "composer test:integration -- --filter ContainerServices"
  - "git grep -nE 'SchoolRoom::model|new SchoolRoom' -- app/modules/school/controllers/SchoolController.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-14 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-14: school (SVC-4): SchoolRoomService (criar, atualizar e excluir sala) em app/src/School

## Contexto
**Pré-condição:** o golden master citado em `depends_on` está verde e os cards SEC (01 a 05) foram mesclados. Extrair não muda regra: o que o snapshot grava é o que o service deve gravar; o que os cards SEC mudaram de propósito está em `*.accepted-divergences.json`. As linhas são da árvore de 2026-12-15; reconfira.

Quarto card SVC. Extrai das três actions de sala (`actionCreateRoom` L592–618, `actionUpdateRoom` L624–650, `actionDeleteRoom` L656–680) a gravação, com o contrato do golden master do card 09.

As três repetem o mesmo esqueleto: `findByPk` ou `new`, `attributes =`, `save()` ou `delete()`, e a resposta em dois formatos (JSON `{status, message}` em AJAX; flash e `redirect(['update', id])` fora dele). **Só a gravação vai para o service**; a escolha do formato (AJAX ou não), o `renderPartial('_roomForm')` e o `redirect` ficam no controller. A validação de unicidade do `number` **não existe** no model (e o model é arquivo com dono): o service preserva o `CDbException` do banco e o devolve num `Result` de erro; **não** a transforma em mensagem (pergunta 8 do épico; card novo se aprovada).

## Objetivo
As três actions de sala magras, com a gravação em `SchoolRoomService` e o mesmo resultado do golden master.

## Passos
1. **Confirme a rede:** `composer test:integration -- --filter SchoolRoomGoldenMaster` verde.
2. **`Application`:** `SaveSchoolRoomInput`, `SaveSchoolRoomResult` e `SchoolRoomService` (`create`, `update` e `delete`, cada um conferindo a escola pelo `UserContext`). **`Infrastructure/Yii`:** `SchoolRoomRepository`.
3. **Actions magras:** o formato da resposta, o parcial `_roomForm` e o redirect ficam no controller.
4. **Paridade** `SchoolRoomParityTest` sobre `rooms.snapshot.json`.
5. **Preserve** e registre com issue sugerida: o 500 do número duplicado.
6. **Baseline e `SchoolAccessRulesTest`:** como no card 11.

## Fora de escopo
- Validar unicidade do número da sala (model com dono; pergunta 8 do épico).
- O `<script>` do modal (card 19) e a tela (card 21).
- Criar, atualizar e excluir escola.

## Critérios de aceite
- [ ] As três actions só montam o `Input`, chamam o service e escolhem o formato da resposta.
- [ ] `SchoolRoomGoldenMaster` passa **sem alteração**; `SchoolRoomParityTest` confere o mesmo snapshot.
- [ ] `app/src/School` no nível máximo do PHPStan, sem baseline; cobertura de pelo menos 80% no código novo.

## Como verificar
```bash
composer lint && composer analyse                        # esperado: app/src/School no nível máximo, sem baseline
composer test:unit -- --filter School
composer test:integration -- --filter 'SchoolRoomGoldenMaster|SchoolRoomParity'       # golden master do card 09 sem alteração + paridade
composer test:integration -- --filter ContainerServices
git grep -nE 'SchoolRoom::model\\(\\)|new SchoolRoom' -- app/modules/school/controllers/SchoolController.php   # esperado: sem resultados
php scripts/inventory-actions.php --module=school        # esperado: actions do card sem SQL cru nem superglobal além do Input
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
