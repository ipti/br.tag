---
id: R5-SCHOOL-15
title: "school (SVC-5): consultas do formulário (UF, cidade, distrito, órgão regional) em app/src/School, fora do controller"
release: R5
module: school
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-14, R5-SCHOOL-10]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/School/Application/ListFormLookupsService.php
  - app/src/School/Application/ListFormLookupsInput.php
  - app/src/School/Application/ListFormLookupsResult.php
  - app/src/School/Infrastructure/Yii/SchoolLookupQuery.php
  - app/modules/school/components/SchoolOptionsPresenter.php
  - tests/Unit/School/Application/ListFormLookupsServiceTest.php
  - tests/Integration/School/ServiceParity/FormLookupsParityTest.php
  - tests/Integration/School/ServiceParity/SchoolLookupQueryTest.php
  - app/modules/school/controllers/SchoolController.php
  - phpstan/baseline/school.neon
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
read_only:
  - tests/_data/school-golden-master/lookups.snapshot.json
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
  - "composer test:integration -- --filter 'SchoolFormLookupsGoldenMaster|FormLookupsParity'   (golden master do card 10 sem alteração)"
  - "composer test:integration -- --filter ContainerServices"
  - "git grep -nE 'Edcenso(City|District|RegionalEducationOrgan)::model' -- app/modules/school/controllers/SchoolController.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-15 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-15: school (SVC-5): consultas do formulário (UF, cidade, distrito, órgão regional) em app/src/School, fora do controller

## Contexto
**Pré-condição:** o golden master citado em `depends_on` está verde e os cards SEC (01 a 05) foram mesclados. Extrair não muda regra: o que o snapshot grava é o que o service deve gravar; o que os cards SEC mudaram de propósito está em `*.accepted-divergences.json`. As linhas são da árvore de 2026-12-15; reconfira.

Quinto card SVC: as cinco consultas AJAX do formulário (`updateUfDependencies` L85–108, `updateCityDependencies` L71–82, `getManagerCities` L162–177 e as duas internas `getCities` L110–125 e `getDistricts` L127–145), com o contrato do golden master do card 10. É o que fecha o `rawSql` do inventário (a `join` do `CDbCriteria` de `updateUfDependencies`, já com bind).

**Particularidade:** `getCities` e `getDistricts` são actions que os dois `*Dependencies` chamam como **métodos** (`$this->actionGetCities($uf)`): ao extrair, as duas deixam de ser chamadas assim. Elas continuam existindo como actions (a rota e o `SchoolRoutes` não mudam) e continuam devolvendo texto sem `echo` quando chamadas pela URL (comportamento preservado pelo golden master; a pergunta 6 do épico pode removê-las, o que regera as rotas).

O texto devolvido é HTML de `<option>` com `CHtml::tag`/`CHtml::encode`: o **apresentador** (`SchoolOptionsPresenter`, no módulo, não em `app/src`, porque usa `CHtml`) monta o HTML a partir dos dados puros que o service devolve; o JS continua lendo o mesmo texto.

## Objetivo
As consultas do formulário sem Active Record no controller e com o HTML byte a byte igual ao golden master.

## Passos
1. **Confirme a rede:** `composer test:integration -- --filter SchoolFormLookupsGoldenMaster` verde.
2. **`Infrastructure/Yii`:** `SchoolLookupQuery` (cidades da UF, distritos da cidade, órgãos regionais da UF, com `ORDER BY name`, tudo com bind). **`Application`:** `ListFormLookupsService` (devolve listas puras). **Apresentador** no módulo: monta o HTML idêntico (opção vazia, `CHtml::encode` do nome, valor `id` ou `code` conforme a consulta).
3. **Actions magras:** `updateUfDependencies`, `updateCityDependencies` e `getManagerCities` chamam o service e dão `echo` do apresentador; `getCities` e `getDistricts` passam a chamar o apresentador também (mesma saída de hoje).
4. **Paridade** `FormLookupsParityTest` sobre `lookups.snapshot.json`, sem alterá-lo.
5. **Baseline e `SchoolAccessRulesTest`:** como no card 11; `php scripts/inventory-actions.php --module=school` deve mostrar `actionsWithRawSql` caindo (restam as actions de gravação até o card 12 fechar `update`).

## Fora de escopo
- Mudar o que as consultas devolvem ou trocar o JSON por outro formato (o JS do formulário o lê; card 18).
- `instructor/default/getCityByCep` e `student/student/getnations` (de outros módulos, chamadas pelo formulário).

## Critérios de aceite
- [ ] Nenhuma consulta de `EdcensoCity`, `EdcensoDistrict` ou `EdcensoRegionalEducationOrgan` no controller.
- [ ] `SchoolFormLookupsGoldenMaster` passa **sem alteração** e `FormLookupsParityTest` confere o mesmo snapshot.
- [ ] `app/src/School` no nível máximo do PHPStan, sem baseline; cobertura de pelo menos 80% no código novo.

## Como verificar
```bash
composer lint && composer analyse                        # esperado: app/src/School no nível máximo, sem baseline
composer test:unit -- --filter School
composer test:integration -- --filter 'SchoolFormLookupsGoldenMaster|FormLookupsParity'       # golden master do card 10 sem alteração + paridade
composer test:integration -- --filter ContainerServices
git grep -nE 'Edcenso(City|District|RegionalEducationOrgan)::model' -- app/modules/school/controllers/SchoolController.php   # esperado: sem resultados
php scripts/inventory-actions.php --module=school        # esperado: actions do card sem SQL cru nem superglobal além do Input
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
