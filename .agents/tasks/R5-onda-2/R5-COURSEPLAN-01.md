---
id: R5-COURSEPLAN-01
title: "courseplan (SEC-1): fechar o acesso por papel e por escola no CourseplanController e tirar a mudança de situação do GET"
release: R5
module: courseplan
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01, R2-SEC-01, R2-SEC-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/courseplan/controllers/CourseplanController.php
  - app/modules/courseplan/views/courseplan/_table.php
  - app/modules/courseplan/views/courseplan/_table_pendingPlans.php
  - app/modules/courseplan/resources/_initialization.js
  - tests/Integration/CoursePlan/Security/CoursePlanAccessRulesTest.php
  - tests/Integration/CoursePlan/Security/CoursePlanViewsTest.php
  - tests/acceptance/R5CoursePlanAccessSmoke.py
  - tests/_data/access-baseline.json
  - metrics/baseline/courseplan.json
read_only:
  - app/components/utils/TagUtils.php
  - app/components/Controller.php
  - app/components/auth/TRole.php
  - app/components/auth/RbacSeeder.php
  - scripts/lib/Inventory/AccessRuleEvaluator.php
  - tests/Integration/Shared/AccessPolicyCoverageTest.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - app/modules/classdiary/controllers/DefaultController.php
  - app/models/CoursePlan.php
  - docs/seed_usuarios_teste.md
  - docs/arquitetura/csrf-inventario.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/courseplan/controllers/DefaultController.php
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter CoursePlanAccessRules"
  - "composer test:integration -- --filter AccessPolicyCoverage   (a baseline perde as 17 rotas de courseplan/courseplan/*; ACCESS_BASELINE_UPDATE=1 só remove)"
  - "php scripts/inventory-actions.php --module=courseplan   (CourseplanController: nenhuma action com 'users' => ['*'])"
  - "python tests/acceptance/R5CoursePlanAccessSmoke.py: visitante 302, perfil sem papel 403, plano de outra escola 404, plano de outro professor 403 para o instrutor, GET em deletePlan e enableCoursePlanEdition 400/405, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-01 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-01: courseplan (SEC-1): fechar o acesso por papel e por escola no CourseplanController e tirar a mudança de situação do GET

## Contexto
Primeiro card do pacote SEC do [R5-COURSEPLAN](R5-COURSEPLAN.md) e o único que decide **quem pode o quê**; os cards 02 e 03 reutilizam o que sai daqui. Linhas conferidas em `app/modules/courseplan/controllers/CourseplanController.php` (805 linhas, 17 actions) na árvore de hoje.

**O que continua aberto:**
- **Todas as 17 actions estão liberadas a visitantes por engano.** `accessRules()` (≈L27–58) tem uma única regra `allow` com `'users' => ['*']` e o `deny` final nunca é alcançado. Por isso o inventário mostra `publicRoutes: 29`: **nenhuma dessas rotas é pública de propósito** (não existe `app/config/public-routes/courseplan.php`, nem deve existir). As 29 entram em `tests/_data/access-baseline.json` como dívida (`courseplan/courseplan/*` e `courseplan/default/*`). Hoje a `AccessPolicy` (R2-SEC-02) só **registra** o visitante (`ACCESS_POLICY_MODE=log`, e o R3-SEC-02 ainda não ligou o `enforce`): o visitante chega à action e recebe 500 porque os layouts leem `user->loginInfos` (R2-SEC-02, Handoff). Com `'@'` ele passa a ser redirecionado ao login pelo próprio `accessControl`, em qualquer modo.
- **Sem papel e sem dono.** Qualquer usuário logado, de qualquer escola e de qualquer perfil (responsável, nutricionista...), alcança `save`, `update`, `deletePlan`, `validatePlan` e `enableCoursePlanEdition`. `loadModel` (≈L784) faz `CoursePlan::model()->findByPk($id)` sem olhar escola nem autor; `actionSave` (≈L307–309) faz o mesmo. `getCourseClasses` (≈L131–136) e `getCourseClassDetail` (≈L158–167) leem aula e plano de qualquer escola por id do POST; com id inexistente `getCourseClasses` derruba com erro fatal (`$coursePlan->courseClasses` sobre `null`).
- **`deletePlan` não tem `postOnly`.** O filtro é `postOnly + delete` (≈L18), mas a action se chama `deletePlan` (o filtro só vale para o `DefaultController::actionDelete`). **E o botão da grade é um link GET:** `_table.php` (≈L40–65) usa `CButtonColumn` com botões próprios (`deletePlan`, `approved` e `canceled`) que apontam para `deletePlan` e `enableCoursePlanEdition` por URL simples. A grade é carregada por AJAX (`renderPartial('_table')` em `actionIndex`, ≈L599 e ≈L642, e `DOMPurify.sanitize` em `_initialization.js` ≈L630–647), então o JS que o `CGridView` registraria não chega à página: o clique é uma navegação GET que **exclui o plano** ou **volta o plano para PENDENTE**, sem confirmação e sem CSRF. `_table_pendingPlans.php` só leva ao `validatePlan` (GET, que apenas desenha o formulário).
- **`validatePlan` e `enableCoursePlanEdition`** (≈L726–763) mudam a situação sem checar papel: qualquer logado aprova o plano de qualquer escola. `validatePlan` só grava com `approval_field` no **POST** (o `$.ajax` de `_initialization.js` ≈L551–567 já envia o token pelo prefilter da ponte legada), então ali o CSRF já está coberto; o problema é o papel.
- **Texto sem escape:** `_table.php` ≈L12 monta `CHtml::link($data->name, ...)` num `type => raw` (o `CHtml::link` não codifica o texto): o nome do plano, digitado pelo professor, chega cru à grade da coordenação (o `DOMPurify` do cliente limpa script, mas o servidor não deve depender disso). Conferir `_table_pendingPlans.php` ≈L12 e as colunas `$data->modalityFk->name`, `$data->disciplineFk->name`, `$data->usersFk->name` (`raw`).

