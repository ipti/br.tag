---
id: R5-SCHOOL-12
title: "school (SVC-2): UpdateSchoolService (etapas, escolas compartilhadas e logo) em app/src/School"
release: R5
module: school
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-11, R5-SCHOOL-07]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/School/Domain/StageSelection.php
  - app/src/School/Domain/SharedSchoolsOfStructure.php
  - app/src/School/Application/UpdateSchoolInput.php
  - app/src/School/Application/UpdateSchoolResult.php
  - app/src/School/Application/UpdateSchoolService.php
  - app/src/School/Application/SchoolLogoUpload.php
  - app/src/School/Infrastructure/Yii/SchoolReadRepository.php
  - tests/Unit/School/Domain/StageSelectionTest.php
  - tests/Unit/School/Domain/SharedSchoolsOfStructureTest.php
  - tests/Unit/School/Application/UpdateSchoolServiceTest.php
  - tests/Integration/School/ServiceParity/UpdateSchoolParityTest.php
  - tests/_data/school-golden-master/update.accepted-divergences.json
  - app/modules/school/controllers/SchoolController.php
  - phpstan/baseline/school.neon
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
read_only:
  - tests/_data/school-golden-master/update.snapshot.json
  - app/src/School/Domain/OperationLocationPolicy.php
  - app/src/School/Infrastructure/Yii/SchoolWriteRepository.php
  - app/src/School/Infrastructure/Yii/SchoolStagesRepository.php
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
  - "composer test:integration -- --filter 'SchoolUpdateGoldenMaster|UpdateSchoolParity'   (golden master do card 07 sem alteração)"
  - "composer test:integration -- --filter ContainerServices"
  - "git grep -nE 'SchoolStages::model|_FILES' -- app/modules/school/controllers/SchoolController.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-12 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-12: school (SVC-2): UpdateSchoolService (etapas, escolas compartilhadas e logo) em app/src/School

## Contexto
**Pré-condição:** o golden master citado em `depends_on` está verde e os cards SEC (01 a 05) foram mesclados. Extrair não muda regra: o que o snapshot grava é o que o service deve gravar; o que os cards SEC mudaram de propósito está em `*.accepted-divergences.json`. As linhas são da árvore de 2026-12-15; reconfira.

Segundo card SVC. Extrai de `actionUpdate` (L256–349) a regra de atualização, com o contrato do golden master do card 07.

Peças, conferidas no código:
- **Domínio puro:** `StageSelection` (dadas as etapas atuais e as postadas: quais saem, quais entram, quais ficam; `stages` vazio = todas saem; `stages` ausente = nada muda depois do SEC-2) e `SharedSchoolsOfStructure` (monta a lista `shared_school_inep_id_1` da carga; **preserva o defeito de L465**, que empurra `_1` no lugar de `_3`, registrado como bug com issue sugerida).
- **Reaproveita** `OperationLocationPolicy`, `ManagerCpf` e `SharedSchoolSlots` do card 11, com a lista de **6 locais** da atualização (L303–306).
- **Logo:** o `Input` recebe um `SchoolLogoUpload` (`name`, `type` canônico e `content`) **já validado** pela `LogoFilePolicy` do card 03; o service não lê `$_FILES` nem `CUploadedFile`. Sem arquivo novo, mantém o conteúdo anterior (`$fileContentTmp`, L276 e L291–293).
- **Carga e leitura:** `SchoolReadRepository` devolve a escola, a estrutura e o gestor (estrutura e gestor vazios se não existem, como `loadSchoolStruct` e `loadManagerIdentification`, para a atualização inserir) e as etapas atuais. **O `loadModel` e as views continuam usando os models**: a leitura do formulário não muda neste card.
- **Atômico** (se a pergunta 4 do épico aprovar; sem decisão, preserve): gravar as três tabelas e sincronizar as etapas na mesma transação.
- **A action fica magra:** monta o `Input` (a partir de `$_POST` e do arquivo já validado), chama o service e faz o `render` ou o `redirect`.

## Objetivo
`actionUpdate` magra, com a regra em `app/src/School`, o mesmo resultado do golden master e (se aprovado) gravação atômica.

## Passos
1. **Confirme a rede:** `composer test:integration -- --filter SchoolUpdateGoldenMaster` verde, antes de mexer.
2. **`Domain` primeiro:** `StageSelection` e `SharedSchoolsOfStructure` (teste unitário de cada caso do Contexto, inclusive o defeito de `_3`).
3. **`Application`:** `UpdateSchoolInput::fromArray` (mais o `SchoolLogoUpload` opcional), `UpdateSchoolResult` e `UpdateSchoolService`. **`Infrastructure/Yii`:** `SchoolReadRepository`; as gravações reaproveitam os repositórios do card 11.
4. **Action magra.** A carga de `loadModel`, a regra do `inep_id` (SEC-2) e o 404 de escola alheia (SEC-1) **ficam no controller**, antes do service; o service confere a escola de novo pelo `UserContext` (como `DeleteClassroomService`).
5. **Paridade** `UpdateSchoolParityTest` sobre `update.snapshot.json`, sem alterá-lo.
6. **Preserve** (Handoff, com issue sugerida): `_3` na carga, os 6 locais, a criação do gestor e da estrutura que não existiam.
7. **Baseline do PHPStan e `SchoolAccessRulesTest`:** como no card 11.

## Fora de escopo
- Criar e excluir (cards 11 e 13), salas (14).
- A política do arquivo de logo (card 03) e a tela (JS/CSS).
- Mudar `app/models/School*.php`.

## Critérios de aceite
- [ ] `actionUpdate` só monta o `Input`, chama o service e responde.
- [ ] `SchoolUpdateGoldenMaster` passa **sem alteração**; `UpdateSchoolParityTest` confere o mesmo snapshot.
- [ ] Nenhum `$_FILES` e nenhum `CUploadedFile` em `app/src/School`.
- [ ] `app/src/School` no nível máximo do PHPStan, sem baseline; cobertura de pelo menos 80% no código novo.

## Como verificar
```bash
composer lint && composer analyse                        # esperado: app/src/School no nível máximo, sem baseline
composer test:unit -- --filter School
composer test:integration -- --filter 'SchoolUpdateGoldenMaster|UpdateSchoolParity'       # golden master do card 07 sem alteração + paridade
composer test:integration -- --filter ContainerServices
git grep -nE '\\$_(POST|FILES)|SchoolStages::model' -- app/modules/school/controllers/SchoolController.php   # esperado: sem resultados
php scripts/inventory-actions.php --module=school        # esperado: actions do card sem SQL cru nem superglobal além do Input
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
