---
id: R5-ENROLLMENTONLINE
title: "enrollmentonline: levar a matrícula online ao critério de módulo pronto, preservando as rotas públicas legítimas"
release: R5
module: enrollmentonline
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (onda 2), seção 7 (F2: jQuery explícito no enrollmentonline)"
write_scope:
  - app/modules/enrollmentonline/**
  - app/src/EnrollmentOnline/**
  - tests/**/EnrollmentOnline/**
  - frontend/pages/enrollmentonline/**
  - sass/scss/pages/_enrollmentonline.scss
  - app/config/public-routes/enrollmentonline.php
  - metrics/baseline/enrollmentonline.json
  - phpstan/baseline/enrollmentonline.neon
read_only:
  - app/models/**
  - app/controllers/SiteController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse (app/src/EnrollmentOnline no nível máximo, sem baseline)"
  - "app/config/public-routes/enrollmentonline.php lista exatamente as rotas públicas legítimas; as demais exigem login"
  - "Smoke da pré-matrícula pública (criar, listar eventos, buscar cidades e escolas) verde"
  - "Catraca do módulo enrollmentonline: zero ?r= literais, zero globais novos e Bootstrap 2 em queda"
---

# R5-ENROLLMENTONLINE: enrollmentonline: levar a matrícula online ao critério de módulo pronto, preservando as rotas públicas legítimas

## Contexto
O `enrollmentonline` recebe a **pré-matrícula feita pelo responsável**, sem login: o responsável escolhe o evento, a etapa e até três escolas, e o sistema cria o aluno em pré-matrícula e o **usuário do responsável** (papel `guardian`, login pelo CPF). Depois a escola vê os pedidos, **confirma** (e escolhe a turma) ou **rejeita**. O responsável acompanha em `StudentList` (o `SiteController` o redireciona para lá depois do login, ≈L109–110). Não há `docs/modules/enrollmentonline.md`; a descrição vem do código.

**Inventário do README (2026-11-27):** 3 controllers, 767 LOC, 19 actions, 1 sem `accessControl`, 16 superglobais, 0 `createCommand`, 2 JSON, 12 views, 8 `style=`, 9 Bootstrap 2, 3 JS (412 LOC), 0 CSS, 4 models, 1 service/repositório.

**Controllers (LOC; actions):** `EnrollmentonlinestudentidentificationController` (405; 11), `EnrollmentonlinepreenrollmenteventonlineController` (346; 7) e `DefaultController` (16; 1, **sem `accessControl`**).
- **Rotas públicas legítimas (sem login):** `index`, `view` e `getPreEnrollmentStages` do evento; `index`, `view`, `create`, `getCities` e `getSchools` do aluno (≈L36–40). As ações de apoio `getCities` e `getSchools` também ficam fora do 401 por AJAX (`beforeAction` ≈L74–81). Essas rotas **precisam continuar públicas**; o objetivo é listá-las em `app/config/public-routes/enrollmentonline.php` e fechar o resto.
- **Sem `deny` final:** `EnrollmentonlinestudentidentificationController::accessRules` tem o `deny` **comentado** (≈L51–54). Ações que não estão em nenhuma regra, como `actionRenderStudentTable` (≈L382), ficam liberadas.
- **Confirmar e rejeitar sem dono:** `actionConfirmEnrollment` (≈L148) e `actionRejectEnrollment` (≈L157) aceitam qualquer `enrollmentId` e, na confirmação, um `classroom_fk` postado, para qualquer usuário logado (inclusive um responsável). Não conferem perfil, escola nem se a turma é da escola.
- **`actionIndex($eventId)` (≈L274)** é público (`'*'`) e lista pré-matrículas (alunos e responsáveis) filtradas pela **escola da sessão**. Para visitante a escola é nula, mas um responsável logado recebe a primeira escola ativa (`UserIdentity` ≈L30–35). **Confirmar** o vazamento.
- **Criação pública do usuário:** `EnrollmentonlinestudentidentificationRepository::savePreEnrollment` (≈L16–60, com transação) lê `$_POST['school_1'..'school_3']` e `$_POST['password']` dentro do repositório. `createUser` (≈L65–91): se já existe `Users` com o CPF do responsável, **vincula o aluno a esse usuário sem autenticar** (≈L67–72), inclusive professor ou gestor, cujo login também é o CPF. O controller mostra o `username` na mensagem de sucesso (≈L129). Sem captcha nem limite de tentativas.
- **`DefaultController::actionIndex`** (16 linhas) lista turmas por `Classroom::model()->search()`; descobrir se é rota usada.

**JS** (`app/modules/enrollmentonline/resources/`): `functions.js` (246, chama `initDatatable()` ≈L220), `validations.js` (98) e `pagination.js` (68), 7 `?r=` literais. Registrados por `_form.php` e `index.php` do aluno.
**Layout próprio** (`layouts/enrollmentonline.php`): carrega `bootstrap.min.css`, `template.css`, `template2.css`, `select2.css`, `jquery-ui-1.9.2`, `common.js`, `util.js` e o Hotjar (≈L31–46) **sem carregar jQuery explicitamente** (o jQuery vem do `clientScript` do Yii, depois dessas tags). A F2 do plano manda carregá-lo.
**CSS:** nenhum arquivo. `style=`: `studentidentification/_form.php` (6), `studentlist.php` e `preenrollmenteventonline/_form.php` (1 cada). **Models locais:** `EnrollmentOnlineStudentIdentification`, `...EnrollmentSolicitation`, `...PreEnrollmentEventOnline` e `...EventVsEdcensoStage`.

## Objetivo
A matrícula online pública continua funcionando, e todo o resto exige login e perfil. Criar pré-matrícula, confirmar e rejeitar passam a ser regra testada em `app/src/EnrollmentOnline/`, com o usuário do responsável criado de forma segura.

## Passos
1. O card de refinamento ([R5-REFINE-01](R5-REFINE-01.md)) quebra este épico em cards executáveis. Os pacotes abaixo são a ordem e os alvos.
2. **SEC (acesso, SQL e CSRF)**
   - [ ] Criar `public-routes/enrollmentonline.php` com **só** as rotas públicas legítimas acima e restaurar o `deny` final do `EnrollmentonlinestudentidentificationController`; dar `accessControl` ao `DefaultController`.
   - [ ] `confirmEnrollment`, `rejectEnrollment` e `renderStudentTable`: exigir perfil de gestão da escola e validar que o pedido e a turma pertencem à escola do usuário.
   - [ ] `actionIndex($eventId)` do aluno: exigir login e perfil, ou confirmar que não vaza dados.
   - [ ] Vínculo por CPF no `createUser`: **decisão de uma pessoa** (confirmação por e-mail ou telefone, ou outra prova de posse); não decidir sozinho.
   - [ ] Limite de tentativas, captcha e CSRF em `create` (o token precisa funcionar sem sessão autenticada).
3. **GM (fluxos a caracterizar antes de mexer)**
   - [ ] Pré-matrícula com responsável novo e com responsável já existente; uma, duas e três escolas.
   - [ ] Confirmar com turma e rejeitar; regra de "já aceito em outra escola" (consultas das ≈L288–291 e ≈L397–399).
   - [ ] `StudentList` do responsável e o redirecionamento do login.
4. **SVC (contexto `app/src/EnrollmentOnline`)**
   - [ ] `SubmitPreEnrollmentService`, que recebe `school_1..3` e a senha por `Input` (sem `$_POST` no repositório) e já usa transação.
   - [ ] `ConfirmEnrollmentService` e `RejectEnrollmentService`, com a regra de escola; a lista de pedidos por escola em repositório.
5. **API:** não há endpoint para o app neste épico.
6. **JS (`frontend/pages/enrollmentonline/`)**
   - [ ] `functions.js`, `validations.js` e `pagination.js`; trocar os 7 `?r=` pelo `url()` gerado (a página pública não tem a ponte; confirmar como o layout próprio carrega o bundle).
   - [ ] Carregar o jQuery explicitamente no layout próprio (`app/modules/enrollmentonline/layouts/`, dentro do `write_scope`).
7. **CSS (`sass/scss/pages/_enrollmentonline.scss`):** mover os 8 `style=`, trocar as 9 de Bootstrap 2 e decidir se o layout deixa de carregar `template.css` e `template2.css` (F5).

## Fora de escopo
- Reescrever o layout público ou tirar o Hotjar (decisão de produto e de privacidade; registrar).
- Mudar regra de vagas, prazos de evento ou critérios de matrícula.
- O cadastro de aluno do `student`, o `SiteController` e `app/models/**` (arquivos com dono).

## Critérios de aceite
- [ ] **SEC:** apenas as rotas listadas em `public-routes/enrollmentonline.php` respondem sem login; confirmar, rejeitar e listar exigem perfil e escola; o SQL usa bind; o formulário público envia CSRF.
- [ ] A pré-matrícula pública (criar, eventos, cidades, escolas) continua funcionando.
- [ ] **GM:** os fluxos de pré-matrícula, confirmação e rejeição têm golden master ou teste de caracterização.
- [ ] **SVC:** nenhuma superglobal no repositório; criação atômica; regras com 80% de cobertura.
- [ ] **JS e CSS:** páginas em `frontend/pages/enrollmentonline/`, `_enrollmentonline.scss`, jQuery carregado explicitamente, zero `?r=` literais e Bootstrap 2 em queda.

## Como verificar
```bash
# visitante: rotas públicas legítimas respondem; as demais redirecionam ao login
curl -i "http://localhost/?r=enrollmentonline/enrollmentonlinestudentidentification/create"          # esperado: 200
curl -i -X POST "http://localhost/?r=enrollmentonline/enrollmentonlinestudentidentification/confirmEnrollment" -d "enrollmentId=1"   # esperado: 302 para site/login

php scripts/inventory-actions.php enrollmentonline
composer analyse && composer lint
composer test:integration -- --filter EnrollmentOnline    # confirmar o nome do script no R1-TEST-01
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Refinamento (R5-REFINE-01, 2026-12-15)
Base: `php scripts/inventory-actions.php --module=enrollmentonline` (2026-12-15), leitura do código do módulo (controllers, repositório, models, views, layout, `resources/`), as listas de rotas públicas e as baselines, e os cards concluídos que tocam o módulo (`git grep -il enrollmentonline -- .agents/tasks`). O épico segue `rascunho`; os 18 filhos (`R5-ENROLLMENTONLINE-01` a `-18`) ficam `pronto` e só começam depois da aprovação humana da quebra.

### 1. Divergências (README/épico × código de hoje)
**Números do inventário:** README 2026-11-27 × JSON de hoje: controllers 3 e actions 19 (iguais); LOC 767 → **755** (`Default` 16, evento 340, aluno 399); sem `accessControl` 1 (igual: o `DefaultController`); rotas públicas 8 (igual); `actionsWithRawSql` **2** (`update`, por `join` em texto sem interpolação, e `getSchools`, parametrizado); `actionsWithDynamicSql` 0; superglobais por action: aluno `create` 3 e `update` 2, `admin` 2 em cada controller. As "8 rotas públicas" do inventário **não são** as 7 do épico: são `default/index` (sem `accessControl`), `studentidentification/{create, index, getCities, getSchools}` e `preenrollmenteventonline/{view, index, getPreEnrollmentStages}`. As linhas "≈L" do épico estão defasadas (por exemplo `confirmEnrollment` está em ≈L142, não ≈L148, e `renderStudentTable` em ≈L376).

**O que o épico pede e já existe (descontado):**
- **`app/config/public-routes/enrollmentonline.php` já existe** (R2-SEC-02), com 7 rotas, 3 delas marcadas `REVISAR` (`studentidentification/index`, `preenrollmenteventonline/index` e `view`). O passo "criar" do SEC vira "**corrigir** a lista para exatamente as 4 rotas legítimas" (cards 01 e 02). O R3-SEC-01 (ligar o `enforce` da `AccessPolicy`) ainda está `pronto`: **a ordem certa é SEC-1 a SEC-3 antes do `enforce`**, senão o `enforce` deixa `index` e `view` abertos para visitante (que hoje recebem 500 do layout).
- **jQuery explícito no layout:** feito (R2-FRONT-04, `registerCoreScript('jquery')` em `layouts/enrollmentonline.php`). O passo de JS "carregar o jQuery" some.
- **Token de CSRF no layout:** o `<meta name="csrf-token">` está no layout próprio (R2-SEC-03); a ponte legada (R3-FRONT-04: no lugar de `common.js` e `util.js`) o envia nos `$.ajax` POST. O CSRF está em `log` (`CSRF_MODE`); falta o teste do formulário público (card 04). O `enforce` é o R3-SEC-02.
- **`main.css`/`main.scss` e tema do jQuery UI** já migrados no layout (R2-FRONT-03 e R2-FRONT-05); `<body class>` já tem `tag-m-enrollmentonline ...` (R3-CSS-01); `common.js`/`util.js` não existem mais (R3-FRONT-04); `initDatatable` da ponte tem guarda para este layout (R4-FRONT-01). Nenhum desses entra nos cards.
- **Models locais, `phpstan/baseline/enrollmentonline.neon`, `metrics/baseline/enrollmentonline.json` e `frontend/routes/enrollmentonline.js` já existem**; `sass/scss/pages/_enrollmentonline.scss` existe só com o cabeçalho (o `@forward` já está em `pages/_index.scss`).

**O que o épico não dizia (conferido no código):**
- **`update` do aluno sem dono (IDOR):** qualquer logado, inclusive o responsável, abre e **grava** o pedido de qualquer menor (card 01). Era o achado mais grave não citado.
- **`create` e `update` de evento por qualquer logado** (`'users' => ['@']`), inclusive o responsável criado pelo formulário público (card 02). `actionView` e `actionAdmin` não têm view (500), e `studentidentification/view` está na regra pública e **não tem action**.
- **Mass assignment** de `user_fk`, `student_fk`, `classroom_fk`, `unavailable` e datas no `create` e no `update`; **nada é validado no servidor** (janela do evento, etapa do evento, escolas da etapa, escolas distintas, senha mínima: só a lista do select e o JS) (card 04).
- **XSS armazenado:** o nome digitado no formulário público é impresso sem escape na tabela de pedidos da gestão (`CHtml::link($data->name)` em coluna `raw`) e na lista do responsável (`studentlist.php`) (card 04).
- **Vínculo por CPF = captura de conta:** quem digita o CPF de outra pessoa como "responsável" cria a conta dela com a senha que escolheu e, quando o responsável real fizer a pré-matrícula, o pedido dele é **vinculado à conta do atacante**; o vínculo também vale para conta de funcionário (card 06).
- **Sem limite de tentativas nem captcha** (card 05). O `AuthRateLimiter` do R3-API-04 e a tabela `api_auth_attempt` já existem e são reaproveitados **sem migration**.
- **Os controllers do módulo sobrescrevem `init()` sem `parent::init()`**, então **não chamam `endForeignSession()`** (R2-SEC-01, sessão de outro tenant) (cards 01 e 02).
- **Confirmar matrícula** não confere turma (escola, etapa, vaga); só "não grava" para o responsável e para escola sem solicitação por **acidente** (acesso a `->status` de `null`, 500) (card 01). Confirmar/rejeitar não têm `postOnly`.
- **`DefaultController::actionIndex`:** `CDbCriteria` morto; nenhuma tela o liga; só os specs E2E de layout (`body-class`, `islands`, `legacy-bridge`) o usam como página-amostra: **a rota não pode sumir sem atualizar os specs** (card 03).
- **`validations.js` lança `ReferenceError`** (`form` indefinido, ≈L78): os `focusout` de senha nunca funcionaram; o submit valida normalmente. **O JS não trata resposta 4xx** em confirmar/rejeitar (card 14).
- **JS:** 412 linhas (246, 98, 68) e **7** `?r=` (6 do módulo + o link `classroom/default/update` ao confirmar), todos em `functions.js`; `studentlist.php` tem um `?r=` em **PHP** (card 04). O `index.php` do aluno registra só `functions.js`; o `_form.php` registra os três. O CSS: 10 `inline_style` (layout 1, `_form.php` 7 incluindo o bloco `<style>`, `studentlist.php` 1, `preenrollmenteventonline/_form.php` 1), `bs2_*`: `row_fluid` 4, `span` 4, `widget` 3, `control_group` 1; o README contava 8 `style=` e 9 de Bootstrap 2.
- **LGPD / dados de menores** (sem card próprio; ver as perguntas): nome, CPF, data de nascimento, endereço, filiação e **deficiência** de crianças são gravados por uma rota pública; **não há política de retenção** (pedido rejeitado ou nunca confirmado fica para sempre); o layout público carrega o **Hotjar** (gravação de sessão com os campos digitados, em página que coleta dado de menor); o login do responsável é o CPF e a mensagem de sucesso o mostra.

**O que outros cards já fizeram ou vão tocar:** R2-SEC-01, 02 e 03 (tenant, `AccessPolicy`, CSRF), R2-FRONT-03/04/05 e R3-FRONT-04, R3-CSS-01 e R4-FRONT-01 (layout, jQuery, ponte, `<body class>`, datatable), R1-FRONT-03 e R1-FRONT-05 (layout `column2` e `main.css`). **R4-STUDENT** (concluído) deixou fora o aluno da matrícula online; **R4-CLASSROOM** (concluído) mantém o model `Classroom` e a capacidade que a confirmação consulta. **R7-ADMIN-SITE** caracteriza o redirecionamento do papel `guardian` para `StudentList` no login (`SiteController`, ≈L144–145; arquivo com dono; só leitura aqui). **R8-CSS-01** e **R8-FRONT-02** listam `app/modules/enrollmentonline/layouts/**` para tirar `template.css`, `template2.css`, `bootstrap.min.css` e consolidar o jQuery: este épico **não** os remove. **R5-API-01 e R5-API-02** (frequência e notas) **não** tocam este módulo; **R5-GRADES, R5-INSTRUCTOR, R5-TIMESHEET, R5-FOODS, R5-SCHOOL e R5-COURSEPLAN** também não. **API:** nenhum endpoint (o app não usa a matrícula online).

### 2. Cards filhos
| ID | Pacote | Título curto | Depende de | Status | human_review |
|---|---|---|---|---|---|
| [R5-ENROLLMENTONLINE-01](R5-ENROLLMENTONLINE-01.md) | SEC-1 | Controller do aluno: papel, dono do pedido, escola e turma; `deny` final | R2-SEC-01, R2-SEC-02, R5-REFINE-01 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-02](R5-ENROLLMENTONLINE-02.md) | SEC-2 | Controller do evento: papel e lista pública enxuta | 01 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-03](R5-ENROLLMENTONLINE-03.md) | SEC-3 | `DefaultController`: `accessControl` e papel | 02 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-04](R5-ENROLLMENTONLINE-04.md) | SEC-4 | Formulário público: lista branca, validação no servidor, escape, CSRF | 03, R2-SEC-03 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-05](R5-ENROLLMENTONLINE-05.md) | SEC-5 | Limite de tentativas e campo-isca no `create` | 04, R3-API-04 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-06](R5-ENROLLMENTONLINE-06.md) | SEC-6 | Vínculo por CPF só com sessão do dono e sem conta de funcionário | 05 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-07](R5-ENROLLMENTONLINE-07.md) | GM-1 | Golden master da pré-matrícula e base de teste do módulo | 06 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-08](R5-ENROLLMENTONLINE-08.md) | GM-2 | Golden master de confirmar a matrícula | 07, 01 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-09](R5-ENROLLMENTONLINE-09.md) | GM-3 | Golden master de rejeitar e das listagens | 07, 01 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-10](R5-ENROLLMENTONLINE-10.md) | SVC-1 | `SubmitPreEnrollmentService` (sem `$_POST` no repositório) | 07, 06 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-11](R5-ENROLLMENTONLINE-11.md) | SVC-2 | `ConfirmEnrollmentService` (aluno novo ou existente, turma) | 10, 08 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-12](R5-ENROLLMENTONLINE-12.md) | SVC-3 | Rejeitar, listas por escola e do responsável; apaga o repositório legado | 11, 09 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-13](R5-ENROLLMENTONLINE-13.md) | testes E2E | Formulário público, listas e confirmar/rejeitar no navegador; baseline visual | 06, 03 | pronto | recomendada |
| [R5-ENROLLMENTONLINE-14](R5-ENROLLMENTONLINE-14.md) | JS-1 | Formulário (create e update) para `frontend/pages/enrollmentonline/form.js` | 13, R3-MACETE-01 | pronto | recomendada |
| [R5-ENROLLMENTONLINE-15](R5-ENROLLMENTONLINE-15.md) | JS-2 | Lista de pedidos por situação; apaga `resources/` | 14 | pronto | obrigatoria |
| [R5-ENROLLMENTONLINE-16](R5-ENROLLMENTONLINE-16.md) | CSS-1 | Layout público e parcial `_enrollmentonline.scss` | 15, 13 | pronto | recomendada |
| [R5-ENROLLMENTONLINE-17](R5-ENROLLMENTONLINE-17.md) | CSS-2 | Listas (eventos, pedidos, turmas, lista do responsável) | 16, 12 | pronto | recomendada |
| [R5-ENROLLMENTONLINE-18](R5-ENROLLMENTONLINE-18.md) | CSS-3 | Formulário da pré-matrícula | 17 | pronto | recomendada |

Pacote API: nenhum. Nenhum filho está `bloqueado`: as decisões das perguntas abaixo **não** impedem a partida (cada card diz o que fazer sem decisão), mas o **card 06** muda comportamento do visitante (recusa de CPF com conta) e o **03** tem um desvio possível (remover a rota), então os dois pedem a resposta da pessoa **antes de executar**. Os cards 01, 02, 04 a 06, 08 a 12 têm `risk: alto` (acesso, menores, matrícula); o 03 e o 07 são `medio`.

### 3. Ordem e paralelismo
- **Uma só cadeia no controller do aluno e na lista pública:** **01 → 02 → 03** (mesmos `EnrollmentonlineRoutes.php`, `frontend/routes/enrollmentonline.js`, `public-routes/enrollmentonline.php`, `tests/_data/access-baseline.json`, baseline do PHPStan e o smoke Python) e depois **04 → 05 → 06** (mesmo controller, o `_form.php` no 05). **Nunca rodam juntos.**
- **Golden masters (07 a 09):** só tocam `tests/`. O **07 abre** a base (caso de teste e builder) depois do 06 (o vínculo por CPF do 06 muda o fluxo que ele caracteriza); **08 e 09 rodam em paralelo entre si** depois do 07 e do 01 (cada um cria o seu builder derivado, sem editar a base) e em paralelo com os SEC seguintes e com o SVC até o card que os consome (11 usa o 08; 12 usa o 09).
- **Cadeia SVC:** **10 → 11 → 12** (mesmo controller e mesmo repositório legado; o 12 o apaga com aprovação humana). Roda **em paralelo** com a cadeia de E2E/JS/CSS (arquivos diferentes; o 12 edita `studentlist.php`, que o 17 espera).
- **E2E (13):** depois do 06 e do 03 (precisa do token CSRF, do limite e do vínculo do SEC); só `tests/e2e/**`, roda **em paralelo** com os GM e o SVC. **Seed e `snapshots` são arquivos compartilhados** (outros épicos também os editam): rebase antes do PR.
- **JS (14 → 15)** e **CSS (16 → 17 → 18)** são uma cadeia só (mesmas views, `metrics/baseline/enrollmentonline.json` e a parcial): o 14 espera o 13 e o R3-MACETE-01, o 15 espera o 14, o 16 espera o 15 e o 13, o 17 espera o 16 e o 12 (`studentlist.php`), o 18 espera o 17. **Roda em paralelo** com o SVC (o SVC não edita o `_form.php` nem o JS). `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (14 e 15) também são editados pelos cards de JS de outros épicos: **rebase antes do PR** e serialize.
- **Caminho crítico:** SEC 01–06 → GM 07 → SVC 10–12 (e, em paralelo, E2E 13 → JS 14–15 → CSS 16–18): 12 cards em série no mais longo; os GM 08 e 09 e a cadeia de front cabem dentro dele.
- **Com outros épicos:** nenhum filho tem `depends_on` em card de outro épico R5 (os módulos não se tocam). **A ligar na consolidação:** (a) o **R3-SEC-01** (ligar o `enforce` da `AccessPolicy`) deve depender dos cards 01 a 03 deste épico; (b) o **R3-SEC-02** (CSRF `enforce`) deve esperar o card 04 (teste do formulário público); (c) o **R8-CSS-01** e o **R8-FRONT-02**, que editam `layouts/enrollmentonline.php`, devem depender do card 16 (a mesma lista, sem cruzar); (d) o **R7-ADMIN-SITE** (login e redirecionamento do papel `guardian`) deve conhecer o card 06 (conta do responsável) e o 01 (`StudentList`).
- **Cards de contrato:** **nenhum é exigido** por este épico. Nenhum filho edita arquivo com dono: o `write_scope` fica em `app/modules/enrollmentonline/**`, `app/src/EnrollmentOnline/**`, a parcial `pages/_enrollmentonline.scss` (já no `@forward`), `app/config/public-routes/enrollmentonline.php`, as baselines do módulo e `tests/**`. Os arquivos compartilhados (`tests/_data/access-baseline.json`, `eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `tests/e2e/seed/*`) estão nos cards com a ordem "rebase antes do PR". Se faltar token em `_tokens.scss` nos cards de CSS, o executor para e abre card de contrato (`sass/scss/abstracts/**`).

### 4. Perguntas para a pessoa que aprova
1. **Papéis (cards 01, 02 e 03).** Proposta: leitura (lista de pedidos, lista de eventos, turmas) = superuser, admin, gerente e leitor; escrita (confirmar, rejeitar, criar/editar/excluir evento) = superuser, admin e gerente; o responsável só alcança `StudentList` e o próprio pedido; coordenador, instrutor e nutricionista sem acesso. O menu "Matrícula Online" hoje aparece para GUARDIAN, ADMIN, MANAGER e READER, e os botões de confirmar/rejeitar para `admin` ou `manager`. Confere? O coordenador deve ter acesso? Papel por `TagUtils::checkAccess` (proposto) ou pelas funcionalidades `TASK_ONLINE_ENROLLMENT`?
2. **Escola do pedido (01).** Um pedido tem até três solicitações (uma por escola). Proposta: cada escola só vê, confirma e rejeita **a sua** solicitação (404 nas demais), inclusive para admin e superuser (a sessão tem escola ativa). Confirma?
3. **Prova de posse do CPF do responsável (06).** O card 06 faz o mínimo seguro (vínculo só com a sessão do dono; recusa para visitante com CPF que já tem conta; nunca para conta de funcionário), mas **não impede** que alguém crie a conta de outra pessoa quando o CPF ainda não existe. Quer exigir uma prova (código por e-mail ou SMS, código entregue pela escola, validação do CPF pela escola antes de a conta valer)? Hoje o formulário não pede e-mail e o repositório não tem canal verificado: seria um card novo (provavelmente migration e envio, `human_review: obrigatoria`). Sem decisão, o 06 entra como descrito. E: aceita que o **responsável com conta existente tenha de entrar antes** para fazer a segunda pré-matrícula (mudança de comportamento do visitante)?
4. **Actions e rotas mortas (01, 02 e 03).** Remover `studentidentification/admin`, `delete` (corpo vazio) e `view` (sem action), `preenrollmenteventonline/view` e `admin` (sem view, 500) e **manter** `default/index` só protegida, ou remover também a lista de turmas (exige atualizar três specs E2E)? Sem decisão: remove as mortas, mantém `default/index` com papel.
5. **Privacidade (LGPD) e anti-robô (05).** (a) **Captcha:** aceita limite de tentativas e campo-isca sem captcha, ou quer captcha (o do Yii tem GD e sessão; um externo envia IP a terceiros)? Os limites propostos são 3 tentativas por minuto por IP e CPF e 20 por IP. (b) **Hotjar** no layout público grava a sessão do responsável digitando dados de menor: manter, mascarar os campos (`data-hj-suppress`) ou remover? (fora do escopo dos filhos; hoje nenhum card mexe nele). (c) **Retenção:** pedidos rejeitados ou nunca confirmados ficam para sempre; quer prazo e rotina de eliminação (card novo com migration)? (d) A deficiência do menor é dado sensível: pode continuar no formulário público?
6. **Confirmação e o módulo `student` (11).** A confirmação cria aluno e matrícula por conta própria; o módulo `student` já tem `RegisterStudentService` e `RegisterEnrollmentService` (R4-STUDENT). Aprova **manter** a persistência atual e só listar no Handoff o que seria compartilhável (proposta, preserva o golden master), ou abrir um card de convergência depois?
7. **Regra de vagas e prazo (fora do escopo, mas apareceu).** O servidor aceita turma lotada (só o formulário filtra) e, antes do card 04, evento fora do prazo. O card 01 passa a barrar a turma lotada e o 04 o evento fora do prazo; confirma que isso é o desejado (é a única mudança de regra de negócio do épico)?
8. **Defeitos preservados pelos golden masters.** Senha com `/` perde as barras no hash (quem usa `/` não consegue entrar), `Undefined array key` quando faltam `school_2`/`school_3`, erro de gravação sobe como 500, data de evento inválida derruba a action (`Error` fora do `catch`). Corrigir em card à parte depois do GM (as issues são sugeridas no Handoff dos cards 07 e 02) ou antes?
9. **`ACCESS_POLICY_MODE=enforce` e `CSRF_MODE=enforce`.** Confirma a ordem: os cards 01 a 04 antes do R3-SEC-01 e do R3-SEC-02 (senão o `enforce` deixa `index` e `view` do módulo abertos ou quebra o formulário)?

## Handoff
_Preenchido por quem executar._
