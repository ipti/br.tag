---
id: R5-GRADES-17
title: "grades (SVC-6): extrair as consultas de disciplinas, unidades e etapas da turma (getDisciplines, getUnities, getClassroomStages) para app/src/Grades"
release: R5
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-16, R5-GRADES-09]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, piloto grades) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Grades/**
  - app/modules/grades/controllers/DefaultController.php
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
  - app/components/ClassroomHelper.php
  - app/modules/grades/controllers/EntryController.php
  - frontend/pages/grades/**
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
  - "composer test:integration -- --filter 'GradesLookupsGoldenMaster' (o snapshot não muda; nenhuma regravação)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "composer test:unit -- --filter Grades (cobertura das regras novas de pelo menos 80%)"
  - "git grep -nE '\\$_(POST|GET|REQUEST|SESSION)|Yii::app\\(\\)->user' -- app/src/Grades (vazio: service não lê superglobal nem sessão)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-17 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-17: grades (SVC-6): extrair as consultas de disciplinas, unidades e etapas da turma (getDisciplines, getUnities, getClassroomStages) para app/src/Grades

## Contexto
Sexto card SVC do [R5-GRADES](R5-GRADES.md). Extrai as consultas que montam os filtros das telas e que o R5-API-02 precisa para `GET /classrooms/{id}/disciplines`: `DefaultController::actionGetDisciplines` (≈L139–172: instrutor recebe as disciplinas que leciona na turma com `requires_exam = 1`; os demais, as da matriz da etapa e do ano), `actionGetUnities` (≈L174–206) e `actionGetClassroomStages` (≈L108–137). A saída HTML (`<option>`, com `htmlspecialchars` sobre a tag inteira em `getDisciplines`, que o JS decodifica: R4-GRADES-01) **não muda**: o service devolve dados (`[{id, name}]`) e o controller monta o HTML como hoje. O R5-API-02 reaproveita o service e devolve JSON.

A versão `entry` de `getDisciplines` (sem `requires_exam`, issue #1351) **não é tocada** aqui; o card 20 decide.


**Alinhamento com o R5-API-02:** o [R5-API-02](R5-API-02.md) (consulta e lançamento de notas para o app) deve **usar** o service deste card em vez de reimplementar. O `Input` e o `Result` daqui são o contrato; o R5-API-02 só os chama (com `UserContext` do token) e mapeia `UndefinedRuleTypeException` para 422. Isso exige `depends_on` do R5-API-02 neste card (ligação na consolidação do R5-REFINE-01) e a escolha do segundo a mergear rebasar no primeiro, porque os dois declaram `app/src/Grades/**`.

## Objetivo
Disciplinas, unidades e etapas da turma saem de um service de consulta que não conhece HTML nem sessão, e as três actions só formatam a resposta.

## Passos
1. **Services de consulta:** `ListClassroomDisciplinesService` (entrada: `classroomId`, `UserContext` com usuário e ano, indicador de instrutor vindo do adaptador), `ListClassroomUnitiesService` (`classroomId`, `stageId` opcional) e `ListClassroomStagesService`. Rótulos de disciplina por `ClassroomHelper::classroomDisciplineLabelArray()` em um adaptador (não em `Domain`).
2. **Repositório** em `Infrastructure/Yii` com as consultas atuais (as 2 `createCommand` de `getDisciplines` e os `CDbCriteria`), com bind.
3. **Actions:** guarda do SEC-1, service, e o mesmo HTML (`getDisciplines`, `getClassroomStages`) e JSON (`getUnities`) de hoje, byte a byte (o snapshot do card 09 confere).
4. **Testes:** unitários do domínio e do service com repositórios em memória e `FakeTransactionManager`; um teste de **paridade** (`tests/Integration/Grades/Services/`) que roda o legado e o service sobre o dataset do golden master e compara; o golden master não é regravado.
5. **Baseline do PHPStan:** apague as entradas que deixaram de existir (`reportUnmatchedIgnoredErrors` ligado). **Rebase antes do PR**: `phpstan/baseline/grades.neon` e `app/src/Grades/**` são compartilhados com o R5-API-02.

## Fora de escopo
- Mudar qualquer regra de nota, arredondamento, situação ou mensagem (divergência do golden master vai para uma pessoa).
- Corrigir os bugs do R2-GRADES-08 e os registrados nos golden masters (ficam preservados).
- `entry/getDisciplines` (card 20) e o endpoint da API.
- Nenhum arquivo em `app/models/**` muda (arquivo com dono): se a extração exigir mudar um model, pare e abra card de contrato.

## Critérios de aceite
- [ ] O golden master do R2 e o do card de origem seguem verdes, com o snapshot **sem alteração**.
- [ ] Nenhuma superglobal, sessão ou `Yii::app()->user` em `app/src/Grades`.
- [ ] A action tem poucas linhas (montar `Input`, chamar o service, responder) e não tem consulta nem regra.
- [ ] Cobertura de pelo menos 80% nas regras novas e `composer analyse` sem baseline novo.
- [ ] O snapshot de `getDisciplines`, `getUnities` e `getClassroomStages` do card 09 (rota `default`) segue verde sem alteração.
- [ ] O service devolve dados sem HTML (conferido no teste unitário).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter 'GradesLookupsGoldenMaster'                 # esperado: verde, snapshot sem alteração
composer test:integration -- --filter GradesGoldenMaster      # esperado: verde
git status --short tests/_data                                # esperado: vazio
git grep -nE '\$_(POST|GET|REQUEST|SESSION)|Yii::app\(\)->user' -- app/src/Grades   # esperado: vazio
php scripts/inventory-actions.php --module=grades             # esperado: actions do card sem SQL cru nem superglobal
```
Requer os contêineres `tag-app` e `mysql-test`. Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
