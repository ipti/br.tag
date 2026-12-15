---
id: R5-TIMESHEET
title: "timesheet: levar o quadro de horário ao critério de módulo pronto"
release: R5
module: timesheet
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas: timesheet) e seção 8.6 (onda 2)"
write_scope:
  - app/modules/timesheet/**
  - app/src/Timesheet/**
  - tests/**/Timesheet/**
  - frontend/pages/timesheet/**
  - sass/scss/pages/_timesheet.scss
  - app/config/public-routes/timesheet.php
  - metrics/baseline/timesheet.json
  - phpstan/baseline/timesheet.neon
read_only:
  - app/models/**
  - app/modules/classdiary/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse (app/src/Timesheet no nível máximo, sem baseline)"
  - "scripts/inventory-actions.php timesheet mostra zero actions críticas com SQL cru ou superglobal"
  - "Golden master de gerar, trocar e remover aulas verde (com o sorteio de disciplinas controlado), com cobertura de pelo menos 80% no código novo"
  - "Catraca do módulo timesheet: zero ?r= literais, zero globais novos e Bootstrap 2 em queda"
---

# R5-TIMESHEET: timesheet: levar o quadro de horário ao critério de módulo pronto

## Contexto
O `timesheet` monta o **quadro de horário** de cada turma: gera as aulas (`Schedule`) do ano a partir da matriz curricular, do calendário e dos dias da semana, deixa trocar, adicionar e remover aulas, marca indisponibilidade e cuida do **professor substituto** por dia. O quadro alimenta a frequência e o conteúdo do `classdiary`. Há só um `README.md` de uma linha no módulo; a descrição vem do código.

**Inventário do README (2026-11-27):** 1 controller, 1143 LOC, 16 actions, 0 sem `accessControl`, 66 superglobais, 10 `createCommand`, 14 JSON, 2 views, 0 `<script>`, 20 `style=`, 41 Bootstrap 2, 4 JS (1041 LOC), 1 CSS, 6 models, 0 services.

**Controller:** `TimesheetController` (1143 LOC, 16 actions).
- **`actionGenerateTimesheet` (≈L260–403):** recusa se já há frequência ou conteúdo (≈L284), depois `Schedule::model()->deleteAll(...)` (≈L290) e um insert em lote (≈L396), **sem transação** (falha no meio apaga o quadro). O sorteio usa `shuffle($disciplines)` (≈L342), então o resultado é aleatório; a consulta de eventos do calendário (≈L351) roda dentro do laço, uma vez por aula. Com os créditos zerados, `$disciplines[0]` fica indefinido.
- **`actionChangeSchedules` (≈L418–588):** troca duas aulas, com datas montadas de `$_POST` e consultas da última falta e do último conteúdo (≈L432–433).
- **Outras:** `actionRemoveSchedule` (≈L590), `actionAddSchedule` (≈L662), os três do substituto (≈L740–931), `actionGetFrequency` (≈L933), `actionGetDisciplines` (≈L991), `actionGetInstructors` (≈L1060) e `actionFixBuggedUnavailableDaysFor2024` (≈L1105, correção pontual de 2024 liberada para qualquer logado).
- **`accessRules` (≈L21–63):** `removeSchedule`, `addSchedule`, `substituteInstructor` e `getInstructors` **não estão na lista**, embora a tela use as quatro (`views/timesheet/index.php` ≈L17–18 e ≈L73; `substituteInstructors.js` ≈L229). Pelo `deny` final seriam recusadas. **Confirmar em ambiente** antes de qualquer mudança. Em sentido contrário, `GetInstructorDisciplines`, `addInstructors`, `loadUnavailability`, `addinstructorsdisciplines` e `ChangeInstructor` estão na lista sem action (e o `index.php` ≈L148 aponta o formulário para `timesheet/addInstructorsDisciplines`).
- **`Schedule` duplicado:** `app/models/Schedule.php` (154 linhas) e `app/modules/timesheet/models/Schedule.php` (171 linhas) declaram `class Schedule`. **Divergiram:** o do `app/models` valida `substitute_instructor_fk`; o do módulo tem `weekDays()` e `getInitialHour()`. Qual vale depende de quem carrega primeiro (o módulo só importa `timesheet.models.*` ao entrar nele). O `classdiary` e o `calendar` usam `Schedule::model()` de fora do módulo. **Renomear o do módulo** (por exemplo `TimesheetSchedule`) e unificar as regras; como `app/models/**` tem dono, a parte do model compartilhado vira card de contrato.

**JS** (`app/modules/timesheet/resources/common/js/`, publicado por `assetManager`): `timesheet.js` (583), `substituteInstructors.js` (315), `instructors.js` (143) e `index.js` (vazio). Cinco `?r=` literais, mais URLs injetadas por `var xURL = '<?= createUrl ?>'` no `index.php` (≈L14–21).
**CSS:** `resources/common/css/layout.css`, registrado em `index.php` (≈L12). `style=`: `index.php` (17) e `substituteInstructor.php` (3). Sem `<style>` e sem controller sem `accessControl`.
**Models locais:** `InstructorDisciplines`, `InstructorSchool`, `Schedule`, `TimesheetCurricularMatrix`, `TimesheetInstructor`, `Unavailability`.

## Objetivo
Gerar, trocar e remover aulas do quadro passa a ser regra testada em `app/src/Timesheet/`, atômica e com sorteio injetável, sem classe `Schedule` duplicada, e a tela em `frontend/pages/timesheet/`.

## Passos
1. O card de refinamento ([R5-REFINE-01](R5-REFINE-01.md)) quebra este épico em cards executáveis. Os pacotes abaixo são a ordem e os alvos.
2. **SEC (acesso, SQL e CSRF)**
   - [ ] Confirmar em ambiente o que acontece com `removeSchedule`, `addSchedule`, `substituteInstructor` e `getInstructors`; ajustar o `accessRules` para refletir a realidade e remover os nomes sem action.
   - [ ] Restringir `fixBuggedUnavailableDaysFor2024` (ou remover, com aprovação) e decidir os perfis que alteram o quadro; `postOnly` nas escritas.
   - [ ] Conferir que `classroomId` e `schedule` postados pertencem à escola do usuário.
   - [ ] Conferir o bind dos 10 `createCommand` (os de calendário já usam `bindParam`).
   - [ ] CSRF nos POST AJAX do quadro e no formulário de professores e disciplinas.
3. **GM (fluxos a caracterizar antes de mexer)**
   - [ ] Gerar quadro com semente fixa (o sorteio vira dependência injetável) para turmas de vários dias e créditos; recusa quando há frequência ou conteúdo.
   - [ ] Trocar duas aulas (inclui a última falta e o último conteúdo), adicionar e remover aula, marcar indisponibilidade.
   - [ ] Substituto: adicionar e remover por dia (essas duas actions já usam transação).
4. **SVC (contexto `app/src/Timesheet`)**
   - [ ] `GenerateTimesheetService` com `TransactionManager`, `Domain` de distribuição de créditos e o calendário lido uma vez, fora do laço.
   - [ ] `ChangeSchedulesService`, `AddScheduleService`, `RemoveScheduleService` e o serviço do substituto.
   - [ ] **Renomear o `Schedule` do módulo** e acertar as chamadas dentro de `app/modules/timesheet/**`; o card de contrato cuida de `app/models/Schedule.php`.
5. **API:** não há endpoint para o app neste épico (o app lê o quadro só pela frequência).
6. **JS (`frontend/pages/timesheet/`)**
   - [ ] `timesheet`, `substituteInstructors` e `instructors`; trocar os 5 `?r=` e as `var xURL` por `url()` e `jsonScript`.
7. **CSS (`sass/scss/pages/_timesheet.scss`)**
   - [ ] Mover `resources/common/css/layout.css` e os 20 `style=`; trocar as 41 ocorrências de Bootstrap 2.

## Fora de escopo
- O calendário escolar (`calendar`, R6-CALENDAR) e a frequência (`classdiary`).
- Mudar a regra de distribuição de aulas ou o conteúdo do quadro.
- Editar `app/models/Schedule.php` neste épico (arquivo com dono; vai para o card de contrato).

## Critérios de aceite
- [ ] **SEC:** toda action está protegida ou listada em `app/config/public-routes/timesheet.php`; o `accessRules` corresponde às actions reais; o SQL usa bind; os formulários enviam CSRF.
- [ ] **GM:** gerar, trocar, adicionar, remover e substituto têm golden master ou teste de caracterização.
- [ ] **SVC:** `actionGenerateTimesheet` e `actionChangeSchedules` são magras e atômicas; o sorteio é injetável; regras com 80% de cobertura.
- [ ] Existe uma única classe `Schedule` carregável por nome.
- [ ] **JS:** páginas em `frontend/pages/timesheet/`; zero `?r=` literais e zero globais novos na catraca.
- [ ] **CSS:** `_timesheet.scss`, sem `layout.css` solto e Bootstrap 2 em queda.

## Como verificar
```bash
php scripts/inventory-actions.php timesheet
composer analyse && composer lint
composer test:unit -- --filter Timesheet         # confirmar os nomes dos scripts no R1-TEST-01
composer test:integration -- --filter Timesheet
npx playwright test tests/e2e/timesheet
git grep -n "^class Schedule" -- app             # esperado: uma ocorrência
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Refinamento (R5-REFINE-01, 2026-12-15)
Base: `php scripts/inventory-actions.php --module=timesheet` (2026-12-15), leitura do controller, das duas views, dos três JS e do `layout.css`, da catraca (`metrics/baseline/timesheet.json`), do E2E e do seed, e os cards já concluídos que tocam o módulo (`git grep -l timesheet -- .agents/tasks`). O épico segue em `rascunho`: **a pessoa que aprova a quebra muda o status**; os filhos `R5-TIMESHEET-01` a `-19` (todos `pronto`) só começam depois disso. Nenhum card está `bloqueado`. O módulo **não** depende de PR aberto: a base é a árvore atual de `docs/plano-modernizacao`.

### 1. Divergências (README e épico × código de hoje)
**Números do inventário (README de 2026-11-27 × JSON de hoje):** controllers 1, actions 16, LOC 1143, `withoutAccessControl` 0 e rotas públicas 0: **iguais**. Superglobais 66 (soma por action de hoje) e `createCommand` 10 (≈L86, L114, L197, L234, L351, L432, L433, L562, L1002 e L1028) também batem. O JSON separa **4 actions com SQL cru** (`getTimesheet`, `generateTimesheet`, `changeSchedules` e `getDisciplines`), sem interpolação dinâmica (`actionsWithRawSql 4`, `actionsWithDynamicSql 0`). Catraca do módulo: `inline_style` 20 (17 no `index.php` e 3 no `substituteInstructor.php`), `bs2_span` 25 e `bs2_row_fluid` 16 (**os "41" do README são só essas duas**; há ainda `bs2_btn` 16, que o README não contava), `js_toplevel` 14, `jquery_legacy` 10, `route_literal` 5, `inline_script` 1 e `register_script_file` 2.

**Divergências que mudam o plano (todas conferidas no código):**
1. **A regra `'actions' => []` libera tudo.** O épico diz que `removeSchedule`, `addSchedule`, `substituteInstructor` e `getInstructors` "seriam recusadas pelo `deny` final". Não são: a primeira regra do `accessRules()` (≈L25–29) é `allow` com `actions => []` e `users => ['*']`, e no Yii 1.1 lista vazia casa **todas** as actions, para todo mundo, visitante inclusive; o `deny` nunca é alcançado e a regra de `admin` (≈L55) é igual. O inventário marca as quatro como `restricted` porque o `AccessRuleEvaluator` (`scripts/lib/Inventory/AccessRuleEvaluator.php` ≈L116) lê `[]` como "nenhuma action". **Efeito:** nenhum controle por papel e, enquanto `ACCESS_POLICY_MODE=log`, nenhuma barreira para visitante (só o 401 de AJAX do `Controller::init`). **A confirmar em ambiente descartável** (card 02, passo 1). O inventário do módulo, por isso, subestima o risco.
2. **`saveSubstituteInstructorDay($instructorId, $scheduleId)` é uma action roteável por GET** (parâmetros de action vêm da query), sem `postOnly`, sem token e fora de transação. O épico só a cita entre "os três do substituto". Existe em `TimesheetRoutes.php` e `frontend/routes/timesheet.js`. Vira método privado no card 02.
3. **`fixBuggedUnavailableDaysFor2024`** (≈L1105): sem chamador em view, JS ou menu; percorre as turmas de 2024 de **todas** as escolas; termina em `var_dump`; a condição de data (≈L1126) está invertida e só casa evento de um dia exato. O card 02 restringe a `SUPERUSER` e a POST (ou remove, pergunta 3).
4. **`actionInstructors` renderiza a view `instructors`, que não existe** (`views/timesheet/` só tem `index.php` e `substituteInstructor.php`): responde 500. `resources/common/js/instructors.js` (143 linhas) **não é registrado por nenhuma view** e `resources/common/js/index.js` tem 0 bytes. O épico trata `instructors.js` como página a migrar ("`timesheet`, `substituteInstructors` e `instructors`"): **é código morto**, vai para a lista de arquivos a apagar no card 17, com aprovação.
5. **O `Schedule` duplicado é, na prática, uma cópia morta.** A diferença é só `substitute_instructor_fk` (regra no `app/models`) mais `weekDays()` e `getInitialHour()` (corpo vazio) no módulo, **sem nenhum chamador**. O `TimesheetModule` só acrescenta `timesheet.models.*` ao fim do caminho de autoload, depois de `app/models`; logo a classe carregada é a da raiz (hipótese a confirmar no card 01). **Não precisa renomear**: basta apagar a cópia do módulo. O épico mandava renomear (`TimesheetSchedule`) e abrir contrato para `app/models/**`; o contrato continua sendo aberto (card 01, com o coordenador como aprovador), mas muda de conteúdo.
6. **`app/config/public-routes/timesheet.php`** (no `write_scope` do épico): **não é necessário**; nenhuma rota do módulo é pública e nenhum card o cria. O resto do `write_scope` do épico vale (`app/src/Timesheet/**`, `frontend/pages/timesheet/**`, `sass/scss/pages/_timesheet.scss`, que **já existe** com só o cabeçalho e já está no `@forward`).
7. **SQL:** os 10 `createCommand` **já usam `bindParam`** e as condições de `find`/`findAll` usam parâmetros nomeados. "Conferir o bind" do épico vira conferir o tipo do que se amarra (cards 03 e 04) e tirar o SQL do controller (cards 10, 11 e 14).
8. **`index.php` tem cinco `<form>` mortos** (≈L147, L211, L246, L271 e L308) e modais do antigo cadastro de professores, com campo de CSRF mas sem JS vivo; o `action` de ≈L147 (`timesheet/addInstructorsDisciplines`) não existe. O CSRF "do formulário de professores e disciplinas" do épico, portanto, **não existe mais**: os POST reais são os do `$.ajax` (todos `type: "POST"`), e é preciso confirmar que levam o token (card 03, passo 5). A limpeza do markup morto está no card 18.
9. **JS:** o `timesheet.js` **não tem `?r=` literal** (os 5 estão no `substituteInstructors.js`); a rota do quadro chega por seis globais `var xURL` do `index.php` (≈L16–21). `.complete(function` aparece 5 vezes no `timesheet.js` (R8-FRONT-01).
10. **Linhas:** as do épico (≈L260–403, L418–588, L590, L662, L740–931, L933, L991, L1060, L1105) **batem com o código de hoje**: nenhum card de R0 a R4 mexeu no controller. `actionGetTimesheet` (≈L77) e `getUnavailableDays` (≈L189) não estavam no épico e entram nos cards 04 e 14.
11. **Já existia e foi descontado:** a parcial `_timesheet.scss` (só cabeçalho), `frontend/routes/timesheet.js` e `TimesheetRoutes.php` (gerados), `metrics/baseline/timesheet.json`, `phpstan/baseline/timesheet.neon` (153 linhas), `tests/e2e/specs/timesheet.spec.ts` (**uma** página) com o snapshot `timesheet-index.png`, o seed com 16 aulas da turma `9001` e as entradas de `eslint-suppressions.json` dos três JS. Cards concluídos que tocaram o módulo: R1-FRONT-04 (apagou o `lib/jquery` do módulo), R2-SEC-06 (CSRF das views), R3-CSS-01 (módulo na lista de escopo) e R4-CLASSDIARY-05 (seed; `timesheet-index.png` não mudou).
12. **Classroom e `app/src/Classroom`:** o `Classroom` já está migrado (R4-CLASSROOM). O timesheet só **lê** a turma (e as relações `calendarFk`); **nenhum card deste épico escreve** em `app/src/Classroom/**` ou em `app/models/Classroom.php`. O card 10 reutiliza `ClassroomSchoolPolicy`. As entradas da baseline do PHPStan sobre `Classroom::$calendarFk` pertencem a arquivo com dono e ficam na baseline do módulo.

**Contrato:** o card **R5-TIMESHEET-01** é o único contrato do épico. Não há contrato para `main.php`, layouts, `main.scss` ou workflows: a rota amigável `quadro-de-horario/...` já existe em `main.php` (≈L203–205) e não muda; a parcial já está no `@forward`; se faltar token em `_tokens.scss`, o card de CSS manda parar e abrir contrato.

### 2. Cards filhos
| ID | Pacote | Título curto | Depende de | Status | human_review |
|---|---|---|---|---|---|
| [R5-TIMESHEET-01](R5-TIMESHEET-01.md) | contrato | Uma só classe `Schedule` (apagar a cópia do módulo) | R5-REFINE-01 | pronto | obrigatoria |
| [R5-TIMESHEET-02](R5-TIMESHEET-02.md) | SEC-1 | Papéis, regra `actions => []`, `saveSubstituteInstructorDay`, `postOnly` e correção de 2024 | 01 | pronto | obrigatoria |
| [R5-TIMESHEET-03](R5-TIMESHEET-03.md) | SEC-2 | Escritas: turma, aula e professor da escola da sessão e entrada validada | 02 | pronto | obrigatoria |
| [R5-TIMESHEET-04](R5-TIMESHEET-04.md) | SEC-3 | Consultas só da escola da sessão | 03 | pronto | obrigatoria |
| [R5-TIMESHEET-05](R5-TIMESHEET-05.md) | GM-1 | Golden master de gerar o quadro (sorteio fixado) e base do módulo | 03 | pronto | obrigatoria |
| [R5-TIMESHEET-06](R5-TIMESHEET-06.md) | GM-2 | Golden master de trocar aulas e indisponibilidade | 05 | pronto | obrigatoria |
| [R5-TIMESHEET-07](R5-TIMESHEET-07.md) | GM-3 | Golden master de adicionar e remover aula | 05 | pronto | obrigatoria |
| [R5-TIMESHEET-08](R5-TIMESHEET-08.md) | GM-4 | Golden master do professor substituto | 05 | pronto | obrigatoria |
| [R5-TIMESHEET-09](R5-TIMESHEET-09.md) | GM-5 | Golden master das consultas (quadro, frequência, disciplinas, professores) | 05, 04 | pronto | recomendada |
| [R5-TIMESHEET-10](R5-TIMESHEET-10.md) | SVC-1 | `GenerateTimesheetService` atômico, sorteio injetável, calendário lido uma vez | 05, 04 | pronto | obrigatoria |
| [R5-TIMESHEET-11](R5-TIMESHEET-11.md) | SVC-2 | `ChangeSchedulesService` e indisponibilidade | 10, 06 | pronto | obrigatoria |
| [R5-TIMESHEET-12](R5-TIMESHEET-12.md) | SVC-3 | `AddScheduleService` e `RemoveScheduleService` | 11, 07 | pronto | obrigatoria |
| [R5-TIMESHEET-13](R5-TIMESHEET-13.md) | SVC-4 | Serviços do professor substituto (transação sempre fechada) | 12, 08 | pronto | obrigatoria |
| [R5-TIMESHEET-14](R5-TIMESHEET-14.md) | SVC-5 | Consultas em `app/src/Timesheet` (fecha o SQL cru) | 13, 09 | pronto | recomendada |
| [R5-TIMESHEET-15](R5-TIMESHEET-15.md) | testes E2E | Fluxos do quadro e do substituto e baseline visual | 04, R4-CLASSDIARY-05 | pronto | recomendada |
| [R5-TIMESHEET-16](R5-TIMESHEET-16.md) | JS-1 | Quadro (`timesheet.js`) para `frontend/pages/timesheet/index` | 15, 14, R3-MACETE-01 | pronto | obrigatoria |
| [R5-TIMESHEET-17](R5-TIMESHEET-17.md) | JS-2 | Tela do substituto; apaga `instructors.js` e `index.js` | 16 | pronto | obrigatoria |
| [R5-TIMESHEET-18](R5-TIMESHEET-18.md) | CSS-1 | `layout.css` e `index.php` para `_timesheet.scss` | 16, 17 | pronto | recomendada |
| [R5-TIMESHEET-19](R5-TIMESHEET-19.md) | CSS-2 | Tela do substituto para `_timesheet.scss` | 18 | pronto | recomendada |

Pacote API: **nenhum** (o app lê o quadro só pela frequência; o `getFrequency` deste módulo é a lista de dias do substituto, **outra coisa** que o `getFrequency` do `ClassesController` do `classdiary` que o [R5-API-01](R5-API-01.md) expõe). Os cards 01 a 08, 10 a 13, 16 e 17 têm `risk: alto` e `human_review: obrigatoria` (segurança, frequência, conteúdo ministrado e apagar arquivo). As decisões das perguntas abaixo **não** bloqueiam a partida: cada card diz o que fazer sem decisão.

### 3. Ordem e paralelismo
- **Uma só cadeia no controller:** `01 → 02 → 03 → 04 → 10 → 11 → 12 → 13 → 14` (cada card edita `TimesheetController.php`, a baseline do PHPStan e, a partir do 10, `app/src/Timesheet/**`). Nunca rodam juntos.
- **Golden masters (05 a 09):** só tocam `tests/`. O **05 abre** a base (construtor do dataset, caso de teste e `Legacy*Runner`) depois do 03; **06, 07 e 08 rodam em paralelo entre si** depois do 05; o 09 espera também o 04. Os GM rodam em paralelo com o SEC-3 e com a cadeia SVC até o card que os consome (10 usa o 05; 11, o 06; 12, o 07; 13, o 08; 14, o 09). As divergências aceitas de cada fluxo (`tests/_data/timesheet-golden-master/*.accepted-divergences.json`) pertencem ao GM, e o SVC correspondente as edita **depois** dele.
- **E2E (15):** depois do 04 e do R4-CLASSDIARY-05; roda **em paralelo** com a cadeia SVC (escopos disjuntos: `tests/e2e/**` × `app/` e `tests/Integration`).
- **JS e CSS são uma cadeia só** (`16 → 17 → 18 → 19`): os quatro editam `metrics/baseline/timesheet.json`, os specs do E2E e `TimesheetAccessRulesTest`. O 16 espera o 14 (a resposta das consultas não pode mudar embaixo do JS) e o 15 (a rede). A cadeia JS/CSS roda **depois** do SVC, não em paralelo.
- **Arquivos compartilhados entre épicos (rebase antes do PR, serializar):** `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (cards 16 e 17; também os cards de JS dos outros épicos), `tests/e2e/seed/{generate-fixtures.mjs,fixtures.sql,ids.json}` e `tests/e2e/jqmigrate/jqmigrate.spec.ts` (card 15), o registro de serviços em `app/src/Shared/Infrastructure/Yii/ContainerFactory.php` (cards 10 a 14). Só acrescente e mexa apenas nas suas entradas.
- **Caminho crítico:** SEC 02–04 → SVC 10–14 → JS 16–17 → CSS 18–19: 12 cards em série; o contrato (01), os GM e o E2E cabem dentro dele.
- **Com outros épicos:** (a) **R5-INSTRUCTOR e R5-GRADES** tocam frequência e notas e o [R5-API-01](R5-API-01.md) e o [R5-API-02](R5-API-02.md) as expõem; **este épico não escreve em `classdiary`, `instructor` nem `grades`**, mas o `SubstituteInstructor` (card 13) e o `getFrequency` do substituto aparecem também na frequência do professor: **a ligar na consolidação** (nenhum card `R5-INSTRUCTOR-nn` existe ainda; pergunta 7). (b) **R5-FOODS** e **R5-GRADES** descontam R3-FOODS-* e R2-GRADES-* e **não tocam o timesheet**: sem dependência. (c) O `calendar` (R6-CALENDAR) e o `classdiary` usam `Schedule::model()` e os tipos de evento 101, 102 e 104; **nada neste épico muda a tabela `schedule` nem esses tipos**; o `calendar` altera `Schedule` por `updateAll` e `deleteAll` (`DefaultController`, ≈L134–242), e o dataset do card 05 documenta o estado que ele espera. (d) A matriz curricular é do R6-CURRICULARMATRIX; o timesheet só a lê, por `TimesheetCurricularMatrix`.

### 4. Perguntas para a pessoa que aprova
1. **`Schedule`.** Confirma apagar a cópia do módulo (em vez de renomear para `TimesheetSchedule`, como o épico propunha)? Se o card 01 (passo 1) provar que a cópia do módulo é a carregada **dentro do módulo**, o contrato muda e o coordenador decide a regra de `substitute_instructor_fk`. Aprovador: o coordenador, dono de `app/models/**`.
2. **Papéis.** Proposta dos cards: *leitura* = superuser, admin, gerente, coordenador e leitor; *escrita* (gerar, trocar, adicionar, remover, indisponibilidade e substituto) = superuser, admin, gerente e coordenador; o **leitor não escreve** (hoje, pela leitura da regra, escreve) e instrutor, responsável e nutricionista ficam sem acesso. O menu mostra o quadro a `ADMIN`, `MANAGER` e `READER` com `TASK_CURRICULUM_ACCESS`. O **instrutor** deve abrir a tela do substituto (o `getDisciplines` já tem um ramo para ele) e ver só as suas turmas? Usamos os papéis (`TagUtils::checkAccess`) ou a tarefa?
3. **Correção de 2024.** `fixBuggedUnavailableDaysFor2024` (sem chamador, instância inteira, `var_dump`, condição invertida): remover ou manter restrita a superuser? Sem decisão: restrita a `SUPERUSER` por POST, corpo intacto.
4. **Atomicidade.** Gerar, trocar, adicionar, remover e substituto passam a gravar numa transação (hoje, falha no meio apaga o quadro ou deixa metade trocada); falha do substituto deixa de responder 200; créditos zerados deixam de quebrar a geração. Corrige defeitos de integridade, mas muda o resultado dos cenários de **falha** dos golden masters (vão para `*.accepted-divergences.json`, nunca para o snapshot). Sem decisão: os cards 10 a 12 **põem** a atomicidade (é critério do épico) e os cards 10 e 13 **preservam** o defeito dos créditos zerados e o 200 com falha.
5. **Escola e ano.** A turma é sempre da escola da sessão **inclusive para admin e superuser** (a lista do quadro já é assim)? Turma de outra escola responde 404 (proposta) ou 403? Vale também o `school_year` da sessão?
6. **Actions e JS mortos.** Remover `actionInstructors` (view inexistente, 500), `instructors.js`, `index.js` (vazio) e o markup morto do `index.php`? Os cards 17 e 18 já preveem apagar os arquivos e o markup como passo com aprovação; a action `instructors` só sai com decisão (sem decisão, fica sob a regra de leitura, respondendo 500).
7. **Substituto e frequência do instrutor.** O `R5-INSTRUCTOR` repete actions de frequência do `classdiary`. O `SubstituteInstructor` (card 13) fica em `app/src/Timesheet` (proposta) ou migra para o contexto do instrutor? Se o `R5-INSTRUCTOR` for consolidado depois, a dependência entre os épicos fica ou sai? (**A ligar na consolidação.**)
8. **Gerar o quadro.** O sorteio continua aleatório por turma (comportamento de hoje) ou vira determinístico? O refinamento **não muda** o sorteio (o `DisciplinePicker` padrão usa `shuffle`); é decisão de produto.
9. **`disciplineId` fora da matriz.** `addSchedule` aceita qualquer disciplina (a tela só oferece as da matriz). Rejeitar com 400 (mudança de comportamento) ou só registrar issue? Sem decisão: issue.
10. **Escape duplo das `<option>`** de `getDisciplines` e `getInstructors`: o golden master congela o formato e o JS decodifica. Corrigir (servidor e cliente juntos, em card novo) ou manter? Sem decisão: mantém, com issue.
11. **Enforce da `AccessPolicy`.** Enquanto `ACCESS_POLICY_MODE=log`, a proteção do visitante depende só do `accessControl` reescrito no card 02; o módulo entra na janela do enforce (R3-SEC-01) antes ou depois deste card?
12. **Seed do E2E.** O card 15 acrescenta ao seed (matriz com créditos, professor substituto e calendário da turma `9001`, se faltar): aprovado? É arquivo compartilhado.

### 5. Para a consolidação do R5-REFINE-01
- **Contrato exigido:** `R5-TIMESHEET-01` (apaga `app/modules/timesheet/models/Schedule.php`; `app/models/Schedule.php` só é editado pelo coordenador, e só se o passo 1 mostrar que a cópia do módulo é a carregada). Aprovador: o coordenador. É o único card do épico com `app/models/**` fora do `forbidden`.
- **A ligar:** com o `R5-INSTRUCTOR` (substituto e frequência do professor, pergunta 7) e com os demais cards que editam `eslint-suppressions.json`, `frontend/types/plugins.d.ts` e o seed do E2E (cards 15 a 17).
- **Issues sugeridas** (para as divergências dos golden masters): gerar com créditos zerados (`$disciplines[0]`); quadro sem transação; consulta do calendário dentro do laço; `order by month DESC, day DESC` sem ano; data vazia sem falta nem conteúdo em `changeSchedules`; conteúdo perdido ao remover a última aula do dia (`null->id`); carga que só soma ao criar; transação aberta no 400 do substituto e 200 com falha; escape duplo das `<option>` e atributo inválido no ramo do instrutor; instrutor sem escopo em `getInstructors` e `getFrequency`; `AccessRuleEvaluator` lendo `actions => []` ao contrário.

## Handoff
_Preenchido por quem executar._
