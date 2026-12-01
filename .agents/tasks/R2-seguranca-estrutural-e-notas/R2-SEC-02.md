---
id: R2-SEC-02
title: "Criar a AccessPolicy (negar por padrão) em Controller::runActionWithFilters, começando em modo log"
release: R2
module: plataforma
type: seguranca
skill: tag-secure-controller
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R2-SEC-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achado 3) e seção 6 (B2, Negar por padrão)"
write_scope:
  - app/src/Shared/Infrastructure/Yii/AccessPolicy.php
  - app/src/Shared/Infrastructure/Yii/PublicRoutes.php
  - app/src/Shared/Infrastructure/Yii/AccessDecision.php
  - app/src/Shared/Infrastructure/Yii/AccessPolicyMode.php
  - app/config/public-routes/**
  - app/components/Controller.php
  - app/config/main.php
  - tests/Unit/Shared/**
  - tests/Integration/Shared/**
  - tests/_data/access-baseline.json
read_only:
  - app/modules/**/controllers/**
  - app/controllers/**
  - scripts/inventory-actions.php
forbidden:
  - composer.json
  - themes/default/views/layouts/**
  - app/models/**
  - app/modules/**/controllers/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter AccessPolicy"
  - "composer test:integration -- --filter AccessPolicyCoverage"
  - "Com ACCESS_POLICY_MODE=log nenhuma resposta muda; o acesso de visitante a rota fora da lista aparece no log com a categoria security.access"
---

# R2-SEC-02: Criar a AccessPolicy (negar por padrão) em Controller::runActionWithFilters, começando em modo log

## Contexto
Este é um **card do coordenador**: edita `app/components/Controller.php` e `app/config/main.php`, que têm dono.

Fatos verificados no código:
- **Controle de acesso incompleto:** há 69 classes de controller (grep em 2026-11-27) e 43 definem `filters()`. O README do backlog lista 24 controllers sem `accessControl` efetivo (6 definem `accessRules()` sem `filters()`, como o `FoodrequestController` e o `SiteController`, e 18 não definem nada).
- **Gancho único:** `CController::run()` chama `runActionWithFilters($action, $this->filters())` (`vendor/yiisoft/yii/framework/web/CController.php` ≈L265 e L283). Nenhum controller de `app/` sobrescreve esse método (grep). Cinco controllers de módulo sobrescrevem `beforeAction` (dois do enrollmentonline, `macete/TemplatesController` e dois do schoolreport), e esse método roda depois.
- **Ordem:** `Controller::init()` (≈L33–54) roda antes e já devolve 401 JSON para visitante em AJAX (≈L48–53). Os dois controllers do enrollmentonline sobrescrevem `init()` sem `parent::init()` e tratam o 401 em `beforeAction` (`getschools` e `getcities` ficam públicos, ≈L74–81). **Não mude esse 401.**
- **Regras públicas hoje (`'users' => ['*']`):**
  - `EnrollmentonlinestudentidentificationController`: `index`, `view`, `create`, `getCities`, `getSchools`.
  - `EnrollmentonlinepreenrollmenteventonlineController`: `index`, `view`, `getPreEnrollmentStages`.
  - `farmer/DefaultController`: 12 actions, entre elas `activateFarmers` e `toggleFarmerStatus`, que parecem administrativas.
  - `foods/FoodnoticeController`: `index`, `view`, `getTacoFoods`, `getNotice`, `activateNotice`, `toggleNoticeStatus`, `getNoticePdfUrl`, `getShoppingList`.
  - `foods/FoodrequestController` (sem `filters()`): `updateAcceptedFoods` ≈L168 e `updateReceivedFoods` ≈L218 são chamadas servidor a servidor do br-nham, autenticadas por Bearer.
