---
id: R5-SCHOOL-13
title: "school (SVC-3): DeleteSchoolService (exclusão da escola com a regra do banco explícita) em app/src/School"
release: R5
module: school
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-12, R5-SCHOOL-08]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/School/Application/DeleteSchoolInput.php
  - app/src/School/Application/DeleteSchoolResult.php
  - app/src/School/Application/DeleteSchoolService.php
  - app/src/School/Domain/SchoolDeletionPolicy.php
  - app/src/School/Infrastructure/Yii/SchoolDeletionRepository.php
  - tests/Unit/School/Domain/SchoolDeletionPolicyTest.php
  - tests/Unit/School/Application/DeleteSchoolServiceTest.php
  - tests/Integration/School/ServiceParity/DeleteSchoolParityTest.php
  - tests/_data/school-golden-master/delete.accepted-divergences.json
  - app/modules/school/controllers/SchoolController.php
  - phpstan/baseline/school.neon
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
read_only:
  - tests/_data/school-golden-master/delete.snapshot.json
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
  - "composer test:integration -- --filter 'SchoolDeleteGoldenMaster|DeleteSchoolParity'   (golden master do card 08 sem alteração)"
  - "composer test:integration -- --filter ContainerServices"
  - "git grep -n '->delete()' -- app/modules/school/controllers/SchoolController.php   (sem resultados em actionDelete)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-13 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-13: school (SVC-3): DeleteSchoolService (exclusão da escola com a regra do banco explícita) em app/src/School

## Contexto
**Pré-condição:** o golden master citado em `depends_on` está verde e os cards SEC (01 a 05) foram mesclados. Extrair não muda regra: o que o snapshot grava é o que o service deve gravar; o que os cards SEC mudaram de propósito está em `*.accepted-divergences.json`. As linhas são da árvore de 2026-12-15; reconfira.

Terceiro card SVC. Extrai de `actionDelete` (L356–364) a exclusão, com o contrato do golden master do card 08 (que registra o que a cascata do banco leva e quais vínculos bloqueiam).

O que a regra faz hoje (a preservar): excluir a estrutura, a identificação e o gestor, nesta ordem e com `&&`, **sem transação**; estrutura ou gestor ausentes estouram `CDbException` (registro novo); falha por FK sem ação de exclusão (8 tabelas: `users_school`, `school_configuration`, `course_plan` e outras) deixa a estrutura já apagada.

**Decisão em aberto (pergunta 5 do épico):** (A) preservar tudo, só tornando a ordem **atômica** (uma transação desfaz a exclusão da estrutura se a identificação falhar) e tratando estrutura e gestor ausentes sem estourar; (B) recusar a exclusão quando a escola tem turma, usuário, estoque ou configuração (`SchoolDeletionPolicy`, como `ClassroomDeletionPolicy` do R4). **Sem decisão: faça (A)**, que **não muda o que se apaga**, só impede o estado parcial, e registre o que muda em `delete.accepted-divergences.json`. A opção (B) vira card novo.

## Objetivo
`actionDelete` magra e a exclusão atômica em `app/src/School`, com o mesmo resultado de linhas do golden master.

## Passos
1. **Confirme a rede:** `composer test:integration -- --filter SchoolDeleteGoldenMaster` verde, antes de mexer.
2. **`Domain`:** `SchoolDeletionPolicy` (o que a política da opção escolhida decide; na opção (A) só a ordem). **`Application`:** `DeleteSchoolService` (transação). **`Infrastructure/Yii`:** `SchoolDeletionRepository` (exclui sem estourar quando estrutura ou gestor não existem; as contagens do golden master não mudam).
3. **Action magra:** `loadModel` (404 e escola do usuário, cards SEC) e o service; flash "Escola excluída com sucesso!" e `redirect(['index'])` ficam.
4. **Paridade** `DeleteSchoolParityTest` sobre `delete.snapshot.json`.
5. **Preserve** e registre com issue sugerida: a cascata (turmas, salas, log e estoque apagados junto) e o 500 por vínculo em `users_school`.
6. **Baseline e `SchoolAccessRulesTest`:** como no card 11.

## Fora de escopo
- Recusar a exclusão por vínculos (opção B: card novo, depende da decisão).
- Soft-delete ou arquivar escola (mudança de esquema e de regra).
- Criar, atualizar e salas.

## Critérios de aceite
- [ ] `actionDelete` só carrega a escola, chama o service e responde.
- [ ] `SchoolDeleteGoldenMaster` passa **sem alteração** (as mesmas linhas somem) e `DeleteSchoolParityTest` confere o snapshot.
- [ ] A exclusão com falha de integridade não deixa a estrutura apagada (teste).
- [ ] `app/src/School` no nível máximo do PHPStan, sem baseline; cobertura de pelo menos 80% no código novo.

## Como verificar
```bash
composer lint && composer analyse                        # esperado: app/src/School no nível máximo, sem baseline
composer test:unit -- --filter School
composer test:integration -- --filter 'SchoolDeleteGoldenMaster|DeleteSchoolParity'       # golden master do card 08 sem alteração + paridade
composer test:integration -- --filter ContainerServices
git grep -nE '->delete\\(\\)' -- app/modules/school/controllers/SchoolController.php   # esperado: sem resultados
php scripts/inventory-actions.php --module=school        # esperado: actions do card sem SQL cru nem superglobal além do Input
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
