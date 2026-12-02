---
id: R3-MACETE-01
title: "Piloto MACETE: migrar o JS do módulo para frontend/pages/macete e tirar o forceCopy"
release: R3
module: macete
type: frontend
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R3-FRONT-04]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3: piloto MACETE e convenção de página) e seção 8.1"
write_scope:
  - frontend/pages/macete/**
  - app/modules/macete/views/**
  - app/modules/macete/MaceteModule.php
  - app/modules/macete/resources/**
  - package.json
  - package-lock.json
  - metrics/baseline/macete.json
  - tests/e2e/macete/**
  - tests/e2e/specs/macete*.spec.ts
  - tests/e2e/specs/__snapshots__/macete-*
  - frontend/types/plugins.d.ts
  - eslint-suppressions.json
  - vite.config.js
  - themes/default/js/quill.min.js
  - themes/default/css/quill.snow.css
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/routes/macete.js
  - app/modules/macete/MaceteRoutes.php
  - app/modules/macete/controllers/**
  - themes/default/js/purify.min.js
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/macete/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check   (toda entry usada nas views existe no manifest)"
  - "Playwright: smoke das telas do MACETE (planos, modelos, registros) sem pageerror/console.error e visual sem diferença não aprovada"
  - "git grep -nE 'window\\.Macete|MaceteFormConfig|\\?r=' -- app/modules/macete frontend/pages/macete   (sem resultados)"
---

# R3-MACETE-01: Piloto MACETE: migrar o JS do módulo para frontend/pages/macete e tirar o forceCopy

## Contexto
É a **implementação de referência** da skill `tag-js-page-migration`: o que ficar decidido aqui os demais módulos copiam. O módulo é pequeno, está em desenvolvimento ativo e já usa Quill e DOMPurify. Pré-requisitos (R2-FRONT e R3-FRONT-01 a 04): Vite, `TFrontend::registerEntry`/`jsonScript`, `onPage`, `core/http`, `ui/dialog`, `components/` e a ponte; **confirmar** nomes no Handoff deles.

Inventário verificado (`app/modules/macete/resources/`, 557 linhas, 5 arquivos):
- `macete.js` (127): define `window.Macete` (`escapeHtml` ≈L4, `initTabs` ≈L8, `initAbilitySelector` ≈L59 com `?r=macete/ability/search` ≈L69, `addAbility` ≈L92 com HTML concatenado). Select2 3 com `formatResult` que devolve HTML e `escapeMarkup` que não escapa nada.
- `rich-text.js` (75): `window.Macete.initRichText`, Quill e DOMPurify lidos de `window`. Sem `window.DOMPurify` devolve o conteúdo **sem sanitizar** (≈L8–L15); só o layout `fullmenu` carrega o `purify.min.js` (≈L311). O hook de envio usa `#macete-lesson-plan-form, #macete-lesson-record-form` (≈L62), mas o formulário de modelos tem o id `macete-lesson-plan-template-form`; nele só vale o `text-change` (≈L51).
- `lesson-plan.js` (164): lê `window.MaceteFormConfig` (≈L72) com fallback `?r=macete/lessonsplan/getDisciplines` (≈L73), monta `<option>` por concatenação com `window.Macete.escapeHtml` (≈L88), usa `MutationObserver` (≈L158) e `setTimeout(updateSidebar, 0)` (≈L154).
- `lesson-record-days.js` (109): quatro `?r=` escritos à mão (≈L20, L48, L57, L74); monta cartões com jQuery e `.text()` (seguro).
- `lesson-record.js` (82): `?r=macete/lessonsplan/getPlan&id=` (≈L23), `JSON.parse(response)` (≈L25), `window.confirm` e `window.alert` (≈L53 e ≈L65), `window.Macete.addAbility` (≈L34).
- Fora dos 557: o `<script>` inline de `views/lessonsplan/index.php` (≈L241–L379, modal de modelos com busca e filtro) e o `<script type="text/template" id="macete-stage-component-template">` de `lessonsplan/_form.php` (≈L207) e `templates/_form.php` (≈L190).

Como as views carregam hoje: `lessonsplan/_form.php` (≈L19–L23), `lessonsrecord/_form.php` (≈L14–L18), `lessonsrecord/index.php` (≈L7) e `templates/_form.php` (≈L16–L25) registram `quill.snow.css` e `quill.min.js` do tema (Quill **2.0.3**, DOMPurify **2.3.10**; o npm terá DOMPurify 3, **confirmar** que as listas `allowedTags`/`allowedAttributes` continuam valendo), os cinco scripts por `$baseScriptUrl . '/x.js?v=' . TAG_VERSION` e, só em `templates/_form.php`, `window.MaceteFormConfig = {getDisciplinesUrl: …}` por `registerScript` (≈L20–L24, `MaceteRoutes::url(MaceteRoutes::TEMPLATES_GETDISCIPLINES)`).

`MaceteModule::init()` publica `resources` com `forceCopy` (`->publish(…, false, -1, true)`, ≈L15–L16): **copia a pasta a cada request**. `beforeControllerAction` exige `TTask::TASK_MACETE` (≈L25), então o tenant de teste precisa ter a funcionalidade ligada (**confirmar** no demo).

## Atualização depois do R3-FRONT-03 e do R3-FRONT-04 (ler antes de começar)
O que mudou no repositório e vale para este card:
- **`common.js` e `util.js` não existem mais.** Os layouts `fullmenu`, `reports` e `enrollmentonline` carregam a ponte legada (`TFrontend::legacyBridgeTag()`, fonte em `frontend/legacy-bridge/`), que mantém os mesmos nomes globais (`addError`, `validateCpf`, `template`...) e o `window.TAG`. Cópias congeladas dos dois arquivos ficam em `frontend/legacy-bridge/testing/legacy/*.txt` só como oráculo dos testes: não as use nem as edite.
- **Máscara por atributo: `data-tag-mask`, nunca `data-mask`.** O jquery.mask 1.13 aplica sozinho, ao carregar, a máscara escrita em qualquer `[data-mask]` (com o texto do atributo como máscara). Os presets são `cpf`, `cep`, `date`, `dateOptional`, `phone` e `civilRegister` (`frontend/components/mask.js`).
- **`registerDefaultComponents()` (`frontend/components/index.js`) não pode ser chamado enquanto `js/datatables/init.js` estiver na página:** os dois iniciariam as `.js-tag-table`. Quem chamar remove o código legado equivalente **no mesmo PR**. O select2 3.4.5 **não quebra** ao iniciar duas vezes (ele recria o campo, e a última chamada vence); o módulo faz o contrário (a primeira vence). O bloco de select2 do `common.js` agora é o `installSelect2Defaults` da ponte, e o que o `layouts/reports.php` repetia já foi removido (junto com a cópia do ENTER). O `reports.php` ainda tem inline o `[id2='school']` e o botão do menu (`bagaca`).
- **Dois registros de `core/page.js`.** `TAG.initWithin` e `TAG.onPage` da ponte usam a cópia que vai dentro do pacote da ponte; uma página em módulo ES importa `core/page.js` direto, com o registro do build principal. Os dois não se enxergam.
- **ENTER (decidido em 2026-12-01):** só `<input>` de formulário é cancelado; textarea, botões e links funcionam. Uma página migrada não precisa tratar ENTER.
- **Mensagens de campo:** o legado `addError`/`removeError` continua com o markup antigo (`span.error`, HTML na mensagem). Página migrada usa `TAG.ui.showFieldError` / `ui/form-errors.js` (texto, com `role="alert"`).
- **Para escrever a página:** a skill `tag-js-page-migration` (`.agents/skills/`) traz o roteiro completo; para CSS, `tag-css-cleanup`.
- **`frontend/components`** já tem datepicker (`bsDatepicker` com os padrões pt-BR), select2 e máscara; use-os em vez de repetir a configuração.

## Objetivo
Todo o JS do MACETE em `frontend/pages/macete/`, no padrão `registerEntry`/`onPage`/`jsonScript`, sem `window.Macete`, sem `?r=` literal, com Quill e DOMPurify do npm e sem o `forceCopy`.

## Passos
1. Antes de mexer, escreva (`tag-qa`) o smoke Playwright das telas do MACETE com o JS atual e grave o baseline visual: lista e formulário de planos, modal de modelos, formulário de modelos, lista de registros (turma → mês → dias), dia e formulário de registro. Cubra: abas (próximo/anterior/salvar), busca de habilidade (≥ 3 letras) que acrescenta `abilities[]`, escolha de etapa que carrega componentes, editor Quill que grava no textarea, exclusão de registro.
2. `frontend/pages/macete/`: `shared/tabs.js`, `shared/abilities.js`, `shared/rich-text.js` (Quill e DOMPurify importados do npm, versões fixas; `import 'quill/dist/quill.snow.css'`), `lesson-plan-form.js`, `lesson-record-form.js`, `lesson-record-days.js` e `lesson-plan-index.js` (o `<script>` inline). Cada página registra `onPage('macete/<nome>', (root, config) => …)`; eventos delegados a partir de `root`; sem globais. As páginas de plano e de modelo compartilham o `lesson-plan-form.js`.
3. Substitua: `$.ajax` por `core/http` com `url(routes.MaceteRoutes…)` de `frontend/routes/macete.js` e `schoolreport.js` (o link de impressão aponta para `schoolreport/reports/MaceteDiaryReport`); HTML por concatenação por `html` ou `new Option`; `window.confirm`/`alert` por `confirmDialog` e `toast.error`; `MaceteFormConfig` por JSON (`TFrontend::jsonScript`) com a **rota** a chamar. Preserve selectors, ids e classes `js-macete-*` e a lógica de `updateSidebar`, do token de requisição por linha e do `MutationObserver`.
4. Views: troque os `registerScriptFile`/`registerCssFile`/`registerScript` por `TFrontend::registerEntry('pages/macete/<nome>.js')`, um `<div data-page="macete/<nome>">` e `jsonScript($config)`. O formulário de modelos deve passar a receber o `#macete-lesson-plan-template-form` no hook de envio (ou documente que o `text-change` basta).
5. Remova o `forceCopy` e a publicação de `resources` do `MaceteModule` (e `$baseScriptUrl` nas views), mantendo `baseUrl` e o `setImport`. Depois do smoke verde e com aprovação humana, apague `app/modules/macete/resources/*.js`. Só apague `themes/default/js/quill.min.js`, `purify.min.js` e `css/quill.snow.css` se um grep provar que nenhum outro módulo os usa (senão, anote).
6. Atualize `metrics/baseline/macete.json` (catraca): zero `?r=` literais e zero globais novos no módulo; os totais só caem.
7. Registre no Handoff o roteiro reaproveitável (decisões de estrutura, nomes, testes) para a skill `tag-js-page-migration`.

## Fora de escopo
- Mudar regra de negócio do MACETE, os controllers e o SCSS (`sass/scss/components/_macete.scss`).
- O layout, o jQuery e o select2 (continuam como estão; select2 3 sai na F6).
- Corrigir os defeitos que o smoke revelar (viram issue).

## Critérios de aceite
- [ ] O smoke Playwright das telas do MACETE passa antes e depois, com o mesmo baseline visual.
- [ ] Nenhum `window.Macete`, `MaceteFormConfig`, `?r=` ou `window.confirm/alert` em `app/modules/macete` e `frontend/pages/macete`.
- [ ] Nenhuma view do módulo usa `registerScriptFile`; todas usam `registerEntry`, e o `entries:check` passa.
- [ ] O Quill e o DOMPurify vêm do npm, e o conteúdo do editor é sempre sanitizado (mesmo nos layouts sem `purify.min.js`).
- [ ] O `MaceteModule` não copia mais a pasta `resources` a cada request.
- [ ] A catraca do módulo marca zero `?r=` e zero globais novos.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "window\.Macete|MaceteFormConfig|\?r=|registerScriptFile" -- app/modules/macete frontend/pages/macete   # sem resultados
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais (usuário com a funcionalidade MACETE) e a aprovação do plano.

## Handoff

### Feito
- **JS em `frontend/pages/macete/`:** quatro páginas, que registram `onPage('macete/<nome>', ...)` — `lesson-plan-form.js` (plano **e** modelo), `lesson-record-form.js`, `lesson-record-days.js` e `lesson-plan-index.js` (o `<script>` inline do modal de modelos) — e três módulos em `shared/` (`tabs.js`, `abilities.js`, `rich-text.js`). Sem `window.*`, sem `?r=` escrito à mão, com os eventos delegados a partir do `root` da página. Cada página exporta também a função `initX(root, config)`, que os testes chamam direto.
- **Quill 2.0.2 e DOMPurify do npm** (`package.json` fixa `quill` em 2.0.2, e não na 2.0.3 que o tema trazia: o Snyk barra a 2.0.3 por GHSA-v3m3-f69x-jf25, XSS de severidade baixa no recurso de exportar HTML, sem versão corrigida; a tela lê `editor.root.innerHTML` e sanitiza, e o e2e do editor passa igual nas duas; o DOMPurify 3.5.0 já era dependência do `core/html.js`). O editor sempre sanitiza o que carrega (o legado só sanitizava se o `purify.min.js` estivesse na página). O CSS do Quill entra pelo manifest (`import 'quill/dist/quill.snow.css'`, e o `registerEntry` registra o `<link>`).
- **Views:** `TFrontend::registerEntry('pages/macete/<nome>.js')` no lugar de todos os `registerScriptFile`/`registerCssFile`/`registerScript`; `data-page` no `<form>` (via `htmlOptions` do `CActiveForm`) ou no `#mainPage`; `TFrontend::jsonScript` entrega a rota dos componentes (planos × modelos) no lugar do `window.MaceteFormConfig`. O `<script>` inline de `lessonsplan/index.php` saiu.
- **`MaceteModule`** não publica mais `resources` (sem `forceCopy` e sem `$baseScriptUrl`); ficam `baseUrl` e o `setImport`.
- **Apagados (com aprovação):** os cinco JS de `app/modules/macete/resources/`, `themes/default/js/quill.min.js` e `themes/default/css/quill.snow.css` (grep: só o MACETE os usava). O `themes/default/js/purify.min.js` **fica**: 20 outros arquivos o usam.
- **Catraca (`metrics/baseline/macete.json`):** `route_literal` 9 → 0, `register_script_file` 13 → 0, `inline_script` 2 → 0, `dialogs` 2 → 0; as outras métricas do módulo (`bs2_*`, `inline_style`) não mudaram. O `eslint-suppressions.json` perdeu 62 linhas: 46 dos cinco JS apagados e 16 de supressões órfãs de `js/layout/functions.js` e `js/notifications/notifications.js` (arquivos que já não existiam desde o R3-FRONT-05).
- **Testes:** 80 testes novos de Vitest (7 arquivos, ao lado do código) e `tests/e2e/specs/macete-flows.spec.ts` (7 fluxos no navegador). O `macete.spec.ts` ganhou 3 telas (novo plano, registrar aula, novo registro de aula), com snapshots-base **gerados com o JS antigo**.

### Decisões
- **`data-page` no `<form>`** (planos, modelos e registros): o gancho de `submit` do editor precisa ficar no próprio form, e as abas, o resumo e os botões estão dentro dele. A tela de modelos passou a receber o gancho de envio (o legado só cobria os formulários de plano e de registro).
- **Uma entrada para plano e modelo** (`lesson-plan-form`), e a **rota** que lista os componentes vem do `jsonScript` (`MaceteRoutes::LESSONSPLAN_GETDISCIPLINES` ou `TEMPLATES_GETDISCIPLINES`); sem config, usa a dos planos.
- **`pages/<módulo>/shared/` e `*.test.js` não são entradas do Vite.** O `vite.config.js` descobria todo `.js` de `frontend/pages/**` (o card manda criar `shared/`): três linhas excluem os dois padrões.
- **Escopo ampliado (aprovado em 2026-12-02):** `vite.config.js`; `frontend/types/plugins.d.ts` (tipos do select2 `ajax`, `formatResult`, `formatSelection`, `escapeMarkup` e `select2('data', x)`, e a declaração do CSS do Quill); `eslint-suppressions.json`; `tests/e2e/specs/macete*.spec.ts` e os snapshots (o Playwright só roda `tests/e2e/specs/`, não `tests/e2e/macete/`); e os dois arquivos do Quill no tema.
- **Erros de rede:** quando um pedido falha, o `core/http` mostra um toast; o legado ficava calado (componentes, meses, dias, resumo do plano). Os modelos usam `silent: true` e mostram a mensagem no próprio modal, como antes; a exclusão usa `silent: true` e o texto de antes ("Não foi possível excluir o registro.").
- **`confirm` virou `confirmDialog`** (o `<dialog>` do design system, variante `danger`, botão "Excluir"). É uma `Promise`: o POST da exclusão vem depois do `await`.
- **O item escolhido na busca de habilidade agora sai escapado** (o legado devolvia o texto sem escape, com um `escapeMarkup` que não escapava nada). O visual é o mesmo.
- **`<option>` por `new Option` + `replaceChildren`** e listas por `html` + `raw` (a regra `jqueryHtmlSink` barra `.append(x)` com argumento que não seja literal ou `html`); `.appendTo`/`.insertBefore` quando o argumento é jQuery.

### Mantido de propósito (parece defeito; corrigir é decisão de produto)
- O **resumo conta a linha vazia como uma etapa** ("1 etapa", e o componente mostra "Selecione o Ano/Série — Selecione o Ano/Série primeiro"): ele só ignora o texto "Selecione a etapa", e a opção vazia do servidor é "Selecione o Ano/Série".
- O campo **"Turma" do resumo do registro** mostra "Selecione a turma" enquanto não há turma escolhida (o `select2('data')` devolve o texto da opção vazia).
- **Abrir um registro que já tem plano não pede o plano de novo:** a chamada de `updatePlanSummary(plano, false)` existe, mas o primeiro elemento com a classe `js-macete-plan-select` é o container do select2 (ele copia as classes do `<select>`), cujo `.val()` é vazio. O resumo é o que o servidor desenhou. O e2e confere isso.
- **A exclusão do registro não mostra o aviso de sucesso:** o POST segue o redirecionamento do servidor e já consome o aviso (flash). O e2e confere que o registro sai da lista.
- A **resposta de um plano antigo pode sobrescrever o resumo** se a pessoa trocar o plano duas vezes seguidas (só os componentes têm número de pedido).
- O relatório do mês recebe **`disciplineId=null` (a palavra)**, como sempre. A rota do relatório é a gerada (`schoolreport/reports/maceteDiaryReport`); o legado escrevia `MaceteDiaryReport` (o Yii não diferencia maiúsculas no nome da ação).
- O **resumo da unidade** só com espaços continua mostrando vazio (o legado fazia `val() ? val().trim() : "—"`).
- Os cartões dos dias (`display: flex; align-items: center`) e as linhas dos modelos (`cursor: pointer`) recebem o estilo por `.css()`, como o legado, e não por `style=` no HTML (um CSP sem `unsafe-inline` o barraria). Para o R8-FRONT-03 virar classe, o `sass/scss/components/_macete.scss` (fora do escopo deste card) precisa ganhar as duas regras.

### Gates
| Comando | Resultado |
|---|---|
| `npm run lint` (`frontend/` estrito, legado com supressões) | verde |
| `npm run typecheck` (`tsc` strict + `checkJs`) | verde |
| `npm test` (Vitest) | 43 arquivos, 757 testes, 8 todo (80 testes novos do MACETE) |
| `npm run build` e `npm run entries:check` | verde; o manifest tem só as 4 páginas do MACETE (sem `shared/` nem testes); 15 chamadas conferidas |
| `prettier --check frontend` | verde |
| `php -l` nas 6 views e no módulo alterados | verde |
| `php scripts/frontend-metrics` (todos os módulos) | sem violação; macete como acima |
| Playwright em stack descartável, **JS antigo** (baseline) | 7 fluxos e 5 telas (smoke) verdes; snapshots-base gerados |
| Playwright em stack descartável, **JS novo** | 7 fluxos, 4 telas (smoke) e 4 telas (visual) verdes, **sem diferença** contra o baseline do JS antigo |
| Playwright, suíte inteira (107 testes, JS novo) | 105 verdes, 2 pulados (os que a suíte já pulava); nenhuma outra tela mudou |
| `git grep -nE "window\.Macete\|MaceteFormConfig\|\?r=\|registerScriptFile" -- app/modules/macete frontend/pages/macete` | sem resultados |

### Pendências e issues sugeridas
- **Atualizar a skill `tag-js-page-migration` (v2)** com o roteiro abaixo, num PR de docs depois deste merge. Nesse PR, atualizar também `docs/macete/README.md` (Quill e DOMPurify agora vêm do npm; o Quill do tema saiu) e a nota do `R6-MACETE` sobre `?r=` em `resources/` e em `lessonsplan/index.php`.
- Issues para os defeitos "mantidos de propósito" acima (resumo da linha vazia, "Selecione a turma" no resumo, plano antigo sobrescrevendo, aviso de exclusão).
- Nenhum layout emite o `tag-layout-config` (`TFrontend::layoutConfig`): o `url()` parte da raiz do host (`/?r=...`), o que vale hoje (decisão: todos os deploys na raiz).
- O Quill (≈200 kB, 60 kB gzip) vai num pedaço compartilhado só pelas telas com editor.

### Roteiro reaproveitável (para a skill `tag-js-page-migration`)
1. **Smoke antes:** escreva o spec de fluxos no navegador contra o JS antigo e grave os snapshots-base; dependa só de ids, classes `js-*` e do texto da tela (assim o mesmo spec vale para o JS novo). Dado que o seed não tem: crie pela tela e **apague no fim** (o `removeOnServer` do spec faz o POST com o token), para não sobrar nada nas telas do visual. Rota que o seed não alimenta (habilidades da BNCC, calendário): `page.route` com o formato do controller. O select2 esconde o `<select>` (`selectOption(..., { force: true })`) e **copia as classes para o container**: em teste e em JS use `select.js-x`, não só `.js-x`.
2. **Estrutura:** `frontend/pages/<módulo>/<página>.js` (uma por tela), `shared/*.js` para o que várias telas dividem (não vira entrada) e `*.test.js` ao lado. Cada página: `export function initX(root, config)` e `onPage('<módulo>/<página>', (root, config) => initX(root, config))`.
3. **View:** `TFrontend::registerEntry('pages/<módulo>/<página>.js')`; `data-page` no `<form>` (`'htmlOptions' => ['data-page' => ...]`) ou no contêiner da tela; `TFrontend::jsonScript('<id>', [...])` dentro dele. O que era `var x = <?= json_encode ?>` ou `window.X = {...}` vira `config`.
4. **Rotas:** `url(ROTA_GERADA, params)` de `frontend/routes/<módulo>.js` (o PHP passa a rota como texto no `jsonScript` quando ela varia por tela). A rota gerada pode ter caixa diferente da do legado.
5. **HTML:** `new Option` + `replaceChildren` para `<option>`; `html` (e `raw` para listas de trechos já montados) para o resto; `.appendTo`/`.insertBefore` com jQuery; nunca `.append(variável)`.
6. **Testes (Vitest + jsdom):** `vi.mock('../../core/http.js')`, HTML com `setBody` (`legacy-bridge/testing/dom.js`) e plugins reais com `loadPlugins()`. O Quill roda no jsdom com `Range.prototype.getBoundingClientRect` e `getClientRects` simulados.
7. **Entradas do Vite:** `pages/**/shared/**` e `*.test.js` ficam fora (`vite.config.js`).

### Riscos e rollback
- **Risco médio, o esperado:** é o JS de telas com formulário e editor. O smoke (7 fluxos) e o visual (4 telas) passam iguais com os dois JS. Falha de rede agora mostra toast (antes era silenciosa).
- **Rollback:** reverter o PR (ele restaura os cinco JS, os dois arquivos do Quill no tema, as views e o `MaceteModule`). Não há migration nem mudança de dado.