- **Courseplan:** `CourseplanController` libera `'*'` (≈L31–51) para `create`, `update`, `save`, `deletePlan` e outras. Isso **não** é legítimo.
- **Site:** `SiteController` tem `accessRules()` sem `filters()` e expõe `login`, `logout`, `error`, `index` (redireciona o visitante, ≈L45), `captcha`, `page` e `contact`.
- **Log:** a rota de arquivo de `main.php` (≈L15) só captura `application,system.*`; a rota do Sentry (≈L27–31) não filtra categoria e só vale com `!YII_DEBUG`.

## Objetivo
Toda rota passa pela `AccessPolicy`: é pública (está na lista) ou exige login. Em modo `log` ela só registra o que bloquearia.

## Passos
1. Crie `AccessPolicy` com `decide(string $route, bool $isGuest): Decision` (pura, testável) e um carregador `PublicRoutes` que lê `app/config/public-routes/*.php` por glob. Cada arquivo devolve uma lista de rotas `modulo/controller/action`, em minúsculas, aceitando `*` no último segmento.
2. Em `Controller::runActionWithFilters()`: monte a rota com `$this->getUniqueId() . '/' . $action->getId()` em minúsculas (o urlManager não diferencia caixa, ≈L148). Rota pública libera. Visitante em rota não pública: AJAX → 401 JSON, como em `init()`; senão redireciona para `user->loginUrl`. Depois chame `parent::runActionWithFilters()`. Logado passa, e a autorização continua nos filtros dos controllers.
3. `ACCESS_POLICY_MODE=log|enforce` (env, padrão `log`; valor inválido vale `log`). Em `log`, registre `Yii::log(..., CLogger::LEVEL_WARNING, 'security.access')` com rota, método e se é AJAX, uma vez por request, sem dados do usuário. Em `main.php` acrescente `security.*` às categorias da rota de arquivo.
4. Crie a lista inicial, um arquivo por módulo, só com o que o código confirma:
   - `site.php`: `site/login`, `site/logout`, `site/error`, `site/index`, `site/captcha`. Confirme `site/contact` e `site/page` antes de listar.
   - `enrollmentonline.php`: as 8 actions acima. Confirme `enrollmentonline/default/index`.
   - `farmer.php` e `foods.php`: liste só o que as telas públicas do agricultor e do edital realmente chamam (leia as views e o JS). Comente com `// REVISAR:` o que parece administrativo. Inclua as duas actions do br-nham, com a justificativa de que saem da lista quando o R3 migrar a API.
   - **Não** liste as do courseplan: elas aparecerão no log como visitante em rota não pública.
5. Teste `AccessPolicyCoverageTest`: enumere controllers e actions (a saída do `scripts/inventory-actions.php`, criado no R1-AGT-03; se não existir, reflexão sobre `action*` e `actions()`). Cada action precisa estar na lista pública ou protegida (o controller tem `accessControl` em `filters()` e nenhuma regra libera visitante para ela). Os casos atuais ficam em `tests/_data/access-baseline.json`, que **só pode encolher**.
6. Documente no Handoff como ligar o `enforce` (a decisão fica para o R3).

## Fora de escopo
- Ligar o `enforce` e adicionar `filters()` aos 6 controllers (um card cada, depois do período em log).
- Mudar o 401 do `Controller::init()`.
- Corrigir as regras do courseplan e do farmer.
- Autorização por papel.

## Critérios de aceite
- [ ] Em modo `log` o comportamento HTTP não muda para nenhuma rota.
- [ ] Em modo `enforce` (teste), visitante em rota não pública recebe redirecionamento ou 401 JSON, e rota pública passa.
- [ ] Cada acesso de visitante a rota não pública gera um log `security.access` e chega ao Sentry com `!YII_DEBUG`.
- [ ] O teste de cobertura passa, com a baseline versionada.
- [ ] Cada rota da lista pública tem comentário com a justificativa.
- [ ] `Tag\Shared` continua sem `Yii::app()` fora de `Infrastructure/Yii`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter AccessPolicy
composer test:integration -- --filter AccessPolicyCoverage

