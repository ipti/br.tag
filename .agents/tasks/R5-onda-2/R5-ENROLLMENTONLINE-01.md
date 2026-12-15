---
id: R5-ENROLLMENTONLINE-01
title: "enrollmentonline (SEC-1): fechar o acesso do controller do aluno (papel, dono do registro, escola e turma) e restaurar o deny final"
release: R5
module: enrollmentonline
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R2-SEC-01, R2-SEC-02, R5-REFINE-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/enrollmentonline/EnrollmentonlineRoutes.php
  - frontend/routes/enrollmentonline.js
  - app/config/public-routes/enrollmentonline.php
  - phpstan/baseline/enrollmentonline.neon
  - tests/_data/access-baseline.json
  - tests/Integration/EnrollmentOnline/Security/StudentIdentificationAccessRulesTest.php
  - tests/acceptance/R5EnrollmentOnlineAccessSmoke.py
read_only:
  - app/components/Controller.php
  - app/components/utils/TagUtils.php
  - app/components/auth/TRole.php
  - app/components/auth/RbacSeeder.php
  - app/components/UserIdentity.php
  - app/src/Shared/Infrastructure/Yii/WebUser.php
  - app/modules/enrollmentonline/repository/EnrollmentonlinestudentidentificationRepository.php
  - app/modules/enrollmentonline/models/**
  - app/modules/enrollmentonline/views/**
  - app/controllers/SiteController.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - scripts/lib/Inventory/AccessRuleEvaluator.php
  - docs/seed_usuarios_teste.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter StudentIdentificationAccessRules"
  - "php scripts/inventory-actions.php --module=enrollmentonline: StudentidentificationController com deny final; nenhuma action 'unknown'"
  - "python tests/acceptance/R5EnrollmentOnlineAccessSmoke.py: visitante só alcança create, getCities e getSchools neste controller; perfil sem papel 403; pedido de outra escola 404; turma de outra escola 4xx; 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-01 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-01: enrollmentonline (SEC-1): fechar o acesso do controller do aluno (papel, dono do registro, escola e turma) e restaurar o deny final

## Contexto
Primeiro card do pacote SEC do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md), para o `EnrollmentonlinestudentidentificationController` (399 linhas, 11 actions). **A lista de rotas públicas e o jQuery do layout já existem** (R2-SEC-02 criou `app/config/public-routes/enrollmentonline.php`; R2-FRONT-04 carregou o jQuery): este card **corrige** a lista e o controller, não a cria. Os cards 01 a 03 e 04 a 06 editam o mesmo controller e a mesma lista em série.

**Pré-condição:** o épico aprovado e as perguntas 1 e 2 do épico lidas (mapa de papéis; actions mortas). Sem decisão, vale o padrão descrito nos passos.

**O que já está fechado (não repetir):** `filters()` tem `accessControl` e `postOnly + delete` (≈L14–20); o `beforeAction` trata o 401 de AJAX para sessão expirada e deixa `getschools`/`getcities` abertos (≈L66–75); a `AccessPolicy` (R2-SEC-02) em modo `log` já separa visitante de logado; o `<meta name="csrf-token">` está no layout próprio (R2-SEC-03).

**O que continua aberto (conferido no código de hoje; os números ≈L do épico estão defasados):**
- **Sem `deny` final.** `accessRules()` (≈L27–50) tem o `deny` **comentado** (≈L45–48). Uma action fora das regras fica liberada: `actionRenderStudentTable` (≈L376) não está em nenhuma regra e o inventário a marca `access: unknown`. O README de 2026-11-27 já dizia "1 sem `accessControl`"; esse 1 é o `DefaultController` (card 03).
- **`update` sem dono (IDOR).** A regra `'users' => ['@']` (≈L36–39) libera `update` para qualquer logado, e `actionUpdate($id)` (≈L164–215) carrega o pedido só por id: qualquer responsável ou funcionário lê e **grava** nome, CPF, endereço, deficiência e telefone de **menor de outra família** (a tela é a de `update.php`, que usa `_form.php`).
- **Confirmar e rejeitar sem perfil e sem escola.** `actionConfirmEnrollment` (≈L142) e `actionRejectEnrollment` (≈L151) aceitam qualquer `enrollmentId` e, na confirmação, um `classroom_fk` do POST, de qualquer usuário logado (instrutor, responsável). O repositório usa `Yii::app()->user->school` para achar a solicitação; quando a escola da sessão não tem solicitação do pedido (caso do responsável, cuja escola é `''`/`null`: `UserIdentity` ≈L36) o código acessa `->status` sobre `null` e responde 500. **Hoje só "não grava" por acidente.** A turma postada **não é conferida** (escola, etapa, vaga): um gerente da escola B que tem solicitação pode matricular o aluno em turma da escola A.
- **`actionIndex($eventId)`** (≈L268) está em `'*'` e na lista pública (marcada `REVISAR`), mas lista pedidos pela escola da sessão (`user->school`) dentro do layout `fullmenu`, que não renderiza para visitante (R2-SEC-02: 500). O épico afirma que um responsável logado "recebe a primeira escola ativa" (`UserIdentity`): **não confirmado**, o código atribui `initialSchool` ou `''`/`null`. Confirme com `teste_guardian` no passo 1.
- **Nomes de action que não existem ou não servem:** `view` está na regra pública e na lista de rotas legítimas, mas não há `actionView` (nem `view.php`); `actionAdmin` (≈L298) e `actionDelete` (≈L256, corpo vazio) só existem para o usuário de nome `admin`; `admin.php` não existe (500). Nenhuma tela as chama (`git grep -nE "enrollmentonlinestudentidentification/(admin|delete|view)" -- app themes frontend js`, a conferir).
- **Tenant:** o controller sobrescreve `init()` sem `parent::init()` (≈L52–64) e por isso **não chama** `WebUser::endForeignSession()` (R2-SEC-01); o `Controller::init()` também devolveria 401 para visitante em AJAX, que quebraria `getCities` e `getSchools`. O correto é chamar só `endForeignSession()` (ver `app/components/Controller.php` ≈L39–44).

Papéis e usuários de teste: `docs/seed_usuarios_teste.md` (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_coordinator`, `teste_instructor`, `teste_reader`, `teste_guardian`, `teste_nutritionist`). `manager` fica preso a **uma** escola (`users_school`), o que permite o teste de pedido de outra escola. O menu "Matrícula Online" (`_admin_menu.php` ≈L53–64) aparece para GUARDIAN, ADMIN, MANAGER e READER, e o botão "Confirmar/Rejeitar" do `_form.php` (≈L12–14 e ≈L580) só para `admin` ou `manager` (por `authManager->checkAccess`).

## Objetivo
Cada action do controller do aluno exige o perfil certo, `update` só abre para o dono (responsável) ou para a escola que recebeu o pedido, confirmar e rejeitar só valem para pedido e turma da escola da sessão, e o `deny` final fecha o que sobrar.

## Passos
1. **Matriz de partida (antes de mexer).** Crie `tests/acceptance/R5EnrollmentOnlineAccessSmoke.py` no formato do `tests/acceptance/R0Admin02AccessSmoke.py` (usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`). Rode contra o código atual e guarde no Handoff a resposta de cada perfil (e do visitante) nas actions do controller: `create`, `getCities`, `getSchools`, `index`, `studentList`, `update`, `confirmEnrollment`, `rejectEnrollment`, `renderStudentTable`, `admin`, `delete`. O script só envia POST com corpo mínimo e **nunca** chama confirmar/rejeitar/update com perfil autorizado contra pedido real. Inclua a leitura de `teste_guardian` em `index&eventId=...` (confirma a afirmação do épico sobre a "primeira escola"). Os cards 02 e 03 acrescentam as outras rotas ao mesmo script.
2. **Mapa de papéis** (proposta, pergunta 1 do épico; para afrouxar mude só as duas listas): `GESTAO_LEITURA = [SUPERUSER, ADMIN, MANAGER, READER]` e `GESTAO_ESCRITA = [SUPERUSER, ADMIN, MANAGER]`; o responsável (`guardian`) só alcança `studentList` e o próprio `update`. Reescreva `accessRules()` com: `allow '*'` apenas `create`, `getCities` e `getSchools`; `allow '@'` com `TagUtils::checkAccess` para `index` e `renderStudentTable` (leitura) e `confirmEnrollment`/`rejectEnrollment` (escrita); `allow '@'` para `studentList` e `update` (a checagem fina é na action, passo 4); `deny` final para todos. **Não** use o usuário de nome `admin`, nem `Yii::app()->user->checkAccess()`.
3. **Limpe os nomes mortos:** tire `view` das regras; remova `actionAdmin` e `actionDelete` (sem view e sem corpo; pergunta 4 do épico: sem decisão, remova, é código sem efeito) e troque `postOnly + delete` por `postOnly + confirmEnrollment, rejectEnrollment, renderStudentTable` (o JS atual já usa POST nas três). Regere as rotas com `composer run routes:generate -- enrollmentonline` (atualiza `EnrollmentonlineRoutes.php` e `frontend/routes/enrollmentonline.js`; não edite os dois à mão). Em `public-routes/enrollmentonline.php` fique, deste controller, só com `create`, `getCities` e `getSchools` (tire `index`) e atualize o cabeçalho do arquivo.
4. **Checagens nas actions (resposta 403 ou 404 sem revelar existência; mensagens no formato JSON `status/message` onde a action já devolve JSON):**
   - `update($id)`: `ctype_digit` (400); carregue o pedido; se o usuário é gestão de escola, exija que **exista solicitação** do pedido para `Yii::app()->user->school` (senão 404); se é `guardian`, exija `user_fk == loginInfos->id` (senão 404); qualquer outro perfil, 403. Não mude o que a tela mostra.
   - `confirmEnrollment`: papel de escrita; `enrollmentId` inteiro (400); pedido com solicitação da escola da sessão (404); `classroom_fk` inteiro, de turma da escola da sessão, da **mesma etapa** do pedido e com vaga (as condições de `findAvailableClassroom`, ≈L217–249; **não** crie classe em `app/src` aqui, o card 11 as move). Falha dá o JSON de erro com 4xx.
   - `rejectEnrollment`: papel de escrita; `enrollmentId` inteiro (400); solicitação da escola da sessão (404).
   - `index($eventId)` e `renderStudentTable`: papel de leitura; `eventId` inteiro (400); `status` de `renderStudentTable` só `1`, `2` ou `3` (constantes de `EnrollmentOnlineEnrollmentSolicitation`; senão 400).
   - **Tenant:** no `init()`, chame `endForeignSession()` quando `Yii::app()->user instanceof WebUser`, sem o 401 do `Controller::init()`.
5. **Teste** `StudentIdentificationAccessRulesTest` (integração, sem HTTP; reaproveite o `AccessRuleEvaluator` de `scripts/lib/Inventory/`): (a) o `deny` final; (b) todo nome de action das regras existe no controller; (c) só `create`, `getCities` e `getSchools` estão em `'*'`; (d) leitura e escrita nos grupos propostos; (e) `postOnly` nos três POST; (f) nenhum `'users' => ['admin']`.
6. **`tests/_data/access-baseline.json`:** rode `ACCESS_BASELINE_UPDATE=1` e confira que só saiu `enrollmentonline/enrollmentonlinestudentidentification/renderstudenttable` (a baseline só pode encolher). **Arquivo compartilhado: rebase antes do PR e serialize** com os demais cards SEC que o editam (02 e 03 deste épico e os de outros módulos).
7. **Baseline do PHPStan:** `composer analyse` e apague de `phpstan/baseline/enrollmentonline.neon` só as entradas que deixaram de existir.

## Fora de escopo
- Mass assignment, validação do formulário público, escape das views, limite de tentativas e vínculo por CPF (cards 04, 05 e 06).
- O controller do evento (02) e o `DefaultController` (03).
- Mover `findAvailableClassroom`, `confirmEnrollment` e `rejectedEnrollment` para `app/src/EnrollmentOnline` (cards 10 a 12) e o formato das respostas.
- Ligar o `enforce` da `AccessPolicy` e do CSRF (R3-SEC-01 e R3-SEC-02; a ligação do `enforce` deve esperar os cards 01 a 03, ver o épico).
- O 4xx não tem tratamento no JS atual (`success` apenas): o card de JS-1 (14) acrescenta o `error`; registre no Handoff.

## Critérios de aceite
- [ ] Visitante só alcança `create`, `getCities` e `getSchools` neste controller; o resto redireciona ao login (302) ou 401 em AJAX.
- [ ] Perfil sem papel em `index`, `renderStudentTable`, `confirmEnrollment` e `rejectEnrollment` recebe 403; `update` de pedido de outra família ou de outra escola responde 404; confirmar com turma de outra escola, de outra etapa ou lotada falha sem gravar.
- [ ] Sem `deny` comentado, sem regra por nome de usuário, sem `view`, `admin` e `delete`.
- [ ] A matriz perfil x rota x escola (superuser, admin, manager da escola A e da B, coordinator, instructor, reader, guardian dono e guardian de outra família, nutritionist, visitante) está no Handoff, antes e depois, e o CSRF dos POST AJAX (`confirmEnrollment`, `rejectEnrollment`, `renderStudentTable`, token no header `X-CSRF-Token`) foi verificado com `CSRF_MODE=enforce` em stack descartável.
- [ ] A pessoa responsável confirmou o mapa de papéis (Handoff).

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter StudentIdentificationAccessRules      # esperado: verde
php scripts/inventory-actions.php --module=enrollmentonline                 # esperado: sem action 'unknown' no controller do aluno
php scripts/generate-routes.php enrollmentonline && git diff --stat -- app/modules/enrollmentonline/EnrollmentonlineRoutes.php frontend/routes/enrollmentonline.js   # esperado: rotas sem view/admin/delete

# stack descartável, sessões de teste_manager (escola A), teste_guardian e visitante:
curl -s -o /dev/null -w "%{http_code}\n" "http://localhost/?r=enrollmentonline/enrollmentonlinestudentidentification/create"                       # visitante: 200
curl -s -o /dev/null -w "%{http_code}\n" "http://localhost/?r=enrollmentonline/enrollmentonlinestudentidentification/update&id=<pedido>"          # visitante: 302
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<guardian de outra família>" "http://localhost/?r=enrollmentonline/enrollmentonlinestudentidentification/update&id=<pedido>"   # esperado: 404
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<manager escola B>" -X POST -d "enrollmentId=<pedido da escola A>&classroom_fk=1" "http://localhost/?r=enrollmentonline/enrollmentonlinestudentidentification/confirmEnrollment"   # esperado: 404
python tests/acceptance/R5EnrollmentOnlineAccessSmoke.py                    # esperado: APROVADO, 0 falhas
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-01 --base=origin/docs/plano-modernizacao
```
Não rode o ramo de gravação com perfil autorizado contra dados reais. Testes de navegador seguem `.agents/rules/e2e-testing.md`; aqui basta o smoke HTTP.

## Handoff
_Preenchido por quem executar._
