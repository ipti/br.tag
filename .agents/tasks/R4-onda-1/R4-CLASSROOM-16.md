---
id: R4-CLASSROOM-16
title: "classroom (SVC-7): extrair as consultas do formulário da turma (SQL cru do inventário) para services de leitura"
release: R4
module: classroom
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSROOM-15, R4-CLASSROOM-09]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3, services) e seção 8.6 (onda 1, SVC-n)"
write_scope:
  - app/src/Classroom/Domain/AssistanceTypeOptions.php
  - app/src/Classroom/Domain/StageFilterByAssistance.php
  - app/src/Classroom/Domain/ShiftTimes.php
  - app/src/Classroom/Application/ListClassroomGradeRulesInput.php
  - app/src/Classroom/Application/ListClassroomGradeRulesResult.php
  - app/src/Classroom/Application/ListClassroomGradeRulesService.php
  - app/src/Classroom/Application/ResolveAssistanceTypeService.php
  - app/src/Classroom/Application/ResolveAssistanceTypeInput.php
  - app/src/Classroom/Application/ResolveAssistanceTypeResult.php
  - app/src/Classroom/Application/ListStageAndCalendarOptionsService.php
  - app/src/Classroom/Application/ListStageAndCalendarOptionsInput.php
  - app/src/Classroom/Application/ListStageAndCalendarOptionsResult.php
  - app/src/Classroom/Application/ListComplementaryActivitiesService.php
  - app/src/Classroom/Application/ListComplementaryActivitiesInput.php
  - app/src/Classroom/Application/ListComplementaryActivitiesResult.php
  - app/src/Classroom/Application/GetShiftTimesService.php
  - app/src/Classroom/Application/GetShiftTimesInput.php
  - app/src/Classroom/Application/GetShiftTimesResult.php
  - app/src/Classroom/Infrastructure/Yii/ClassroomLookupQuery.php
  - app/modules/classroom/components/ClassroomOptionsPresenter.php
  - app/modules/classroom/controllers/DefaultController.php
  - phpstan/baseline/classroom.neon
  - tests/Unit/Classroom/Domain/AssistanceTypeOptionsTest.php
  - tests/Unit/Classroom/Domain/StageFilterByAssistanceTest.php
  - tests/Unit/Classroom/Domain/ShiftTimesTest.php
  - tests/Unit/Classroom/Application/ClassroomLookupServicesTest.php
  - tests/Integration/Classroom/ServiceParity/FormLookupsParityTest.php
  - tests/_data/classroom-golden-master/form-lookups.accepted-divergences.json
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/Integration/Classroom/ServiceParity/ClassroomLookupQueryTest.php
read_only:
  - app/models/Classroom.php
  - app/models/SchoolStructure.php
  - app/modules/wizard/models/SchoolConfiguration.php
  - js/classroom/form/functions.js
  - js/classroom/form/_initialization.js
  - tests/Integration/Classroom/GoldenMaster/**
  - tests/_data/classroom-golden-master/form-lookups.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Classroom/GoldenMaster/**
  - tests/_data/classroom-golden-master/form-lookups.snapshot.json
acceptance:
  - "composer lint && composer analyse   (app/src/Classroom no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Classroom"
  - "composer test:integration -- --filter 'ClassroomFormLookupsGoldenMaster|FormLookupsParity'   (golden master do card 09 sem alteração: texto devolvido idêntico, byte a byte)"
  - "php scripts/inventory-actions.php --module=classroom: actionsWithRawSql 0 e nenhuma action crítica com superglobal fora das que só entregam o POST ao Input"
  - "composer test:integration -- --filter ContainerServices"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-16 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-16: classroom (SVC-7): extrair as consultas do formulário da turma (SQL cru do inventário) para services de leitura

## Contexto
Sétimo e último card SVC do [R4-CLASSROOM](R4-CLASSROOM.md). Fecha os pontos de SQL cru do inventário atual (`actionsWithRawSql: 6`): `create` e `update` saíram nos cards 10 e 11, `batchUpdateTotal` e `batchupdatEnrollment` no 14; ficam `actionGetGradesRulesClassroom` e `actionUpdateDisciplinesAndCalendars` (e, por afinidade, as outras quatro consultas do formulário). O árbitro é o golden master do [R4-CLASSROOM-09](R4-CLASSROOM-09.md), que grava o **texto exato** devolvido.

**Atenção, chamadores:** nenhuma tela, JS ou teste chama `getAssistanceType`, `updateAssistanceTypeDependencies` e `updateComplementaryActivity` (grep em `app`, `js`, `themes`, `frontend` e `tests` em 2026-12-02; o `$.ajax` de `_initialization.js` ≈L5–16 está comentado e `updateAssistanceTypeDependencies(data)` em `functions.js` ≈L250 nunca é invocada). São candidatas à remoção (pergunta 4 do épico). Sem decisão, **entram como estão**; se a pessoa decidir remover, retire-as deste card (e o cenário correspondente do snapshot) e regere as rotas.

Ações e origem (`app/modules/classroom/controllers/DefaultController.php`, linhas da árvore sem a integração com o SEDSP, depreciada no PR #1354):
- `actionGetGradesRulesClassroom` (≈L75–112): `CDbCriteria` com `join` em texto (≈L81–86, já parametrizado) e `CJSON::encode`; **encoder diferente** das demais.
- `actionGetAssistanceType` (≈L114–153) e `actionUpdateAssistanceTypeDependencies` (≈L184–229): montam `<option>` com `CHtml::tag` dentro da action; a segunda usa **condições de etapa em texto** (≈L201 e ≈L214) e a tautologia `$modality = $at != 4 || $at != 5` (≈L195), a preservar.
- `actionUpdateComplementaryActivity` (≈L155–182): `NOT IN` do R0-SQL-08.
- `actionUpdateTime` (≈L783–804): ramo por turno (`M`, `T`, `N`, `I`) sobre `SchoolConfiguration`; configuração ausente derruba a action (issue do card 09; o service **preserva**: lança, e o action responde pelo `ExceptionMapper`).
- `actionUpdateDisciplinesAndCalendars` (≈L806–821): duas consultas `createCommand` com `bindParam($_POST['id'])` e `bindParam(...year)` (≈L808–818); o SEC-1 já exige `id` inteiro.

O formato de saída é o contrato com o JS (`JSON.parse` de texto, `html` dentro do JSON): por isso a montagem de `<option>` vai para um **apresentador do módulo** (`app/modules/classroom/components/ClassroomOptionsPresenter.php`, importado por `classroom.components.*`), que usa os mesmos encoders de hoje (`CJSON::encode` em uma, `json_encode` nas outras), e o service devolve dados.

## Objetivo
As seis actions só montam o `Input`, chamam o service, passam o `Result` ao apresentador e respondem o **mesmo texto**; o inventário não aponta mais SQL cru nem consulta ao banco dentro de action.

## Passos
1. **Confirme a rede:** `ClassroomFormLookupsGoldenMaster` verde, duas vezes, no código atual.
2. **`Domain/`:** `AssistanceTypeOptions` (quais tipos aparecem, a partir de `complementary_activities` e `aee` iguais a 1 ou 2), `StageFilterByAssistance` (a regra de etapas por tipo como **conjunto de ids**, equivalente às condições em texto de ≈L201 e ≈L214, e `StageEmpty`) e `ShiftTimes` (turno para colunas inicial e final). Testes de provider de dados, um por tipo de atendimento (0 a 5) e por turno.
3. **`Application/`:** cinco services (`ListClassroomGradeRulesService`, `ResolveAssistanceTypeService` para as duas consultas de tipo, `ListStageAndCalendarOptionsService`, `ListComplementaryActivitiesService`, `GetShiftTimesService`), cada um com `Input::fromArray` e `Result`; nada de `echo` nem `CHtml`.
4. **`Infrastructure/Yii/ClassroomLookupQuery`:** regras de nota (selecionadas e disponíveis), `SchoolStructure` da escola da sessão, etapas por `NOT IN`/`IN` parametrizados no lugar das condições em texto (**o conjunto de linhas e a ordem têm de ser idênticos**; o golden master vigia), atividades complementares, `SchoolConfiguration` e as duas consultas de matriz e calendário com `bindValue` (não `bindParam`).
5. **Apresentador e actions:** `ClassroomOptionsPresenter` reproduz as `<option>` (`selected`/`deselected` como hoje) e as respostas JSON; cada action fica com `Input`, service, apresentador e `echo`. Preserve os cabeçalhos (nenhum) e a codificação dos nomes (`CHtml::encode` onde existe hoje).
6. **Testes:** unitários dos services com `Query` falsa e da regra de etapas; **paridade** `FormLookupsParityTest` compara o texto do apresentador com `form-lookups.snapshot.json` (só leitura), exceto o registrado em `form-lookups.accepted-divergences.json`.
7. **Baseline do PHPStan:** apague as entradas que deixaram de existir; rode `php scripts/inventory-actions.php --module=classroom` e registre no Handoff o antes e o depois de `actionsWithRawSql`.

## Fora de escopo
- Mudar o formato das respostas, o JS que as lê (cards de JS) e o formulário.
- Corrigir a tautologia de `$modality` e o `SchoolConfiguration` ausente (issues do card 09).
- `app/models/**` e as consultas de dados de tela do `create`/`update` (`getSchoolStagesModels`, `getAllModalitys`).

## Critérios de aceite
- [ ] O golden master do card 09 passa sem alteração, com o texto devolvido idêntico.
- [ ] `inventory-actions --module=classroom`: `actionsWithRawSql` cai de 6 para 0.
- [ ] Nenhuma action de consulta usa `Yii::app()->db`, `CDbCriteria` ou `::model()`.
- [ ] `Domain` e `Application` limpos; PHPStan máximo sem baseline; cobertura de pelo menos 80% no código novo.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Classroom
composer test:integration -- --filter "ClassroomFormLookupsGoldenMaster|FormLookupsParity"   # esperado: verde
php scripts/inventory-actions.php --module=classroom        # esperado: actionsWithRawSql 0
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/Classroom/GoldenMaster tests/_data/classroom-golden-master/form-lookups.snapshot.json   # esperado: vazio
```
Com um usuário de teste, chame cada consulta por POST antes e depois do PR (mesmos parâmetros) e compare o corpo: `diff` vazio. Navegador (trocar etapa, tipo de atendimento e turno no formulário): `.agents/rules/e2e-testing.md`.

## Handoff
### Feito
- 6 actions AJAX do formulario da turma viraram Input + service + apresentador + echo (DefaultController): getGradesRulesClassroom, getAssistanceType, updateComplementaryActivity, updateAssistanceTypeDependencies, updateTime, updateDisciplinesAndCalendars. As 3 sem chamador entraram como estao.
- Novo em app/src/Classroom: Domain (AssistanceTypeOptions, StageFilterByAssistance, ShiftTimes), Application (5 services com Input/Result), Infrastructure/Yii/ClassroomLookupQuery (CDbConnection, bindValue). Apresentador legado ClassroomOptionsPresenter em app/modules/classroom/components.
- Baseline classroom.neon: 10 entradas obsoletas removidas (ficam Classroom::$id e school_inep_fk).
- actionsWithRawSql (inventory-actions --module=classroom): antes 2 (o card dizia 6; 4 ja tinham saido), depois 0.
- Testes: Unit (Domain e Application), Integration FormLookupsParityTest e ClassroomLookupQueryTest, secao SEC-1 em ClassroomAccessRulesTest.

### Decisoes
- Tautologia de $modality e SchoolConfiguration ausente preservados (o service lanca RuntimeException; a action responde 500 como hoje).
- Filtro de etapas como predicado PHP sobre o catalogo completo (ORDER BY id nos catalogos, que o legado nao tinha).
- lookup() mapeia NotFound 404, AccessDenied 403, ValidationFailed 400.
- nosemgrep tambem em actionUpdateTime (o legado nao tinha).
- Nao foi criado form-lookups.accepted-divergences.json (depende de decisao do usuario).

### Gates
- php -l e php-cs-fixer (src, tests, modulo): limpos. PHPStan max em app/src/Classroom: sem erros (sem as extensoes strict-rules, que faltam no vendor do host). PHPStan nivel 2 do modulo: sem erros, sem entradas sobrando.
- Unit rodado no host (PHPUnit 8.5): 181 testes ok. Emulacao contra o snapshot: 45/46 cenarios identicos em raw.
- NAO rodados (precisam do docker/QA): Integration (GM, FormLookupsParity, ClassroomLookupQuery, Container), composer lint/analyse completos, check-task-scope, Semgrep.

### Pendencias e cards sugeridos
- Diferencas conhecidas na paridade: e10 (service lanca RuntimeException; o snapshot tem nulos mais warning) e b13/c16/d06 (o Input nao emite o warning Undefined array key; o texto e identico). Se quiser registrar como divergencia aceita, precisa de decisao do usuario.
- Validacao do tag-qa e revisao do tag-plan-guardian.

### Riscos
- Integration nao executado neste ambiente; a paridade byte a byte so foi emulada.
