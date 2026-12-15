---
id: R5-SCHOOL
title: "school: levar o cadastro de escola ao critério de módulo pronto"
release: R5
module: school
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01]
size: G
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (onda 2) e seção 7 (F4, F5)"
write_scope:
  - app/modules/school/**
  - app/src/School/**
  - tests/**/School/**
  - frontend/pages/school/**
  - sass/scss/pages/_school.scss
  - app/config/public-routes/school.php
  - metrics/baseline/school.json
  - phpstan/baseline/school.neon
read_only:
  - app/models/**
  - docs/arquitetura/plano-modernizacao.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse (app/src/School no nível máximo, sem baseline)"
  - "scripts/inventory-actions.php school mostra zero actions críticas com SQL cru ou superglobal"
  - "Golden master de criar, atualizar e excluir escola verde, com cobertura de pelo menos 80% no código novo"
  - "Catraca do módulo school: zero ?r= literais, zero globais novos e Bootstrap 2 em queda"
---

# R5-SCHOOL: school: levar o cadastro de escola ao critério de módulo pronto

## Contexto
O `school` cadastra a **escola** (identificação, estrutura física e dados do Educacenso, gestor), as etapas que ela oferece, as salas (`SchoolRoom`), o brasão (logo) e os relatórios da escola (resumo, movimento mensal e ficha). Não há `docs/modules/school.md`; a descrição vem do código. A escola é a base do tenant: quase todo módulo filtra por `Yii::app()->user->school`.

**Inventário do README (2026-11-27):** 1 controller, 691 LOC, 19 actions, 0 sem `accessControl`, 55 superglobais, 0 `createCommand`, 5 JSON, 15 views, 3 `<script>`, 8 `style=`, 3 Bootstrap 2, 4 JS (910 LOC), 0 CSS, 0 models, 0 services/usecases.

**Controller:** `SchoolController` (691 LOC, 19 actions), com os formulários em três models de `app/models/` (`SchoolIdentification`, `SchoolStructure`, `ManagerIdentification`).
- **`actionCreate` (≈L180–246) e `actionUpdate` (≈L253–349)** salvam três models e depois um laço de `SchoolStages`, **sem transação** (≈L221–227). O update também trata o upload do logo por `$_FILES` (≈L283).
- **`actionDelete` (≈L354–362)** apaga estrutura, identificação e gestor em sequência, sem transação e sem `postOnly`; não apaga `SchoolStages` nem `SchoolRoom`.
- **`accessRules` (≈L30–69):** a segunda regra tem o comentário "allow admin user" mas usa `'users' => ['@']` para `admin`, `manager`, `delete`, `reports`, `ReportsMonthlyTransaction` e `Record` (≈L57–62). Qualquer usuário logado pode **excluir escola**. A primeira regra lista nomes sem action (`edcenso_import`, `configacl`, `getorgans`).
- **Relatórios:** `actionReports` (≈L516), `actionReportsMonthlyTransaction` (≈L528) e `actionRecord` (≈L559); salas em `actionCreateRoom`, `actionUpdateRoom` e `actionDeleteRoom` (≈L590–685).

**JS** (`app/modules/school/resources/js/form/`, registrado em `views/school/_form.php` ≈L11–14): `validations.js` (448), `functions.js` (253), `pagination.js` (165) e `_initialization.js` (44). Um `?r=` literal. Não há JS no `js/` raiz.
**CSS:** nenhum arquivo. `<style>` em 5 views (`head.php`, `MonthlySummary.php`, `MonthlyTransaction.php`, `Record.php`, `_form.php`); são telas de impressão. `style=`: `_form.php` e `MonthlyTransaction.php` (3 cada).
**Sem `accessControl`:** nenhum.
**Models locais, services e usecases:** nenhum.

## Objetivo
Cadastro, exclusão e relatórios de escola passam a ter regra em `app/src/School/`, com perfil de acesso correto e gravação atômica, e o formulário em `frontend/pages/school/`.

## Passos
1. O card de refinamento ([R5-REFINE-01](R5-REFINE-01.md)) quebra este épico em cards executáveis. Os pacotes abaixo são a ordem e os alvos.
2. **SEC (acesso, SQL e CSRF)**
   - [ ] Restringir `delete`, `admin`, `manager`, `reports`, `ReportsMonthlyTransaction` e `Record` aos perfis corretos (hoje `'@'`); decidir com uma pessoa **quem** pode excluir escola e quem vê os relatórios, antes de mudar. Usar `TagUtils::isAdmin()` e `isSuperuser()`, nunca `Yii::app()->user->checkAccess()`.
   - [ ] `postOnly + delete`, e `displayLogo`/`removeLogo` conferindo que a escola pertence ao usuário.
   - [ ] Limpar do `accessRules` os nomes sem action.
   - [ ] Conferir o `$_FILES` do logo (tipo, tamanho, caminho) e o bind das consultas dos relatórios.
   - [ ] CSRF no formulário da escola e nas salas.
3. **GM (fluxos a caracterizar antes de mexer)**
   - [ ] Criar escola com estrutura, gestor, etapas e locais de funcionamento; atualizar com troca de etapas (`addNotInCondition`, ≈L311–315) e logo.
   - [ ] Excluir escola e criar, atualizar e excluir sala.
   - [ ] Saída dos três relatórios (snapshot do HTML ou dos dados).
4. **SVC (contexto `app/src/School`)**
   - [ ] `CreateSchoolService` e `UpdateSchoolService` com `TransactionManager`, incluindo `SchoolStages`.
   - [ ] `DeleteSchoolService` (o que deve cair junto: estrutura, gestor, etapas, salas) e `SchoolRoomService`.
   - [ ] Consultas dos relatórios em repositórios de `Infrastructure/Yii`.
5. **API:** não há endpoint para o app neste épico (a lista de escolas permitidas sai do `GET /me`).
6. **JS (`frontend/pages/school/`)**
   - [ ] Formulário da escola (4 arquivos) e o `?r=` literal restante; reaproveitar os validators do R3 (CEP, CPF, INEP).
7. **CSS (`sass/scss/pages/_school.scss`)**
   - [ ] Mover os `<style>` das telas de impressão (podem ir para `styles/print.scss`, conforme a F5) e os 8 `style=`; trocar as 3 ocorrências de Bootstrap 2.

## Fora de escopo
- Mudar regra de cadastro do Educacenso ou a estrutura da escola.
- Importação de escolas do Educacenso (`edcenso_import`, que não existe como action).
- Editar `app/models/SchoolIdentification.php` e demais models (arquivos com dono).
- Relatórios do `schoolreport` (épico R6-SCHOOLREPORT).

## Critérios de aceite
- [ ] **SEC:** toda action está protegida ou listada em `app/config/public-routes/school.php`; excluir escola exige o perfil definido; o SQL usa bind; os formulários enviam CSRF.
- [ ] **GM:** criar, atualizar, excluir e relatórios têm golden master ou teste de caracterização.
- [ ] **SVC:** `actionCreate`, `actionUpdate` e `actionDelete` são magras e atômicas; regras com 80% de cobertura.
- [ ] **JS:** formulário em `frontend/pages/school/`; zero `?r=` literais e zero globais novos na catraca.
- [ ] **CSS:** `_school.scss`, zero blocos `<style>` nas views e Bootstrap 2 em queda.

## Como verificar
```bash
php scripts/inventory-actions.php --module=school
composer analyse && composer lint
composer test:unit -- --filter School            # confirmar os nomes dos scripts no R1-TEST-01
composer test:integration -- --filter School
npx playwright test tests/e2e/school
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Refinamento (R5-REFINE-01, 2026-12-15)
Base: `php scripts/inventory-actions.php --module=school`, `php scripts/frontend-metrics --module=school`, leitura do `SchoolController`, das 15 views, dos 4 JS e do esquema do banco (`tests/_data/schema.sql`) na árvore de 2026-12-15, e os cards já concluídos que tocam o módulo. O épico continua em `rascunho`: a pessoa que aprova a quebra o passa a `pronto` (padrão do R4). A execução é nos 23 filhos `R5-SCHOOL-01` a `-23`, numerados em sequência, sem buracos. O que está na seção "Contexto" acima já está nos números do README; as divergências abaixo corrigem o que o código mostra.

### 1. Divergências
**Números do inventário (README de 2026-11-27 × JSON de hoje):** LOC do controller 691 → **693**; actions 19 (igual); superglobais 55 → **53**; JSON 5; `createCommand` 0; sem `accessControl` 0; rotas públicas 0 (**não existe** `app/config/public-routes/school.php` e nada precisa dele). O JSON separa **2 actions com SQL cru** (`updateUfDependencies` e `update`): as duas **já usam bind** (o R0-SQL-06 parametrizou a primeira; a segunda usa `addNotInCondition` e `:school_fk`). Não existe `app/src/School`, `app/modules/school/models` nem `docs/modules/school.md`. A catraca (`metrics/baseline/school.json`) soma `inline_style` **13** (os 8 `style=` mais os 5 `<style>` do Contexto), `inline_script` 3, `js_toplevel` 7, `register_script_file` 4, `route_literal` 1 e `dialogs` 1, e **Bootstrap 2: 8** (o épico dizia 3: `bs2_btn` 2, `bs2_control_group` 1, `bs2_row_fluid` 1, `bs2_span` 1, `bs2_widget` 3). `phpstan/baseline/school.neon` tem 3 entradas, todas do `SchoolController`. Linhas do épico defasadas: `actionCreate` L183–249 (era ≈L180–246), `actionUpdate` L256–349, `actionDelete` L356–364, `actionReports` L518, `actionReportsMonthlyTransaction` L530, `actionRecord` L561, salas L592–680, `accessRules` L30–69 (a segunda regra, L57–62).

**O que o épico não dizia e o código mostra (todos conferidos):**
- **A exclusão de escola leva o resto junto.** `school_identification` é apontada por 33 chaves estrangeiras: 24 com `ON DELETE CASCADE` (turma, sala, etapas, log, estoque, merenda, instrutores, calendário), 1 `SET NULL` e 8 **sem ação** (entre elas `users_school` e `school_configuration`), que fazem a exclusão falhar no meio, com a estrutura já apagada, porque não há transação. Hoje isso está liberado a **qualquer logado** e por GET (cards 02, 08 e 13).
- **Nenhuma checagem de escola do usuário:** `loadModel`, a lista (`index`, sem critério), `update`, `delete`, `displayLogo`, `removeLogo`, os três relatórios e as três actions de sala operam sobre qualquer `inep_id` ou `id` da URL (cards 01 a 05).
- **`update` aceita renomear a chave da escola pelo POST** (`inep_id` é atributo seguro e o `save()` atualiza pela chave antiga; o campo é `disabled` no formulário) e, sem `stages` no POST, **apaga todas as etapas** (card 02).
- **Logo:** o upload grava o `Content-Type` do cliente e bytes sem limite; `displayLogo` os serve na mesma origem (XSS armazenado com `text/html` ou SVG) e faz `file_get_contents` de uma URL HTTP do próprio sistema; `removeLogo` é GET; o nome do arquivo sai sem escape em `_form.php` (card 03). O `displayLogo` é consumido pelo cabeçalho do `schoolreport` (perfis que não são gestores).
- **Salas:** `createRoom` aceita escola por GET e POST, `updateRoom` troca `school_inep_fk` pelo POST e `deleteRoom` é GET; número repetido na mesma escola dá 500 (a restrição `UNIQUE` está só no banco) (card 04).
- **Relatórios não têm consulta nem bind**: as actions só escolhem o título; as views são formulários impressos em branco, e o cabeçalho vem de `findByPk(Yii::app()->user->school)` **dentro da view**, ignorando o `$id` (cards 05, 10 e 16). O `type` não é validado (`type=99` imprime um relatório vazio).
- **`actionView` e `actionAdmin` respondem 500** (não há `view.php` nem `admin.php`); `logo.php` (com `var_dump`) e `performAjaxValidation` são código morto; `getCities` e `getDistricts` retornam texto sem `echo` e só são usadas por dentro (cards 01 e 15). `actionGetCities` e `actionGetDistricts` usam `$school` indefinido sem POST.
- **Regras diferentes entre criar e atualizar:** a criação aceita 9 locais de funcionamento, a atualização 6; `loadSchoolStruct` empurra `shared_school_inep_id_1` no lugar de `_3` (L465). Ficam preservados e vão para issues (cards 06, 07, 11 e 12).
- **JS:** o formulário (`_form.php`) tem **4652 linhas**; há JS **inline** além dos quatro arquivos: o modal de salas (`<script>` de L4607–4653) e **quatro chamadas `'ajax'` do `CHtml`** (CEP, UF, cidade e nacionalidade do gestor, que chamam rotas de `instructor` e `student`). O módulo **publica** `resources/` por `SchoolModule::init()`: apagar o JS esvazia a pasta e o `publish` quebraria (o card 18 inclui `SchoolModule.php`). O único script restante, em `MonthlyTransaction.php`, só marca "Sim/Não" para impressão.
- **CSS e layout:** as telas de impressão usam o layout `reports`, que **não carrega o bundle do Vite** (só `bodyClass`): CSS e JS levados para `_school.scss` e `frontend/pages/school/` não chegariam a elas. O layout é arquivo com dono e compartilhado por 4 controllers de 3 módulos (`instructor`, `school` e `schoolreport`) (ver "Cards de contrato").
- **Testes:** `school.spec.ts` tem uma página (`school-form`); não há teste de fluxo nem de segurança; `tests/_data/schema.sql` já tem as tabelas do módulo (`school_identification`, `school_structure`, `manager_identification`, `school_stages`, `school_room`, `log`), então os golden masters não pedem schema novo.

**O que outros cards já fizeram ou vão tocar:** R0-SQL-06 (concluído: bind de `updateUfDependencies`); R2-SEC-01 e 02 (`checkAccess` por papel e `AccessPolicy` em modo log; o módulo não está em `tests/_data/access-baseline.json`); R2-SEC-03 e 06 (CSRF: o formulário e o modal levam o token); R3-FRONT-04 (`frontend/validators/` com `cpf`, `cep`, `educacenso`, `person-name`, `date`) e R3-MACETE-01/R4-CLASSROOM-19 (padrão de página); R1-FRONT-01 (`school-form.png`). **Nenhum card concluído tocou `app/modules/school/**` além do R0-SQL-06.** O R6-SCHOOLREPORT usa `displayLogo` e os models `School*`; o `sagres` liga `school/school/update`; o `classroom` usa `school_room` por `room_fk` (R4, concluído).

**Dependências entre épicos (descontadas):** o **R5-GRADES**, o **R5-INSTRUCTOR** (frequência e notas, R5-API-01 e R5-API-02), o **R5-TIMESHEET** (renomear `Schedule`), o **R5-FOODS** (desconta R2/R3) e o **R5-COURSEPLAN**/**R5-ENROLLMENTONLINE** **não tocam** este módulo; nenhum filho de `school` depende deles. A ligar na consolidação: (a) se o R5-INSTRUCTOR ou o R4-STUDENT passarem a restringir por papel `instructor/default/getCityByCep` ou `student/student/getnations`, o formulário da escola (cards 17 e 18) quebra: essas duas rotas precisam continuar abertas a `ADMIN` e `MANAGER`; (b) o R6-SCHOOLREPORT depende do `displayLogo` do card 03 (manter a URL).

