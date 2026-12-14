---
id: R4-CLASSROOM-16
title: "classroom (SVC-7): extrair as consultas do formulário da turma (SQL cru do inventário) para services de leitura"
release: R4
module: classroom
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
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
  - phpstan/bootstrap-legacy.php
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
- [x] O golden master do card 09 passa sem alteração, com o texto devolvido idêntico.
- [x] `inventory-actions --module=classroom`: `actionsWithRawSql` cai de 6 para 0.
- [x] Nenhuma action de consulta usa `Yii::app()->db`, `CDbCriteria` ou `::model()`.
- [x] `Domain` e `Application` limpos; PHPStan máximo sem baseline; cobertura de pelo menos 80% no código novo.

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
- **Feito:**
  - `Domain`: `AssistanceTypeOptions`, `StageFilterByAssistance` (etapas por tipo de atendimento como predicado puro, equivalente às condições em texto do legado) e `ShiftTimes` (turno para colunas inicial e final).
  - `Application`: 5 services (`ListClassroomGradeRulesService`, `ResolveAssistanceTypeService`, `ListStageAndCalendarOptionsService`, `ListComplementaryActivitiesService`, `GetShiftTimesService`), cada um com `Input::fromArray` e `Result`.
  - `Infrastructure/Yii/ClassroomLookupQuery`: todas as consultas com `bindValue` (o `NOT IN` com marcadores `:selectedN` só de inteiros), no lugar de `bindParam` e das condições em texto.
  - `app/modules/classroom/components/ClassroomOptionsPresenter`: monta as `<option>` e as respostas JSON com os mesmos encoders do legado (`CJSON::encode` só em `gradeRules`, `json_encode` nas demais), sem cabeçalhos.
  - Controller: as 6 actions só montam o `Input`, chamam o service (helper `lookup()`) e dão `echo` do apresentador. `phpstan/baseline/classroom.neon` perdeu 10 entradas obsoletas (ficam `Classroom::$id` e `school_inep_fk`).
  - Testes: unitários do Domain (3) e dos services, `FormLookupsParityTest`, `ClassroomLookupQueryTest` e uma seção SEC-1 nova em `ClassroomAccessRulesTest`.