**Quem usa o quê hoje (para o mapa de papéis):** o menu mostra "Plano de Aula" a `ADMIN`, `MANAGER`, `INSTRUCTOR` e `READER` (`_admin_menu.php` ≈L105–115) e a `COORDINATOR` (≈L201–206), mais o menu do superusuário. A tela da lista (`index.php` ≈L41–54) esconde "Criar plano" de coordenador e gerente e esconde "Planos pendentes" do instrutor; `_form.php` ≈L28 deixa o formulário `readonly` para o coordenador e para plano `APROVADO`; os botões de liberar edição (`_table.php` ≈L52–63) só aparecem para quem não é instrutor. O `classdiary` já tem a regra "dono **e** escola" para o plano de curso (`authorizeCoursePlan`, `app/modules/classdiary/controllers/DefaultController.php` ≈L109–125): reaproveite o raciocínio, não o código.

Papéis e usuários de teste: `docs/seed_usuarios_teste.md` (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_coordinator`, `teste_instructor`, `teste_reader`, `teste_guardian`). `manager`, `coordinator` e `instructor` ficam presos a **uma** escola (`users_school`), o que permite testar plano de outra escola.

**Mudar `app/models/CoursePlan.php` está fora** (arquivo com dono). Tudo aqui é no controller e nas views do módulo.

## Objetivo
Cada action do `CourseplanController` exige o papel decidido, age só em plano da escola da sessão (e, para o instrutor, só no próprio), e excluir plano e liberar edição passam a exigir POST com o token de CSRF.

## Passos
1. **Matriz de partida (antes de mexer).** Crie `tests/acceptance/R5CoursePlanAccessSmoke.py` no formato de `tests/acceptance/R0Admin02AccessSmoke.py` (`TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`) e rode-o contra o código atual. Guarde no Handoff a resposta de cada perfil nas 17 actions. O script só envia POST com corpo mínimo e **nunca** chama `deletePlan`, `save`, `validatePlan` ou `enableCoursePlanEdition` com perfil autorizado em plano real: ele cria o próprio plano `ZZ-SMOKE-<data>` pela tela (ou pelo `save`, com o instrutor de teste) e o apaga no fim.
2. **Mapa de papéis** (proposta, a confirmar nas perguntas 1 e 2 do épico; para afrouxar, mude só as listas): `LEITURA = [SUPERUSER, ADMIN, MANAGER, COORDINATOR, INSTRUCTOR, READER]` (index, getCourseClasses, getCourseClassDetail, getDisciplines, getAbilities*, getResources, checkResourceExists, update em GET); `ESCRITA = [SUPERUSER, ADMIN, INSTRUCTOR]` (create, update em POST, save, addResources) e `DELETE = [SUPERUSER, ADMIN, MANAGER, COORDINATOR, INSTRUCTOR]` (deletePlan); `VALIDACAO = [SUPERUSER, ADMIN, MANAGER, COORDINATOR]` (pendingPlans, validatePlan, enableCoursePlanEdition). Reescreva `accessRules()` com uma regra `allow` por grupo (`'users' => ['@']` e `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como nos cards de segurança do R4), terminando no `deny`. **Não** use `Yii::app()->user->checkAccess()` nem o nome de usuário. Confirme no código os nomes reais de `TRole` e do helper de `TagUtils` antes de escrever.
3. **Dono e escola.** Acrescente um carregador (`loadPlanOfSession($id)`, privado) que valida o id (`ctype_digit`, senão 400), busca o plano e responde 404 se não existir **ou for de outra escola** (`school_inep_fk` da sessão, para todos os perfis, inclusive admin e superusuário, como a listagem já faz) e 403 se o perfil for `INSTRUCTOR` e `users_fk` não for o dele. Use-o em `actionUpdate`, `actionSave` (quando há `id`), `actionDeletePlan`, `actionValidatePlan` e `actionEnableCoursePlanEdition` (no lugar de `loadModel`, que passa a delegar a ele). Em `getCourseClasses` e `getCourseClassDetail`, carregue o plano (ou o plano da aula) pelo mesmo carregador, 400 para id ausente ou não numérico e 404 para o resto. **Não** mexa no corpo de `actionSave` além disso: o SQL, o mass assignment e os ids aninhados são do card 02.
4. **POST onde há mudança de estado.** `filters()` passa a `['accessControl', 'postOnly + deletePlan, enableCoursePlanEdition, save']` (`save` só é chamado por `create` e `update`, que já são POST quando gravam, mas a rota direta por GET hoje cria plano vazio e redireciona). `validatePlan` continua aceitando GET para desenhar o formulário; a gravação já é POST: acrescente 400 se `approval_field` vier sem POST (não vem, por `getPost`) e confira no teste.
5. **Botões da grade por POST.** Em `_table.php`, os três botões passam a ser links com a rota em `data-*` e uma classe (`js-courseplan-post`), sem navegar por GET. Em `_initialization.js`, um handler delegado (`$(document).on('click', '.js-courseplan-post', ...)`) monta um `<form method="post">` com o `YII_CSRF_TOKEN` (campo do `meta[name="csrf-token"]`, como em ≈L529–536) e o envia; a grade é recarregada por AJAX, então o handler **não** pode ser registrado dentro de `renderPartial`. Preserve o comportamento atual: sem confirmação nova na exclusão (registre no Handoff; a pergunta 6 do épico decide se entra). Escape o nome do plano em `_table.php` e `_table_pendingPlans.php` (`CHtml::encode` dentro do `CHtml::link`) e confira as colunas `raw`.
6. **Testes** (dois arquivos de texto, no padrão de `ClassroomAccessRulesTest`, **separados de propósito** para os cards de SVC e os de JS e CSS poderem rodar em paralelo sem editar o mesmo arquivo): `CoursePlanAccessRulesTest` lê só o **controller** (nenhuma regra com `'*'`, `deny` final, cada action citada nas regras existe, `postOnly` cobre os nomes certos); `CoursePlanViewsTest` lê só as **views** (os botões de `_table.php` não apontam por GET, o nome do plano sai escapado). Os cards de SVC (02, 03, 08 a 11) editam o primeiro; os de JS e de CSS (13 a 18), o segundo.
7. **Baseline de acesso.** `ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage` remove as rotas de `courseplan/courseplan/*` de `tests/_data/access-baseline.json` (ele nunca acrescenta). As de `courseplan/default/*` ficam para o card 03. **O arquivo é compartilhado com todos os cards de segurança dos outros módulos: rebase antes do PR e não aceite conflito de JSON sem regenerar.**
8. **Catraca.** Se `_initialization.js` mudar as métricas, `composer front:metrics:update -- --module=courseplan` e commite `metrics/baseline/courseplan.json` (a queda ou a alta, com o motivo, no Handoff).

