---
id: R5-FOODS
title: "foods: levar o restante da alimentação escolar ao critério de módulo pronto"
release: R5
module: foods
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B4, piloto M2M foods) e seção 8.6 (onda 2)"
write_scope:
  - app/modules/foods/**
  - app/src/Foods/**
  - tests/**/Foods/**
  - frontend/pages/foods/**
  - sass/scss/pages/_foods.scss
  - app/config/public-routes/foods.php
  - metrics/baseline/foods.json
  - phpstan/baseline/foods.neon
read_only:
  - app/models/**
  - app/modules/farmer/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse (app/src/Foods no nível máximo, sem baseline)"
  - "scripts/inventory-actions.php foods mostra zero controllers sem accessControl e zero actions críticas com SQL cru ou superglobal"
  - "Golden master de cardápio, aviso e estoque verde, com cobertura de pelo menos 80% no código novo"
  - "Catraca do módulo foods: zero ?r= literais, zero globais novos e Bootstrap 2 em queda"
---

# R5-FOODS: foods: levar o restante da alimentação escolar ao critério de módulo pronto

## Contexto
O `foods` cuida da **alimentação escolar**: alimentos e cardápios (com refeições, públicos e etapas), estoque, **avisos de compra da agricultura familiar** e pedidos aos agricultores, alertas de validade e relatórios. Parte dos dados vai para o Firestore do app de agricultores (br-nham). Não há `docs/modules/foods.md`; a descrição vem do código.

**Este épico exclui o que já saiu no R3:** os services de itens do pedido (R3-FOODS-01 e 02) e a API M2M para o br-nham (R3-API-05), mais a troca do Bearer fixo do `FoodrequestController` (R0-INFRA-01 e R3-SEC-03). Confirmar nesses cards o que ficou pendente antes de quebrar este.

**Inventário do README (2026-11-27):** 7 controllers, 2451 LOC, 62 actions, **4 sem `accessControl`**, 42 superglobais, 16 `createCommand`, 32 JSON, 31 views, 5 `<script>`, 16 `style=`, 5 Bootstrap 2, 13 JS (3300 LOC), 0 CSS, 25 models, 15 services/usecases.

**Controllers (LOC; actions):** `FoodrequestController` (632; 13), `FoodmenuController` (554; 13), `FoodnoticeController` (470; 12), `FoodinventoryController` (409; 15), `FoodalertController` (240; 5), `ReportsController` (78; 2) e `DefaultController` (68; 2).
- **Sem `accessControl`:** `DefaultController`, `FoodmenuController`, `FoodrequestController` e `ReportsController`. O `FoodrequestController` declara `accessRules()` (≈L5–36) mas **não tem `filters()`**, então as regras não são aplicadas; todas as 13 actions (incluindo `create`, `update` e `delete`) ficam abertas a visitantes. O `FoodmenuController` (incluindo `delete`, `viewLunch`, `studentAllergies`) e os dois relatórios também.
- **Regras com `'*'` em controllers que têm filtro:** `FoodnoticeController` libera para visitantes `activateNotice`, `toggleNoticeStatus`, `getNoticePdfUrl` e `getShoppingList` (≈L38–48), duas delas mudam estado. `FoodinventoryController` libera `index` e `view` (≈L48–49).
- **Models duplicados:** `FoodMenu` e `FoodIngredient` existem em `app/models/` (3,7 KB e 4,5 KB) e em `app/modules/foods/models/` (3,5 KB e 4,2 KB), com conteúdo diferente; o que vale depende da ordem de import. Renomear ou unificar (a parte de `app/models/**` vira card de contrato).
- **Firestore:** `services/FireBaseService.php` (≈9 KB) usa o projeto `br-nham-agrigultor` fixo no código (≈L21) e lê `PWD_FIREBASE` e `TOKEN_FIREBASE` do ambiente. É chamado por 7 usecases (`CreateFarmerRegister`, `CreateFoodRequest`, `CreateNotice`, `DeleteFarmerRegister`, `GetFarmerRegister`, `UpdateFarmerRegister` e `UpdateFoodNotice`).
- **Service grande:** `services/FoodMenuService.php` (≈20 KB).

**JS** (`app/modules/foods/resources/`, 13 arquivos, 34 `?r=` literais): `menuComponents.js` (**739**), `inventory/_initialization.js` (431), `_initialization.js` (357), `inventory/functions.js` (351), `request/_initialization.js` (303), `components.js` (286), `notice/functions.js` (244), `functions.js` (214), `mealsOfWeek/_initialization.js` (163), `request/functions.js` (102), `notice/_initialization.js` (82), `notice/activateNotice.js` (17) e `notice/validations.js` (11).
- **Caminhos com barra invertida:** `foodinventory/_form.php` (≈L10–11), `foodrequest/_form.php` (≈L9–10) e `foodrequest/index.php` (≈L13–14) registram `'app\modules\foods\resources\...'`, e `foodnotice/_form.php` (≈L8–10) usa `'\notice\functions.js'`. Em URL funcionam por conversão do navegador, mas dependem de o diretório estar exposto e são frágeis. **Confirmar em produção.**
**CSS:** nenhum arquivo. `<style>` em `default/_form.php`, `foodmenu/_form.php`, `foodnotice/_form.php` e nos dois relatórios (que registram `sass/css/main.css`). `style=`: `foodnotice/activateNotice.php` e `foodmenu/viewlunch.php` (4 cada), `foodmenu/_form.php` e `foodinventory/_form.php` (3 cada).

## Objetivo
Todo o `foods` exige login e perfil, o cardápio, o aviso e o estoque têm regra testada em `app/src/Foods/`, sem models duplicados, e as páginas passam para `frontend/pages/foods/`.

## Passos
1. O card de refinamento ([R5-REFINE-01](R5-REFINE-01.md)) quebra este épico em cards executáveis. Os pacotes abaixo são a ordem e os alvos. O SEC vai **primeiro**, um card por controller.
2. **SEC (acesso, SQL e CSRF)**
   - [ ] Dar `filters()` com `accessControl` aos quatro controllers sem ele (começar pelo `FoodrequestController`) e trocar o `'*'` das actions de escrita por `'@'` mais perfil (`nutritionist`, `admin`, `foodServiceWorker`, a definir com uma pessoa). Não deixar de fora as rotas que o br-nham chama (R3-API-05 define o que fica público ou por Bearer).
   - [ ] `activateNotice` e `toggleNoticeStatus` com perfil e `postOnly`; `delete` do cardápio com `postOnly`.
   - [ ] Conferir o bind nos 16 `createCommand` e pôr CSRF nos formulários de cardápio, aviso, estoque e pedido.
3. **GM (fluxos a caracterizar antes de mexer)**
   - [ ] Criar e editar cardápio com refeições, componentes, públicos e etapas (`FoodMenuService`).
   - [ ] Criar aviso, ativar e desativar; gerar lista de compras e os dois relatórios.
   - [ ] Entradas e saídas de estoque; alertas de validade. Firestore com dublê (sem chamar o serviço real).
4. **SVC (contexto `app/src/Foods`)**
   - [ ] Quebrar o `FoodMenuService` em services por caso de uso (criar, atualizar, listar, refeições da semana).
   - [ ] Services de aviso e de estoque; `FireBaseService` como porta em `Application` e adaptador em `Infrastructure`.
   - [ ] Resolver `FoodMenu` e `FoodIngredient` duplicados.
5. **API:** o M2M já saiu no R3. Se o app de agricultores precisar de mais endpoints, abrir card próprio.
6. **JS (`frontend/pages/foods/`)**
   - [ ] `menuComponents.js` (739), cardápio (`_initialization.js` e `functions.js`), estoque, aviso, pedido e `mealsOfWeek`; trocar os 34 `?r=` pelo `url()` gerado e os caminhos com barra invertida por `registerEntry`.
7. **CSS (`sass/scss/pages/_foods.scss`)**
   - [ ] Mover os 5 blocos `<style>` e os 16 `style=`; trocar as 5 de Bootstrap 2.

## Fora de escopo
- Os services de itens do pedido e a API M2M do R3, e o Bearer fixo do `FoodrequestController`.
- Mudar o cadastro de agricultores do módulo `farmer` (R6-FARMER) e a estrutura do Firestore.
- Mudar regras de cardápio, per capita ou lista de compras.
- Editar models de `app/models/**` (arquivos com dono).

## Critérios de aceite
- [ ] **SEC:** nenhum controller sem `accessControl`; toda action está protegida ou listada em `app/config/public-routes/foods.php`; o SQL usa bind; os formulários enviam CSRF.
- [ ] **GM:** cardápio, aviso, estoque e relatórios têm golden master ou teste de caracterização.
- [ ] **SVC:** as actions críticas são magras; o Firestore fica atrás de uma porta; `FoodMenu` e `FoodIngredient` existem uma única vez; regras com 80% de cobertura.
- [ ] **JS:** páginas em `frontend/pages/foods/`; zero `?r=` literais e zero globais novos na catraca.
- [ ] **CSS:** `_foods.scss`, zero blocos `<style>` nas views e Bootstrap 2 em queda.

## Como verificar
```bash
# visitante, sem cookie: nenhuma action de escrita pode executar
curl -i -X POST "http://localhost/?r=foods/foodnotice/toggleNoticeStatus" -d "id=1"       # esperado: 302 para site/login

php scripts/inventory-actions.php foods
composer analyse && composer lint && composer test:unit -- --filter Foods   # nome do script: confirmar no R1-TEST-01
git grep -n "^class FoodMenu\b\|^class FoodIngredient\b" -- app    # esperado: uma ocorrência de cada
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Refinamento (R5-REFINE-01, 2026-12-15)
Base: `php scripts/inventory-actions.php --module=foods` (2026-12-15), leitura dos 7 controllers, do `FoodMenuService`, do `FireBaseService`, das views, dos 13 arquivos de JS, da catraca (`metrics/baseline/foods.json`), da baseline de acesso (`tests/_data/access-baseline.json`) e dos Handoffs dos cards R3 e R0 citados. O épico fica em `rascunho` até a pessoa aprovar a quebra; os 30 filhos nascem `pronto`, de `R5-FOODS-01` a `R5-FOODS-30`. **Nenhum filho precisa de card de contrato** (seção 5).

### 1. Divergências do README e do "Contexto" × código de hoje

**Números do inventário** (README de 2026-11-27 × JSON de hoje):
- 62 actions → **60**; LOC 2451 → **2291**; sem `accessControl`: 4 (igual: `Default`, `Foodmenu`, `Foodrequest`, `Reports`); `actionsWithDynamicSql` **0**.
- `FoodrequestController`: 632 linhas e 13 actions → **449 e 11**. O R3-FOODS-02 extraiu os itens aceitos e recebidos e o R3-API-06 removeu `updateAcceptedFoods` e `updateReceivedFoods`. O Bearer de saída para o br-nham já vem do ambiente (`FOODS_API_TOKEN_OUT`, R0-INFRA-01). Os demais: `Foodmenu` 554 (13 actions), `FoodNotice` 495 (12), `Foodinventory` 403 (15), `Foodalert` 240 (5), `Reports` 82 (2), `Default` 68 (2).
- **As 37 "rotas públicas" são todas falso positivo ou falha; nenhuma é pública legítima.** O inventário marca `public` por **ausência** de regra ou `'*'`; `app/config/public-routes/foods.php` já é `return []` e `csrf-exempt.php` está vazio. Rotas de servidor a servidor saíram na API v1.
- **As 12 actions com SQL cru usam `bindParam`/`params`** (`actionsWithDynamicSql` 0): não há SQL injection a corrigir; o trabalho de SQL é só **tirar das controllers** (cards 15 e 18).
- Catraca (`metrics/baseline/foods.json`): `inline_style` 21, `bs2_row_fluid` 3, `bs2_span` 2, `bs2_widget` 4, `inline_handler` 3, `inline_script` 6, `jquery_legacy` 26, `js_toplevel` 83, `register_script_file` 17, `route_literal` 34.

**O que o README e o "Contexto" não diziam (achados da leitura):**
- **Credencial no código.** `FireBaseService.php` (≈L24) faz `signInEmailPassword('<e-mail literal>', '<senha literal>')` com valores literais, e o id do projeto Firebase também é literal; repositório público. O "Contexto" só citava `PWD_FIREBASE`/`TOKEN_FIREBASE`; o `TOKEN_FIREBASE` só entra na URL das imagens (≈L216). O login roda a cada `new FireBaseService()`. Vira o **card 01**, com passo humano (trocar a senha no Firebase).
- **Escrita e dado de aluno abertos.** `FoodmenuController` não tem `filters()` nem `accessRules()`: `create`, `update` e `delete` aceitam visitante; `studentAllergies` e `viewLunch` mostram alergias de alunos. O `DefaultController::create` é uma escrita aberta duplicada.
- **`FoodrequestController` ainda sem filtro**; o R3-SEC-03 (`pronto`, **não executado**) trata o mesmo arquivo e `public-routes/foods.php` com a premissa antiga: conflito de escopo (pergunta 10).
- **IDOR no estoque.** `saveStockSpent`, `saveStockReceived`, `updateFoodInventoryStatus` e `deleteStockSpent` buscam o lote por id **sem checar a escola**; `create`/`update`/`index` atribuem `$_POST['FoodInventory']` em massa (o `school_fk` é atribuível). A regra cita `checkFoodInventorySpent`, que não existe.
- **`'*'` em 8 actions do edital** (`index`, `view`, `getTacoFoods`, `getNotice`, `activateNotice`, `toggleNoticeStatus`, `getNoticePdfUrl`, `getShoppingList`); `delete` e `admin` usam `'users' => ['admin']` (nome de usuário, não papel).
- **Upload do PDF do edital sem validação** de tipo e tamanho; `fetchPdfUrl` só captura `RequestException` (conferir no Guzzle do `composer.lock` se a falha de conexão sobe como 500).
- **XSS:** `functions.js` do estoque monta HTML com `${food.supplier}` (texto livre); `activateNotice.php` (≈L54) e os flashes de `foodmenu/index.php` e `foodalert/index.php` saem sem escape.
- **Papéis:** o menu da Merenda aparece para ADMIN, MANAGER, READER, NUTRITIONIST e FOOD_SERVICE_WORKER, mas a tarefa `TASK_FOODS_MENU_MANAGE` só é concedida a ADMIN e NUTRITIONIST (`RbacSeeder`). O `FoodalertController` confere papel dentro das actions com `authManager->checkAccess` (o plano manda `TagUtils::checkAccess`). A tela desabilita o botão de status do estoque para o nutricionista só no navegador.
- **Código morto (sem chamador e/ou sem view):** `foodrequest/{update, admin, delete, getFarmerRegister, getFoodNotice}` (`update.php` e `admin.php` não existem: 500; a tela usa `farmer/default/getFoodNotice`); `foodinventory/{view, create, update, delete, admin, saveStockReceived, deleteStockSpent}`; `foodnotice/{view, admin}`; `foodmenu/admin`. `foodmenu/{getTacoFoods, getMealType, getFoodMeasurement}` são `action*` chamadas como método. **`DefaultController` inteiro** (cópia antiga de `Foodmenu::create`; nada o referencia). `resources/components.js` não é registrado por nenhuma view.
- **Models duplicados:** vale o de `app/models/` (o `imports.php` carrega `application.models.*` antes) e a cópia de `app/modules/foods/models/` é a **velha** (sem `include_saturday`, `portion`, `measurement_for_unit`). Resolve-se **apagando as cópias do módulo** (card 12): nenhum arquivo com dono é tocado. `FarmerRegister.php` e `FoodNotice.php` (models do módulo) começam com linha em branco antes do `<?php`.
- **Efeitos globais no `FoodMenuService`:** `date_default_timezone_set('America/Bahia')` e soma dos alunos do Integral em toda refeição; ficam como divergência aceita do golden master (card 08).
- **JS:** `foodinventory/_form.php`, `foodrequest/_form.php`, `foodrequest/index.php` e `foodnotice/_form.php` registram scripts com barra invertida (como o épico diz); `request/_initialization.js` chama `?r=farmer/default/getFoodNotice` (rota de **outro módulo**). A contagem do épico (13 arquivos de JS) confere.
- **E2E:** hoje só existe `tests/e2e/specs/foods.spec.ts` (uma página, sem fluxo).
- **Testes de acesso:** os 37 caminhos estão em `tests/_data/access-baseline.json`, que só pode encolher e é compartilhado com todos os módulos: cada card SEC o encolhe.

**O que o R3, o R2 e o R0 já fizeram (descontado):**
| Card | Status | O que cobre | O que sobrou |
|---|---|---|---|
| R0-INFRA-01 | concluido | tokens do br-nham no ambiente | a credencial do **Firestore** (card 01) |
| R3-FOODS-01 | concluido | golden master dos itens aceitos e recebidos | os demais fluxos (cards 07 a 11) |
| R3-FOODS-02 | concluido | `RegisterAcceptedItemService`, `RegisterReceivedItemService`, repositórios | o resto do `FoodrequestController` (card 17) |
| R3-FOODS-03 | concluido | decisões de produto dos defeitos dos itens | nada |
| R3-FOODS-04 | **rascunho** | índice único do aceite (migration) | pendente, fora deste épico (pergunta 11); nenhum filho depende dele |
| R3-API-05, R3-API-06 | concluido | endpoints M2M v1 e remoção das actions antigas | nada |
| R3-SEC-03 | **pronto (não executado)** | `filters()` em controllers do foods, incluindo o `FoodrequestController` | cruza o escopo do card 02 (`depends_on`) |

### 2. Cards filhos
| ID | Pacote | Título curto | Depende de | Status | human_review |
|---|---|---|---|---|---|
| [R5-FOODS-01](R5-FOODS-01.md) | SEC-1 | Firestore: sem login fixo no código (e-mail e senha no ambiente) | R0-INFRA-01, R5-REFINE-01 | pronto | obrigatoria |
| [R5-FOODS-02](R5-FOODS-02.md) | SEC-2 | FoodrequestController: accessControl, papéis, validação do `create` | R3-SEC-03, R5-REFINE-01 | pronto | obrigatoria |
| [R5-FOODS-03](R5-FOODS-03.md) | SEC-3 | FoodmenuController: accessControl, papéis, `delete` por POST, alergias protegidas | 02 | pronto | obrigatoria |
| [R5-FOODS-04](R5-FOODS-04.md) | SEC-4 | FoodNoticeController: papéis, ativar por POST, upload do PDF validado, escape | 03 | pronto | obrigatoria |
| [R5-FOODS-05](R5-FOODS-05.md) | SEC-5 | FoodinventoryController: papéis, estoque só da escola da sessão (IDOR) | 04 | pronto | obrigatoria |
| [R5-FOODS-06](R5-FOODS-06.md) | SEC-6 | Foodalert, Reports e Default: papéis por `TagUtils`, Default fechado | 05 | pronto | obrigatoria |
| [R5-FOODS-07](R5-FOODS-07.md) | GM-1 | Golden master de criar, editar e excluir cardápio (base de teste do módulo) | 03 | pronto | recomendada |
| [R5-FOODS-08](R5-FOODS-08.md) | GM-2 | Golden master das consultas (alunos por turno, alergias, semana, lista de compras) | 07, 03 | pronto | recomendada |
| [R5-FOODS-09](R5-FOODS-09.md) | GM-3 | Golden master do edital (br-nham e Firestore em dublê) | 07, 04 | pronto | recomendada |
| [R5-FOODS-10](R5-FOODS-10.md) | GM-4 | Golden master do pedido (criar com Firestore em dublê e consultas) | 07, 02, 01 | pronto | recomendada |
| [R5-FOODS-11](R5-FOODS-11.md) | GM-5 | Golden master do estoque e dos alertas de validade | 07, 06 | pronto | recomendada |
| [R5-FOODS-12](R5-FOODS-12.md) | SVC-1 | Unificar `FoodMenu`/`FoodIngredient`, linhas em branco dos models, remover `DefaultController` | 06, 07 | pronto | obrigatoria |
| [R5-FOODS-13](R5-FOODS-13.md) | SVC-2 | Firestore como porta (Application) e adaptador (Infrastructure) | 01, 12 | pronto | obrigatoria |
| [R5-FOODS-14](R5-FOODS-14.md) | SVC-3 | Services de criar, editar e excluir cardápio | 13, 07 | pronto | recomendada |
| [R5-FOODS-15](R5-FOODS-15.md) | SVC-4 | Consultas do cardápio, lista de compras e relatórios (fim do `FoodMenuService`) | 14, 08 | pronto | recomendada |
| [R5-FOODS-16](R5-FOODS-16.md) | SVC-5 | Services do edital e porta do br-nham | 15, 13, 09 | pronto | recomendada |
| [R5-FOODS-17](R5-FOODS-17.md) | SVC-6 | `CreateFoodRequestService` e consultas do pedido | 16, 13, 10 | pronto | obrigatoria |
| [R5-FOODS-18](R5-FOODS-18.md) | SVC-7 | Services de estoque e de alertas de validade | 17, 11 | pronto | recomendada |
| [R5-FOODS-19](R5-FOODS-19.md) | E2E-1 | Fluxos do cardápio, almoço, relatórios e alertas, e baseline visual | 06 | pronto | recomendada |
| [R5-FOODS-20](R5-FOODS-20.md) | E2E-2 | Fluxos do estoque, edital e pedido (sem enviar ao Firestore), e baseline visual | 19, 06 | pronto | recomendada |
| [R5-FOODS-21](R5-FOODS-21.md) | JS-1 | Formulário do cardápio, parte 1 (`menu-form`) | 20, 18, 12, R3-MACETE-01 | pronto | recomendada |
| [R5-FOODS-22](R5-FOODS-22.md) | JS-2 | Componentes do cardápio (`menuComponents.js`); apaga o JS legado do cardápio | 21 | pronto | recomendada |
| [R5-FOODS-23](R5-FOODS-23.md) | JS-3 | Estoque (`inventory`), com escape do HTML montado | 22, 20, 18 | pronto | recomendada |
| [R5-FOODS-24](R5-FOODS-24.md) | JS-4 | Edital: formulário e ativar (`notice-form`, `notice-activate`) | 23, 20, 16 | pronto | recomendada |
| [R5-FOODS-25](R5-FOODS-25.md) | JS-5 | Pedidos (`request`) | 24, 20, 17 | pronto | recomendada |
| [R5-FOODS-26](R5-FOODS-26.md) | JS-6 | Almoço da semana, relatórios e alerta; fecha `resources/` e a publicação do `FoodsModule` | 25, 19, 15 | pronto | recomendada |
| [R5-FOODS-27](R5-FOODS-27.md) | CSS-1 | Cardápio: lista, formulário, almoço e alergias | 26, 15 | pronto | recomendada |
| [R5-FOODS-28](R5-FOODS-28.md) | CSS-2 | Edital e pedido | 27, 24, 25 | pronto | recomendada |
| [R5-FOODS-29](R5-FOODS-29.md) | CSS-3 | Estoque e alertas | 28, 23, 18 | pronto | recomendada |
| [R5-FOODS-30](R5-FOODS-30.md) | CSS-4 | Relatórios (impressão) | 29, 26 | pronto | recomendada |

Pacote API: **nenhum** (a API M2M já saiu em R3-API-05 e R3-API-06). Todos os filhos nascem `pronto`; as perguntas da seção 4 **não** bloqueiam a partida, porque cada card diz o que fazer sem decisão (preservar o comportamento e fechar o que é morto). `human_review: obrigatoria` nos cards de segurança (01 a 06), no 12 (apaga arquivos), no 13 e no 17 (integração externa). O foods **não toca notas, frequência nem matrícula**.

### 3. Ordem e paralelismo
- **Cadeia SEC em série (02 → 03 → 04 → 05 → 06):** todos acrescentam ao `FoodsAccessRulesTest`, ao smoke de acesso, a `tests/_data/access-baseline.json` (compartilhado) e a `phpstan/baseline/foods.neon`. O **02 espera o R3-SEC-03**. O **01 é independente** e roda em paralelo com a cadeia; é o mais urgente e o único com passo fora do repositório.
- **Golden masters:** o **07** abre a base (caso de teste e builder) e depende do 03; **08, 09, 10 e 11 rodam em paralelo** depois dele e do SEC do controller que cada um cobre. Só tocam `tests/`.
- **SVC em série (12 → 13 → 14 → 15 → 16 → 17 → 18):** dividem controllers, `phpstan/baseline/foods.neon` e `app/src/Foods`. Se o **R3-FOODS-04** (ainda `rascunho`, edita as pastas planas de `app/src/Foods`) mergear no meio, rebase.
- **E2E (19 → 20):** só tocam `tests/e2e/**` (seed e snapshots compartilhados: **rebase antes do PR**); dependem do 06 e correm em paralelo com GM e SVC.
- **JS (21 → 26) e CSS (27 → 30):** uma cadeia só, porque dividem views, `metrics/baseline/foods.json`, `eslint-suppressions.json`, `frontend/types/plugins.d.ts` e `_foods.scss`. O 21 espera o 18 e o 20; o 27 espera o 26.
- **Arquivos compartilhados com outros épicos** (rebase antes do PR e serialização na consolidação): `tests/_data/access-baseline.json`, `eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`, `.env.example` e `docker-compose*.yml`.
- **Raízes:** 01 e 02 (com `R5-REFINE-01` como pré-condição de ambos, direta ou transitiva).

### 4. Perguntas para a pessoa que aprova
1. **Papéis.** Proposta: leitura = superuser, admin, manager, reader, nutritionist, foodServiceWorker; escrita de cardápio, edital e pedido = superuser, admin, nutritionist; escrita de estoque e alertas = superuser, admin, manager, nutritionist, foodServiceWorker. `manager` e `foodServiceWorker` perdem a escrita de cardápio (hoje qualquer um consegue). Usar `TagUtils::checkAccess` (proposta) ou as funcionalidades `FEAT_FOODS_*`?
2. **Escola dona do registro.** Cardápio, edital e pedido são da rede; só estoque e alertas têm escola (outra escola: 404, proposta). Um `manager` vê todos os pedidos (como hoje) ou só os da escola dele? Sem decisão: todos.
3. **Remover código morto** (lista da seção 1)? Encolhe os cards 15 a 18. Sem decisão: ficam fechados por `deny`, não apagados.
4. **`DefaultController` e `views/default/`:** remover (card 12)? Sem aprovação, fica fechado (card 06).
5. **Firestore.** (a) Quem troca a senha do usuário do Firebase (está no histórico público; a decisão anterior foi manter o histórico)? (b) Confirma os nomes `FIREBASE_AUTH_EMAIL`, `FIREBASE_AUTH_PASSWORD` e `FIREBASE_PROJECT_ID`? (c) O `farmer` (R6-FARMER) usa o mesmo `FireBaseService`: manter as fachadas dos usecases com a assinatura de hoje?
6. **Criar pedido sem transação** entre a gravação local e o Firestore: aprova transação mais compensação? Sem decisão: preservar (divergência aceita no golden master do card 10).
7. **Upload do edital:** só PDF e até 10 MB (proposta do card 04)? Qual o limite real do br-nham?
8. **Defeitos preservados pelos golden masters** (issue sugerida em cada card): `saveStockSpent` grava sempre `Emfalta`, aceita saldo negativo; data inválida vira `1970-01-01`; `delete` de cardápio não apaga as etapas; Integral somado em toda refeição; `date_default_timezone_set` global. Corrigir algum aqui? Sem decisão: preservar.
9. **Nutricionista no estoque:** alinhar o servidor à tela (só leitura) ou liberar na tela? Proposta dos cards: servidor como hoje (escrita liberada).
10. **R3-SEC-03 e o `FoodrequestController`:** retirar o controller e `public-routes/foods.php` do escopo do R3-SEC-03 (o card 02 faz por papel) ou executar o R3-SEC-03 antes e rebasar? O `depends_on` do 02 assume a segunda opção.
11. **R3-FOODS-04** (índice único do aceite, `rascunho`): aprovar e executar à parte ou fundir ao card 17? Nenhum filho depende dele.
12. **E2E sem envio de pedido ao Firestore:** a cobertura do envio fica no golden master do card 10. Aceito?
13. **Apagar os JS legados** (`resources/*`) é passo com aprovação humana nos cards 22 a 26: por card ou só no último?

### 5. Dependências com outros épicos e cards de contrato (a ligar na consolidação)
- **Cards de contrato: nenhum.** O conflito com `app/models/**` (models duplicados) se resolve dentro do módulo, apagando as cópias de `app/modules/foods/models/` (card 12). Nenhum filho edita `composer.json`, `app/config/main.php`, layouts, `sass/scss/main.scss` nem `.github/workflows`.
- **R5-GRADES, R5-INSTRUCTOR (R5-API-01 e R5-API-02), R5-TIMESHEET:** nenhuma dependência. O foods não toca notas, frequência, matrícula nem `Schedule`; só **lê** `student_enrollment`, `classroom` e `student_food_allergy`. Se o R5-TIMESHEET renomear colunas da turma, os SQL do `viewLunch` e da lista de compras entram na revisão dele.
- **R6-FARMER:** `FireBaseService`, os usecases, o model `FoodNotice` e a rota `farmer/default/getFoodNotice` são compartilhados. Os cards 01, 13 e 25 mantêm a interface pública e **não tocam `app/modules/farmer/**`**. A ligar na consolidação.
- **R4-STUDENT:** `studentAllergies` e `viewLunch` leem `student_food_allergy`; o golden master 08 depende do schema desse momento. A ligar na consolidação.

## Handoff
_Preenchido por quem executar._
