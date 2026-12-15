---
id: R5-TIMESHEET-01
title: "timesheet (contrato): deixar uma só classe Schedule carregável (a cópia do módulo é código morto)"
release: R5
module: timesheet
type: fundacao
skill: tag-bugfix
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas: timesheet) e seção 8.6 (onda 2, contrato do Schedule)"
write_scope:
  - app/modules/timesheet/models/Schedule.php
  - app/models/Schedule.php
  - phpstan/baseline/timesheet.neon
  - tests/Integration/Timesheet/Contract/ScheduleSingleClassTest.php
read_only:
  - app/modules/timesheet/TimesheetModule.php
  - app/modules/timesheet/controllers/TimesheetController.php
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/calendar/controllers/DefaultController.php
  - app/src/ClassDiary/**
  - app/modules/schoolreport/**
  - tests/Support/IntegrationTestCase.php
  - tests/Support/YiiTestBootstrapper.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
acceptance:
  - "git grep -n \"^class Schedule\\b\" -- app   (uma só ocorrência)"
  - "composer analyse"
  - "composer test:integration -- --filter ScheduleSingleClass"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-01 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-01: timesheet (contrato): deixar uma só classe Schedule carregável (a cópia do módulo é código morto)

## Contexto
**Card de contrato** (o épico manda renomear o `Schedule` do módulo, mas `app/models/**` é arquivo com dono). O refinamento leu o código e **mudou a proposta**: não precisa renomear, basta apagar a cópia do módulo.

Hoje há duas classes `Schedule` no repositório, `app/models/Schedule.php` (154 linhas) e `app/modules/timesheet/models/Schedule.php` (171 linhas), as duas com `class Schedule extends TagModel`. A diferença completa (conferida com `diff`):
- o **`app/models`** valida `substitute_instructor_fk` como inteiro (regras de `numerical` e de `search`); o do módulo **não**;
- o do módulo tem a mais **`getInitialHour()`** (corpo vazio) e **`weekDays()`** (7 textos de `timesheetModule.instructors`). As relações (`classContents`, `classFaults`, `substituteInstructorFk`...) são iguais.
- **Chamadores:** `git grep "Schedule::weekDays\|getInitialHour"` em `app`, `themes` e `frontend` **não acha nenhum**. As duas funções são código morto.

Quem carrega qual: o `TimesheetModule::init()` faz `setImport(['timesheet.models.*', ...])`, que **acrescenta** o diretório ao fim do caminho de autoload; `app/models` já está no `import` da aplicação desde o boot. Pela ordem do `YiiBase::autoload`, a classe de `app/models` é a que carrega, mesmo dentro do módulo (**hipótese a confirmar** no passo 1). Por isso o `classdiary`, o `calendar`, o `schoolreport`, o `sagres` e os repositórios de `app/src/ClassDiary` (`Schedule::model()`) e o `TimesheetController` usam a mesma classe, a da raiz. As outras cinco models do módulo (`InstructorDisciplines`, `InstructorSchool`, `TimesheetCurricularMatrix`, `TimesheetInstructor`, `Unavailability`) **não** são duplicadas e o `classdiary` as importa pelo alias (`ClassesController.php` ≈L4–7): não mexa nelas.

**O contrato proposto (a aprovar):** existe uma só `Schedule`, a de `app/models/Schedule.php`, sem alteração; o arquivo do módulo é apagado (as duas funções mortas saem junto). **Quem aprova:** o coordenador (dono de `app/models/**`), mais a pessoa que revisa o card (`human_review: obrigatoria`). `app/models/Schedule.php` entra no `write_scope` só por precaução: **só o coordenador o edita, e só se o passo 1 mostrar que a cópia do módulo é a carregada** (nesse caso a regra de `substitute_instructor_fk` precisa ser reavaliada antes de apagar). Alternativa descartada no refinamento: renomear a classe do módulo para `TimesheetSchedule` (mais mudança, sem chamador que a use; ver a pergunta 1 do épico).

## Objetivo
Existe uma única classe `Schedule` carregável por nome, comprovada por teste, sem mudar comportamento para nenhum módulo.

## Passos
1. **Confirme qual classe carrega** (antes de apagar nada). Escreva `ScheduleSingleClassTest` (integração, com `YiiTestBootstrapper`): importe `application.modules.timesheet.models.*` **depois** do boot, como o módulo faz, e verifique por `ReflectionClass('Schedule')->getFileName()` qual arquivo foi carregado. Guarde o resultado no Handoff. Se for o de `app/models`, siga; se for o do módulo, **pare** e peça ao coordenador (a regra de `substitute_instructor_fk` muda de dono).
2. **Chamadores:** repita `git grep -nE "Schedule::weekDays|getInitialHour|Schedule::model\(\)" -- app themes frontend tests` e registre no Handoff que `weekDays` e `getInitialHour` não têm uso (inclusive por nome de string, como em `call_user_func`).
3. **Apague** `app/modules/timesheet/models/Schedule.php`. Confira que nenhum `Yii::import('application.modules.timesheet.models.Schedule')` existe (o `classdiary` importa só as outras quatro models).
4. O teste final afirma: `git grep -c "^class Schedule\b"` em `app/**` dá 1 (lendo os arquivos, como o `AccessPolicyCoverageTest` lê código) e `new ReflectionClass('Schedule')` aponta para `app/models/Schedule.php` mesmo depois do `import` do módulo.
5. **Baseline do PHPStan:** `composer analyse`; apague de `phpstan/baseline/timesheet.neon` só as entradas que deixaram de existir (o arquivo falha com `reportUnmatchedIgnoredErrors`).
6. Peça a aprovação do coordenador no PR e registre no Handoff (nome e data).

## Fora de escopo
- Renomear a classe, mover as outras models do módulo ou mudar `Schedule::rules()` e as relações (do coordenador, se um dia for preciso).
- As validações de `substitute_instructor_fk` da `Schedule` de `app/models` ficam como estão.
- Qualquer outro arquivo de `app/models/**`.

## Critérios de aceite
- [ ] `git grep -n "^class Schedule\b" -- app` devolve uma só linha (`app/models/Schedule.php`).
- [ ] O teste prova que o `import` do módulo não troca a classe carregada.
- [ ] `weekDays()` e `getInitialHour()` não têm chamador (registrado).
- [ ] O coordenador aprovou o contrato (registrado no Handoff).

## Como verificar
```bash
git grep -n "^class Schedule\b" -- app                 # esperado: uma ocorrência (app/models/Schedule.php)
git grep -nE "Schedule::weekDays|getInitialHour" -- app themes frontend   # esperado: sem resultados
composer lint && composer analyse
composer test:integration -- --filter ScheduleSingleClass   # esperado: verde
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