**Pacote API:** nenhum. O app só precisa da lista de escolas permitidas, que sai do `GET /me` (R3-API/R4-API); nada neste épico cria endpoint.

### Cards de contrato
- **Layout `themes/default/views/layouts/reports.php` (transversal): aberto como [R5-PLATAFORMA-01](R5-PLATAFORMA-01.md) na consolidação.** fazer o layout `reports` carregar o bundle do Vite (`registerStyle('styles/main.scss')` e `registerEntry` dos entries da página) ou o `styles/print.scss` da seção F5 do plano. Usado por `aeerecord`, `foods`, `instructor`, `inventory`, `school`, `schoolreport` e `tools`. **Os cards 22 (JS-3) e 23 (CSS-3) estão `bloqueado` por ele** e devem ganhá-lo em `depends_on` na consolidação; a alternativa é manter o `<style>` e o `<script>` das telas de impressão como estão (pergunta 10).
- Nenhum outro: `app/models/School*.php` só entra se a pergunta 8 pedir validar a unicidade do número da sala (card de contrato sobre `app/models/SchoolRoom.php`); `sass/scss/main.scss` (a parcial `_school.scss` já está no `@forward`), `composer.json`, `app/config/main.php` e `app/config/public-routes/` não são necessários.
- **Arquivos compartilhados** (rebase antes do PR e serializar): `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (cards 18, 19 e 22), `metrics/baseline/school.json` (18 a 23, em série pela `depends_on`) e `tests/e2e/seed/**` e `tests/e2e/jqmigrate/jqmigrate.spec.ts` (card 17, também editados pelo classroom e pelo student).

### 2. Cards filhos
| ID | Pacote | Título curto | Depende de | Status | human_review |
|---|---|---|---|---|---|
| [R5-SCHOOL-01](R5-SCHOOL-01.md) | SEC-1 | Papel por grupo, regra limpa, escola do usuário em `loadModel` e na lista, consultas do formulário | R5-REFINE-01, R2-SEC-01, R2-SEC-02, R0-SQL-06 | pronto | obrigatoria |
| [R5-SCHOOL-02](R5-SCHOOL-02.md) | SEC-2 | Criar, atualizar e excluir escola: papel, POST, `inep_id` e `stages` | 01 | pronto | obrigatoria |
| [R5-SCHOOL-03](R5-SCHOOL-03.md) | SEC-3 | Logo: upload, exibição sem XSS e remoção por POST | 02 | pronto | obrigatoria |
| [R5-SCHOOL-04](R5-SCHOOL-04.md) | SEC-4 | Salas: escola do usuário, `deleteRoom` por POST, CSRF do modal | 03 | pronto | obrigatoria |
| [R5-SCHOOL-05](R5-SCHOOL-05.md) | SEC-5 | Relatórios: `type` validado, papel e escola | 04 | pronto | obrigatoria |
| [R5-SCHOOL-06](R5-SCHOOL-06.md) | GM-1 | Golden master de criar escola e a base de teste do módulo | 02 | pronto | recomendada |
| [R5-SCHOOL-07](R5-SCHOOL-07.md) | GM-2 | Golden master de atualizar escola | 06, 03 | pronto | recomendada |
| [R5-SCHOOL-08](R5-SCHOOL-08.md) | GM-3 | Golden master de excluir escola (cascata e vínculos) | 06, 02 | pronto | obrigatoria |
| [R5-SCHOOL-09](R5-SCHOOL-09.md) | GM-4 | Golden master das salas | 06, 04 | pronto | recomendada |
| [R5-SCHOOL-10](R5-SCHOOL-10.md) | GM-5 | Golden master das consultas do formulário e dos relatórios | 06, 05 | pronto | recomendada |
| [R5-SCHOOL-11](R5-SCHOOL-11.md) | SVC-1 | `CreateSchoolService` | 05, 06 | pronto | obrigatoria |
| [R5-SCHOOL-12](R5-SCHOOL-12.md) | SVC-2 | `UpdateSchoolService` | 11, 07 | pronto | obrigatoria |
| [R5-SCHOOL-13](R5-SCHOOL-13.md) | SVC-3 | `DeleteSchoolService` | 12, 08 | pronto | obrigatoria |
| [R5-SCHOOL-14](R5-SCHOOL-14.md) | SVC-4 | `SchoolRoomService` | 13, 09 | pronto | recomendada |
| [R5-SCHOOL-15](R5-SCHOOL-15.md) | SVC-5 | Consultas do formulário fora do controller | 14, 10 | pronto | recomendada |
| [R5-SCHOOL-16](R5-SCHOOL-16.md) | SVC-6 | Relatórios sem consulta dentro da view | 15, 10 | pronto | recomendada |
| [R5-SCHOOL-17](R5-SCHOOL-17.md) | testes E2E | Fluxos da escola e das salas e baseline visual, antes do JS e do CSS | 05 | pronto | recomendada |
| [R5-SCHOOL-18](R5-SCHOOL-18.md) | JS-1 | Formulário da escola; apaga o JS do módulo e o `publish` | 17, R3-MACETE-01 | pronto | obrigatoria |
| [R5-SCHOOL-19](R5-SCHOOL-19.md) | JS-2 | Modal de salas | 18 | pronto | recomendada |
| [R5-SCHOOL-20](R5-SCHOOL-20.md) | CSS-1 | Lista (`index.php`) para `_school.scss` | 19 | pronto | recomendada |
| [R5-SCHOOL-21](R5-SCHOOL-21.md) | CSS-2 | Formulário e modal de salas para `_school.scss` | 20 | pronto | recomendada |
| [R5-SCHOOL-22](R5-SCHOOL-22.md) | JS-3 | Script da movimentação mensal (impressão) | 16, 21, R5-PLATAFORMA-01 | pronto | recomendada |
| [R5-SCHOOL-23](R5-SCHOOL-23.md) | CSS-3 | Estilos das telas de impressão | 22, 16, R5-PLATAFORMA-01 | pronto | recomendada |

Pacote API: nenhum. 23 filhos `pronto` (as dependências existem como cards e entram na ordem; 22 e 23 esperam o contrato [R5-PLATAFORMA-01](R5-PLATAFORMA-01.md), do layout `reports`). As decisões das perguntas abaixo **não** bloqueiam a partida: cada card diz o que fazer sem decisão. Os cards 01 a 05 (segurança), 08 (exclusão com cascata), 11 a 13 (gravação da escola) e 18 (apaga o JS do módulo) têm `human_review: obrigatoria`; 01 a 03, 11, 12 e 13 têm `risk: alto`.

### 3. Ordem e paralelismo
- **Uma só cadeia no controller.** O módulo tem um `SchoolController` e uma baseline do PHPStan: os cards **01 → 02 → 03 → 04 → 05** (SEC) e depois **11 → 12 → 13 → 14 → 15 → 16** (SVC) nunca rodam juntos (cada um depende do anterior, e o 11 espera o 05).
- **Golden masters (06 a 10):** só tocam `tests/`. O **06 abre** a base (caso de teste e construtor do dataset) depois do 02; **07, 08, 09 e 10 rodam em paralelo entre si** depois do 06 e do SEC correspondente (07 espera o 03, 08 o 02, 09 o 04, 10 o 05), e em paralelo com os SEC seguintes e com a cadeia SVC até o card que os consome (12 usa o 07; 13, o 08; 14, o 09; 15 e 16, o 10).
- **Testes de texto sem cruzar:** `SchoolAccessRulesTest` (lê o controller) é editado só por SEC e SVC, que são uma cadeia; `SchoolViewContractTest` (lê `_form.php`, `index.php` e `_roomForm.php`) só por SEC-2 a SEC-4 e pelos cards de JS e CSS (18 a 21); `SchoolReportViewsTest` (lê as views de relatório) só pelo 16, 22 e 23. Assim JS e CSS rodam **em paralelo** com a cadeia SVC sem cruzar `write_scope` (conferido com um script local de sobreposição).
- **E2E (17):** depois do 05 (os fluxos só passam com o SEC); roda em paralelo com os GM e com os SVC (escopos disjuntos: `tests/e2e/**` contra `tests/Integration/**` e `app/**`).
- **JS e CSS são uma cadeia só:** 18 → 19 → 20 → 21 (mesmas views, `metrics/baseline/school.json` e parcial). O 22 e o 23 esperam o 16 (que tira a consulta das views de relatório) e o contrato do layout `reports`.
- **Caminho crítico:** SEC 01–05 → SVC 11–16 (11 cards em série); a cadeia E2E → JS/CSS (17 → 18 → 21) cabe dentro dele.
- **Com outros épicos:** nenhum filho espera card de outro épico além dos já concluídos (R0, R2 e R3). `eslint-suppressions.json`, `frontend/types/plugins.d.ts` e `tests/e2e/seed/**` são editados também por cards de outros módulos: **rebase antes do PR** (os cards 17, 18, 19 e 22 dizem isso).

### 4. Perguntas para a pessoa que aprova
1. **Papéis.** Proposta dos cards: *leitura* (lista, formulário em GET, relatórios) = superuser, admin, gerente e leitor; *escrita* (atualizar a escola, salas, logo e as consultas do formulário) = superuser, admin e gerente; *criar e excluir escola* = superuser e admin; coordenador, instrutor, responsável e nutricionista **sem acesso** ao cadastro (o `displayLogo` fica aberto a qualquer logado da escola, porque o cabeçalho do `schoolreport` o usa). O leitor pode abrir o formulário só para ver (o menu "Escola" já lhe aparece)? Usamos os papéis (`TagUtils::checkAccess`) ou as funcionalidades `FEAT_SCHOOL_*` (que hoje só o seeder conhece)?
2. **Escola do usuário.** A escola de `id` precisa estar em `Yii::app()->user->schoolRefs()` para todos, exceto superuser (proposta)? O `ADMIN` recebe todas as escolas do tenant nessa lista? (O card 01 manda **parar** se não receber.) Escola de outro usuário responde 404 (proposta) ou 403?
3. **Criar e excluir escola.** Só superuser e admin (proposta)? O gerente de uma escola pode criar outra? E o `inep_id` **nunca** muda pelo POST na atualização (proposta; hoje o POST renomeia a chave, em cascata)?
4. **Atomicidade.** Criar, atualizar e excluir escola passam a gravar numa transação (a identificação não fica gravada se a estrutura, o gestor ou uma etapa falhar; `stages` ausente deixa de apagar as etapas)? Muda o resultado dos cenários de falha do golden master (as divergências vão para `*.accepted-divergences.json`, nunca para o snapshot). Sem decisão, os cards 11 e 12 **preservam** o comportamento atual.
5. **Exclusão com vínculos.** Recusar a exclusão da escola que tem turma, usuário, estoque, configuração ou plano de curso (como a exclusão de turma recusa matrícula), em vez de depender da cascata do banco e do erro de integridade? Sem decisão, o card 13 só torna a exclusão atômica (nada muda no que é apagado) e a recusa vira card novo.
6. **Actions e arquivos mortos.** Remover `view` e `admin` (500), `performAjaxValidation`, a view órfã `logo.php` e as actions `getCities` e `getDistricts` (internas, sem retorno pela URL)? Remover regera as rotas (`SchoolRoutes.php` e `frontend/routes/school.js`). Sem decisão, ficam como estão.
7. **Logo em SVG.** O logo aceita só PNG, JPEG e GIF até 1 MB (proposta; SVG com `<script>` é a via de XSS armazenado)? Se alguma escola usa SVG hoje, quer sanitizar e manter?
8. **Sala com número repetido.** Hoje dá 500 sem mensagem. Validar a unicidade no model (`app/models/SchoolRoom.php`, arquivo com dono: vira card de contrato) e mostrar a mensagem no modal? Sem decisão, fica como está (golden master registra, issue sugerida).
9. **Cabeçalho dos relatórios.** O cabeçalho mostra a escola da **sessão**, não a do `id` da URL. Corrigir para a escola do `id` (muda a saída para quem tem várias escolas) ou preservar? Sem decisão, o card 16 preserva e registra.
10. **Telas de impressão e o layout `reports`.** Abrir o card de contrato do layout (carregar o bundle e o `styles/print.scss`) para liberar os cards 22 e 23, ou manter o `<style>` e o `<script>` dessas telas como estão (são formulários em branco para imprimir) e cancelar os dois cards?

## Handoff
_Preenchido por quem executar._