## Fora de escopo
- O SQL concatenado, o mass assignment e os ids aninhados de `actionSave` (card 02) e o `DefaultController` (card 03).
- A regra de negócio de aprovação (`REJEITADO` existe no enum e ninguém usa) e a atomicidade do salvar (cards 08 e 09).
- `app/models/CoursePlan.php` (arquivo com dono): se a pergunta 8 do épico pedir mudar `rules()`, abra card de contrato.
- Mover o JS para `frontend/` (cards 13 a 15) e o CSS (16 a 18). O handler novo de `_initialization.js` nasce no padrão do arquivo e migra junto.
- O estado "ativo" do menu (`strpos($_SERVER['REQUEST_URI'], " ?r=courseplan")` tem um espaço no começo e nunca casa; ≈L67–90 de `_superuser_menu.php`, arquivo de layout com dono): registre como issue, não corrija.

## Critérios de aceite
- [ ] Visitante recebe 302 para o login em todas as 17 actions (hoje: 500, ou executa).
- [ ] Perfil fora do grupo recebe 403; plano de outra escola 404; instrutor em plano de outro professor 403; id não numérico 400.
- [ ] `deletePlan` e `enableCoursePlanEdition` só por POST, e a grade continua funcionando (excluir e liberar edição pela tela).
- [ ] Nenhuma regra `'*'` em `CourseplanController::accessRules()`; `access-baseline.json` perdeu só as rotas de `courseplan/courseplan/*`.
- [ ] A matriz perfil x rota x escola (dono do registro) está no Handoff, com a coluna do instrutor "plano próprio" e "plano de outro professor da mesma escola".

## Como verificar
```bash
composer analyse && composer lint
composer test:integration -- --filter "CoursePlanAccessRules|AccessPolicyCoverage"      # esperado: verde
php scripts/inventory-actions.php --module=courseplan                                   # esperado: nenhuma action do CourseplanController com 'users' => ['*']
curl -i "http://localhost/?r=courseplan/courseplan/validatePlan&id=1"                    # esperado (visitante, sem cookie): 302 para site/login
python tests/acceptance/R5CoursePlanAccessSmoke.py                                       # esperado: 0 falhas (ver o Handoff para a matriz)
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-01 --base=origin/docs/plano-modernizacao
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação. A grade com os botões por POST também é conferida à mão (excluir e liberar edição) e depois pelo card 12.

## Handoff
_Preenchido por quem executar._
