---
id: R4-CLASSDIARY-17
title: "SVC: extrair a navegação por meses, dias e disciplinas do diário (calendário da turma e quadro de horário)"
release: R4
module: classdiary
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-16]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas) e seção 8.6 (pacote SVC)"
write_scope:
  - app/src/ClassDiary/Domain/CalendarMonths.php
  - app/src/ClassDiary/Domain/MonthOption.php
  - app/src/ClassDiary/Application/ListCalendarMonthsInput.php
  - app/src/ClassDiary/Application/ListCalendarMonthsService.php
  - app/src/ClassDiary/Application/ListMonthsAndDisciplinesService.php
  - app/src/ClassDiary/Application/ListClassDaysInput.php
  - app/src/ClassDiary/Application/ListClassDaysService.php
  - app/src/ClassDiary/Application/LegacyNavigationPresenter.php
  - app/src/ClassDiary/Infrastructure/Yii/CalendarRepository.php
  - app/src/ClassDiary/Infrastructure/Yii/FrequencyRepository.php
  - app/src/ClassDiary/Infrastructure/Yii/DiaryClassroomRepository.php
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/classdiary/controllers/DefaultController.php
  - app/modules/classdiary/ClassdiaryRoutes.php
  - frontend/routes/classdiary.js
  - phpstan/baseline/classdiary.neon
  - tests/Unit/ClassDiary/**
  - tests/Integration/ClassDiary/Infrastructure/**
  - tests/Integration/ClassDiary/Characterization/**
  - tests/_data/classdiary-characterization/**
read_only:
  - tests/Integration/ClassDiary/GoldenMaster/**
  - tests/Support/ClassDiary/**
  - app/src/Shared/**
  - app/models/Classroom.php
  - app/models/Calendar.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classdiary/resources/**
acceptance:
  - "composer lint"
  - "composer analyse (app/src/ClassDiary no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:integration -- --filter CalendarNavigation: verde antes e depois da extração, sem alterar o snapshot"
  - "composer test:unit -- --filter ClassDiary: verde, com cobertura de pelo menos 80% do código novo"
  - "git grep -nE 'Yii::app\\(\\)|\\$_POST|\\$_GET|\\$_SESSION|new DateTime|new Datetime' -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   (sem resultados)"
  - "git grep -n DEFAULT_CLASSDAYS -- app/modules/classdiary/ClassdiaryRoutes.php frontend/routes/classdiary.js: a constante existe nos dois arquivos gerados, e composer routes:generate -- classdiary não gera diferença"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-17 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-17: SVC: extrair a navegação por meses, dias e disciplinas do diário (calendário da turma e quadro de horário)

## Contexto
As telas escolhem turma, depois mês, depois disciplina e dia. A lista de meses e de dias está duplicada e embutida em actions. Conferido em 2026-12-02:
- **Meses:** `DefaultController::actionGetMonths` (`app/modules/classdiary/controllers/DefaultController.php` ≈L98–L120) e `ClassesController::actionGetMonthsAndDisciplines` (`controllers/ClassesController.php` ≈L936–L980) montam **a mesma lista de meses** (`Classroom::calendarFk`, `start_date` a `end_date`, do primeiro dia do mês ao primeiro dia do mês seguinte, ids `Y-n`, nomes em português + `/ano`). Sem calendário: `{valid: false, error: 'A Turma está sem Calendário Escolar vinculado.'}` (≈L117 e ≈L976). A segunda action acrescenta `disciplines` (só na etapa maior) e `isMinor`: professor = disciplinas da matriz de ensino dele na turma (`teaching_matrixes`, ≈L958–L965); demais = matriz curricular da etapa e do ano da sessão (≈L967).
- **Dias:** `DefaultController::actionGetDates` (≈L132–L184, 53 linhas, 4 leituras de `$_POST`): aulas do mês (etapa maior por disciplina, menor agrupada por dia), filtro de substituto para professor (`getInstructorFilter`, ≈L122–L130 — **cópia** de `ClassesController::getInstructorFilter`, ≈L740–L748), e a lista de dias com o dia da semana por extenso (`getScheduleDays`, ≈L355–L373, "Segunda-feira"; **outra cópia** em `ClassesController::getScheduleDays`, ≈L750–L766, sem o dia da semana). Devolve `{valid, scheduleDays, classroom_fk, stage_fk, discipline_fk, discipline_name, classroom_name}` ou o erro "Mês/Ano [e Disciplina] sem aula no Quadro de Horário." (≈L182). `discipline_name` lê `$discipline->name` de `EdcensoDiscipline::findByPk($disciplineId)` (≈L139 e ≈L177): na etapa menor o JS manda `disciplineFk=''` literal e a leitura é em `null` (aviso do PHP 8.3; o valor sai `null`).
- `DefaultController::actionclassDays` (≈L90–L96, com `c` minúsculo e por isso invisível ao `scripts/inventory-actions.php`): só renderiza `classDays` com os parâmetros de GET. O SEC (R4-CLASSDIARY-04) já escapou a saída.
- `ClassesController::actionGetDisciplines` (≈L985–L1012) imprime `<option>` com `htmlspecialchars(CHtml::tag(...))` (as tags saem escapadas, em texto) e **não tem chamador** no repositório (o JS usa `getMonthsAndDisciplines`): **não a toque**; a remoção é do R4-CLASSDIARY-26.
- São leituras de navegação, não regra crítica: **não há golden master** para elas. O passo 1 escreve o teste de caracterização aqui, no padrão do R4-CLASSDIARY-16 (`tests/Integration/ClassDiary/Characterization/` e `tests/_data/classdiary-characterization/`).
- Datas: o `DatePeriod` usa o fuso do `config.php` (`America/Sao_Paulo`); o Domain recebe `DateTimeImmutable` (nunca `new DateTime`).

## Objetivo
Meses, dias e disciplinas da navegação saem das actions: a lista de meses existe uma vez, o filtro de substituto e a lista de dias existem uma vez, e as actions ficam magras, sem mudar nenhuma resposta.

## Passos
1. **Caracterize antes** (`tag-qa`, `CalendarNavigationTest` + `calendar-navigation.json`, harness e dataset do R4-CLASSDIARY-06): `getMonths` e `getMonthsAndDisciplines` (com e sem calendário; calendário que começa no meio do mês e atravessa o ano; professor e não professor; etapa menor e maior); `getDates` (etapa menor e maior; professor titular e substituto; sem aulas; `discipline_name` em `null`); `classDays` (a página, com parâmetros). Saída, desfecho e avisos (os avisos num arquivo à parte, como no R4-CLASSDIARY-06). Confirme que passa no código atual.
2. **Domain:** `CalendarMonths::between(DateTimeImmutable $start, DateTimeImmutable $end): list<MonthOption>` (puro; `MonthOption` com `id` `Y-n` e `name`), reproduzindo o `modify('first day of this month')` e o `DatePeriod` de hoje, com a lista de nomes de mês em português.
3. **Application:** `ListCalendarMonthsService` (para `getMonths`), `ListMonthsAndDisciplinesService` (reusa o anterior e acrescenta `disciplines` e `isMinor`) e `ListClassDaysService` (`getDates`; os dias da semana por extenso), com `Input::fromArray`. `LegacyNavigationPresenter` monta os arrays de hoje, na mesma ordem de chaves. Papel de professor e substituto: `UserContext::hasRole('instructor')` e o repositório (o mesmo `SubstituteFilter` do R4-CLASSDIARY-12; reuse, não duplique).
4. **Infrastructure:** `CalendarRepository` (datas do calendário da turma), e estenda `FrequencyRepository`/`DiaryClassroomRepository` só se faltar consulta (aulas do mês, disciplinas por professor e por matriz, nome da disciplina), com bind e DTOs `readonly`.
5. **Actions magras:** `actionGetMonths`, `actionGetDates` e `actionGetMonthsAndDisciplines` = guard (R4-CLASSDIARY-03/04), `Input`, service, `echo json_encode(...)` **sem cabeçalho** (o JS atual faz `JSON.parse`); `actionclassDays` ganha o nome `actionClassDays` (o Yii não diferencia caixa no id da action, então **a rota e as regras de `accessRules` não mudam**) e as rotas são regeneradas com `composer routes:generate -- classdiary`: o gerador (`scripts/generate-routes.php` ≈L78) só reconhece `action[A-Z]...`, por isso `DEFAULT_CLASSDAYS` não existe hoje em `ClassdiaryRoutes.php` nem em `frontend/routes/classdiary.js`, e o R4-CLASSDIARY-19 precisa dele para montar o link da lista de turmas. Apague de `ClassesController` e `DefaultController` os `getInstructorFilter` e `getScheduleDays` que ficarem sem uso (os de `ClassesController` já devem estar sem chamador depois dos R4-CLASSDIARY-12 e 15; confirme com `git grep` antes). `actionGetDisciplines` **não muda**.
6. **Testes** (`tag-write-tests`): `CalendarMonths` (provider: início no meio do mês, fim no dia 1, atravessando o ano, calendário de um mês); os services com repositório em memória; o presenter contra arrays do snapshot; integração do `CalendarRepository`.
7. Rode os gates e a caracterização do passo 1 sem alterar o snapshot (os avisos que sumirem vão para o arquivo de diagnósticos, com a diferença no Handoff).

## Fora de escopo
- Remover `actionGetDisciplines` e o `renderFrequencyElementDesktop` (R4-CLASSDIARY-26).
- Unificar a lista de dias com ou sem dia da semana nas duas telas: preserve cada formato com o nome da tela de origem.
- O `Schedule` duplicado de `timesheet` (card `R5-TIMESHEET`).
- JS e CSS.

## Critérios de aceite
- [x] A lista de meses, o filtro de substituto e a lista de dias existem uma única vez, em `app/src/ClassDiary` e em seus repositórios.
- [x] A caracterização do passo 1 passa antes e depois, sem alterar o snapshot de comportamento.
- [x] Nenhum `new DateTime`, `Yii::app()` nem superglobal em `Domain` e `Application`; PHPStan nível máximo sem baseline; cobertura do código novo de pelo menos 80%.
- [x] `actionGetDisciplines` continua como está (sem chamador, para o R4-CLASSDIARY-26).
- [x] `DEFAULT_CLASSDAYS` existe nos dois arquivos de rotas gerados, e a rota `classdiary/default/classDays` responde como antes.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter CalendarNavigation   # esperado: verde, antes e depois da extração
composer test:unit -- --filter ClassDiary                  # esperado: verde
git grep -nE "Yii::app\(\)|\\\$_POST|\\\$_GET|\\\$_SESSION|new DateTime|new Datetime" -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   # esperado: sem resultados
git grep -n "function getInstructorFilter\|function getScheduleDays" -- app/modules/classdiary/controllers   # esperado: sem resultados
```

## Handoff
- **Caracterização (`CalendarNavigationTest`):** criada antes da extração e validada verde no legado e após a extração **sem alterar** `tests/_data/classdiary-characterization/calendar-navigation.json`.
- **Diferença em diagnósticos (`tests/_data/classdiary-characterization/calendar-navigation-diagnostics.json`):** 4 avisos/notices do legado foram eliminados pela extração (uso de `bindValue` em vez de `bindParam` em propriedades sobrecarregadas do ActiveRecord e leitura null-safe do nome da disciplina na etapa menor):
  - `classes_get_months_disciplines_instructor_major`: eliminado `[NOTICE] Indirect modification of overloaded property Classroom::$id has no effect`.
  - `classes_get_months_disciplines_mid_month_cross_year`: eliminado `[NOTICE] Indirect modification of overloaded property Classroom::$id has no effect`.
  - `classes_get_months_disciplines_admin_major`: eliminado `[NOTICE] Indirect modification of overloaded property Classroom::$edcenso_stage_vs_modality_fk has no effect`.
  - `default_get_dates_minor_empty_discipline`: eliminado `[WARNING] Attempt to read property "name" on null` (o payload continua devolvendo `discipline_name: null`).
- **Domain/Application/Infrastructure:**
  - `CalendarMonths::between(DateTimeImmutable, DateTimeImmutable)` + `MonthOption` (puros, sem `new DateTime` em `Domain`/`Application`).
  - `ListCalendarMonthsInput` / `ListCalendarMonthsService`, `ListMonthsAndDisciplinesService`, `ListClassDaysInput` / `ListClassDaysService` (reusando `FrequencyRepository::isSubstituteInstructor` e `findSchedulesForMonth`), `LegacyNavigationPresenter`.
  - `CalendarRepository` e extensões parametrizadas (`bindValue`) em `DiaryClassroomRepository` (`findClassroomDisciplinesForInstructor`, `findStageDisciplinesForYear`).
- **Controllers e rotas:** `DefaultController::actionGetMonths`, `DefaultController::actionGetDates` e `ClassesController::actionGetMonthsAndDisciplines` ficaram magras (sem alterar cabeçalhos nem `actionGetDisciplines`); `getInstructorFilter` e `getScheduleDays` removidos de `DefaultController`; `actionclassDays` renomeada para `actionClassDays` e rotas regeneradas com `DEFAULT_CLASSDAYS` em `ClassdiaryRoutes.php` e `frontend/routes/classdiary.js`.
- **Baseline PHPStan:** `phpstan/baseline/classdiary.neon` reduzido de 8 entradas (11 ocorrências) para 3 entradas (3 ocorrências, apenas `actionGetDisciplines` e `actionStudentClassDiary`).
- **Gates locais:** lint OK nos arquivos alterados; PHPStan `phpstan.src.neon` (`app/src/ClassDiary`, nível máximo, sem baseline) OK; PHPStan `phpstan.legacy.neon` nos dois controllers OK; `phpunit --testsuite Unit --filter ClassDiary` (120 testes, 421 asserções) e `phpunit --testsuite Integration --filter "CalendarNavigation|CalendarRepository"` (4 testes, 18 asserções) OK.
