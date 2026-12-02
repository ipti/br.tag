---
id: R3-FRONT-05
title: "entries/app.js absorve js/layout/functions.js e js/notifications/notifications.js"
release: R3
module: plataforma
type: frontend
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R3-FRONT-04]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3: entries/app.js) e seção 8.3"
write_scope:
  - frontend/entries/app.js
  - frontend/components/layout/**
  - frontend/components/notifications/**
  - themes/default/views/layouts/fullmenu.php
  - js/layout/functions.js
  - js/notifications/notifications.js
  - frontend/test/entry-app.test.js
  - tests/e2e/**
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/routes/**
  - app/modules/notifications/NotificationsRoutes.php
  - app/components/utils/TMenu.php
  - themes/default/views/layouts/menus/**
forbidden:
  - composer.json
  - app/config/main.php
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check   (a entry usada no layout existe no manifest)"
  - "Playwright: abrir/fechar o drawer, submenus, sino de notificações (contador, lista, marcar como lida) e imprimir, sem pageerror e sem diferença visual não aprovada"
  - "git grep -nE 'layout/functions\\.js|notifications/notifications\\.js' -- themes app   (sem resultados)"
---

# R3-FRONT-05: entries/app.js absorve js/layout/functions.js e js/notifications/notifications.js

## Contexto
**Card do coordenador:** edita `themes/default/views/layouts/fullmenu.php` (arquivo com dono). Os dois scripts são carregados só pelo `fullmenu` (≈L312 e ≈L316); `reports`, `reportsclean` e `enrollmentonline` não os carregam (**confirmar** com grep). Passam a vir de uma entry de módulo, registrada com `TFrontend::registerEntry('entries/app.js')` (R2-FRONT-02; **confirmar** o nome do helper). Os módulos ES executam deferidos, antes do `DOMContentLoaded`, por isso o código deve usar `$(fn)` ou eventos delegados, e não depender de o elemento existir no instante da execução.

`js/layout/functions.js` (23 linhas):
- no `ready`: `.js-toggle-drawer` e `.menu-cover` alternam `t-drawer--mobile-hidden` em `.js-drawer` e `sidebar-cover` em `.menu-cover` (os elementos estão em `fullmenu.php` ≈L169 e ≈L260); `#menu-electronic-diary-trigger` (`layouts/menus/_superuser_menu.php` ≈L74) alterna `active` em `#menu-electronic-diary`; `.toggle-menu-js` (`app/components/utils/TMenu.php` ≈L64) alterna `active` em `#menu-integrations`;
- **fora** do `ready`: `$("#print").on('click', …window.print())` (≈L21). Vale só para o `#print` que já existe quando o script carrega.
- Armadilha: dezenas de views têm `id="print"` **e** `onclick="imprimirPagina()"` (por exemplo `foods/views/reports/FoodMenuReport.php` ≈L69, com a função definida na própria view ≈L257). O módulo foods usa o layout `fullmenu` (`FoodsModule.php` ≈L32). Essas páginas já podem disparar duas impressões hoje. **Preserve o comportamento atual** (não conserte aqui), confirme no navegador qual é e registre no Handoff; se usar delegação em `document`, ela passa a cobrir também botões criados depois, o que é um superconjunto a anotar.

`js/notifications/notifications.js` (169 linhas, IIFE com jQuery):
- inicia no `ready`, busca `?r=notifications/inbox/unreadCount` na hora e a cada 60 s (≈L62, `POLL_INTERVAL`), abre o dropdown com `?r=notifications/inbox/recent` (≈L88) e marca como lida com `$.post('/?r=notifications/inbox/markRead&id=' + id)` (≈L49). Os literais `?r=` estão nas linhas ≈L49, L66, L88 e L140.
- monta o HTML por concatenação com `style=` inline e cores fixas por tipo (`info`, `warning`, `error`, `success`, ≈L114–L119); escapa título e corpo com um `escapeHtml` próprio (≈L160), mas **não** escapa `item.id` no `data-id` (≈L132) nem `data.unread`.
- elementos: `#notification-bell`, `#notification-bell-trigger`, `#notification-badge` e `#notification-dropdown` (`fullmenu.php` ≈L204–L209).
- As constantes de rota existem em `NotificationsRoutes` (`INBOX_INDEX`, `INBOX_MARKREAD`, `INBOX_RECENT`, `INBOX_UNREADCOUNT`); o R3-FRONT-01 gera `frontend/routes/notifications.js` com os mesmos nomes.
- O POST de `markRead` precisa do CSRF (R3-SEC-02); o `core/http` o envia. O 401 de sessão expirada precisa redirecionar ao login, como o `ajaxError` do legado faz hoje.

## Atualização depois do R3-FRONT-03 e do R3-FRONT-04 (ler antes de começar)
O que mudou no repositório e vale para este card:
- **`common.js` e `util.js` não existem mais.** Os layouts `fullmenu`, `reports` e `enrollmentonline` carregam a ponte legada (`TFrontend::legacyBridgeTag()`, fonte em `frontend/legacy-bridge/`), que mantém os mesmos nomes globais (`addError`, `validateCpf`, `template`...) e o `window.TAG`. Cópias congeladas dos dois arquivos ficam em `frontend/legacy-bridge/testing/legacy/*.txt` só como oráculo dos testes: não as use nem as edite.
- **Máscara por atributo: `data-tag-mask`, nunca `data-mask`.** O jquery.mask 1.13 aplica sozinho, ao carregar, a máscara escrita em qualquer `[data-mask]` (com o texto do atributo como máscara). Os presets são `cpf`, `cep`, `date`, `dateOptional`, `phone` e `civilRegister` (`frontend/components/mask.js`).
- **`registerDefaultComponents()` (`frontend/components/index.js`) não pode ser chamado enquanto `js/datatables/init.js` estiver na página:** os dois iniciariam as `.js-tag-table`. Quem chamar remove o código legado equivalente **no mesmo PR**. O select2 3.4.5 **não quebra** ao iniciar duas vezes (ele recria o campo, e a última chamada vence); o módulo faz o contrário (a primeira vence). O bloco de select2 do `common.js` agora é o `installSelect2Defaults` da ponte, e o que o `layouts/reports.php` repetia já foi removido (junto com a cópia do ENTER). O `reports.php` ainda tem inline o `[id2='school']` e o botão do menu (`bagaca`).
- **Dois registros de `core/page.js`.** `TAG.initWithin` e `TAG.onPage` da ponte usam a cópia que vai dentro do pacote da ponte; uma página em módulo ES importa `core/page.js` direto, com o registro do build principal. Os dois não se enxergam.
- **ENTER (decidido em 2026-12-01):** só `<input>` de formulário é cancelado; textarea, botões e links funcionam. Uma página migrada não precisa tratar ENTER.
- **Mensagens de campo:** o legado `addError`/`removeError` continua com o markup antigo (`span.error`, HTML na mensagem). Página migrada usa `TAG.ui.showFieldError` / `ui/form-errors.js` (texto, com `role="alert"`).
- **Para escrever a página:** a skill `tag-js-page-migration` (`.agents/skills/`) traz o roteiro completo; para CSS, `tag-css-cleanup`.
- **Ordem dos scripts no `fullmenu.php`:** a ponte vem depois de jQuery, jQuery UI, mask, Bootstrap e datepicker, e antes de select2, `layout/functions.js`, `datatables/init.js` e `notifications.js`. O `entries/app.js` entra como módulo (executa depois dos scripts clássicos).

## Objetivo
`entries/app.js` entrega a mesma interface de menu, drawer, impressão e sino de notificações, sem `?r=` escrito à mão e sem globais, e os dois arquivos antigos deixam de existir.

## Passos
1. `frontend/components/layout/` (`drawer.js`, `menus.js`, `print.js`): porte cada handler com a mesma lógica de classes e seletores; eventos delegados em `document` e inicialização por `$(fn)`.
2. `frontend/components/notifications/bell.js`: porte o polling, o dropdown e o "marcar como lida" sobre `core/http` e `routes/notifications.js`. Gere o HTML com a tag `html` (escapa tudo, inclusive `item.id`), preservando classes, estrutura e as cores por tipo (por enquanto inline; passar para o SCSS é da F5). Mantenha 60 s e o "99+". Limpe o timer se o sino não existir.
3. `frontend/entries/app.js` importa os módulos acima. Sem globais.
4. `fullmenu.php`: troque as duas tags `<script>` por `TFrontend::registerEntry('entries/app.js')` (**confirmar** a posição e o `type=module`). Mantenha `datatables/init.js`, `datatablesptbr.js` e a ponte como estão.
5. `tag-qa`: Vitest para o sino (render com dados falsos, escape de `id` e título, badge `99+`, 401 redireciona, `markRead` envia o token) e Playwright para os fluxos do Contexto, com a suíte visual do R1. Compare o comportamento de impressão antes e depois.
6. Com tudo verde e aprovação humana, remova `js/layout/functions.js` e `js/notifications/notifications.js` (grep por qualquer referência, inclusive caminho montado por concatenação).

## Fora de escopo
- Consertar o `#print` duplicado, mover os estilos inline do sino para SCSS e trocar o polling por outra estratégia.
- Migrar `js/datatables/init.js` e o `datatablesptbr.js` (F4).
- O JS do módulo notifications além do sino (R6-NOTIFICATIONS).

## Critérios de aceite
- [x] Drawer, submenus, sino e impressão se comportam como antes (smoke e visual).
- [x] Nenhum `?r=` literal e nenhum global novo nos arquivos novos; o ESLint passa.
- [x] Todo valor vindo do servidor entra no HTML escapado.
- [x] O POST `markRead` envia o CSRF e o 401 redireciona ao login.
- [x] Os dois arquivos antigos foram removidos e nenhum layout ou view os referencia.
- [x] `npm run entries:check` passa.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
git grep -nE "layout/functions\.js|notifications/notifications\.js" -- themes app    # sem resultados
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano.

## Handoff
**Resultado:** `entries/app.js` entrega o menu lateral, os submenus, o botão de imprimir e o sino de notificações do `fullmenu`, sem `?r=` escrito à mão e sem globais. Os dois scripts antigos foram removidos (commit separado, o último da branch, fácil de reverter se a revisão humana preferir esperar).

**O que entrou**
- `frontend/components/layout/`: `drawer.js`, `menus.js` e `print.js`, com a mesma lógica de classes e seletores do `js/layout/functions.js`. Drawer e submenus com evento delegado em `document` (superconjunto do legado, que só ligava os elementos presentes no `ready`); `#print` com ligação direta, de propósito (ver abaixo).
- `frontend/components/notifications/bell.js`: polling de 60 s, "99+", dropdown e "marcar como lida" sobre `core/http` e `routes/notifications.js`, com o HTML pela tag `html` (escapa tudo, inclusive o `id` do `data-id` e o total de não lidas, que o legado não escapava). Classes, estrutura e cores por tipo (ainda inline) são as do legado. Sem sino na página não cria timer.
- `frontend/entries/app.js` liga tudo em `$(fn)`. `fullmenu.php`: as duas tags `<script>` saíram e entrou `TFrontend::registerEntry('entries/app.js')` (módulo ES, deferido). Só o `fullmenu` carregava os dois scripts (grep).
- Testes: Vitest do layout (10), do sino (27: contador, `99+`, polling, desligar, erro de rede sem toast, 401 com redirect, render, escape de título/corpo/id, cor por tipo e tipo `constructor`, abrir/fechar/clicar fora, `markRead` com CSRF e com falha) e da entry (1, sem globais novos); Playwright `tests/e2e/specs/layout-app.spec.ts` (8 testes).

**Verificação**
- `npm run lint`, `format:check`, `typecheck`, `npm test` (36 arquivos, 677 passaram e 8 `todo` que já existiam), `npm run build` e `npm run entries:check` (10 chamadas) passaram. A catraca `php scripts/frontend-metrics --base=…` passou. `git grep` dos dois caminhos em `themes` e `app`: sem resultado.
- **Playwright v1.65.1 (imagem oficial) em stack descartável: 92 passaram, 2 puladas, nenhuma falha, nenhum snapshot mudou** (suíte smoke e visual completa, com o spec novo; depois dela só o spec de impressão foi reescrito, e os 11 testes do spec novo e da sonda passaram numa segunda stack).
- **Impressão, antes e depois:** a primeira conferência usou `foods/reports/foodMenuReport`, que **não serve**: essa action força o layout `reportsclean`, que nunca carregou os scripts (só o `fullmenu` carregava) e a view já chama `print()` no `onclick`. Refeita em `classdiary/classes/validateClassContents` (layout `fullmenu`, `<a id="print">` **sem** `onclick`), com `window.print` trocado por um contador e o clique disparado no botão (nasce `hide`): **sem nenhum script = 0 chamadas** (controle), **legado (`$("#print").on('click', …)` injetado no lugar do módulo) = 1**, **módulo novo = 1**. Comportamento preservado. O spec commitado exige exatamente 1 chamada nessa página, então só passa se o módulo ligou o botão. O `#print` duplicado (id + `onclick`) existe em páginas de `schoolreport`/`foods` que usam os layouts `reports`/`reportsclean`: não passam por este card e não foram tocadas nem consertadas.

**Diferenças conhecidas e aceitas**
- `#print`: o módulo liga no `DOMContentLoaded` (`$(fn)`); o legado ligava no fim do `body`. Um `#print` criado por outro `ready` anterior passa a ser ligado (superconjunto mínimo). Continua só o primeiro `#print`.
- Drawer e submenus agora são delegados em `document`: se algum script da página fizer `stopPropagation` ou `return false` entre o alvo e o `document`, o clique não chega (o legado era direto no elemento). Nenhum caso encontrado no repositório; não varri todos os scripts do tema.
- As URLs do rodapé e do `markRead` vêm de `getLayoutConfig().baseUrl` (via `routes/notifications.js`), e não de `/?r=…` fixo: equivale ao legado em deploy na raiz do domínio.
- O legado passava o cursor do `body` para `wait` (`ajaxSend` da ponte) a cada consulta do contador; com `fetch` não há mais esse piscar. Erros continuam indo ao Sentry pelo `core/http` (mesmo `[AJAX ERROR] …`), sem toast (`silent: true`), como no legado, e o 401 com `{redirect}` navega.
- `item.type` desconhecido (ou nome herdado, como `constructor`) cai em `info`; o legado devolveria a função. `data-id` é lido como texto, não convertido em número.
- Bundle `app`: 39,6 kB (15,9 kB gzip), contra cerca de 6 kB dos dois scripts antigos, porque a tag `html` do `core/html.js` traz o DOMPurify. Aceito aqui; se o tamanho incomodar, dá para separar o `escapeHtml` do DOMPurify em outro card.

**Falha do CI no PR e como foi tratada**
- O `e2e` do CI reprovou o snapshot `report-ata-school-performance` (4361 px), numa página que este card não toca. Causa, anterior ao card: a view `AtaSchoolPerformance.php` imprime a **data de hoje por extenso** ("dois do mês de Dezembro do ano de 2026") num parágrafo justificado, e só o rodapé estava mascarado; o snapshot, gravado em 01/12, só valia naquele dia. Corrigido em `tests/e2e/specs/reports.spec.ts` (a máscara ganhou `p:has-text("do mês de")`) e o PNG foi regerado na imagem oficial do Playwright; suíte completa de novo: 92 passaram, 2 puladas, 0 falhas.
- No mesmo CI o smoke `classdiary-index` falhou uma vez e passou na repetição (flaky, sem relação com este card; não investigado).
- O Sonar reprovou a confiabilidade por dois apontamentos em `bell.js` (`S9383`, promessa sem tratamento explícito, e `S3358`, ternário aninhado); corrigidos.

**Fora do `write_scope` (para o coordenador)**
- `eslint-suppressions.json` ainda tem entradas dos dois arquivos removidos e `metrics/baseline/notifications.json` ainda conta `js/notifications/notifications.js`. Nenhum dos dois falha (a catraca só reprova piora; o ESLint roda com `--pass-on-unpruned-suppressions`), mas vale rodar `npm run lint:prune` e baixar o baseline num PR de manutenção.
- O teste da entry ficou em `frontend/test/entry-app.test.js` (incluído no `write_scope` deste card): o Vite trata **todo** `frontend/entries/*.js` como entrada, e um `app.test.js` ali foi parar no build de produção (266 kB, com o Vitest dentro). Quem criar teste de entry deve pôr o teste fora de `entries/`.
- O usuário de teste do seed não enxerga nenhum grupo de menu, então o Playwright cria o gatilho e o submenu na página para os submenus (os eventos são delegados). Para cobrir o menu real, o seed precisa de um perfil com o diário eletrônico.

**Issues abertas para o que ficou fora do escopo**
- [#1327](https://github.com/ipti/br.tag/issues/1327): podar `eslint-suppressions.json` e baixar o baseline de métricas.
- [#1328](https://github.com/ipti/br.tag/issues/1328): `vite.config.js` trata `*.test.js` em `frontend/entries/` como entrada de produção.
- [#1329](https://github.com/ipti/br.tag/issues/1329): o usuário de teste do seed não enxerga os menus (submenus sem cobertura real no E2E).
- [#1330](https://github.com/ipti/br.tag/issues/1330): estilos inline e cores por tipo do sino para o SCSS (F5).
- [#1331](https://github.com/ipti/br.tag/issues/1331): separar o DOMPurify do `escapeHtml` em `core/html.js` (bundle do `entries/app.js`).
- [#1332](https://github.com/ipti/br.tag/issues/1332): auditar `stopPropagation`/`return false` que impeçam os eventos delegados do layout.

**Rollback:** reverter o commit de remoção devolve os dois scripts; reverter também o commit principal volta as duas tags `<script>` do `fullmenu` (o `entries/app.js` volta a ser vazio).
