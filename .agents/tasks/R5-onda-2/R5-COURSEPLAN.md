---
id: R5-COURSEPLAN
title: "courseplan: levar o plano de curso ao critério de módulo pronto"
release: R5
module: courseplan
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (onda 2) e seção 7 (F4, item 4: courseplan)"
write_scope:
  - app/modules/courseplan/**
  - app/src/CoursePlan/**
  - tests/**/CoursePlan/**
  - frontend/pages/courseplan/**
  - sass/scss/pages/_courseplan.scss
  - app/config/public-routes/courseplan.php
  - metrics/baseline/courseplan.json
  - phpstan/baseline/courseplan.neon
  - js/courseplan/**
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
  - "composer analyse (app/src/CoursePlan no nível máximo, sem baseline)"
  - "scripts/inventory-actions.php courseplan mostra zero actions críticas com SQL cru ou superglobal"
  - "Visitante recebe redirecionamento ao login em todas as actions do módulo (curl da seção Como verificar)"
  - "Catraca do módulo courseplan: zero ?r= literais, zero globais novos e Bootstrap 2 em queda"
---

# R5-COURSEPLAN: courseplan: levar o plano de curso ao critério de módulo pronto

## Contexto
O `courseplan` cadastra o **plano de curso** por etapa e disciplina: aulas previstas, conteúdo, metodologia, habilidades (BNCC) e recursos. O professor escreve, e a coordenação **valida** (aprova ou devolve com observação); o `classdiary` usa as aulas do plano para o conteúdo ministrado. Não há `docs/modules/courseplan.md`; a descrição vem do código.

**Inventário do README (2026-11-27):** 2 controllers, 1237 LOC, 29 actions, 0 sem `accessControl`, 20 superglobais, 9 `createCommand`, 16 JSON, 8 views, 1 `<script>`, 30 `style=`, 12 Bootstrap 2, 4 JS (1479 LOC), 0 CSS, 0 models, 0 services.

**Controllers:** `CourseplanController` (805 LOC, 17 actions) e `DefaultController` (432 LOC, 12 actions).
- **Todas as actions estão abertas a visitantes.** `CourseplanController::accessRules` (≈L27–58) e `DefaultController::accessRules` (≈L27–40) liberam **todas** as actions para `'users' => ['*']`, não só create, update, save e delete. Entre elas: `save`, `deletePlan`, `addResources`, **`validatePlan`** (aprova o plano, ≈L726–747) e **`enableCoursePlanEdition`** (volta o plano para pendente, ≈L749–763). Nenhuma action das listas chega ao `deny` final. O `accessControl` existe, mas não protege.
- **`deletePlan` sem `postOnly`:** o filtro é `postOnly + delete` (≈L18), mas a action se chama `deletePlan`, então o filtro não a cobre. No `DefaultController` a action é `delete`, e o filtro vale.
- **Sem checagem de dono:** `actionSave` (≈L303–432) atualiza qualquer plano por `id` (`findByPk`), sem conferir a escola nem o autor. `loadModel` (≈L784) também não.
- **`DefaultController` parece código morto:** as views só existem em `views/courseplan/` (nenhuma em `views/default/`) e não há referência a `courseplan/default` fora de `CourseplanRoutes.php`, arquivo gerado. Confirmar nos logs de acesso antes de remover.
- **Maior action:** `actionSave` grava o plano e depois as aulas, habilidades e recursos em laço, com três `deleteAll` (≈L368, ≈L407 e ≈L419, com bind), sem transação.

**JS** (`app/modules/courseplan/resources/`, registrado por `_form.php`, `formValidate.php`, `index.php` e `pendingPlans.php`): `functions.js` (**675**), `_initialization.js` (**645**), `validations.js` (92) e `pagination.js` (67), com 14 `?r=` literais. O `_initialization.js` chama `initDatatable()` (≈L628 e ≈L643).
- **Pasta solta:** `js/courseplan/form/` (689 linhas em 4 arquivos, com `initDatatable()` em ≈L4 do `_initialization.js`) não é referenciada por nenhuma view nem script. **Confirmar com `git grep`** e remover se for cópia antiga.
**CSS:** nenhum arquivo. `<style>` em `_form.php` e `formValidate.php`. `style=`: `_form.php` (14), `formValidate.php` (9), `pendingPlans.php` (4) e `index.php` (3).
**Sem `accessControl`:** nenhum (mas as regras liberam tudo). **Models, services e usecases locais:** nenhum (usa `CoursePlan`, `CourseClass` e relacionados de `app/models/`).

## Objetivo
Só quem deve acessa, valida e exclui plano de curso, e o salvar é atômico e testado em `app/src/CoursePlan/`, com a tela em `frontend/pages/courseplan/`.

## Passos
1. O card de refinamento ([R5-REFINE-01](R5-REFINE-01.md)) quebra este épico em cards executáveis. Os pacotes abaixo são a ordem e os alvos. O pacote SEC vai **primeiro e sozinho**, como um card pequeno de segurança.
2. **SEC (acesso, SQL e CSRF)**
   - [ ] Trocar `'*'` por `'@'` nos dois controllers e definir com uma pessoa **quais perfis** criam, validam (`validatePlan`), liberam edição e excluem. Usar `TagUtils::isAdmin()`, `isManager()` etc., nunca `Yii::app()->user->checkAccess()`.
   - [ ] Restringir `save`, `update`, `deletePlan`, `validatePlan` e `enableCoursePlanEdition` ao dono do plano ou à coordenação da mesma escola, com `postOnly` em `deletePlan` e nas transições de situação.
   - [ ] Decidir sobre o `DefaultController` (remover, se confirmado como morto) e pôr CSRF nos formulários do plano e de validação.
3. **GM (fluxos a caracterizar antes de mexer)**
   - [ ] Criar plano com aulas, habilidades e recursos; editar removendo aulas (os `deleteAll`).
   - [ ] Ciclo de situação: `PENDENTE`, aprovado, devolvido e liberado para edição.
   - [ ] Excluir plano usado e não usado em conteúdo ministrado (≈L521–543).
4. **SVC (contexto `app/src/CoursePlan`)**
   - [ ] `SaveCoursePlanService` com `TransactionManager` (plano, aulas, habilidades e recursos).
   - [ ] `ValidateCoursePlanService` e `EnableCoursePlanEditionService` (máquina de estados em `Domain`), `DeleteCoursePlanService` e as consultas de listagem e de pendentes.
5. **API:** não há endpoint para o app neste épico.
6. **JS (`frontend/pages/courseplan/`)**
   - [ ] Quebrar `functions.js` (675) e `_initialization.js` (645) por responsabilidade (formulário, aulas, habilidades, recursos); trocar os 14 `?r=` pelo `url()` gerado.
   - [ ] Remover `js/courseplan/` se confirmado órfão.
7. **CSS (`sass/scss/pages/_courseplan.scss`)**
   - [ ] Mover os 2 blocos `<style>` e os 30 `style=`; trocar as 12 de Bootstrap 2.

## Fora de escopo
- Mudar a regra de aprovação do plano ou o modelo de habilidades da BNCC.
- A integração com o conteúdo ministrado do `classdiary` além de manter o contrato atual.
- Editar models de `app/models/**` (arquivos com dono).

## Critérios de aceite
- [ ] **SEC:** nenhuma action liberada para `'*'`; os perfis aprovados estão no `accessRules`; o SQL usa bind; os formulários enviam CSRF.
- [ ] **GM:** salvar, validar, liberar e excluir plano têm golden master ou teste de caracterização.
- [ ] **SVC:** `actionSave` é magra e atômica; a máquina de estados está em `Domain`; regras com 80% de cobertura.
- [ ] **JS:** páginas em `frontend/pages/courseplan/`; zero `?r=` literais e zero globais novos na catraca.
- [ ] **CSS:** `_courseplan.scss`, zero blocos `<style>` nas views e Bootstrap 2 em queda.

## Como verificar
```bash
# visitante, sem cookie: nenhuma action pode responder 200
curl -i "http://localhost/?r=courseplan/courseplan/validatePlan&id=1"
# esperado: 302 para site/login (pela regra atual, a action executa para o visitante; confirmar antes de corrigir)

php scripts/inventory-actions.php courseplan
composer analyse && composer lint && composer test:unit -- --filter CoursePlan   # nome do script: confirmar no R1-TEST-01
npx playwright test tests/e2e/courseplan
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Refinamento (R5-REFINE-01, 2026-12-15)
Base: `php scripts/inventory-actions.php --module=courseplan` (2026-12-15), `php scripts/frontend-metrics --module=courseplan`, a leitura dos dois controllers, das oito views, dos quatro arquivos de JS, de `tests/_data/schema.sql` e dos cards concluídos que tocam o módulo (R1-FRONT-01, R1-FRONT-04, R2-SEC-01, R2-SEC-02, R2-SEC-04, R3-FRONT-04, R4-FRONT-01, R4-CLASSDIARY-*). O épico continua `rascunho`: a aprovação da quebra é da pessoa revisora. Os filhos são `R5-COURSEPLAN-01` a `-18` (sem buracos), todos `pronto`; nenhum `bloqueado`.

### 1. Divergências (README e "Contexto" acima × código de hoje)
**Números do inventário:** 2 controllers, **1237** linhas (805 + 432), **29** actions (17 + 12), `withoutAccessControl` 0, `publicRoutes` **29**, `actionsWithRawSql` **7** e `actionsWithDynamicSql` 0 (o README não separava SQL cru). Superglobais por action: **16** (README: 20); JSON 16 (confere). A catraca bate com a baseline (`metrics/baseline/courseplan.json`): `inline_style` 32, `bs2_btn` 12, `bs2_span` 6, `bs2_row_fluid` 4, `bs2_widget` 4, `bs2_control_group` 2, `register_script_file` 17, `route_literal` 14, `js_toplevel` 36, `jquery_legacy` 4, `inline_script` 1.

**As 29 rotas "públicas" não são públicas de propósito.** O inventário conta como pública qualquer action liberada a `'users' => ['*']`, e as duas `accessRules()` liberam tudo assim (o `deny` final nunca é alcançado). Não existe `app/config/public-routes/courseplan.php` e **nenhum** card o cria: as 29 rotas estão em `tests/_data/access-baseline.json` como dívida. A `AccessPolicy` (R2-SEC-02) hoje só registra o visitante (`ACCESS_POLICY_MODE=log`; o `enforce` é do R3-SEC-02, ainda `pronto`): o visitante chega à action e recebe 500 (os layouts leem `user->loginInfos`) ou executa. O "Como verificar" do épico (esperado: 302) só vale depois do card 01. O `write_scope` do épico não cita `tests/_data/access-baseline.json`, `tests/acceptance/`, `tests/e2e/`, `frontend/routes/courseplan.js` nem `CourseplanRoutes.php`, mas os filhos precisam deles: cada filho declara o seu.

**Segurança (o que o Contexto não dizia ou dizia errado):**
- `actionSave`: o `deleteAll` de ≈L368 **concatena as habilidades do POST** na condição (`implode("', '", $abilities)`): é SQL injection; o Contexto o descrevia como "com bind" (só os de ≈L407 e ≈L419 concatenam ids que vieram do banco). Além disso `$coursePlan->attributes = $request` (≈L319) deixa o POST definir `school_inep_fk` e `users_fk` (são atributos seguros em `CoursePlan::rules()` e sobrescrevem o que o código pôs), e `course-class[n][id]` e `resource[n][id]` aceitam ids de **outro plano** (cards 01 e 02).
- **`enableCoursePlanEdition` e `deletePlan` são links GET** na grade (`_table.php`, `CButtonColumn` com botões próprios; a grade é carregada por AJAX, então o JS do `CGridView` nunca chega): o `postOnly + delete` não cobre `deletePlan` e a liberação de edição não tem filtro nenhum. O Contexto só citava `deletePlan`. Consertar exige mexer na view e no JS no próprio card de segurança (card 01).
- `validatePlan` já grava só em POST (o `$.ajax` envia o token pelo prefilter); o problema é o papel. O XHR do `#save` já leva o token (R2-SEC-04).
- Nome do plano impresso cru na grade (`CHtml::link($data->name, ...)` num `type => raw`).
- **Cascata no banco:** `class_contents.course_class_fk` tem `ON DELETE CASCADE`: remover aula pelo salvar (≈L419) ou excluir plano apaga o conteúdo ministrado do `classdiary`, e o servidor só confere isso em `deletePlan` (≈L521–526), não no salvar (o botão some no cliente). Excluir plano também apaga em cascata o vínculo `classroom_has_course_plan`, apesar da mensagem "utilizado em alguma turma" (a checagem é só por conteúdo ministrado).
- `getCourseClasses` com plano inexistente derruba com erro fatal; `getInstructors()` lista autores de planos pendentes **sem filtro de escola**.

**Situação do plano:** o "ciclo" do passo 3 tem **dois** estados usados, `PENDENTE` e `APROVADO`. O enum do banco tem um terceiro, `REJEITADO`, que nenhum código lê nem grava; "devolvido" é `PENDENTE` com observação. `validatePlan` e `enableCoursePlanEdition` não gravam `Log`. Todo salvar volta o plano a `PENDENTE`, mesmo `APROVADO`. `dataConverter` devolve `false` (nunca `null`), então o fallback "data de hoje" de ≈L318 não roda.

**`DefaultController`:** confirmado como morto (sem `views/default/`, colunas `objective` e `type` que `CourseClass` não tem mais, 4 entradas na baseline do PHPStan, nenhuma chamada em view, JS ou menu), mas **ainda executa** `save`, `delete`, `addResources` e as consultas sem papel nem dono (card 03). A confirmação nos logs de acesso é a pergunta 3.

**JS e CSS:** `js/courseplan/` **já não existe** (removido pelo R1-FRONT-04; o item "remover `js/courseplan/` se confirmado órfão" do passo 6 está feito). Os arquivos de `resources/` têm hoje 650 (`_initialization.js`, não 645), 675, 92 e 67 linhas; `_initialization.js` chama `initDatatable()` perto de ≈L634 e ≈L648, que agora é a ponte do R4-FRONT-01 (`initAllTagTables`). As quatro views registram **os quatro arquivos** (17 `registerScriptFile`). CSS: `inline_style` 32 = 30 `style=` + 2 blocos `<style>` (`_form.php` ≈L304 e `formValidate.php` ≈L234); o "12 Bootstrap 2" do README é só o `bs2_btn`: a catraca soma 28 (`bs2_btn` 12, `bs2_span` 6, `bs2_row_fluid` 4, `bs2_widget` 4, `bs2_control_group` 2) e as opções `'style' => ...` dos botões da grade (uma com `padding: 3 3 0 0`, inválido) ficam fora da contagem. Há ainda um `<script></script>` vazio em `formValidate.php` (≈L240). `_courseplan.scss` existe com só o cabeçalho e já está no `@forward`: nenhum arquivo com dono precisa mudar. As regras `.courseplan-*` estão em `themes/default/css/template.css` (≈L8823–8912) e o `classdiary` usa uma delas.

**Outros defeitos vistos e não corrigidos** (viram issue): `update.php` tem `</h1>` no lugar de `<h1>` e `$model->description` indefinido; o estado ativo do menu (`strpos($_SERVER['REQUEST_URI'], " ?r=courseplan")`, com espaço no começo, em `_superuser_menu.php`) nunca casa; `performAjaxValidation` e `loadModel` do `DefaultController` sem uso.

**O que outros cards já fizeram ou vão tocar:** R2-SEC-01 (`LoginInfo`, `checkAccess` por id: as views usam `getAuthManager()->checkAccess('coordinator', id)`, correto); R2-SEC-02 (deixou o courseplan na baseline de acesso: "Corrigir as regras do courseplan e do farmer" ficou para este épico); R2-SEC-04 (token no XHR do `#save`); R3-FRONT-04 e R4-FRONT-01 (ponte e `datatable`); R1-FRONT-01 (a página visual `courseplan-list`); **R4-CLASSDIARY-\*:** o `classdiary` já tem o seu contexto sobre as mesmas tabelas (`app/src/ClassDiary/Application/ListCoursePlansService.php`, `CreateCourseClassService.php`, `ClassContentQueryRepository`) e a regra "dono e escola" do plano de curso (`authorizeCoursePlan`, `classdiary/controllers/DefaultController.php`): os filhos **não** editam `app/src/ClassDiary/**` nem duplicam o que ele faz. **API:** nenhum endpoint (o app não usa o plano de curso); o R5-API-01 e o R5-API-02 (frequência e notas) não tocam este módulo.

### 2. Cards filhos
| ID | Pacote | Título curto | Depende de | Status | human_review |
|---|---|---|---|---|---|
| [R5-COURSEPLAN-01](R5-COURSEPLAN-01.md) | SEC-1 | `CourseplanController`: papéis, dono e escola, `deletePlan` e liberar edição por POST | R5-REFINE-01, R2-SEC-01, R2-SEC-02 | pronto | obrigatoria |
| [R5-COURSEPLAN-02](R5-COURSEPLAN-02.md) | SEC-2 | `actionSave`: SQL concatenado, mass assignment e ids aninhados | 01 | pronto | obrigatoria |
| [R5-COURSEPLAN-03](R5-COURSEPLAN-03.md) | SEC-3 | `DefaultController`: fechar ou remover | 02 | pronto | obrigatoria |
| [R5-COURSEPLAN-04](R5-COURSEPLAN-04.md) | GM-1 | Golden master de salvar plano e base de teste do módulo | 02 | pronto | obrigatoria |
| [R5-COURSEPLAN-05](R5-COURSEPLAN-05.md) | GM-2 | Golden master do ciclo de situação (validar, devolver, liberar) | 04, 01 | pronto | recomendada |
| [R5-COURSEPLAN-06](R5-COURSEPLAN-06.md) | GM-3 | Golden master de excluir plano | 04, 01 | pronto | obrigatoria |
| [R5-COURSEPLAN-07](R5-COURSEPLAN-07.md) | GM-4 | Golden master das consultas | 04, 01 | pronto | recomendada |
| [R5-COURSEPLAN-08](R5-COURSEPLAN-08.md) | SVC-1 | `SaveCoursePlanService`, atômico, e `actionSave` magra | 03, 04 | pronto | obrigatoria |
| [R5-COURSEPLAN-09](R5-COURSEPLAN-09.md) | SVC-2 | Validar e liberar edição (máquina de situação em `Domain`) | 08, 05 | pronto | recomendada |
| [R5-COURSEPLAN-10](R5-COURSEPLAN-10.md) | SVC-3 | `DeleteCoursePlanService` | 09, 06 | pronto | obrigatoria |
| [R5-COURSEPLAN-11](R5-COURSEPLAN-11.md) | SVC-4 | Consultas em `app/src/CoursePlan` (fecha o SQL cru) | 10, 07 | pronto | recomendada |
| [R5-COURSEPLAN-12](R5-COURSEPLAN-12.md) | testes E2E | Fluxos no navegador e baseline visual, antes do JS e do CSS | 03 | pronto | recomendada |
| [R5-COURSEPLAN-13](R5-COURSEPLAN-13.md) | JS-1 | Lista e pendentes | 12, R3-MACETE-01, R4-FRONT-01 | pronto | recomendada |
| [R5-COURSEPLAN-14](R5-COURSEPLAN-14.md) | JS-2 | Formulário do plano (aulas, habilidades, recursos, envio) | 13 | pronto | recomendada |
| [R5-COURSEPLAN-15](R5-COURSEPLAN-15.md) | JS-3 | Tela de validação; apaga `resources/` (com aprovação) | 14 | pronto | obrigatoria |
| [R5-COURSEPLAN-16](R5-COURSEPLAN-16.md) | CSS-1 | Lista e pendentes para `_courseplan.scss` | 15 | pronto | recomendada |
| [R5-COURSEPLAN-17](R5-COURSEPLAN-17.md) | CSS-2 | Formulário do plano para `_courseplan.scss` | 16 | pronto | recomendada |
| [R5-COURSEPLAN-18](R5-COURSEPLAN-18.md) | CSS-3 | Tela de validação; tira o `<script>` vazio e fecha o módulo | 17 | pronto | recomendada |

Pacote API: nenhum. Os cards 01 a 04, 06, 08, 10 e 15 são `obrigatoria` (segurança; salvar e excluir com cascata sobre o conteúdo ministrado; apagar arquivo). O 15 tem a aprovação humana para apagar `resources/` como passo explícito. As decisões das perguntas abaixo **não** bloqueiam a partida: cada card diz o que fazer sem decisão. Nenhum card está `bloqueado`.

### 3. Ordem e paralelismo
- **Uma só cadeia no controller:** 01 → 02 → 03 → 08 → 09 → 10 → 11 (todos editam `CourseplanController.php` ou a baseline do PHPStan do módulo, e nunca rodam juntos). O 03 só edita o `DefaultController` e os arquivos gerados de rota, mas fica na cadeia porque o 08 precisa do módulo já endurecido e porque `tests/_data/access-baseline.json` é editado por 01 e 03.
- **Golden masters (04 a 07):** só tocam `tests/`. O **04 abre** a base (caso de teste, dataset e padrão do runner) depois do 02 e **roda em paralelo com o 03**; **05, 06 e 07 rodam em paralelo entre si** depois do 04 (e do 01), cada um com seus próprios arquivos de runner, dataset e snapshot, sem editar o construtor do 04. Eles alimentam o SVC correspondente (08 usa o 04; 09, o 05; 10, o 06; 11, o 07).
- **E2E (12):** depois do 03 (a grade por POST e os papéis), em paralelo com os GM e com os SVC (escopos disjuntos: `tests/e2e/**` × `tests/Integration/**`, `app/src/**` e o controller).
- **JS (13 → 14 → 15)** e **CSS (16 → 17 → 18)** são **uma cadeia só** (as mesmas quatro views, `_courseplan.scss`, `resources/` e `metrics/baseline/courseplan.json`): o 13 espera o 12 e o R3-MACETE-01; o 16 espera o 15 (todo o JS, inclusive o apagar do legado). A cadeia JS/CSS roda **em paralelo** com a cadeia SVC: os escopos são disjuntos porque o teste de texto foi dividido em dois arquivos (`CoursePlanAccessRulesTest` só lê o controller e é dos cards 01 a 03 e 08 a 11; `CoursePlanViewsTest` só lê as views e é dos cards 01 e 13 a 18).
- **Arquivos compartilhados entre épicos** (rebase antes do PR; não aceitar conflito de JSON sem regerar): `tests/_data/access-baseline.json` (01 e 03), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (13 a 15), `tests/e2e/seed/**` (12, só com aprovação) e os snapshots `courseplan-*` (12 e 16 a 18). A baseline `metrics/baseline/courseplan.json` é só do módulo, mas é editada em série por 01 e 13 a 18.
- **Caminho crítico:** 01 → 02 → 03 → 08 → 09 → 10 → 11 (7 cards em série); a cadeia 12 → 13 → 14 → 15 → 16 → 17 → 18 tem o mesmo tamanho e cabe ao lado dele.

### 4. A ligar na consolidação
- **Contrato:** nenhum card de contrato obrigatório. **Possíveis** (só se a pessoa aprovar): (a) `app/models/CoursePlan.php` (`rules()` com `school_inep_fk` e `users_fk` como `unsafe`: pergunta 8; o card 02 já resolve pela lista branca no controller); (b) o `ContainerFactory`, se o log de auditoria do card 08 precisar de interface registrada (como no R4-CLASSROOM-10: transversal, a consolidar com os outros épicos da onda 2); (c) `themes/default/css/template.css` (pergunta 10).
- **Outros épicos da onda 2:** nenhuma dependência de ID. O `R5-GRADES` e o `R5-INSTRUCTOR` (frequência e notas; R5-API-01 e R5-API-02) e o `R5-TIMESHEET` (`Schedule`) **não tocam** o `courseplan`; o `R5-FOODS` e o `R5-GRADES` descontam R3 e R2, assunto deles. O único acoplamento é o `classdiary` (R4, concluído e somente leitura aqui): o conteúdo ministrado depende das aulas do plano (`class_contents.course_class_fk`, com cascata). Se o `R5-INSTRUCTOR` mexer em `ListCoursePlansService` ou `authorizeCoursePlan` do `classdiary`, ligar na consolidação.

### 5. Perguntas para a pessoa que aprova
1. **Papéis.** Proposta do card 01 (confere com o menu e com as views de hoje): *leitura* = superuser, admin, gerente, coordenador, instrutor e leitor; *criar, editar, salvar e recursos* = superuser, admin e instrutor; *excluir* = esses mais gerente e coordenador (hoje o botão aparece a todos); *validar, liberar edição e ver pendentes* = superuser, admin, gerente e coordenador. O leitor vê os pendentes? Gerente e coordenador podem criar plano (a tela esconde o botão deles)? Usamos os papéis (`TagUtils`/`TRole`) ou a funcionalidade `FEAT_DIARY_LESSON_PLAN` (que hoje só o menu e o `RbacSeeder` conhecem)?
2. **Escola e dono.** O plano é sempre da escola da sessão, **inclusive para admin e superuser** (a listagem já é assim)? Plano de outra escola responde 404 (proposta) ou 403? O instrutor em plano de **outro professor da mesma escola** recebe 403 também para ler o detalhe das aulas (proposta) ou só para editar?
3. **`DefaultController`.** Remover (proposta, se a operação confirmar nos logs de acesso que ninguém chama `courseplan/default/*`) ou só fechar (padrão sem decisão)?
4. **Aula usada em conteúdo ministrado.** Remover a aula pelo salvar apaga em cascata o conteúdo ministrado do diário. O servidor deve **recusar** a remoção (proposta; só o card 08 implementa) ou fica como está (só o botão some no cliente)?
5. **Excluir plano ligado a turma.** Hoje só o conteúdo ministrado impede; o vínculo com a turma (`classroom_has_course_plan`) é apagado em cascata. Bloquear também quando há turma vinculada, ou manter e corrigir só a mensagem?
6. **Confirmação.** Excluir plano e liberar edição passam a POST (card 01). Acrescentar um "tem certeza?" na exclusão (hoje não há)? Sem decisão, nenhum diálogo novo.
7. **Situação.** Registrar quem aprovou e quem liberou edição no log de auditoria (hoje não grava)? `REJEITADO` (está no enum, ninguém usa) vira estado de verdade, ou "devolver" continua `PENDENTE` com observação?
8. **`CoursePlan::rules()`.** Marcar `school_inep_fk` e `users_fk` como `unsafe` no model (card de contrato, `app/models/**`) além da lista branca do controller (que o card 02 já faz)?
9. **`getInstructors()`.** Filtrar os autores de planos pendentes pela escola da sessão (corrige o vazamento entre escolas e muda o resultado do card 11) ou preservar?
10. **`template.css`.** Mover as regras `.courseplan-*` do tema para `_courseplan.scss` (arquivo fora do `write_scope`; o `classdiary` usa `.courseplan-abilities-selected`) ou deixar no tema?
11. **Atomicidade.** O salvar passa a gravar numa transação (card 08), o que muda só os cenários de falha no meio; as diferenças vão para `save.accepted-divergences.json`. Aprovado, ou preservar o comportamento sem transação?
12. **E2E.** O seed tem usuário instrutor e coordenador? Autoriza acrescentar ao seed um plano de curso (e, se preciso, habilidades) no card 12, ou os specs criam e apagam tudo pela tela com `page.route` para as habilidades?

## Handoff
_Preenchido por quem executar._
