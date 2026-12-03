---
name: tag-js-page-migration
description: >-
  Migra o JS de uma página legada (jQuery procedural em js/, themes/ ou app/modules/<módulo>/resources) para um entry
  em frontend/pages/<módulo>/, com onPage, jsonScript, core/http, rotas geradas, ui/ e components/, sem mudar o
  comportamento, e baixa a catraca. Use nos cards de JS (R4-FRONT-01, R4-GRADES-01 e os JS-n dos épicos R4 a R7).
  Versão 2: escrita com o piloto MACETE (R3-MACETE-01) pronto; a referência é frontend/pages/macete/.
---

# TAG JS Page Migration (`tag-js-page-migration`)

Guia neutro de provedor para levar uma página de jQuery procedural para um módulo ES empacotado pelo Vite (plano, seção 7, F3 e F4), **página a página, sem mudar o comportamento** e sem criar globais.

> **Versão 2.** A referência é o piloto MACETE (`frontend/pages/macete/`, R3-MACETE-01, PR #1341): quatro páginas, três módulos em `shared/`, 80 testes de Vitest ao lado do código e o spec de fluxos `tests/e2e/specs/macete-flows.spec.ts`. Copie a estrutura dele. O que o plano prevê e **ainda não existe** (marcado como **PLANEJADO**): o script `legacy:who-uses` e a convenção `data-action`.

## 1. Quando usar
- O card é `type: frontend` e pede migrar um ou mais arquivos de JS de uma página para `frontend/pages/<módulo>/`.
- Não use para mudar o que a página faz, trocar a versão do jQuery (R8) nem reescrever em outro framework: a escolha do plano é jQuery organizado em módulos.
- CSS da página é outra skill (`tag-css-cleanup`); mover controller/views para módulo é `tag-module-migration`.

## 2. Entradas
1. O card (`write_scope`, `forbidden`, `acceptance`) e as seções do plano de `plan_ref`. Leia também a seção "Atualização depois do R3-FRONT-03 e do R3-FRONT-04" do card, se houver.
2. O JS legado da página e as views PHP que o carregam (`registerScriptFile`, `<script src>`, blocos inline, handlers `onclick=`).
3. O baseline do módulo: `metrics/baseline/<módulo>.json` (catraca).
4. `.agents/agents/tag-refactorer.md` e `.agents/agents/tag-qa.md`.

## 3. O que existe em `frontend/` (use isto, não reinvente)
| Peça | Arquivo | Para quê |
|---|---|---|
| `onPage(nome, (root, config) => ...)` | `core/page.js` | Roda em `$(fn)`, acha `[data-page="<nome>"]`, lê o JSON de configuração, chama `initWithin(root)` e depois o seu callback |
| `registerInitializer`, `initWithin(el)` | `core/page.js` | Inicializadores por seletor; `initWithin` roda cada par (inicializador, elemento) uma vez, também para HTML carregado por AJAX |
| `request/get/post`, `HttpError` | `core/http.js` | `fetch` com `X-Requested-With` e `X-CSRF-Token`, corpo urlencoded (as actions leem `$_POST`), toast de erro (salvo `silent: true`), 401 com redirecionamento, Sentry com guarda |
| `html`, `raw`, `escapeHtml`, `sanitize` | `core/html.js` | Template que **escapa tudo** por padrão; `sanitize` usa DOMPurify |
| `url(ROTA, params)` | `core/url.js` + `routes/<módulo>.js` | Igual ao `createUrl` do PHP. `routes/<módulo>.js` é **gerado** (`composer run routes:generate -- <módulo>`, `scripts/generate-routes.php`; cabeçalho "NÃO EDITE") |
| `toast`, `confirmDialog`, `alertDialog` | `ui/` | Substituem `alert()` e `confirm()` |
| `showFieldError`, `clearFieldError`, `showFieldWarning`, `clearFieldWarning` | `ui/form-errors.js` | Erro de campo acessível (texto, `t-field__error`, `role="alert"`) |
| validators (`validateCpf`, `isValidDate`, ...) | `validators/` | Porte testado das validações de `util.js` (com os defeitos do original, registrados em issues) |
| select2, máscara, datepicker, DataTable | `components/` | Presets e inicializadores (ver seção 4, passo 6) |

**Ponte legada** (`frontend/legacy-bridge/`, carregada nos layouts `fullmenu`, `reports` e `enrollmentonline`): reexpõe os nomes globais antigos (`addError`, `validateCpf`, `template`, `isOpen`...) e o `window.TAG`. **É o único lugar autorizado a atribuir a `window.*`.** `common.js` e `util.js` foram apagados; as cópias de `frontend/legacy-bridge/testing/legacy/*.txt` são só oráculo de teste: **não as use nem edite**. Dois registros de `core/page.js` existem (o do pacote da ponte, em `TAG.onPage/initWithin`, e o do build principal, que o módulo importa): **uma página migrada importa `core/page.js` direto**, nunca `window.TAG.onPage`.

**Como a view entrega o JS** (`app/components/utils/TFrontend.php`):
```php
<?php TFrontend::registerEntry('pages/macete/lesson-plan-form.js'); ?>   // caminho relativo a frontend/; module + CSS + preload
<div data-page="macete/lesson-plan-form">
    <?= TFrontend::jsonScript('macete-config', $config) ?>                  // JSON seguro; NUNCA CHtml::script (CDATA)
</div>
```
O `registerEntry` valida o nome contra o manifest e lança exceção se o arquivo não existir. As entradas são descobertas por glob (`frontend/pages/**/*.js`, `entries/*.js`, `styles/*.scss`): **não há arquivo central de registro** (dois agentes em módulos diferentes não editam o mesmo arquivo).

## 4. Passo a passo
1. **Inventarie o que a página faz e o que depende dela.**
   - Liste os arquivos JS, as views que os carregam e os globais que o JS define (`function x`, `var y` no topo, `window.z`).
   - Para cada global, ache os usuários: `git grep -nw "<nome>" -- js themes app frontend` (o script `legacy:who-uses` do plano **(PLANEJADO)** ainda não existe). Um global usado por **outra** página não pode sumir: deixe-o na ponte ou migre as duas juntas.
   - Procure também handlers inline (`onclick="x()"`), `$.getScript`, caminhos montados por concatenação e `eval`.
2. **Rede de proteção primeiro** (`tag-qa`). Escreva, **antes** de migrar, o smoke Playwright da página (`tests/e2e/specs/<módulo>.spec.ts`, `definePages`, com o visual) e o spec de **fluxos** (`<módulo>-flows.spec.ts`, como o do MACETE), grave os snapshots-base **com o JS antigo** e confirme que passam. O mesmo spec tem de passar com o JS novo e o visual não pode mudar. Para lógica pura, escreva o teste de caracterização (Vitest) rodando o código antigo e o novo lado a lado. Teste de navegador: siga `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação antes de rodar). Cuidados do spec de fluxos (vieram do MACETE):
   - dependa só de ids, classes `js-*` e do texto da tela, nunca de como o JS foi escrito (assim o mesmo spec vale para os dois JS);
   - o seed não traz dado de módulo novo: crie pela tela e **apague no fim** com um POST autenticado (`removeOnServer`: `X-CSRF-Token` da `<meta>`), para não sobrar linha nas telas do visual; nomes únicos por execução (`Date.now()`);
   - rota que o seed não alimenta (habilidades da BNCC, calendário escolar): `page.route` com o formato do controller;
   - o select2 esconde o `<select>` (`selectOption(valor, { force: true })`) e **copia as classes dele para o container**: `$('.js-x')` pega o container primeiro, use `select.js-x`;
   - papel de administrador: o `teste_superuser` não é `TRole::ADMIN`; faça login como `teste_admin` (mesma senha) num `describe` com `storageState` vazio;
   - `confirm` nativo e `<dialog>` do design system: aceite os dois (`page.once('dialog', ...)` e o botão `.t-dialog__confirm`).
3. **Crie o entry** `frontend/pages/<módulo>/<página>.js` (uma por tela) e, para o que várias telas dividem, `frontend/pages/<módulo>/shared/*.js` (a pasta `shared/` **não vira entrada** do Vite, nem os `*.test.js`):
   ```js
   import $ from 'jquery';
   import { onPage } from '../../core/page.js';

   /** @param {HTMLElement} root @param {{ disciplinesRoute?: string }} config @returns {void} */
   export function initLessonPlanForm(root, config) {
       $(root).on('click', '.js-save', (event) => { /* ... */ });   // eventos DELEGADOS a partir de root
   }

   onPage('macete/lesson-plan-form', (root, config) => initLessonPlanForm(root, config));
   ```
   A função `init...(root, config)` é exportada para os testes chamarem direto com o HTML montado; o `onPage` só a liga à página. Sem `window.*`, sem `$`/`jQuery` globais (`import $ from 'jquery'` devolve o mesmo `window.jQuery`), sem `?r=` escrito à mão. JSDoc em toda função exportada. Busque e escute tudo a partir de `root`, nunca do `document`.
4. **Troque, uma categoria por vez** (e rode o smoke a cada uma):
   - `var x = <?= json_encode(...) ?>` (ou `window.X = {...}` por `registerScript`) na view → `TFrontend::jsonScript` + o `config` do `onPage`. Quando a rota muda de tela para tela (planos × modelos), o PHP manda a **rota** como texto (`MaceteRoutes::TEMPLATES_GETDISCIPLINES`) e o JS faz `url(config.route)`.
   - `$.ajax`/`$.post` com `?r=` → `core/http` + `url(ROTA)` de `routes/<módulo>.js`. Cuidado com o contrato: as actions leem `$_POST` (corpo urlencoded) e respondem JSON com `echo` (verifique o formato real da resposta).
   - Concatenação de HTML → `html\`...\`` (escapa) ou `new Option`/DOM; `.html(x)` só com texto literal, `html` ou `sanitize` (de `core/sanitize.js`). Dados de usuário nunca entram sem escape. A regra `jqueryHtmlSink` barra `.append/.prepend/.after/.before/.html(variável)`: para `<option>` use `new Option(texto, valor)` + `select[0].replaceChildren(...opcoes)`; para listas de trechos já montados use `html\`${lista.map((x) => raw(trecho(x)))}\``; com objeto jQuery use `.appendTo(...)` e `.insertBefore(...)`. Estilo vai por `.css()` ou classe, nunca por `style=` no HTML (um CSP sem `unsafe-inline` o barraria).
   - `alert`/`confirm` → `toast.error` / `confirmDialog` (é `Promise`: a lógica depois do confirm vira `await`).
   - Handlers inline `on*=` → delegação a partir de `root` (a convenção `data-action` do plano **(PLANEJADO)** ainda não existe em `frontend/`: se o card a adotar, defina-a no Handoff; o MACETE manteve as classes `js-*`).
   - Erros de rede: o `core/http` mostra um toast (o legado costumava ficar calado). Use `silent: true` quando a tela já mostra a própria mensagem.
   - Erros de campo: `addError`/`removeError` (legado) → `showFieldError`/`clearFieldError`; validações → `validators/`.
5. **Preserve o comportamento, inclusive o que parece bug**, e registre no Handoff o que foi mantido de propósito. Ordem de execução importa: módulo ES roda **depois** do HTML parseado (como `defer`), mas antes do `DOMContentLoaded`; use `onPage` (que usa `$(fn)`) ou delegação, nunca suponha um elemento que um script clássico cria depois.
6. **Componentes** (`frontend/components/`; importar não inicializa nada):
   - Máscara por atributo: **`data-tag-mask="cpf|cep|date|dateOptional|phone|civilRegister"`, nunca `data-mask`** (o jquery.mask 1.13 aplica sozinho, ao carregar, a máscara escrita em qualquer `[data-mask]`, com o texto do atributo como máscara).
   - `registerDefaultComponents()` registra select2 por preset, máscara, `.js-date` e `.js-tag-table`. O `js/datatables/init.js` saiu (R4-FRONT-01): o `entries/app.js` já inicializa as `.js-tag-table` de toda página do `fullmenu` pelo contrato `data-tag-table` (no atributo da tabela ou no padrão da rota que o layout emite em `#tag-table-defaults`, calculado em PHP por `Tag\Shared\Frontend\DataTable\TableDefaults`), e o inicializador de DataTable do `registerDefaultComponents` é seguro (a tabela já inicializada é pulada). Para select2, máscara e datepicker, **remova, no mesmo PR, o código legado equivalente**. O select2 3.4.5 não quebra ao iniciar duas vezes (recria; a última chamada vence), o módulo faz o contrário (a primeira vence): evite os dois.
   - Padrões do datepicker (`DATEPICKER_DEFAULTS`: `pt-BR`, `dd/mm/yyyy`, `keyboardNavigation: false`, `orientation: 'bottom left'`, `clearBtn`, `maxViewMode: 2`): passe só o que muda (`startDate`, `endDate`, `container`).
7. **Troque o carregamento nas views.** Tire o `registerScriptFile`/`registerCssFile`/`<script src>` do arquivo antigo e ponha `TFrontend::registerEntry('pages/<módulo>/<página>.js')`; ponha `data-page` no `<form>` (`'htmlOptions' => ['data-page' => '...']` do `CActiveForm`, assim o gancho de `submit` fica no próprio form) ou no contêiner da tela, e o `TFrontend::jsonScript('<id>', [...])` dentro dele. Se o módulo publica `resources/` (`*Module.php`), tire o `publish` (e o `forceCopy`) e o `$baseScriptUrl` das views quando a última tela migrar. CSS de biblioteca que o JS usa (Quill) vem do npm por `import 'pacote/dist/x.css'` (o manifest leva o `<link>`; declare o módulo em `frontend/types/plugins.d.ts`). Layouts têm dono (coordenador): se precisar mexer num, abra um card de contrato.
8. **Rode os gates** (seção 7), baixe a catraca (seção 8) e o smoke.
9. **Só então apague o arquivo antigo**, depois de grep por qualquer referência (inclusive `$.getScript` e caminhos concatenados), com o smoke verde e **aprovação humana** (remoção de arquivo exige uma pessoa).

## 5. Regras do ESLint do `frontend/` (falham o CI)
`no-alert`; `?r=` escrito à mão; `.html/.append/.prepend/.after/.before(x)` com argumento que não seja literal, template sem expressões ou o template `html`; atribuição a `window.*` (só `legacy-bridge/**`); `window.$`/`window.jQuery`; `innerHTML` e afins (`no-unsanitized`); jQuery depreciado até a 3.7 (`.success()`, `$.parseJSON`, `.size()`, `.bind`, atalhos de evento como `.click(fn)`: use `.on('click', fn)`); `$` sem import; JSDoc obrigatório (`@param` com tipo, `@returns` com tipo) em função exportada. `tsc` é `strict` com `checkJs`: os plugins estão tipados em `frontend/types/plugins.d.ts` (acrescente lá o que faltar). Testes (`*.test.js`) dispensam JSDoc e liberam `$` global.

## 6. Testes
- **Vitest + jsdom**, ao lado do módulo (`x.test.js`). O setup põe o jQuery 1.12.4 em `globalThis`. Plugins reais: `components/testing/plugins.js` (`loadPlugins()`: select2, mask, datepicker, DataTables). Monte HTML sem `innerHTML` (a regra vale nos testes): `setBody(document, markup)` de `frontend/legacy-bridge/testing/dom.js` (usa `DOMParser`). Troque a rede por `vi.mock('../../core/http.js', () => ({ get: vi.fn(), post: vi.fn() }))` (e `ui/dialog.js`/`ui/toast.js` quando a página os usa); chame `initX(root, config)` direto. Rotas: `url(ROTA_GERADA)` nas expectativas, sem `?r=` literal.
- **Casos que o MACETE cobriu e valem para as próximas:** escape de dado do servidor (XSS) nas listas e nos `<option>`; resposta antiga descartada quando o usuário troca a escolha; falha do pedido (a tela fica como estava); botão que navega (`window.location` trocado por um dublê com `assign`/`reload`); `select2` com a página já inicializada (`$('.js-x').select2()` no setup, como a ponte faz) e sem ela.
- **Quill no jsdom:** funciona com `Range.prototype.getBoundingClientRect` e `getClientRects` simulados; dispare o `submit` com `form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))` (o `trigger('submit')` do jQuery chama `form.submit()`, que o jsdom não implementa).
- **Funções puras** extraídas da página (montagem de campos, cálculos) viram módulos com teste unitário e de caracterização contra o legado.
- **Playwright** (`tests/e2e`): o smoke e o visual da página (`definePages`); fluxos de escrita (criar/editar/remover) **não** estão cobertos hoje, e o card pede o smoke do fluxo antes de migrar.

## 7. Comandos de verificação
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check                  # todo registerEntry/registerStyle literal existe no manifest (rode o build antes)
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/<módulo> app/modules/<módulo>   # conforme o card
composer front:metrics                 # catraca (ou: composer front:metrics -- --module=<módulo>)
php scripts/check-task-scope --branch=<task/ID> --base=origin/docs/plano-modernizacao
```
No Docker: `composer front:build`, `composer front:test`. Node >= 22.13.

## 8. Catraca do legado
`scripts/frontend-metrics` mede, por módulo, `route_literal`, `js_toplevel`, `inline_script`, `inline_handler`, `inline_style`, `jquery_legacy`, `dialogs`, `register_script_file` e as classes `bs2_*`. **O total de cada métrica só pode cair; arquivo novo nasce com zero; baseline ausente reprova.** Ao terminar: `composer front:metrics:update -- --module=<módulo>` (só grava se não houver violação) e **commite `metrics/baseline/<módulo>.json` no mesmo PR**. As contagens são aproximações por regex.

## 9. O que é proibido tocar
- Arquivos com dono: `composer.json`, `app/config/main.php`, os layouts de `themes/default/views/layouts/`, `sass/scss/main.scss`, os workflows do CI e `app/models/`. Precisa de um? Proponha um card de contrato.
- `frontend/core/**`, `frontend/ui/**`, `frontend/validators/**`, `frontend/components/**` e `frontend/legacy-bridge/**` são **só leitura** num card de página (a menos que o card os liste no `write_scope`): precisou de algo novo ali? Registre no Handoff e abra um card.
- `frontend/routes/<módulo>.js` (gerado): regere com `composer run routes:generate`, não edite.
- Qualquer arquivo fora do `write_scope`. Snapshots visuais só mudam por decisão de uma pessoa.

## 10. Handoff e descrição do PR
No formato de `.agents/agents/tag-refactorer.md`. Liste: os globais que a página definia e quem os usava (e o que foi feito de cada um), o que foi mantido de propósito mesmo parecendo bug, as diferenças de comportamento (por exemplo, `confirm` síncrono virou `Promise`), o smoke antes e depois, a baixa da catraca (antes → depois, por métrica), os arquivos antigos apagados (e a aprovação) e o rollback (voltar o `registerEntry` para o `registerScriptFile`).

## 11. Referências no repositório
- Núcleo: `frontend/core/`, `frontend/ui/`, `frontend/components/`, `frontend/validators/`, `frontend/legacy-bridge/`, `frontend/routes/`.
- PHP: `app/components/utils/TFrontend.php` (`registerEntry`, `jsonScript`, `legacyBridgeTag`, `bodyClass`), `scripts/generate-routes.php`, `scripts/entries-check.mjs`, `scripts/frontend-metrics`.
- Configuração: `eslint.config.js`, `vite.config.js`, `vitest.config.js`, `tsconfig.json`, `frontend/types/plugins.d.ts`.
- Referências de card: `R3-MACETE-01` (piloto, mergeado: `frontend/pages/macete/`, `tests/e2e/specs/macete-flows.spec.ts`; o Handoff do card traz as decisões e o que foi mantido de propósito), `R4-FRONT-01` (DataTable pela `DataTableGridView`), `R4-GRADES-01` (duas cópias que divergiram).
- Plano: `docs/arquitetura/plano-modernizacao.md`, seção 7 (F3 e F4, "Roteiro por página") e `.agents/rules/legacy-routing-and-assets.md`.
