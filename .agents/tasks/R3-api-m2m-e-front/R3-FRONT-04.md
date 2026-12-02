---
id: R3-FRONT-04
title: "Ponte legada: script clássico que substitui common.js e util.js em todos os layouts"
release: R3
module: plataforma
type: frontend
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R3-FRONT-01, R3-FRONT-02, R3-FRONT-03]
size: M
risk: alto
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3: ponte legada), seção 13 (riscos) e seção 16 (pergunta 6: ENTER)"
write_scope:
  - frontend/legacy-bridge/**
  - vite.bridge.config.js
  - themes/default/views/layouts/fullmenu.php
  - themes/default/views/layouts/reports.php
  - app/modules/enrollmentonline/layouts/enrollmentonline.php
  - package.json
  - package-lock.json
  - docs/arquitetura/csrf-inventario.md
  - tests/e2e/**
  # Passo 7 (apagar common.js e util.js, aprovado pelo usuário em 2026-12-01) e o que ele arrasta:
  - themes/default/js/common.js
  - themes/default/js/util.js
  - frontend/validators/testing/legacy-util.js
  - frontend/components/select2.test.js
  - eslint.config.js
  - eslint-suppressions.json
  - metrics/baseline/plataforma.json
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/validators/**
  - frontend/components/**
forbidden:
  - composer.json
  - app/config/main.php
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "Vitest: a superfície global da ponte contém todos os nomes que common.js e util.js definem, com o mesmo typeof"
  - "Playwright: smoke das páginas dos layouts fullmenu, reports e enrollmentonline sem pageerror nem console.error, e visual sem diferença não aprovada"
  - "git grep -n \"js/common.js\\|js/util.js\" -- themes app   (sem resultados nos layouts)"
---

# R3-FRONT-04: Ponte legada: script clássico que substitui common.js e util.js em todos os layouts

## Contexto
**Card do coordenador:** edita layouts de `themes/default/views/layouts/` (arquivos com dono) e o do enrollmentonline.

`themes/default/js/common.js` (271 linhas) e `util.js` (546 linhas) são scripts clássicos carregados em `fullmenu.php` (≈L303 e ≈L304), `reports.php` (≈L68 e ≈L70) e `app/modules/enrollmentonline/layouts/enrollmentonline.php` (≈L53 e ≈L54). `reportsclean`, `login` e `resultsmanagement` não os carregam (**confirmar** com grep). A ponte é **um script clássico (IIFE)**, gerado por `vite.bridge.config.js` à parte do build de módulos, que entra na mesma posição, depois de jQuery, jQuery UI, mask, bootstrap e select2. O jQuery fica externo (`window.jQuery`). Não repita o erro de 2024: nada de empacotar jQuery e plugins num bundle ES único.

Comportamento verificado que a ponte herda (cada item é decisão registrada no Handoff):
- **Globais de `util.js`:** todas as funções de nível raiz (`rule`, `validate*`, `addError`/`removeError`, `addWarning`, `errorMessage`, `addRequired`, `pad`, `isset`, `decodeHtml`, `initDateFieldMaskAndValidation`, as de AJAX etc.), os objetos `dateRules`/`stringRules`/`numberRules` e `buscar`. De `common.js`: `isOpen` (≈L253) e `template` (≈L270). A lista completa deve ser gerada por análise do arquivo (por exemplo `acorn`), não à mão.
- **`origin` e `pathname`** (`util.js` ≈L195, `const` global) só são usados dentro do próprio `util.js` (as quatro funções com AJAX); **confirmar** com `legacy:who-uses`. Saem da ponte.
- **ENTER:** `common.js` ≈L264 faz `$("*").keypress(...)` com `e.keyCode === $.ui.keyCode.ENTER` e `preventDefault()`. O seletor liga só os elementos que existem no carregamento; textarea estático perde a quebra de linha, e elementos criados depois (por exemplo o editor Quill do MACETE) não são afetados. Troque por **um** listener delegado no `document` e use o literal 13 (hoje depende do jQuery UI estar carregado). Regra proposta: bloquear Enter em `input` de formulário; liberar em `textarea`, `[contenteditable]`, botões e links. **Validar com o produto** (pergunta aberta 6).
- **Erros AJAX:** o `$(document).ajaxError` (≈L178–L245) trata 401 com `{redirect}` e envia `[AJAX ERROR] …` ao Sentry, mas chama `Raven.captureMessage` sem checar (≈L222) e quebra onde o SDK não existe. Use o relator do `core/http` com guarda, mantendo o formato da mensagem e as tags.
- **CSRF:** o R2-SEC-03 colocou um `$.ajaxPrefilter` no `common.js` que lê `<meta name="csrf-token">` (métodos fora de GET/HEAD/OPTIONS, só mesmo domínio). A ponte o leva adiante, para os ≈193 `$.ajax` e para `$.post`/`$.getJSON`, sem editá-los, e compartilha a leitura do token com o `core/http`.
- Também executam no carregamento: `.modal({backdrop: "static", ...})` (≈L1), menu e submenus (≈L5–L32), tooltips e popovers, `[data-toggle="print"]`, tabelas `.checkboxs`/`.radioboxs`, `.js-table-sortable`, as inicializações de select2 (≈L152–L166), o cursor `wait` em `ajaxSend`/`ajaxComplete` (≈L169–L176) e o clique em `#button-menu` (≈L254).
- Usos não padrão para trocar por equivalentes: `.size()` (≈L69, L82, L141) por `.length` e `e.srcElement` (≈L48, L101) por `e.target`.
- O `datatablesptbr.js` (`getLanguagePtbr`) e o `js/layout/functions.js` continuam carregados como estão; este card não os toca (o R3-FRONT-05 absorve o segundo).
- `build.target`: consulte o GA4 antes de fixar (risco da seção 13). Se faltar dado, use um alvo conservador e registre.

## Objetivo
Os layouts carregam a ponte no lugar de `common.js` e `util.js`; todo código legado continua funcionando com os mesmos nomes globais, mais `window.TAG`, e o CSRF passa a ir em todo AJAX.

## Passos
1. `vite.bridge.config.js` (formato `iife`, `jquery` como externo/global, saída fora do manifest de módulos) e `frontend/legacy-bridge/index.js`. É o **único** lugar autorizado a atribuir `window.*` (regra do ESLint da F1); ajuste a configuração do lint só para essa pasta, com o coordenador.
2. Reexponha, com os **mesmos nomes**, as funções e os objetos de `util.js` apoiados nos validators (R3-FRONT-02), em `ui/form-errors` (R3-FRONT-01, mantendo `id + '_error'`) e em `components` (R3-FRONT-03); reexponha `isOpen` e `template`. Mantenha os comportamentos do `common.js` listados acima.
3. Exponha `window.TAG = { http, html, url, ui, validators, components, onPage, initWithin, version }`, para o legado e para handlers inline migrarem sem criar globais novos.
4. Implemente o prefilter de CSRF, o relator de erro com guarda de `Raven`/`Sentry`, o 401 com `{redirect}` e o listener único de ENTER. Troque `.size()` e `e.srcElement`.
5. Layouts: no lugar das duas tags, uma só, pelo mecanismo do `TFrontend` (**confirmar** com o R2-FRONT-02 como o arquivo clássico é referenciado e versionado). Mantenha a ordem relativa aos demais scripts (depois de jQuery, jQuery UI, mask e bootstrap; no enrollmentonline o select2 vem depois, o que continua válido porque as inicializações rodam no `ready`).
6. `tag-qa`: (a) Vitest/jsdom carrega `common.js` + `util.js` reais e a ponte e compara as superfícies globais (nomes e `typeof`); (b) testes de comportamento (prefilter, 401, ENTER, `Raven` ausente); (c) Playwright (smoke) nos três layouts e na suíte visual do R1.
7. Só depois de verde e com aprovação humana: apague `common.js` e `util.js`, com grep por qualquer referência (inclusive `$.getScript` e caminhos concatenados).

## Fora de escopo
- Migrar páginas para `onPage` (F4) e o `js/layout/functions.js` e `notifications.js` (R3-FRONT-05).
- Atualizar jQuery ou plugins (F6).
- Corrigir os defeitos dos validators (issues do R3-FRONT-02).

## Critérios de aceite
- [x] Todo nome global definido por `common.js` e `util.js` existe na ponte, com o mesmo `typeof`; `origin` e `pathname` não existem mais.
- [x] Nenhum `$.ajax` precisou de edição para enviar o CSRF.
- [x] Sem `Raven` carregado, um erro AJAX não lança exceção.
- [x] O ENTER segue a decisão de produto registrada; textarea aceita quebra de linha se assim for decidido.
- [x] Smoke dos três layouts sem `pageerror`/`console.error` e visual sem diferença não aprovada.
- [x] A catraca de globais e de `?r=` só cai.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run build:bridge        # script do package.json para o vite.bridge.config.js (nome a confirmar)
git grep -nE "js/(common|util)\.js" -- themes app    # sem resultados nos layouts
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano.

## Handoff
### Feito
- `frontend/legacy-bridge/` (script clássico IIFE, `vite.bridge.config.js`; o jQuery fica de fora, vem de `window.jQuery`): `install.js` monta tudo e `index.js` só o chama. Módulos: `util-pure.js`, `form-messages.js`, `student-checks.js`, `behaviors.js`, `ajax.js`, `enter-key.js`.
  - **63 nomes globais** (62 em `LEGACY_GLOBALS` mais o `isOpen`, que `installMenuToggle` cria), com o mesmo nome e o mesmo `typeof` do `util.js` e do `common.js`. As validações puras vêm de `frontend/validators/`; `numbersNotEqual`, `anoMinMax`, `changeNameLength`, `isset`, `pad`, `decodeHtml`, `buscar` e `template` são portes em `util-pure.js`.
  - **`window.TAG`** = `{ http, html, url, ui, validators, components, onPage, initWithin, version }` (`Object.assign` sobre o que a página já tivesse).
  - Do `common.js`: modais estáticos, menu lateral e superior, tooltips e popovers, imprimir, tabelas `.checkboxs`/`.radioboxs`/`.js-table-sortable`, select2 padrão, seletor de escola, botão do menu, prefilter de CSRF, cursor de espera, `ajaxError` (401 com `{redirect}` e Sentry/Raven) e o ENTER.
- Layouts: `fullmenu.php`, `reports.php` e `enrollmentonline.php` trocam as duas tags (`common.js` e `util.js`) por `TFrontend::legacyBridgeTag()`, na mesma posição. `reports.php` também perde o bloco de select2 que repetia o do `common.js` (pedido registrado: remover os dois juntos) e a cópia do `$('*').keypress` do ENTER (sem isso a regra nova não valia nas páginas desse layout: o e2e pegou).
- `tests/e2e/specs/legacy-bridge.spec.ts`: nos três layouts confere a ponte carregada (e `common.js`/`util.js` fora), os `typeof` dos globais, o `window.TAG`, o `X-CSRF-Token` num `$.post` (e a ausência num `$.getJSON`) e o ENTER (input de formulário não envia; textarea aceita quebra de linha).
- `package.json`/`package-lock.json`: `acorn` como devDependency (já vinha de transitiva; o teste de superfície lê os nomes do `util.js`/`common.js` com ele). `docs/arquitetura/csrf-inventario.md`: o prefilter agora é da ponte. Os dois arquivos entraram no `write_scope` deste card.
- **Passo 7 (aprovado pelo usuário em 2026-12-01): `themes/default/js/common.js` e `util.js` foram APAGADOS.** Cópias congeladas, byte a byte, em `frontend/legacy-bridge/testing/legacy/` (`common.legacy.txt`, `util.legacy.txt` e um README): são o oráculo dos testes da ponte, dos validators (`frontend/validators/testing/legacy-util.js`) e dos presets de select2 (`select2.test.js`), que passaram a lê-las. A extensão `.txt` mantém ESLint, Prettier, `tsc` e a catraca longe delas. Arrastou: `package.json` (scripts `lint`/`lint:prune` sem os dois caminhos), `eslint.config.js` (glob do legado), `eslint-suppressions.json` (as 37 linhas dos dois arquivos, por `npm run lint:prune`) e `metrics/baseline/plataforma.json` (regerado com `scripts/frontend-metrics --out`: `jquery_legacy` 14→0, `js_toplevel` 72→9, `route_literal` 6→1, exatamente o que os dois arquivos somavam). Esses arquivos entraram no `write_scope`.

### Como foi provado
- **Superfície:** o acorn lê os nomes do nível raiz de `util.js` e `common.js` (65: 63 expostos e `origin`/`pathname` de fora); para cada um, o `typeof` da ponte é igual ao do legado avaliado como script clássico numa janela jsdom separada. Outro teste garante que a ponte **não cria nenhum outro global** (só os 62, o `TAG` e o `isOpen`).
- **Diferencial contra o legado REAL** (`common.js` e `util.js` avaliados numa janela separada; `frontend/legacy-bridge/testing/legacy-window.js`):
  - funções puras (≈40 entradas de texto por função, 24 funções de verdade/falso, `validateCpf`, `validateYear`, `stringToDate`, `decodeHtml`, `buscar`, `template`...);
  - mensagens e marcações de campo (23 passos, comparando o HTML a cada passo) e `initDateFieldMaskAndValidation`;
  - as 4 validações com o servidor (servidor falso; URL comparada como caminho + consulta);
  - o DOM depois de cada ação em `.checkboxs`, `.radioboxs`, menus, botão do menu, imprimir e seletor de escola, e as chamadas aos plugins (modal, tooltip, popover, sortable, 5 de select2) na mesma ordem;
  - `ajaxError` (8 casos: mensagem, tags e extras do Sentry iguais; `abort`; 401 com redirecionamento; sem Raven) e o prefilter de CSRF (inclusive `$.post` e `$.getJSON` por um transporte falso).
- **Navegador de verdade** (Chromium do Playwright, harness fora do repositório): uma página com os MESMOS scripts na MESMA ordem do `fullmenu.php` (jQuery 1.12.4 + Migrate, jQuery UI, mask, Bootstrap, datepicker, select2 reais), uma vez com `common.js` + `util.js` e outra com a ponte. Zero `pageerror`/`console.error` nas duas, e o resultado é **idêntico** em: containers do select2 e suas opções, modal (`backdrop: 'static'`, `keyboard: false`), tooltip e popover, tabela `.checkboxs`, menu, hover, collapse, token CSRF real num `$.post` (e nenhum no `$.getJSON`), mensagens de campo, validações, máscara de data e os erros de data/ano. **Só diferem os três pontos desejados:** `window.TAG` existe, `pathname` deixou de existir e o textarea aceita quebra de linha.
- **40 mutações** na ponte (CSRF, `abort`, regra do ENTER, defeito do submenu, tabela de seleção, filtro `s2id_`, instalação de cada comportamento, nomes globais, mensagens, validações): todas reprovam algum teste (duas sobreviveram na 1ª rodada: uma caiu num comentário e a outra era uma fronteira de `anoMinMax`; foram corrigidas).

### Decisões e achados (confirmar na revisão)
- **ENTER (decidido pelo usuário em 2026-12-01):** só `<input>` de formulário é cancelado (menos botão, `submit`, `reset`, `image` e `file`). Textarea, `contenteditable`, botões, links, select e input fora de formulário ficam livres. Um listener só, no `document`. **Correção sobre o legado:** o card e a pergunta ao usuário diziam que o `$("*").keypress` só pegava os elementos existentes no carregamento; na verdade ele também liga em `html` e `body`, por onde o evento de qualquer elemento sobe, então o legado cancelava o ENTER em praticamente toda a página (inclusive textarea e botões, e elementos criados depois). O efeito da regra escolhida (liberar textarea e botões) é o mesmo que foi descrito.
- **`form-messages.js` NÃO usa `ui/form-errors.js`** (o card pedia): o legado escreve `<span id="<campo>_error" class="error"><br/>texto</span>` com borda vermelha inline, e os chamadores passam HTML na mensagem (por exemplo os links dos "cadastros similares"); o `ui/form-errors.js` escreve outro markup (`t-field__error`, `role="alert"`) e insere a mensagem como TEXTO. Trocar mudaria o visual e quebraria os links. As páginas migradas usam `TAG.ui.showFieldError`; o `id + '_error'` é o mesmo nos dois.
- **O `common.js` já tinha a guarda do `Raven`** (R1-FRONT-05); o card dizia que não. A ponte mantém a guarda e o formato da mensagem. O relator do `core/http.js` é privado e `frontend/core/**` é só leitura aqui, então a ponte tem o seu; ele só fala com o `Raven` (como o legado), e não com o `window.Sentry`.
- **`validateNamePerson` e as outras 3 com servidor:** a URL vem de `url()` (`/?r=...`), e não de `origin + pathname`, então os dois globais saem (nenhum outro script os lia). **O nome do aluno parecido agora vai ESCAPADO no HTML dos links** (o legado o injetava sem escapar: XSS por nome de aluno). Os `console.log` de depuração do legado não foram portados. Os layouts ainda não emitem o `#tag-layout-config`, então a base do `url()` é a raiz do host (como o TAG roda hoje).
- **select2:** a ponte reproduz o legado (cada preset passa por `.not('div[id^="s2id_"]').select2(...)` no `ready`, e o campo com classes de dois presets é recriado pelo último), usando `SELECT2_PRESETS` e `buildSelect2Options` como fonte única. **Não** chama `registerDefaultComponents()`: ele registraria `.js-tag-table` e iniciaria os DataTables em duplicidade com o `js/datatables/init.js`.
- **`rule` e as validações devolvem booleano** (o legado devolvia o valor cru do `&&`), e `dateRules`/`stringRules`/`numberRules` são objetos congelados (decisão do R3-FRONT-02; nenhum script fora do `util.js` os lê).
- **Defeitos do legado mantidos de propósito** (corrigir muda comportamento): `removeClass('.submenu-show')` com ponto (o menu superior fica com `submenu-show` e `submenu-hide` juntos), `isset` comparando com o texto `'undefined'`, `radio.attr('checked')`. O `$("button[type=submit]").on("click", function () {})` (sem efeito) não foi portado.
- **`window.TAG.version`** é a versão da API da ponte (`1.0.0`), não a do TAG (o JS não tem de onde ler a do PHP).
- **`TAG.initWithin` e `TAG.onPage`** usam a cópia de `core/page.js` que vai dentro do pacote da ponte; as páginas em módulo ES (build principal) têm a delas. Os dois registros não se enxergam: a ponte não registra nenhum inicializador, então `TAG.initWithin` só aplica o que o legado registrar nele.
- **Dev sem build:** `TFrontend::legacyBridgeTag()` lê `build/bridge/.vite/manifest.json`; sem `npm run build` (ou `composer run front:build`) os três layouts lançam a exceção do manifest, mesmo com o `build/hot` do servidor de desenvolvimento (a ponte nunca passa por ele).
- **URL sem o caminho da página:** `url()` parte da raiz do host (`/?r=...`); o legado usava `origin + pathname`. Se algum deploy roda o TAG em subcaminho (`/tag/`), as 4 validações com servidor quebram até os layouts emitirem o `#tag-layout-config`. A confirmar com a operação.
- **`build.target`:** `chrome87`, `edge88`, `firefox78`, `safari13` (o mesmo piso do CSS); não há dado de navegador (GA4) no repositório. A ponte pesa 67,6 kB (25,9 kB gzip), com DOMPurify, validators e componentes.
- Em `reports.php` o select2 era iniciado DUAS vezes (pelo `common.js` e pelo bloco inline); a segunda chamada caía no container `div#s2id_*` e lançava "query function not defined". Tirar o bloco inline é um ganho sem efeito visível.

### Referências que ficaram (fora do `write_scope` ou proibidas)
Comentários que ainda dizem "o prefilter do `common.js`": `app/config/main.php:180` (em `forbidden`), `app/src/Shared/Infrastructure/Yii/TagHttpRequest.php:34`, `app/modules/courseplan/resources/_initialization.js:531` e `app/modules/grades/views/default/batchclose.php:35`. Só comentário, sem efeito; trocar por "a ponte legada" quando alguém tocar nesses arquivos.

### Pendências e issues sugeridas
- `reports.php` ainda repete na `<script>` inline o `[id2='school']` (envia o formulário duas vezes) e o botão do menu (`bagaca`, que alterna a margem em paralelo com o `isOpen`): já era assim; ficaram porque o card só pediu o select2.
- O `ajaxError` não relata ao `window.Sentry` (só ao `Raven`, como o legado); ligar ao relator do `core/http.js` exige exportá-lo (`frontend/core/**`).
- A entrada `raven-undefined` de `tests/e2e/support/noise-allowlist.ts` aponta para o `common.js` (≈L222), que já tem a guarda; a origem do ruído pode ser o `Raven.config` do yii-sentry no layout. Revisar e apagar num card próprio.
- `radio.attr('checked')` (e o defeito do submenu): corrigir só com decisão de produto.

### Gates
| Comando | Resultado |
|---|---|
| `npm run lint`, `npm run typecheck`, `prettier --check frontend` | sem erro |
| `npm test` (todo o front) | 33 arquivos, 639 testes ok, 8 pendentes (os `it.todo` do R3-FRONT-02); `frontend/legacy-bridge`: 8 arquivos de teste |
| `npm run build`, `npm run entries:check` | ok |
| `git grep -n "js/common.js\|js/util.js" -- themes app` | sem resultado |
| `php -l` nos 3 layouts | sem erro |
| `tests/e2e` (`tsc --noEmit`, `playwright test --list`) | sem erro; o spec novo lista 9 testes |
| Playwright (smoke dos layouts e visual) | roda no CI (`e2e.yml`); não rodei local |
| `check-task-scope` | roda no CI |

### Limites da verificação
- Os testes de unidade rodam no jsdom, com os plugins do Bootstrap 2 e o select2 como dublês (só registram a chamada); o navegador real foi coberto pelo harness descrito acima, que **não** está no repositório.
- O `common.js` foi avaliado com o `event.srcElement` posto de volta à mão (o Migrate 1.4.1 faz isso na página).

### Riscos
Alto, por ser um script que roda em todas as páginas dos três layouts. Mitigação: o mesmo nome, o mesmo `typeof` e o mesmo DOM do legado (provados contra o legado real, em jsdom e em Chromium, antes de apagar os arquivos) e o rollback em um `git revert` (volta as três tags dos layouts e os dois arquivos).
