---
id: R4-CLASSROOM
title: "classroom: levar o cadastro de turma ao critério de módulo pronto"
release: R4
module: classroom
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-REFINE-01]
size: G
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas) e seção 8.6 (onda 1)"
write_scope:
  - app/modules/classroom/**
  - app/src/Classroom/**
  - tests/**/Classroom/**
  - frontend/pages/classroom/**
  - sass/scss/pages/_classroom.scss
  - app/config/public-routes/classroom.php
  - metrics/baseline/classroom.json
  - phpstan/baseline/classroom.neon
  - js/classroom/**
read_only:
  - app/models/**
  - app/modules/student/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse (app/src/Classroom no nível máximo, sem baseline)"
  - "scripts/inventory-actions.php --module=classroom mostra zero actions críticas com SQL cru ou superglobal"
  - "Golden master de criar, atualizar e excluir turma verde, com cobertura de pelo menos 80% no código novo"
  - "Catraca do módulo classroom: zero ?r= literais, zero globais novos e Bootstrap 2 em queda"
---

# R4-CLASSROOM: classroom: levar o cadastro de turma ao critério de módulo pronto

## Contexto
O `classroom` cadastra a **turma**: etapa e modalidade, dias da semana e turno, calendário, regras de nota, disciplinas, professores vinculados (matriz de ensino) e atividades complementares/AEE. Também faz as ações em lote sobre as matrículas (alteração de etapa, status, transporte e ordem diária). Não há `docs/modules/classroom.md`; a descrição vem do código.

**A integração com o SEDSP foi depreciada** (PR #1354, branch `refactor/sedsp-deprecado`): saíram do módulo as duas sincronizações (`actionSyncToSedsp` e `actionSyncUnsyncedStudents`), a chamada remota dentro de `actionDelete`, o modal de importação, a coluna de sincronização da lista e o JS da lista. **Nada neste épico trata do SEDSP**; os números e as linhas abaixo são da árvore depois desse PR.

**Inventário (2026-12-02, depois do PR #1354):** 1 controller, 896 LOC, 18 actions, 0 sem `accessControl`, 50 superglobais, 3 `createCommand`, 9 JSON, 8 views, 2 `<script>`, 19 `style=` e 5 blocos `<style>`, 25 Bootstrap 2 (fora `btn` e `widget`), JS em `js/classroom/form/` (fora do módulo), 0 CSS, 0 models, 0 services/usecases.

**Controller:** `DefaultController` (896 LOC, 18 actions). As maiores: `actionUpdate` (≈L494–638), `actionCreate` (≈L391–492) e `actionDelete` (≈L677–709).
- **Lotes sem checagem de dono:** `actionBatchUpdateTotal` (≈L299–323) trata as chaves de `$_POST` como id de `StudentEnrollment`, sem testar `null` nem se a matrícula é da escola. `actionUpdateDailyOrder` (≈L823–855) e `actionChangeEnrollments` (≈L857–882) fazem `findAllByPk` com ids postados e `save()` em laço sem transação.
- **Exclusão local:** `actionDelete` abre transação, recusa se houver matrículas ou professores vinculados, apaga os registros de AEE e a turma e grava o log. Não há chamada externa; falta o `postOnly` e o controle de papel e de escola.
- **`accessRules` com nomes sem action:** `getcomplementaryactivitytype`, `move`, `updateDisciplines` e `getCalendars` (≈L16–57) não existem no controller. O `delete` não tem `postOnly`.

**JS** (`js/classroom/form/`, registrado por `views/default/_form.php` ≈L13–17): `functions.js` (509), `validations.js` (166), `_initialization.js` (116), `pagination.js` (85) e `dialogs.js` (47). São 4 `?r=` literais. A lista (`index.php`) não tem mais JS de página. O módulo não tem `resources/`.
- **JSON na view:** `_form.php` (≈1146 linhas) emite `var teachingData = <?= json_encode($teachingDataArray) ?>` (≈L1069), `disciplines`, `disciplinesLabels` e `teachingDataNames` num `<script>` (≈L1065–1113), e outro `<script>` (≈L1123–1147) com `multiStages` e `alternanciaRestrictedStages`. Os dados vêm de código que monta `<li>` à mão na view (≈L695–764).

**CSS:** nenhum arquivo. `style=`: `_form.php` (**11**), mais 2 em cada uma das quatro `batchupdate*.php` (a lista não tem `style=` no HTML). Bloco `<style media="print">` em 5 views (`_form.php` ≈L895 e os 4 `batchupdate*`).
**Sem `accessControl`:** nenhum (a regra de `admin` usa `'users' => ['admin']`).
**Models:** nenhum local; usa `Classroom`, `StudentEnrollment`, `InstructorTeachingData` e correlatos de `app/models/`.

## Objetivo
Criar, atualizar, excluir e operar em lote sobre turmas passa a ter regra em `app/src/Classroom/`, com limite de escola e de papel nas ações, e o formulário em `frontend/pages/classroom/`.

## Passos
1. O card de refinamento ([R4-REFINE-01](R4-REFINE-01.md)) quebra este épico em cards executáveis. Os pacotes abaixo são a ordem e os alvos.
2. **SEC (acesso, SQL e CSRF)**
   - [ ] Nos lotes (`batchUpdateTotal`, `batchUpdateTransport`, `batchupdatEnrollment`, `updateDailyOrder` e `changeEnrollments`): validar que cada matrícula pertence a uma turma da escola do usuário e tratar `null`.
   - [ ] Remover do `accessRules` os nomes sem action, colocar `postOnly + delete` e conferir se `admin` deve continuar restrito ao usuário `admin`.
   - [ ] Conferir os três `createCommand` (≈L314, ≈L808 e ≈L814): o primeiro tem SQL fixo, os outros já usam bind e só falta validar o `id`.
   - [ ] CSRF no formulário da turma e nos POST AJAX de lote.
3. **GM (fluxos a caracterizar antes de mexer)**
   - [ ] Criar turma com disciplinas, professores, calendário e regras de nota (`saveClassroomVsGradeRules`), para etapa regular, multi, AEE e atividade complementar.
   - [ ] Atualizar turma (a maior action) e excluir com e sem matrículas, professores vinculados e AEE.
   - [ ] Reordenar matrículas (`updateDailyOrder` e `changeEnrollments`) e os lotes.
4. **SVC (contexto `app/src/Classroom`)**
   - [ ] `CreateClassroomService`, `UpdateClassroomService` e `DeleteClassroomService` com `TransactionManager`.
   - [ ] `ReorderEnrollmentsService` e os serviços de lote, com a regra de escola.
   - [ ] `ListMyClassroomsService` já nasce no [R4-API-02](R4-API-02.md); não duplicar.
5. **API:** o app só precisa de `GET /me/classrooms` (R4-API-02). Nada neste épico.
6. **JS (`frontend/pages/classroom/`)**
   - [ ] Formulário da turma (`form/*`, 5 arquivos).
   - [ ] Trocar `var teachingData` e `var disciplines` por `TFrontend::jsonScript` e os 4 `?r=` pelo `url()` gerado; tirar do `_form.php` os dois `<script>` inline (a montagem de HTML dos professores em PHP fica, com o escape do SEC-2).
7. **CSS (`sass/scss/pages/_classroom.scss`)**
   - [ ] Mover os 19 `style=` e os 5 blocos `<style media="print">`; trocar as 25 ocorrências de Bootstrap 2.

## Fora de escopo
- `TimesheetController` e o quadro de horário (R5-TIMESHEET), embora o `Classroom` seja compartilhado.
- A integração com o SEDSP: foi depreciada (PR #1354) e saiu do módulo; não se reescreve nem se reintroduz aqui.
- Mudar regras de turma, de calendário ou de nota.
- Editar `app/models/Classroom.php` (arquivo com dono).

## Critérios de aceite
- [ ] **SEC:** toda action está protegida ou listada em `app/config/public-routes/classroom.php`; o SQL usa bind; os formulários enviam CSRF.
- [ ] **GM:** criar, atualizar, excluir e lotes têm golden master ou teste de caracterização.
- [ ] **SVC:** `actionCreate`, `actionUpdate` e `actionDelete` são magras; regras com 80% de cobertura.
- [ ] **JS:** `js/classroom/` migrado para `frontend/pages/classroom/`; zero `?r=` literais e zero globais novos na catraca.
- [ ] **CSS:** `_classroom.scss`, zero blocos `<style>` nas views e Bootstrap 2 em queda.

## Como verificar
```bash
php scripts/inventory-actions.php --module=classroom
composer analyse && composer lint
composer test:unit -- --filter Classroom          # confirmar os nomes dos scripts no R1-TEST-01
composer test:integration -- --filter Classroom
npx playwright test tests/e2e/classroom
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Refinamento (R4-REFINE-01, 2026-12-02)
**Pré-condição de entrada (revisão cruzada do Codex, 2026-12-03):** as linhas, as contagens e os escopos dos filhos de `classroom` valem para a árvore **depois** do PR ipti/br.tag#1354 (SEDSP depreciado), que ainda está aberto. A base atual (`docs/plano-modernizacao`) ainda tem as actions de sincronização (20 actions no inventário de hoje, 18 depois do PR). **Nenhum filho de `classroom` começa antes de o #1354 ser mesclado** e de o executor refazer `php scripts/inventory-actions.php --module=classroom` e conferir os números do card; se o #1354 mudar ou for recusado, os cards precisam ser refeitos.

Base: `php scripts/inventory-actions.php --module=classroom` (2026-12-02) e leitura do código da árvore **depois da depreciação do SEDSP** (PR #1354), mais os cards já concluídos. O épico passou a `pronto` com a aprovação da quebra (2026-12-03); a execução é nos 20 filhos `R4-CLASSROOM-01` a `-12`, `-14` a `-17` e `-19` a `-22` (os números 13 e 18 não foram reaproveitados). O que está na seção "Contexto" acima já está nos números de hoje.

### 1. Divergências
**Premissa nova: SEDSP depreciado (PR #1354).** O refinamento original previa cards só para a integração (as sincronizações da turma e dos alunos, um gateway com compensação, a lista de turmas com o botão de sincronizar) e regras de exclusão em torno dela. Tudo isso saiu: dois cards foram **apagados**, três foram **reescritos** (exclusão: card 03 de SEC, o golden master e o service de exclusão) e os demais perderam o que citavam do SEDSP. A exclusão ficou uma regra local e já atômica, então o card do service não muda comportamento e a pergunta que existia sobre "SED dentro ou fora da transação" deixou de existir. A numeração dos pacotes não foi refeita: não há SVC-4 nem JS-1.

**Números do inventário (README de 2026-11-27 × JSON de hoje):**
- LOC do controller: 1032 → **896**. Actions 20 → **18**, superglobais 55 → **50**, JSON 11 → **9**. Controllers 1, `createCommand` 3 e views 8: iguais. Sem `accessControl`: 0; rotas públicas: 0 (nada do módulo precisa de `app/config/public-routes/`).
- O JSON de hoje separa **6 actions com SQL cru** (`actionsWithRawSql`): `getGradesRulesClassroom`, `batchUpdateTotal`, `batchupdatEnrollment`, `create`, `update` e `updateDisciplinesAndCalendars`. São `join` em texto e consultas já parametrizadas; os cards 10, 11, 14 e 16 as tiram do controller. Os `createCommand` estão em ≈L314, ≈L808 e ≈L814, e os dois últimos **já usam `bindParam`**: o "precisam de bind" do README está desatualizado (falta só validar o `id`).
- Linhas do README defasadas: `actionCreate` ≈L391–492, `actionUpdate` ≈L494–638 (145 linhas), `actionDelete` ≈L677–709, `actionAdmin` ≈L720, `actionBatchUpdateTotal` ≈L299–323, `actionUpdateDailyOrder` ≈L823 e `actionChangeEnrollments` ≈L857. O `_form.php` tem ≈1146 linhas; os `<script>` estão em ≈L1065 e ≈L1123; o JSON inline tem **4** `var` (não 2) e o bloco define ao todo 32 globais.

**Regras abertas que o README não citava (todas conferidas no código):**
- `loadModel` concatena o id no SQL (≈L761 e ≈L765), alcançável por `update` e `delete`: o R0-SQL-08 varreu `condition` e `createCommand` e não viu os dois `findAll('...' . $x)` (card 01).
- **Nenhum controle por papel**: `'users' => ['@']` libera todas as actions a qualquer logado. As funcionalidades `FEAT_CLASSROOM_*` e a tarefa `TASK_CLASSROOM_MANAGE` só aparecem no menu e no `RbacSeeder` (cards 01 a 04).
- **Nenhum controle por escola** fora da listagem: `update`, `delete` e os lotes buscam por id; `school_inep_fk` e `school_year` vêm do POST (cards 01, 02 e 04).
- **Lotes:** são quatro actions que gravam o `$_POST` inteiro (o README citava três mais as duas de ordem; faltava `batchupdate`), sem checar matrícula nula, turma nem escola; e, com o token de CSRF no corpo (R2-SEC-03), a primeira volta do laço recebe `YII_CSRF_TOKEN` como se fosse matrícula: **provável quebra das telas de lote** (hipótese a confirmar no card 04; o E2E de hoje só abre a lista e o formulário novo).
- **Saída sem escape** em `_form.php` (nome do professor ≈L715, do componente ≈L732, rótulo ≈L758, etapa ≈L669, aluno ≈L936 e ≈L985), nas quatro telas de lote e no JSON inline sem `JSON_HEX_*` (≈L1069–1072) (cards 02 e 04).
- **Atualização e exclusão:** `actionUpdate` apaga os vínculos de professor antes de validar (≈L513–516) e criar e atualizar não têm transação; isso é preservado nos golden masters e decidido na pergunta 3. `actionDelete` já é transacional e só local.
- **Actions mortas:** `view` e `admin` não têm view (500) e nenhuma tela as chama; `batchupdate` não tem link; `getAssistanceType`, `updateAssistanceTypeDependencies` e `updateComplementaryActivity` não têm chamador (o `$.ajax` de `_initialization.js` está comentado).

**JS e CSS:**
- JS: os tamanhos mudaram (509, 166, 116, 85 e 47 linhas) e os `?r=` são 4 (o README contava 5, e o `index/functions.js` saiu). **`pagination.js` é só comentário.** Dependência escondida: o `DropDownList` de `turn` (`_form.php` ≈L332–337) gera um script inline que chama o global `updateTime`. O HTML da lista de professores é montado em PHP (≈L695–764). `create.php` e `update.php` passam `complementaryActivities`, que o controller não envia (variável indefinida; o `jsonCompActv` resultante é código morto). `index.php` usa `$baseUrl` sem defini-lo, e `classroomId` e `baseURL` globais já não têm leitor vivo.
- CSS: 19 `style=` (11 em `_form.php` e 2 em cada `batchupdate*`) e os 5 blocos `<style media="print">`; a baseline soma os dois (`inline_style` 24). Bootstrap 2: 25 (3 `span`, 8 `row-fluid`, 10 `control-group`, 4 `innerLR`), fora `bs2_btn` 19 e `bs2_widget` 11, que o README não contava. Há ainda 2 opções `'style' =>` no `CGridView` de `index.php` que a catraca não conta. A parcial `_classroom.scss` existe com só o cabeçalho.
- Números por **leitura**: confira com `php scripts/frontend-metrics --module=classroom` antes de começar cada card de JS e de CSS.

**O que outros cards já fizeram ou vão tocar:** R0-SQL-08 (concluído: ver acima); R2-SEC-01 (`checkAccess` por id, agora usável), R2-SEC-02 (`AccessPolicy` em modo log; sem lista pública para o módulo) e R2-SEC-03, 04 e 06 (CSRF: o formulário e os POST AJAX já levam o token); R3-FRONT-04 (a ponte substituiu `common.js` e `util.js`; `validators/` e `ui/form-errors`) e R3-MACETE-01 (padrão de página); R3-SEC-01, 02 e 03 seguem `pronto` (o enforce ainda não está ligado, e o R3-SEC-03 não inclui o classroom); **R4-API-02** cria `app/src/Classroom` e declara `app/src/Classroom/**`, `tests/Unit/Classroom/**` e `tests/Integration/Classroom/**`; **R4-CLASSDIARY-05** amplia o seed e regrava `classroom-form.png`; R4-FRONT-01 (datatable) não toca arquivos do módulo. **API:** nenhum card novo; o `GET /me/classrooms` do R4-API-02 cobre o que o app precisa. **Contrato:** nenhum necessário (a parcial já está no `@forward`, e nenhum card pede arquivo com dono).

### 2. Cards filhos
| ID | Pacote | Título curto | Depende de | Status | human_review |
|---|---|---|---|---|---|
| [R4-CLASSROOM-01](R4-CLASSROOM-01.md) | SEC-1 | Papel, `loadModel` sem SQL concatenado, escola da sessão e consultas do formulário | R0-SQL-08, R2-SEC-01, R2-SEC-02, R4-REFINE-01 | concluido | obrigatoria |
| [R4-CLASSROOM-02](R4-CLASSROOM-02.md) | SEC-2 | Criar e atualizar turma: escola da sessão, papel e escape do formulário | 01 | concluido | obrigatoria |
| [R4-CLASSROOM-03](R4-CLASSROOM-03.md) | SEC-3 | Excluir turma só por POST, com papel e escola | 02 | concluido | obrigatoria |
| [R4-CLASSROOM-04](R4-CLASSROOM-04.md) | SEC-4 | Lotes de matrícula e ordem diária: turma da escola, papel e token no corpo | 03 | concluido | obrigatoria |
| [R4-CLASSROOM-05](R4-CLASSROOM-05.md) | GM-1 | Golden master de criar turma e base de teste do módulo | 02, R4-API-02 | concluido | recomendada |
| [R4-CLASSROOM-06](R4-CLASSROOM-06.md) | GM-2 | Golden master de atualizar turma | 05, 02 | concluido | recomendada |
| [R4-CLASSROOM-07](R4-CLASSROOM-07.md) | GM-3 | Golden master de excluir turma | 05, 03 | concluido | obrigatoria |
| [R4-CLASSROOM-08](R4-CLASSROOM-08.md) | GM-4 | Golden master dos lotes de matrícula e da ordem diária | 05, 04 | concluido | obrigatoria |
| [R4-CLASSROOM-09](R4-CLASSROOM-09.md) | GM-5 | Golden master das consultas do formulário | 05, 01 | concluido | recomendada |
| [R4-CLASSROOM-10](R4-CLASSROOM-10.md) | SVC-1 | `CreateClassroomService` e regras de cadastro em `app/src/Classroom` | 04, 05, R4-API-02 | concluido | obrigatoria |
| [R4-CLASSROOM-11](R4-CLASSROOM-11.md) | SVC-2 | `UpdateClassroomService` | 10, 06 | concluido | obrigatoria |
| [R4-CLASSROOM-12](R4-CLASSROOM-12.md) | SVC-3 | `DeleteClassroomService` | 11, 07 | concluido | obrigatoria |
| [R4-CLASSROOM-14](R4-CLASSROOM-14.md) | SVC-5 | Lotes de matrícula e views sem consulta | 12, 08 | concluido | obrigatoria |
| [R4-CLASSROOM-15](R4-CLASSROOM-15.md) | SVC-6 | Ordem diária (`ReorderEnrollmentsService`) | 14, 08 | concluido | obrigatoria |
| [R4-CLASSROOM-16](R4-CLASSROOM-16.md) | SVC-7 | Consultas do formulário (fecha o SQL cru do inventário) | 15, 09 | concluido | recomendada |
| [R4-CLASSROOM-17](R4-CLASSROOM-17.md) | testes E2E | Fluxos no navegador e baseline visual, antes do JS e do CSS | 04, R4-CLASSDIARY-05 | concluido | recomendada |
| [R4-CLASSROOM-19](R4-CLASSROOM-19.md) | JS-2 | Formulário (dados, professores, validação e envio) | 17, R3-MACETE-01 | concluido | recomendada |
| [R4-CLASSROOM-20](R4-CLASSROOM-20.md) | JS-3 | Aba Ordem diária; apaga `js/classroom/` | 19 | concluido | recomendada |
| [R4-CLASSROOM-21](R4-CLASSROOM-21.md) | CSS-1 | Lista e telas de lote para `_classroom.scss` | 14, 20 | concluido | recomendada |
| [R4-CLASSROOM-22](R4-CLASSROOM-22.md) | CSS-2 | Formulário da turma para `_classroom.scss` | 21 | concluido | recomendada |

Pacote API: nenhum. Todos `status: concluido` desde 2026-12-15 (eram `pronto`; as dependências existem como cards e entram na ordem); nenhum `bloqueado`. As decisões das perguntas abaixo **não** bloqueiam a partida: cada card diz o que fazer sem decisão. Os cards 01 a 04, 08, 10, 11, 14 e 15 têm `risk: alto` e `human_review: obrigatoria` (segurança e matrícula); o 07 e o 12 (exclusão local, sem chamada externa) são `medio`, mas também `obrigatoria` (a exclusão checa e protege matrículas).

### 3. Ordem e paralelismo
- **Uma só cadeia no controller.** O módulo tem um `DefaultController` e uma baseline do PHPStan: os cards **01 → 02 → 03 → 04 → 10 → 11 → 12 → 14 → 15 → 16** nunca rodam juntos (cada um depende do anterior). O 14 também edita as quatro telas de lote e o 02 o `_form.php`, e ambos já estão na cadeia.
- **Golden masters (05 a 09):** só tocam `tests/`. O **05 abre** a base (caso de teste e construtor do dataset) depois do 02; **06, 07, 08 e 09 rodam em paralelo entre si** depois do 05 e do SEC correspondente, e em paralelo com os SEC seguintes e com a cadeia SVC até o card que os consome (11 usa o 06; 12, o 07; 14 e 15, o 08; 16, o 09).
- **E2E (17):** depois do 04 (as telas de lote só passam com o SEC-4) e do R4-CLASSDIARY-05 (seed e `classroom-form.png`); roda em paralelo com os GM e com os SVC (escopos disjuntos).
- **JS (19 → 20)** e **CSS (21 → 22)** são uma cadeia só (mesmas views, `metrics/baseline/classroom.json` e parcial): o 19 espera o 17 e o R3-MACETE-01, o 21 espera o 14 e o 20, o 22 espera o 21. A cadeia JS/CSS roda **em paralelo** com a cadeia SVC (arquivos diferentes: o SVC não toca views, exceto as telas de lote no 14, que o 21 já espera).
- **Com outros épicos:** o 10 espera o R4-API-02 (escopo `app/src/Classroom/**`). O R4-API-02 também declara `tests/Integration/Classroom/**` e `tests/Unit/Classroom/**` inteiros, que cruzam com os golden masters: por isso o **05 (que abre a base de testes e é a raiz dos GM 06 a 09) também espera o R4-API-02**, e os GM não rodam em paralelo com ele (revisão cruzada do Codex, 2026-12-03). Estreitar o escopo do R4-API-02 (pergunta 5) tiraria essa dependência. `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (cards 19 e 20) também são editados pelos cards de JS do R4-CLASSDIARY: rebase antes do PR.
- **Caminho crítico:** SEC 01–04 → SVC 10–12, 14–16, 10 cards em série; os GM e a cadeia JS/CSS cabem dentro dele.

### 4. Perguntas para a pessoa que aprova
1. **Papéis.** Proposta dos cards: *leitura* = superuser, admin, gerente, coordenador e leitor; *escrita* (criar, alterar, excluir e lotes) = superuser, admin, gerente e coordenador; instrutor, responsável e nutricionista sem acesso. Confere? O leitor pode abrir a tela de edição só para ver? Usamos os papéis (`TagUtils::checkAccess`) ou as funcionalidades `FEAT_CLASSROOM_*` (que hoje só o menu e o `RbacSeeder` conhecem)?
2. **Escola e ano.** A turma é sempre da escola da sessão, **inclusive para admin e superuser** (a listagem já é assim)? Turma de outra escola responde 404 (proposta) ou 403? O `school_year` continua editável pelo usuário no formulário?
3. **Atomicidade.** Criar, atualizar, lotes e ordem diária passam a gravar numa transação, e `actionUpdate` passa a validar **antes** de apagar os vínculos de professor? Isso corrige defeitos de integridade, mas muda o resultado dos cenários de falha do golden master (as divergências vão para um arquivo `*.accepted-divergences.json`, nunca para o snapshot). Sem decisão, os cards 10, 11, 14 e 15 preservam o comportamento atual. (A exclusão já é atômica e não entra aqui.)
4. **Actions e JS mortos.** Remover `view`, `admin` (sem view, 500), `batchupdate` (sem link), `getAssistanceType`, `updateAssistanceTypeDependencies`, `updateComplementaryActivity` (sem chamador) e o `pagination.js` (só comentário)? Remover encolhe os cards 09 e 16 e regera as rotas. Sem decisão, elas ficam como estão (e `view` e `admin` seguem em 500).
5. **R4-API-02.** Hoje o 05 espera o R4-API-02 para não haver escrita concorrente. Estreitar o `write_scope` dele para os arquivos que ele cria (`app/src/Classroom/Application/ListMyClassroomsService.php` e afins, `tests/Integration/Classroom/ListMyClassrooms*`, `tests/Unit/Classroom/...`), para não cruzar com os golden masters e os services deste épico?
6. **Lotes tudo-ou-nada.** Se uma só matrícula do POST for de outra turma ou escola, o lote inteiro é rejeitado com 403 sem gravar nada (proposta), ou as de fora são ignoradas e as demais gravadas?
7. **Telas de lote hoje.** Alguém pode confirmar em homologação se salvar um lote (admissão, transporte, etapa e situação, rematrícula) **já está quebrado** desde o CSRF? Se estiver, o card 04 vira correção urgente e pode passar na frente do 02 e do 03 (precisa só do `loadClassroomOfSession` do card 01).
8. **Mensagens de campo no formulário.** Migrar com `ui/form-errors` (texto, `role="alert"`) muda o marcado das mensagens de validação (hoje `span.error` com HTML). Aprovado como diferença visual no card 19?
9. **Ordem com o diário.** O card 17 espera o R4-CLASSDIARY-05 (seed e `classroom-form.png`). Se os dois épicos forem consolidados separados, essa dependência entre épicos fica ou sai?

## Handoff

**Feito (2026-12-15):** os 20 filhos (`R4-CLASSROOM-01` a `-12`, `-14` a `-17`, `-19` a `-22`) estão `concluido` e mergeados em `docs/plano-modernizacao`. O cadastro de turma tem regra em `app/src/Classroom/` (Create/Update/Delete, lotes, ordem diária e consultas do formulário), o formulário está em `frontend/pages/classroom/` e `js/classroom/` não existe mais; o CSS do módulo está em `sass/scss/pages/_classroom.scss`.

**Critérios de aceite do épico, conferidos na base atual**
| Critério | Evidência |
|---|---|
| SEC: toda action protegida; SQL com bind; CSRF | `inventory-actions --module=classroom`: 16 actions, `withoutAccessControl` 0, `publicRoutes` 0, `actionsWithRawSql` 0, `actionsWithDynamicSql` 0; cards 01 a 04 e testes `tests/Integration/Classroom/Security` |
| GM: criar, atualizar, excluir e lotes com golden master | cards 05 a 09 (`tests/Integration/Classroom/GoldenMaster`) e `ServiceParity` |
| SVC: `actionCreate`, `actionUpdate`, `actionDelete` magras; 80% de cobertura | cards 10 a 12, 14 a 16; controller de 1032 para 575 linhas (era 896 depois do #1354) |
| JS: `js/classroom/` migrado; zero `?r=` e zero globais novos | `frontend-metrics`: `route_literal` 0, `js_toplevel` 0, `inline_script` 0, `register_script_file` 0, `jquery_legacy` 0; `git grep "?r="` em `app/modules/classroom` e `frontend/pages/classroom` sem resultados |
| CSS: `_classroom.scss`, zero `<style>` e Bootstrap 2 em queda | `inline_style` 24→0; `bs2_control_group`, `bs2_row_fluid`, `bs2_span`, `bs2_widget`, `bs2_innerLR` em 0; `bs2_btn` 19→4 (dropdown do `index.php` e Bootstrap-JS dos modais); `git grep "style=|<style|<script"` em `app/modules/classroom/views` sem resultados |
| `composer analyse` no nível máximo, sem baseline em `app/src/Classroom` | PHPStan (src + legado) verde no CI de todos os PRs dos filhos; `phpstan/baseline/classroom.neon` só tem 3 entradas do `DefaultController` (propriedades de `Classroom`, arquivo com dono), nenhuma de `app/src/Classroom` |

**Não verificado agora:** `composer analyse`, `composer test` e o Playwright não foram reexecutados nesta revisão; valem os resultados de CI dos PRs mergeados (último: #1563, 15 de 15 checks verdes, e2e incluso).

**Decisões e pendências (issues abertas, nenhuma bloqueia o épico)**
- Dropdown "Menu" do `index.php` e tabelas/forms de lote: #1562. Action morta `batchupdate`: #1559; mass assignment e pertencimento à escola de instrutor e disciplinas: #1558; enumeração de IDs nos lotes: #1560; decisões de ano letivo/alcance de admin: #1428; status HTTP nos lotes: #1516; smoke de acesso com segunda escola: #1429; cobertura E2E dos lotes e da ordem diária: #1520; N+1 nos repositórios de lote: #1519.
- Bugs preservados de propósito pelos golden masters (criar/atualizar/excluir turma, `updateTime`, `getAssistanceType`, `year` nulo, etc.): #1438, #1440, #1441, #1446, #1447, #1451 a #1454, #1465, #1466, #1468, #1518, #1523, #1526 a #1528.
- Falha conhecida no E2E fora do módulo: `student-enrollment-flows.spec.ts:6` (#1537).

**Riscos:** o épico é `human_review: obrigatoria`; este PR só muda o status e o Handoff do card.
