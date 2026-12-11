---
id: R4-CLASSDIARY-20
title: "JS: migrar a página class-diary (conteúdo e frequência do dia do professor) para frontend/pages/classdiary"
release: R4
module: classdiary
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSDIARY-19]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, roteiro por página), seção 8.6 (pacote JS) e seção 8.5 (sempre com uma pessoa: frequência)"
write_scope:
  - frontend/pages/classdiary/class-diary.js
  - frontend/pages/classdiary/class-diary.test.js
  - frontend/pages/classdiary/shared/course-class-select.js
  - frontend/pages/classdiary/shared/course-class-select.test.js
  - app/modules/classdiary/views/default/classDiary.php
  - app/modules/classdiary/resources/classDiary/**
  - metrics/baseline/classdiary.json
  - eslint-suppressions.json
  - frontend/types/plugins.d.ts
  - tests/e2e/specs/classdiary-diary-day.spec.ts
  - tests/e2e/specs/classdiary.spec.ts
  - tests/e2e/specs/__snapshots__/classdiary-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/routes/classdiary.js
  - app/modules/classdiary/controllers/**
  - app/modules/classdiary/views/default/_accordion.php
  - app/modules/classdiary/views/default/_frequencyElementMobile.php
  - tests/e2e/support/**
  - tests/e2e/specs/macete-flows.spec.ts
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classdiary/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check   (toda entry usada nas views existe no manifest)"
  - "Playwright: o spec de fluxos classdiary-diary-day passa contra o JS antigo (antes) e contra o novo (depois), com o mesmo corpo de POST capturado, sem pageerror/console.error"
  - "git grep -nE '\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile|debugger|console\\.log' -- frontend/pages/classdiary/class-diary.js frontend/pages/classdiary/shared app/modules/classdiary/views/default/classDiary.php   (sem resultados)"
  - "php scripts/frontend-metrics --module=classdiary: sem violação; arquivo classDiary/functions.js sai da catraca (jquery_legacy 3, js_toplevel 6, route_literal 5) e register_script_file cai 1"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-20 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-20: JS: migrar a página class-diary (conteúdo e frequência do dia do professor) para frontend/pages/classdiary

## Contexto
A página do dia do professor (`classdiary/default/classDiary`) lança **conteúdo ministrado**, **frequência** e **habilidades** de um dia, e leva à justificativa de falta. Segue o roteiro do `R3-MACETE-01` e a skill `tag-js-page-migration`. Conferido em 2026-12-02:
- **Arquivo e view:** `app/modules/classdiary/resources/classDiary/functions.js` (278 linhas), carregado por `views/default/classDiary.php` (≈L10, `registerScriptFile`). O HTML parcial `views/default/_frequencyElementMobile.php` (vem por AJAX) e `_accordion.php` (vem por AJAX) têm só `<style>`/`style=` e marcação, sem JS; a página de justificativa `studentClassDiary.php` é um formulário do servidor, sem JS.
- **Fluxo, por linha:**
  - **Globais** (top level, ≈L1–L2, ≈L30, ≈L42, ≈L112, ≈L273): `urlParams`, `date`, `renderFrequencyElement`, `updateClassesContents`, `validadeNewClassContent`, `widthWindow`. Nenhum é usado fora do arquivo (`git grep -nw` em `js themes app frontend`; o `legacy:who-uses` do plano ainda não existe, **PLANEJADO**).
  - **Plano e aulas** (≈L3–L29): `change` de `.js-add-course-classes-accordion` → `POST ?r=classdiary/default/RenderAccordion` (≈L15); a resposta é o JSON seguido do HTML do parcial (a action imprime os dois, R4-CLASSDIARY-15), anexada com `DOMPurify.sanitize` (≈L17) a `.js-course-classes-accordion` e iniciada com o `accordion` do jQuery UI. **`DOMPurify` é um global** carregado pelo layout (`themes/default/js/purify.min.js`).
  - **Frequência do dia** (≈L30–L41 e ≈L196–L222): `GET ${window.location.host}?r=classdiary/default/RenderFrequencyElementMobile&...` (≈L36) injeta o parcial; cada `.js-frequency-checkbox` dispara `POST ${window.location.host}?r=classdiary/default/saveFresquency` (≈L199) com `classroom_id`, `date`, `schedule`, `studentId`, `fault` (1 ou 0), `stageFk`, desabilitando a tabela durante a chamada. O argumento `w` de `renderFrequencyElement` e o `widthWindow` (≈L273) **não são usados**: a versão "Desktop" da action nunca é chamada (e a view dela não existe).
  - **Conteúdo** (≈L42–L110, ≈L145–L194): `GET ...GetClassesContents` (≈L48; a resposta é JSON com cabeçalho, o jQuery já a entrega parseada) monta as `<option>` do `#coursePlan` por concatenação (≈L52–L69: `this.cpname`, `this.order`, `this.content`, `this.edname` do banco, **sem escape**, também em atributos `disciplinename`) e configura o select2 3 com `formatSelection`/`formatResult` que **devolvem HTML montado com esses textos** (≈L72–L105). `Salvar` (`.js-save-course-plan`) faz `POST ${window.location.origin}?r=classdiary/default/SaveClassContents` (≈L173) com `stageFk`, `date`, `disciplineFk`, `classroomFk`, `classContent`, **`hasNewClassContent` (booleano, serializado como `"true"`/`"false"`; a string `"false"` é verdadeira no PHP, bug do servidor preservado no R4-CLASSDIARY-14)**, `content`, `methodology`, `coursePlanId`, `abilities`.
  - **Aula nova e habilidades** (≈L112–L143, ≈L224–L266): validação local (`validadeNewClassContent`), painel de habilidades montado por template com `${selectedText}` e `value=${value}` **sem aspas nem escape** (≈L237–L243), com um `debugger;` esquecido (≈L225) e um `console.log` em `formatResult` (≈L87).
- **Rotas geradas** (`frontend/routes/classdiary.js`): `DEFAULT_RENDERACCORDION`, `DEFAULT_RENDERFREQUENCYELEMENTMOBILE`, `DEFAULT_GETCLASSESCONTENTS`, `DEFAULT_SAVECLASSCONTENTS`, `DEFAULT_SAVEFRESQUENCY`. Os parâmetros de URL (`classroomFk`, `stageFk`, `disciplineFk`, `date`) vêm de `location.search`.
- **Catraca hoje** (`metrics/baseline/classdiary.json`): `classDiary/functions.js` com `jquery_legacy` 3 (`.success(`), `js_toplevel` 6 e `route_literal` 5; `views/default/classDiary.php` com `inline_style` 1 e `register_script_file` 1 (o `inline_style` é do card de CSS).
- **Seed do E2E:** depois do R4-CLASSDIARY-05, `teste_instructor` leciona na turma 9001 (etapa menor) com 16 aulas em março de 2026: a frequência real é testável. O seed **não** tem plano de curso nem aulas do plano: as rotas de conteúdo usam `page.route` com o formato dos controllers (como o `R3-MACETE-01` fez), e o corpo do POST é capturado e comparado.
- **Se o bloqueio de lançamentos (PR #1220) já estiver na base** quando o card começar: `classDiary/functions.js` ganhou 7 linhas (`.fail` do salvar com `alert` de "aulas bloqueadas" para o 403; o checkbox de frequência volta ao estado anterior se o status não é 2xx; `alert` de "frequência bloqueada" para o 403). Migre-as junto (`alert` vira `alertDialog`/`toast.error`, regra `no-alert`; o `core/http` entrega o status no `HttpError`) e registre. Se a PR entrar depois, é trabalho do R4-CLASSDIARY-24.

## Objetivo
A página `class-diary` em `frontend/pages/classdiary/class-diary.js`, no padrão `registerEntry`/`onPage`, sem global, sem `?r=` à mão, sem HTML do banco sem escape, com o mesmo comportamento e o mesmo corpo de POST.

## Passos
1. **Inventário e greps** da seção "Contexto". Registre no Handoff.
2. **Smoke de fluxo antes** (`tag-qa`, `tests/e2e/specs/classdiary-diary-day.spec.ts`, contra o **JS atual**; só ids, classes `js-*` e texto): como `teste_instructor`, abrir o dia 03/03/2026 da turma 9001. **Frequência (real):** marcar a falta de um aluno e conferir `class_faults` pela própria tela (recarregar o parcial e ver o `checked`), **desmarcar no fim** (o `class_faults` não tem chave única: o spec desfaz o que gravou). **Conteúdo e plano (stub):** `page.route` para `GetClassesContents`, `RenderAccordion` e `SaveClassContents`, com o formato dos controllers; escolher aulas no `#coursePlan`, abrir o painel "Nova aula", validar os quatro campos obrigatórios, adicionar e remover habilidade, salvar e **capturar o corpo do POST** (com `hasNewClassContent` nos dois casos). Grave o visual com o JS antigo (uma pessoa aprova). Seguir `.agents/rules/e2e-testing.md`.
3. **Funções puras:** extraia para `shared/course-class-select.js` a montagem do texto/HTML das aulas do plano (`optionLabel`, `formatSelection`, `formatResult`), com testes de caracterização contra o legado (entradas com `|` no conteúdo: o `split("|")` do legado **quebra**; preserve e registre).
4. `class-diary.js`: `export function initClassDiary(root, config)` e `onPage('classdiary/class-diary', ...)`; eventos **delegados** a partir do `root`; `core/http` (`get`/`post`) com `url(ROTA, params)`; `html`/`raw` para o que monta; `DOMPurify.sanitize` passa a ser `sanitize` de `core/html.js` (DOMPurify do npm; **o global some**); `accordion` e `select2` com os tipos de `frontend/types/plugins.d.ts` (acrescente o que faltar). `hasNewClassContent` continua um booleano em `$.param` (**mesmo corpo de POST**). Remova o `debugger;` e o `console.log` (registre). Preserve o que parece bug e registre: `renderFrequencyElement(w)` sem uso de `w`, o `widthWindow` inútil, o parcial injetado só em versão mobile, o JSON impresso antes do HTML do acordeão.
5. **Mudanças de comportamento aceitas** (registre cada uma): texto do banco (plano, conteúdo, disciplina, habilidade) agora sai escapado nas opções e no painel de habilidades; erro de rede mostra o toast do `core/http` (antes ficava calado).
6. **View:** `classDiary.php`: troque o `registerScriptFile` por `TFrontend::registerEntry('pages/classdiary/class-diary.js')` e envolva o conteúdo em `<div data-page="classdiary/class-diary">`. Sem `jsonScript` (os parâmetros vêm do GET, como hoje). `$baseScriptUrl` fica nas outras views (o `ClassdiaryModule` ainda publica `resources`).
7. **Testes** (Vitest + jsdom, ao lado do código): `vi.mock('../../core/http.js')`, `setBody` (`legacy-bridge/testing/dom.js`), `loadPlugins()`; cada fluxo do passo 2 e a formação do corpo de POST.
8. **Catraca:** `composer front:metrics:update -- --module=classdiary` e commite o JSON. Esperado: `classDiary/functions.js` sai (`jquery_legacy` 3, `js_toplevel` 6 e `route_literal` 5 a menos) e `register_script_file` cai 1.
9. **Só então apague** `resources/classDiary/**`, depois de `git grep` por qualquer referência, com o smoke verde e **aprovação humana**; atualize `eslint-suppressions.json`.

## Fora de escopo
- Corrigir o `"false"` do `hasNewClassContent` (pergunta 10 do épico), o JSON impresso antes do HTML e o `Desktop` sem view.
- Os controllers e os parciais PHP (`_accordion.php`, `_frequencyElementMobile.php`: CSS no R4-CLASSDIARY-25).
- A página `studentClassDiary` (formulário do servidor, sem JS) e a de classes/frequência (R4-CLASSDIARY-21 e 22).
- O `ClassdiaryModule` e o `common.js` (já substituído pela ponte).

## Critérios de aceite
- [x] O spec de fluxos passa antes e depois, com **o mesmo corpo de POST** capturado e o visual sem diferença não aprovada.
- [x] Nenhum `?r=`, `window.X =`, `registerScriptFile`, `.success(`, `debugger` nem `console.log` nos arquivos novos e na view.
- [x] `DOMPurify` global não é mais usado pela página; nenhum HTML de texto do banco entra sem `html` ou `sanitize`.
- [x] A catraca do módulo caiu como descrito.
- [x] O Handoff registra o que foi mantido de propósito, as mudanças aceitas e o roteiro para a skill.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile|debugger|console\.log" -- frontend/pages/classdiary/class-diary.js frontend/pages/classdiary/shared app/modules/classdiary/views/default/classDiary.php   # esperado: sem resultados
php scripts/frontend-metrics --module=classdiary
cd tests/e2e && npx playwright test classdiary   # esperado: verde (só com URL, credenciais e aprovação)
```
Rollback: reverter o PR. Sem migration nem mudança de dado.

## Handoff
- **Inventário e globais (`git grep -nw` em `js themes app frontend`):**
  - `urlParams`, `date`, `renderFrequencyElement`, `updateClassesContents`, `validadeNewClassContent`, `widthWindow`: definidos apenas em `app/modules/classdiary/resources/classDiary/functions.js`, sem nenhum uso externo. Removidos como globais (encapsulados em `initClassDiary`).
  - `DOMPurify` global: substituído por `sanitize` de `frontend/core/sanitize.js` (DOMPurify do npm).
  - Removidos o `debugger;` esquecido (L225) e o `console.log(data.text)` em `formatResult` (L87).
  - Handlers inline `on*=`, `$.getScript` e `eval`: nenhum encontrado.
- **Comportamento mantido de propósito:**
  - `renderFrequencyElement(_width)` e `widthWindow` mantidos sem uso de largura; continua carregando sempre o parcial mobile (`RenderFrequencyElementMobile`).
  - `hasNewClassContent` continua booleano no corpo `$.param` do POST de `SaveClassContents` (preservando o comportamento de `"false"` no servidor, issue #1397).
  - Separador `|` em `optionLabel` / `split('|')` em `formatSelection` e `formatResult` preservado (com teste de caracterização em `course-class-select.test.js` documentando que `|` no conteúdo trunca o campo).
  - `id="coursePlan"` duplicado nos 3 selects de `views/default/classDiary.php` não alterado (o JS novo usa `select[name="coursePlan[]"], select#coursePlan` + `.first()` para atingir exatamente o mesmo select do legado).
  - Resposta do acordeão (`RenderAccordion`) continua sendo sanitizada e anexada com o JSON antes do HTML.
- **Mudanças de comportamento aceitas:**
  - Todos os dados vindos do banco (plano, ordem, conteúdo, disciplina, habilidades) agora saem escapados via `html\`...\`` ou criação DOM (`new Option` + `setAttribute`), eliminando XSS nas opções, no `select2` e no painel de habilidades.
  - Erros de rede agora exibem o toast do `core/http` (em vez de falhar silenciosamente).
  - Inicialização de `select2({ formatSelection, formatResult })` agora ocorre antes de `select2('val', ...)`, funcionando também quando o select ainda não foi inicializado pela ponte.
- **Playwright (stack descartável `tag-e2e` via `scripts/e2e-stack.sh`, já derrubada):**
  - `tests/e2e/specs/classdiary-diary-day.spec.ts` (frequência real com reload e desmarcação + conteúdo/nova aula/validação/habilidades com stub e captura do corpo de POST) passou **antes** (JS legado) e **depois** (JS novo), com o mesmo corpo de POST e 0 `pageerror`/`console.error`.
  - `tests/e2e/specs/classdiary.spec.ts` (`classdiary-class-diary` + demais telas do módulo): 4/4 `@smoke` e 4/4 `@visual` verdes antes e depois; snapshot `tests/e2e/specs/__snapshots__/classdiary-class-diary.png` aprovado (nota: o revisor manifestou preferência futura por snapshots de telas do diário com perfil `teste_instructor` em vez de `teste_superuser`).
- **Catraca (`metrics/baseline/classdiary.json`):**
  - `jquery_legacy`: 3 → 0
  - `js_toplevel`: 17 → 11
  - `route_literal`: 17 → 12
  - `register_script_file`: 7 → 6
  - Arquivos novos em `frontend/pages/classdiary/` com zero em todas as métricas.
- **Arquivo legado removido (com aprovação humana):** `app/modules/classdiary/resources/classDiary/functions.js` e sua supressão órfã em `eslint-suppressions.json`.
- **Roteiro/testes (referência para `tag-js-page-migration`):** helpers puros em `frontend/pages/classdiary/shared/course-class-select.js` (5 testes em `course-class-select.test.js`); página em `frontend/pages/classdiary/class-diary.js` (`initClassDiary(root, search)`, 6 testes em `class-diary.test.js`); assinatura `$.fn.accordion` declarada em `frontend/types/plugins.d.ts`.
- **Rollback:** reverter o PR (restaura `resources/classDiary/functions.js` e o `registerScriptFile` em `views/default/classDiary.php`).