- **Decisões:**
  - Extração pura. As 3 actions sem chamador (`getAssistanceType`, `updateAssistanceTypeDependencies`, `updateComplementaryActivity`) **entram como estão** (decisão anterior do usuário); a remoção virou a issue #1523.
  - **Cenário e10 (turno sem `SchoolConfiguration`) preserva o legado** (decisão do usuário): o service lê a propriedade de `null`, emite o E_WARNING nativo do PHP 8 e devolve horários nulos; não lança exceção e a action não responde 500. A leitura com nome dinâmico leva `@phpstan-ignore property.dynamicName` justificado (única forma de reproduzir o warning; mesma precedente do #1440 no card 10). Sem `form-lookups.accepted-divergences.json`.
  - **b13, c16 e d06:** o texto devolvido é idêntico; só some o warning `Undefined array key "Classroom"`, porque o `Input` novo trata POST sem `Classroom` como "nenhum campo" (emular exigiria ler `$_POST` no Application). A paridade zera os warnings só nesses 3 cenários e um teste prova que o snapshot não registra outro warning (além do e10). Não é divergência aceita.
  - **`ORDER BY id` novo nos catálogos** (o legado não tinha): fixa a ordem do índice primário que o InnoDB já devolvia; o golden master e 2.790 cenários antes x depois não mostraram diferença.
  - **Filtro de etapas em PHP** sobre o catálogo completo (poucas dezenas de linhas), no lugar das condições em texto que dependiam do `sql_mode` (`||` e `&&`); 2.342 combinações iguais ao legado sob `sql_mode=""`.
  - `nosemgrep` em todos os 6 `echo` (os 3 do legado e 3 novos: `gradeRules`, `complementaryActivities` e `shiftTimes`, que só refletem dados do banco). O de `getAssistanceType` agora avisa no comentário que o campo `val` reflete a requisição (issue do XSS abaixo).
  - O `catch (AccessDeniedException)` de `lookup()` é código morto (nenhum dos 5 services lança) e foi mantido por simetria com as actions dos cards 14 e 15; o 400 e o 404 são iguais ao legado.
  - **Ampliações do `write_scope` aprovadas pelo usuário:** `ClassroomAccessRulesTest`, `ClassroomLookupQueryTest` (novo) e `phpstan/bootstrap-legacy.php` (uma linha definindo `SESSION_MAX_LIFETIME`: o PHPStan legacy do CI passou a acusar 4 `Constant SESSION_MAX_LIFETIME not found` em arquivos fora do card, a mesma fragilidade de descoberta de constante do `INSTANCE`; a base passava).
  - O card dizia `actionsWithRawSql` 6 para 0; na base eram 2 (os outros já tinham saído nos cards 10, 11 e 14). Agora 0.
- **Gates (QA, MySQL 8.0 descartável, HEAD 668875dc1):**
  | Comando | Resultado |
  |---|---|
  | Integration `ClassroomFormLookupsGoldenMaster\|FormLookupsParity\|ClassroomLookupQuery\|ClassroomAccessRules` (2x) | OK, 61 testes, 4 incompletos (bugs do card 09 preservados) |
  | Integration `Classroom` (GM, paridade e infra de create, update, delete, lotes e ordem) + `ContainerServices` | OK, 168 e 1 testes |
  | Unit completa / `--filter Classroom` | OK, 1202 / 552 testes |
  | Integration completa (ordem padrão e `--order-by=reverse`) | OK, 457 testes, 2 skipped (ClassDiary, da base) |
  | PHPStan `phpstan.src.neon` (máximo, sem baseline) | OK (a 1ª rodada achou 2 erros `property.dynamicName`, corrigidos pelo ignore justificado); legacy: só ruído do sedsp (`C:\`) e `SESSION_MAX_LIFETIME`, fora do card |
  | php-cs-fixer src, tests e dist (controller e presenter) | limpo |
  | `check-task-scope` | OK, 30 arquivos |
  | `inventory-actions --module=classroom` | `actionsWithRawSql` 2 (base) para 0 |
  | Diff do GM e do snapshot contra a base | vazio |
  | Cobertura pcov | 100% nos services, Input, Result e Domain; `ResolveAssistanceTypeService` 96,9%, `ClassroomLookupQuery` 96,8%, presenter 100% |
  | Antes x depois do texto devolvido (6 actions, 2.790 cenários; filtro de etapas, 2.342) | 0 diferenças (só some o warning de b13, c16 e d06) |
  | Guardião | APROVADO COM RESSALVAS (sem bloqueante) |
- **Pendências e issues:** #1523 (remover as 3 actions sem chamador); issues novas: XSS refletido em `getAssistanceType` (campo `val`, preservado da base) e o `year` nulo na sessão (diferença teórica). Já existentes: #1427 e #1466 (e10), #1465, #1467 e #1468.
- **Riscos:**
  - **Revisão humana recomendada:** `StageFilterByAssistance` e o `ORDER BY id`; confirmar o `sql_mode` de produção (o legado dependia dele; o predicado PHP é determinístico).
  - Confirmar que a catraca de ignores aceita o `@phpstan-ignore property.dynamicName`; o warning do e10 só aparece com `YII_DEBUG` (o `config.php` o silencia em produção).
  - `year` nulo na sessão: o legado faria `school_year IS NULL`; o novo devolve vazio (a sessão sempre tem ano depois do login).
  - Não verificado: Semgrep (confira no CI se os `nosemgrep` novos são necessários), E2E no navegador (trocar etapa, tipo e turno) e dados reais de produção.