# visitante em rota que não é pública (modo log: responde como antes)
curl -i "http://localhost/?r=courseplan/courseplan/index"
# esperado: mesma resposta de antes e uma linha security.access em app/runtime/<INSTANCE>/<data>/
ACCESS_POLICY_MODE=enforce   # só em teste: a mesma rota passa a redirecionar para site/login
```
- Confirmar: se as actions públicas em AJAX do farmer funcionam hoje para visitante. O `Controller::init()` devolve 401 para visitante com `X-Requested-With`, então chamadas do jQuery a elas já falham.
- Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff

### Feito
- `AccessPolicy` (`decide(route, isGuest): AccessDecision`, pura), `PublicRoutes` (carrega `app/config/public-routes/*.php` por glob; rota em minúsculas, `*` vale para exatamente um segmento; pasta sem arquivos ou arquivo inválido derruba a carga) e dois enums pequenos: `AccessDecision` (`Allow`, `RequireLogin`) e `AccessPolicyMode` (`Log`, `Enforce`; valor ausente, vazio ou inválido vale `Log`). Tudo em `app/src/Shared/Infrastructure/Yii/`.
- `Controller::runActionWithFilters()`: rota = `getUniqueId() . '/' . action id` em minúsculas. Logado passa direto, sem ler a lista. Visitante em rota pública passa. Visitante em rota fora da lista: em `log` registra `Yii::log(..., LEVEL_WARNING, 'security.access')` uma vez por request (rota, método, AJAX e modo, sem dados do usuário); em `enforce` responde 401 JSON (AJAX, mesma resposta do `init()`) ou chama `user->loginRequired()` (o que o `accessControl` já faz). Lista pública que não carrega (formato inválido, erro de sintaxe, pasta vazia; qualquer `Throwable`): em `log` registra erro e segue, em `enforce` lança. Reproduzido com um arquivo de lista com erro de sintaxe em modo `log`: as respostas do visitante não mudam.
- `main.php`: a rota de arquivo do log ganhou `security.*`.
- Listas iniciais em `app/config/public-routes/`: `site.php` (login, logout, error, index), `enrollmentonline.php` (7 rotas, 3 delas marcadas `REVISAR`), `schoolreport.php` (login e error do portal), `lunch.php` (error), `foods.php` (as 2 do br-nham). Cada rota tem comentário.
- `AccessPolicyCoverageTest` + `tests/_data/access-baseline.json` (302 rotas que um visitante alcança hoje e que não estão na lista; só pode encolher; `ACCESS_BASELINE_UPDATE=1` remove o que foi protegido e recusa crescer). O teste também falha se uma rota pública não existir em nenhum controller e se um controller não estender o `Controller` fora da lista de exceções da baseline.
- Testes novos: 42 unitários (`PublicRoutesTest`, `AccessPolicyTest`, `AccessPolicyModeTest`) e 6 de integração (`AccessPolicyCoverageTest`, que também confere que nenhum controller sobrescreve `run()` ou `runActionWithFilters()`).

### Decisões e desvios do card
- **`write_scope` ampliado** com `AccessDecision.php` e `AccessPolicyMode.php` (uma classe por arquivo; o card só citava `AccessPolicy` e `PublicRoutes`).
- **`site/captcha` fora da lista** (o card manda listar): só a página `site/contact` usa, e `contact` e `site/page` são sobra do esqueleto do Yii que nenhuma tela chama. As três aparecem no log se alguém acessar. O passo 4 do card manda confirmar antes de listar, e não há o que confirmar.
- **Três rotas da matrícula online na lista com `REVISAR` (achado do Guardião):** `studentidentification/index`, `preenrollmenteventonline/index` e `preenrollmenteventonline/view` têm `'users' => ['*']` nas accessRules, mas são telas internas (listam por `user->school` no layout fullmenu, que redireciona o visitante, ou o `beforeAction` do controller redireciona). A tela pública real é `create` mais os AJAX `getCities`, `getSchools` e `getPreEnrollmentStages`. Ficam na lista porque o card manda listar as actions com regra pública; o log mostra se alguém chega nelas e a decisão de tirar é de produto (R3-SEC-01).
- **`enrollmentonline/.../view` fora da lista:** as `accessRules` do `EnrollmentonlinestudentidentificationController` citam `view`, mas o controller não tem `actionView`. O teste de existência achou isso. **`enrollmentonline/default/index` fora da lista:** lista as turmas com a contagem de matrículas, no layout fullmenu; não é tela pública.
- **`farmer.php` não foi criado e `foods/foodnotice/*` não está listada:** o `FarmerModule` e o `FoodsModule` definem o layout fullmenu (que lê `user->loginInfos`), e as chamadas AJAX de visitante já recebem 401 do `Controller::init()`. Não achei tela pública nem chamador **neste repositório**. Isso não prova que não haja consumidor externo: um cliente que não manda `X-Requested-With` (a Cloud Function do br-nham, `curl`) chega nessas actions sem passar pelo 401 do `init()`. **Conciliar com o time do br-nham antes do `enforce` (R3-SEC-01).** Está comentado em `foods.php` ("REVISAR"); o log `security.access` mostra quem chama.
- **Portal dos pais:** o módulo troca o `user` por um `CWebUser` da ilha em `beforeControllerAction`, que roda antes do gancho; "visitante" ali é quem não entrou no portal. `index`, `select`, `grades`, `frequency` e `logout` já redirecionam o visitante ao login dentro da action, e a política faria o mesmo (`loginUrl` da ilha), por isso só `login` e `error` estão listadas.
- **Rotas de erro:** `site/error`, `schoolreport/default/error` e `lunch/default/error` (os `errorAction`) passam pelo gancho e precisam ser públicas, senão o erro de um visitante viraria redirecionamento.
- Controllers que não estendem o `Controller` escapam da política: só o `resultsmanagement/ManagementschoolController` (`extends CController`, ilha depreciada). Está em `controllersOutsideBase` da baseline.

### Como ligar o `enforce` (a decisão é do R3)
1. Defina `ACCESS_POLICY_MODE=enforce` no ambiente do PHP (`docker-compose.yml`, `environment` do serviço `tag`, e o equivalente no deploy). Sem a variável, ou com qualquer outro valor, o modo é `log`.
2. Antes de ligar, olhe o log `security.access` por cerca de 2 semanas (arquivo `app/runtime/<INSTANCE>/<data>/application.log`; no Sentry com `!YII_DEBUG`, porque a rota do Sentry pega todo `warning` sem filtro de categoria) e decida cada rota que aparece: protege, lista como pública ou remove a action.
3. Cada rota que vira pública entra em `app/config/public-routes/<módulo>.php` com comentário; cada controller protegido sai da baseline (`ACCESS_BASELINE_UPDATE=1`).
4. Voltar atrás é trocar a variável para `log` e recriar o container (sem deploy de código). `ACCESS_POLICY_MODE` **ainda não está** no `docker-compose.yml` nem no `.env.example` (arquivos do coordenador, fora do `write_scope` deste card): acrescentar no card que ligar o `enforce` (R3-SEC-01). Verificado: o php-fpm da imagem repassa variáveis de ambiente aos workers (o modo `enforce` entrou em vigor ao iniciar o php-fpm com `-e ACCESS_POLICY_MODE=enforce`).

### Gates
| Comando | Resultado |
|---|---|
| `composer test:unit` (suíte inteira) | 162 testes, ok (1 incompleto que já existia) |
| `composer test:unit -- --filter AccessPolicy` (e `PublicRoutes`) | 42 testes, ok |
| `composer test:integration -- --filter AccessPolicyCoverage` | 6 testes, ok. Mutação: tirar uma rota da baseline reprova o teste (rota nova sem proteção); pôr uma rota já protegida na baseline também reprova (baseline velha) |
| `composer test:integration` (suíte inteira) | 84 testes, ok (5 incompletos que já existiam) |
| `composer lint` | `app/src` ok. Regras legadas ok nos arquivos tocados (`Controller.php`, `main.php`, `public-routes/*`), porque o comando inteiro trava num diretório do gii ilegível neste Windows |
| `composer analyse` | src: sem erros. legacy: 4 erros em arquivos do sedsp, que não toquei, no container local só com os arquivos versionados (o CI é a fonte) |
| Visitante por curl, stack efêmera (MySQL novo semeado, app deste branch) | Modo `log` contra a base: status e redirecionamento idênticos nas 20 rotas testadas; só muda o tamanho das páginas 500 em debug (stack trace com um frame a mais). 8 linhas `security.access` (uma por requisição de visitante a rota fora da lista que chegou ao gancho; as AJAX que o `init()` já barra com 401 não chegam lá), sem dado de usuário. Modo `enforce`: as 6 rotas não públicas de navegação vão ao login (302), as 2 AJAX recebem 401 JSON, e as 12 públicas respondem como na base (login, erro, matrícula online, portal, lunch, br-nham) |
| Playwright smoke + visual, superuser | `log`: 56 passaram, 2 pulados. `enforce`: 56 passaram, 2 pulados, 0 diferença visual. Nenhuma requisição logada gera `security.access` |

### Pendências e issues sugeridas
- `enrollmentonline/enrollmentonlinepreenrollmenteventonline/index` está nas regras públicas e na lista, mas o `beforeAction` do próprio controller redireciona o visitante ao login (na base também). Ou a rota não é pública de fato, ou o `beforeAction` está errado. Decisão de produto.
- `enrollmentonline/enrollmentonlinestudentidentification/index` precisa de `eventId` existente; sem ele dá 500 (na base também). Fora de escopo.
- Visitante em `courseplan/*` e em `enrollmentonline/default/index` recebe 500 hoje (os layouts leem `user->loginInfos`); em `enforce` vira redirecionamento ao login.
- `ManagementschoolController` (resultsmanagement, depreciado) estende `CController`: precisa passar a estender o `Controller` para a política valer. Card sugerido (R7-RESULTSMANAGEMENT ou antes).
- Remover `site/contact`, `site/page` e `site/captcha` (sobra do esqueleto do Yii) quando o log confirmar que ninguém usa.
- Sentry: a entrega do evento `security.access` não foi verificada (sem DSN no ambiente local); a configuração da rota de log do Sentry (`levels error,warning`, sem filtro de categoria, só com `!YII_DEBUG`) foi lida, não executada.

### Riscos
- Em modo `log` (padrão) nada muda para o usuário. O custo é uma linha de log por request de visitante a rota fora da lista. Robôs batendo em `courseplan`, por exemplo, enchem o `application.log`; a rota de arquivo já tem rotação (`maxFileSize`, `maxLogFiles`).
- Ligar o `enforce` sem revisar o log quebra o que ainda é acessado anonimamente (por exemplo, o br-nham se deixar de estar na lista). A lista é validada por teste: uma rota pública que não existe no código reprova o CI.
- Em modo `log`, cada request de visitante a rota fora da lista gera **um evento `warning` no Sentry** (a rota do Sentry pega todo `warning` sem filtro de categoria nem amostragem, só com `!YII_DEBUG`). Robôs podem gastar a cota. Se acontecer, filtrar ou amostrar `security.access` na rota do Sentry (`main.php`, arquivo do coordenador).
- O gancho no `Controller` não tem teste PHP (depende do app web); está coberto por curl e Playwright. A decisão "modo + AJAX + login" poderia ser extraída para `app/src` e testada (sugestão do Guardião, fica para o R3-SEC-01).
- A baseline "só encolhe" é garantida pelo teste nos dois sentidos, mas um PR pode acrescentar à mão uma rota nova no JSON e o teste passa: a revisão do diff de `access-baseline.json` é obrigatória. As actions externas de `actions()` (`site/captcha`, `site/page`) não entram no inventário nem na baseline.
