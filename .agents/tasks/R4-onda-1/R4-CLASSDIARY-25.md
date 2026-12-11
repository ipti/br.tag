---
id: R4-CLASSDIARY-25
title: "CSS: levar o estilo das telas do diário para sass/scss/pages/_classdiary.scss e trocar o Bootstrap 2"
release: R4
module: classdiary
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSDIARY-23]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 1, CSS)"
write_scope:
  - sass/scss/pages/_classdiary.scss
  - app/modules/classdiary/views/classes/classContents.php
  - app/modules/classdiary/views/classes/validateClassContents.php
  - app/modules/classdiary/views/classes/frequency.php
  - app/modules/classdiary/views/classes/frequencyInstructor.php
  - app/modules/classdiary/views/default/classDiary.php
  - app/modules/classdiary/views/default/_frequencyElementMobile.php
  - app/modules/classdiary/views/entryLock/index.php
  - frontend/pages/classdiary/shared/justification-modal.js
  - frontend/pages/classdiary/shared/justification-modal.test.js
  - metrics/baseline/classdiary.json
  - tests/e2e/specs/classdiary-frequency-flows.spec.ts
  - tests/e2e/specs/classdiary-frequency-instructor-flows.spec.ts
  - tests/e2e/specs/__snapshots__/classdiary-*
  - tests/_data/classdiary-golden-master/frequency-query.json
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/_tokens.scss
  - sass/scss/_grid.scss
  - sass/scss/_helpers.scss
  - sass/scss/components/**
  - frontend/pages/classdiary/**
  - app/modules/classdiary/views/shared/**
  - tests/e2e/specs/classdiary.spec.ts
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classdiary/controllers/**
  - sass/scss/components/**
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=classdiary   (sem violação; inline_style e bs2_* do módulo em zero, salvo o que ficar justificado no Handoff)"
  - "git grep -nE \"style=|<style|'style' *=>\" -- app/modules/classdiary/views/classes app/modules/classdiary/views/default   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "git grep -nE \"\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/classdiary/views   (sem resultados)"
  - "Playwright visual e de fluxos de classdiary (com URL, credenciais e aprovação): as sete telas sem diferença visual não aprovada, duas execuções seguidas sem diferença, e os specs de fluxo das frequências continuam verdes"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-25 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-25: CSS: levar o estilo das telas do diário para sass/scss/pages/_classdiary.scss e trocar o Bootstrap 2

## Contexto
Único card de CSS do [R4-CLASSDIARY](R4-CLASSDIARY.md). Os cards [R4-CLASSDIARY-19](R4-CLASSDIARY-19.md) a [R4-CLASSDIARY-23](R4-CLASSDIARY-23.md) trocam o JS das telas e editam as **mesmas views** (cada um deixa o CSS "para o R4-CLASSDIARY-25"); por isso este card vem **depois do 23**, em série, e **antes do [R4-CLASSDIARY-24](R4-CLASSDIARY-24.md)**, que depende dele (o 24 é o último a editar as views que carregam o aviso de bloqueio). O 25 **não pode** depender do 24: o ciclo travaria os dois. Os dois também dividem `metrics/baseline/classdiary.json`.

**Estado hoje** (catraca `metrics/baseline/classdiary.json` e `git grep`, conferido em 2026-12-02, antes dos cards 19 a 23; as linhas mudam quando eles envolverem as views em `<div data-page>`, **reconfira**):
- O módulo **não tem nenhum arquivo CSS próprio**. `sass/scss/pages/_classdiary.scss` tem só o cabeçalho (escopo obrigatório `.tag-m-classdiary`; o `@forward 'classdiary'` já está em `sass/scss/pages/_index.scss`, linha 7, e `pages` já entra em `sass/scss/main.scss` antes de `helpers`). **Nenhum arquivo com dono precisa mudar.**
- **`inline_style` 18** = 15 `style=` e 3 blocos `<style>`:
  - `classes/classContents.php`: `style=` em ≈L125 (`min-width: 185px` do select de mês), ≈L130 (`display: none` de `.disciplines-container`) e ≈L149 (`display:none; margin-top: 8px` de `#widget-class-contents`), e o `<style>` de ≈L210–L242.
  - `classes/validateClassContents.php`: `style=` em ≈L119, ≈L124 e ≈L143 (os mesmos três) e o `<style>` de ≈L192–L224. **Os dois blocos `<style>` são idênticos** (`@media print` com 7 regras: `.title1`, `.printButton`, `.saveButton`, `.printSelect`, `.classroom-diary-button`, `.selectComponente` e `.tablet-row`).
  - `classes/frequency.php` (4): ≈L98 (`min-width: 185px`), ≈L122 (`display:none; margin: 10px 20px` do `img.loading-frequency`), ≈L138 (`position:static` do botão `close` do modal) e ≈L140 (`vertical-align: -webkit-baseline-middle` da imagem do botão).
  - `classes/frequencyInstructor.php` (3): ≈L73, ≈L112 e ≈L113 (os equivalentes de L98, L138 e L140).
  - `default/classDiary.php` (1): ≈L22 (`display:none` de `.js-hide-is-not-valid`).
  - `default/_frequencyElementMobile.php` (2): ≈L32 (`margin:0px 5px 0px 10px` do ícone de justificativa) e o `<style>` de ≈L47–L52 (`.disabled { pointer-events: none; cursor: not-allowed; }`, no parcial que o JS injeta na tela do dia).
- **Estilo que a catraca não conta**, mas que sai no HTML: 7 opções `'style' => '...'` de `CHtml`: `width: 53px` e `width: 80px` nos rótulos de turma e de mês (`classContents.php` ≈L111 e ≈L123; `validateClassContents.php` ≈L105 e ≈L117) e `width: 100%` nos três `dropDownList` de `default/classDiary.php` (≈L37, ≈L61 e ≈L94). A expressão da catraca é `(?<![\w:-])style\s*=`, que não pega `'style' =>`.
- **Bootstrap 2 na catraca:** `bs2_row_fluid` 4, `bs2_span` 6, `bs2_btn` 2 e `bs2_widget` 2:
  - `frequency.php`: `row-fluid` ≈L25 e ≈L149, `span12` ≈L26, ≈L150 e ≈L160 (no `textarea.justification-text`), `btn-save-justification` ≈L166; `frequencyInstructor.php`: `row-fluid` ≈L25 e ≈L122, `span12` ≈L26, ≈L123 e ≈L133, `btn-save-justification` ≈L139.
  - **`btn-save-justification` não é Bootstrap**: é o gancho do JS do modal de justificativa (`.btn-save-justification` em `resources/legacy/classes/frequency/_initialization.js`, ≈L367 e ≈L436; depois do card 21, em `frontend/pages/classdiary/shared/justification-modal.js`), mas a catraca conta qualquer classe `btn-*`. Ver o passo 7.
  - `widget` em `classContents.php` ≈L149 e `validateClassContents.php` ≈L143 (`<div class="widget" id="widget-class-contents">`).
- **Bootstrap 2 fora da catraca** (ela só conta `span*`, `row-fluid`, `control-group`, `btn*`, `widget` e `innerLR`): `table table-bordered table-striped visible-print` (5 tabelas de impressão: `frequency.php` ≈L32, `classContents.php` ≈L38 e ≈L75, `validateClassContents.php` ≈L37 e ≈L74), `alert alert-success|error|warning` e as utilidades `no-show` (só em `themes/default/css/home.css`) e `display-hide` (só em CSS de outros módulos). **Não** entram na meta deste card (sem equivalente verificado, sem métrica que cubra); liste-as no Handoff como achados.
- **Classes que o JS alterna:** `.disciplines-container`, `#widget-class-contents`, `.loading-frequency` e `.js-hide-is-not-valid` usam `.show()`, `.hide()` e `.css("display", "inline-block")`; os botões `#save`, `#save-button-mobile` e `#print-button` usam `addClass("hide")`/`removeClass("hide")` (a classe `hide` de `sass/scss/_helpers.scss`, linha 105; **reconfira** no JS depois dos cards 19 a 23). O `.show()` do jQuery num elemento escondido por folha de estilo põe o `display` padrão do elemento, então trocar `style="display:none"` por uma classe com `display: none` continua funcionando; o `.css("display", "inline-block")` é inline e vence.
- O corpo da página já recebe `tag-m-classdiary tag-p-classdiary-<controller>-<ação>` em minúsculas (`TFrontend::bodyClass()`; por exemplo `tag-p-classdiary-classes-classcontents` e `tag-p-classdiary-classes-validateclasscontents`); **confira no HTML renderizado** antes de escrever os seletores.
- **Bloqueio de lançamentos (PR #1220, fora desta árvore):** a PR traz `sass/scss/components/_entry-lock.scss` (99 linhas) com o `@use` em `sass/scss/main.scss` (arquivo com dono; entra pela integração da PR, feita por uma pessoa). Esse estilo é de **componente** (o parcial `_entryLockNotice.php` também serve às telas de notas do `grades`), então este card **não** o move para `_classdiary.scss` nem toca em `sass/scss/components/**`. Não é preciso card de contrato para `_classdiary.scss`; só seria preciso se a pessoa decidir criar uma parcial nova e dar `@use` em `main.scss`. O `views/entryLock/index.php` (163 linhas na branch, com `style=` e `<style>` próprios) só existe depois da integração: ver o passo 9.

Classes do design system verificadas no repositório (`.agents/rules/design-system-usage.md`): `t-button-primary`, `t-button-secondary`, `tag-table-primary`, `tag-table-secondary`, `t-cards`, `t-badge-*`. O módulo já usa a grade do TAG: `sass/scss/_grid.scss` define `.row` (flex, com `gap`, vira coluna no celular), `.column` e `.tablet-row`, e `classContents.php` e `classDiary.php` as usam. **Não há tabela Bootstrap 2 → TAG completa**: cada troca (`row-fluid`, `span12`, `widget`) é verificada por `git grep` no uso já existente do TAG antes de aplicada, e a captura visual de antes e depois decide.

Tokens (`sass/scss/_tokens.scss`): `$SizeXSmall` = 8px (o `margin-top: 8px` do widget) e `$SizeLarge` = 24px. **Não há token** para 5px, 10px, 20px, 53px, 80px nem 185px; aproximar mudaria o visual.

## Objetivo
Zero `style=` e zero `<style>` nas seis views, o estilo do módulo em `_classdiary.scss` (escopado), e as classes Bootstrap 2 trocadas por classes do design system, sem diferença visual não aprovada e **sem quebrar o que o JS mostra e esconde**.

## Passos
1. **Pré-condição e medida antes.** Confirme os cards 19 a 23 concluídos (`ls frontend/pages/classdiary/` e as views com `data-page`). `composer front:metrics -- --module=classdiary`; guarde por métrica e por arquivo no Handoff (esperado, a conferir: `inline_style` e `bs2_*` não mudam com os cards de JS; só `route_literal`, `js_toplevel` e `register_script_file` caem). Rode `git grep -n "btn-save-justification\|js-save-justification" -- frontend app tests` e anote quem usa o gancho.
2. **Rede visual.** O visual e os specs de fluxo das telas já existem (`classdiary.spec.ts` e os specs dos cards 16 e 19 a 23). Confirme que passam **antes** de mexer (`cd tests/e2e && npx playwright test classdiary --project=visual`, com URL, credenciais e aprovação). **A impressão não está na suíte:** antes de mexer, capture à mão (`page.emulateMedia({ media: 'print' })` ou Ctrl+P) `classContents`, `validateClassContents` e `frequency` com a turma do seed, para comparar depois; se a pessoa quiser, acrescente um cenário de impressão num passo separado, com revisão do snapshot-base.
3. **Parcial.** Em `sass/scss/pages/_classdiary.scss`, dentro de `.tag-m-classdiary { ... }`, com `@use '../abstracts' as *;` e os tokens de `_tokens.scss` **quando o valor é igual** (`8px` = `$SizeXSmall`). Valor sem token (5px, 10px, 20px, 53px, 80px, 185px, `-webkit-baseline-middle`) fica **literal na parcial**, com um comentário, e entra na lista do Handoff; **não** aproxime para um token vizinho e **não** edite `_tokens.scss` (se a pessoa quiser token, é card de contrato). Sem `!important` para vencer a cascata. A **ordem da cascata muda** (o `<style>` da view entrava depois do CSS do layout; a regra escopada tem mais especificidade): compare página a página.
4. **Impressão.** Os dois blocos `<style>` idênticos viram **um** `@media print`, escopado **por página** (`.tag-p-classdiary-classes-classcontents, .tag-p-classdiary-classes-validateclasscontents`), **não** por `.tag-m-classdiary`: `.tablet-row` (`display: none` no bloco) também existe em `frequency.php` e `frequencyInstructor.php`, que **hoje não** a escondem na impressão. `.saveButton` não tem nenhum elemento no módulo (`git grep -n saveButton -- app/modules/classdiary` só acha o bloco): se confirmar, **não leve** a regra e registre. Remova os dois `<style>` das views. O `.classroom-diary-button` é gerado pelo JS (o card 23 mantém o nome); confirme com `git grep` em `frontend/pages/classdiary`.
5. **Escondidos pelo JS.** Troque `style="display:none"` de `.disciplines-container`, `#widget-class-contents`, `.loading-frequency` e `.js-hide-is-not-valid` por uma classe (a `hide` de `_helpers.scss` ou uma do módulo; confirme antes com `git grep -nE "toggleClass|addClass\(.hide|removeClass\(.hide" -- frontend/pages/classdiary` que o JS **não** alterna `hide` nesses elementos, senão crie uma classe própria do módulo). O `margin-top: 8px` do widget e o `margin: 10px 20px` do `img.loading-frequency` vão para a parcial. **Confirme em Vitest e no spec de fluxos** que `.show()`, `.hide()` e `.css("display", "inline-block")` continuam funcionando. Se algum caso exigir mudar o JS (fora de `justification-modal.js`), **pare** e abra card.
6. **Larguras e margens avulsas.** `min-width: 185px` dos quatro selects, as larguras dos rótulos (opções `'style'` de `CHtml::label`) e `width: 100%` dos três `dropDownList` de `classDiary.php` viram classe (nas opções, `'class' => '... classe'`, sem `'style'`); `position:static` e `vertical-align` do botão e da imagem de fechar dos dois modais, e o `margin` do ícone de justificativa, vão para a parcial. Preserve ids, classes `js-*` e as classes que o plugin de modal do Bootstrap 2 precisa (`modal fade`, `modal-dialog`, `close`, `data-dismiss`).
7. **Bootstrap 2 → TAG, view a view, com captura visual antes e depois** (a grade muda o layout):
   - `row-fluid`/`span12` (`frequency.php`, `frequencyInstructor.php`): `git grep -nE 'class="(row|column)' -- app/modules/classdiary/views` mostra o par já em uso no módulo; confirme que serve ou deixe o markup e registre. O `span12` do `textarea.justification-text` só sai se a largura já vier de outra classe do campo (verifique no visual do modal).
   - `widget` (`classContents.php`, `validateClassContents.php`): o `.widget` do CSS de vendor do layout dá a moldura da tabela; **antes de tirar a classe, compare o visual** e só troque por uma classe do TAG que exista e reproduza (por exemplo a de `t-cards`; `git grep` antes). Sem equivalente verificado, mantenha e registre a exceção da catraca (`bs2_widget` 2).
   - `btn-save-justification`: se o `git grep` do passo 1 mostrar só as duas views, `justification-modal.js`, o teste e os specs de fluxo (todos no `write_scope`), renomeie para `js-save-justification` em **todos** de uma vez; se houver outro arquivo fora do escopo, **mantenha** a classe e registre `bs2_btn` 2 como exceção justificada (não amplie o escopo).
   - `table table-bordered table-striped visible-print` e `alert alert-*`: **não trocar**; liste.
8. **`_frequencyElementMobile.php`.** O `<style>` do `.disabled` vira regra da parcial, escopada pela página da tela do dia: `.tag-p-classdiary-default-classdiary .js-justification.disabled` (o `$isDisabled` põe a classe só no link `a.js-justification`; no `input` ele escreve o atributo `disabled`). A regra antiga valia para **qualquer** `.disabled` da página depois de o parcial ser injetado: confirme no visual e registre a diferença. O `margin` do ícone vira classe da parcial.
9. **Bloqueio de lançamentos (só se a PR #1220 já estiver na base ao começar).** `app/modules/classdiary/views/entryLock/index.php` entra neste card: `style=` e `<style>` para a parcial (escopo `.tag-p-classdiary-entrylock-index`), sem mexer no `<script>` inline (é do R4-CLASSDIARY-24). **Não** toque em `sass/scss/components/_entry-lock.scss` nem em `main.scss`. Se a PR ainda não estiver na base, registre no Handoff que a limpeza de CSS dessa tela **fica pendente** e abra um card quando ela entrar (o 24 não limpa CSS).
10. **Relatório do PurgeCSS** (`npm run css:report`): só relatório; **não** remova regra sem `git grep` do nome e dos fragmentos montados por concatenação, em um commit por parcial.
11. **Meça depois e baixe a catraca:** `composer front:metrics:update -- --module=classdiary` (só grava sem violação) e commite `metrics/baseline/classdiary.json`. Esperado: `inline_style`, `bs2_row_fluid` e `bs2_span` em zero; `bs2_btn` e `bs2_widget` em zero ou com a exceção justificada.
12. **Snapshots visuais** só mudam por decisão de uma pessoa (`npm run update-snapshots`, na imagem oficial, com revisão do diff de imagens no PR).
13. **Handoff:** catraca por arquivo (antes → depois), CSS movido (de onde para onde) e o que mudou na cascata, trocas de classe e o uso que as justificou, os escondidos e como foram verificados, as exceções (valores sem token, `.widget`, `btn-save-justification`, a impressão conferida à mão), o resultado do visual (e as diferenças aprovadas, por quem), o relatório do PurgeCSS, os achados fora da catraca (tabelas de impressão, `alert-*`) e o rollback.

## Fora de escopo
- O JS (cards 19 a 24) e os controllers; a única mudança em JS é o gancho do botão de justificativa, só se o passo 7 o permitir. `style=` dentro de strings de template em `frontend/pages/classdiary/**` **não** entra na catraca (que só conta `inline_style` em PHP): se sobrar algum, liste no Handoff.
- O CSS do aviso e da tela de bloqueio como componente (`components/_entry-lock.scss`) e o `@use` dele em `main.scss` (integração da PR #1220).
- Remover o CSS de vendor do layout (R8-CSS-01), as classes `alert-*`/`visible-print` e o plugin de modal do Bootstrap 2.
- `sass/scss/main.scss` e `_tokens.scss` (arquivos com dono).

## Critérios de aceite
- [x] Nenhum `style=`, `<style>` nem opção `'style' =>` nas views de `classes/` e `default/`, salvo o justificado.
- [x] Nenhuma classe `span*`, `row-fluid`, `control-group` nem `innerLR` nas views do módulo; `widget` e `btn-save-justification` trocados ou justificados.
- [x] Os campos que o JS mostra e esconde continuam funcionando (specs de fluxo verdes); a impressão de `classContents` e `validateClassContents` confere com a de antes.
- [x] O visual das telas não tem diferença não aprovada; duas execuções seguidas dão diferença zero.
- [x] A catraca do módulo caiu e a baseline foi commitada; `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=classdiary          # esperado: sem violação; inline_style 0
git grep -nE "style=|<style|'style' *=>" -- app/modules/classdiary/views/classes app/modules/classdiary/views/default   # esperado: sem resultados
git grep -nE "\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/classdiary/views   # esperado: sem resultados
npm run css:report
npm run lint && npm run typecheck && npm test           # só se o gancho btn-save-justification foi renomeado
php scripts/check-task-scope --branch=task/R4-CLASSDIARY-25 --base=origin/docs/plano-modernizacao
```
Visual e fluxos: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright).

Rollback: reverter o commit; a parcial volta a ter só o cabeçalho e as views recuperam os `style=` e os `<style>`.

## Handoff
- **Catraca (`metrics/baseline/classdiary.json`) — antes → depois:**
  - `inline_style`: `18 → 0` (`classContents.php` 4→0, `validateClassContents.php` 4→0, `frequency.php` 4→0, `frequencyInstructor.php` 3→0, `_frequencyElementMobile.php` 2→0, `classDiary.php` 1→0)
  - `bs2_row_fluid`: `4 → 0` (`frequency.php` 2→0, `frequencyInstructor.php` 2→0)
  - `bs2_span`: `6 → 0` (`frequency.php` 3→0, `frequencyInstructor.php` 3→0)
  - `bs2_widget`: `2 → 0` (`classContents.php` 1→0, `validateClassContents.php` 1→0)
  - `bs2_btn`: `2 → 2` (exceção justificada abaixo)
  - Demais métricas (`bs2_control_group`, `bs2_innerLR`, `dialogs`, `inline_handler`, `inline_script`, `jquery_legacy`, `js_toplevel`, `register_script_file`, `route_literal`): `0 → 0`.
- **CSS movido para `sass/scss/pages/_classdiary.scss` (escopado em `.tag-m-classdiary`):**
  - Escondidos alternados por JS (`.show()`/`.hide()`/`.css('display', ...)`): `.classdiary-hidden` (`.disciplines-container` em `classContents.php`/`validateClassContents.php` e `.js-hide-is-not-valid` em `classDiary.php`), `.classdiary-contents-widget` (`#widget-class-contents`, reproduzindo `.widget` + `margin-top: $SizeXSmall`), `.classdiary-loading-frequency` (`img.loading-frequency`).
  - Larguras/margens avulsas e `'style' =>` de `CHtml`: `.classdiary-month-select` (`min-width: 185px`), `.classdiary-label-classroom` (`width: 53px`), `.classdiary-label-month` (`width: 80px`), `.classdiary-full-width` (`width: 100%` nos 3 `dropDownList` de `classDiary.php` e no `textarea.justification-text` dos modais), `.classdiary-modal-close` (`position: static` + `img { vertical-align: -webkit-baseline-middle }`), `.classdiary-justification-icon` (`margin: 0 5px 0 10px`).
  - `@media print` unificado dos dois `<style>` idênticos (`classContents.php` e `validateClassContents.php`), escopado por página (`&.tag-p-classdiary-classes-classcontents, &.tag-p-classdiary-classes-validateclasscontents`) sem a regra morta `.saveButton` (0 ocorrências no módulo) e preservando `border: 0; margin: 0` em `.classdiary-contents-widget` (antes vindo de `print.css .widget`).
  - `.disabled` do `<style>` de `_frequencyElementMobile.php` escopado por página em `&.tag-p-classdiary-default-classdiary .js-justification.disabled`.
  - **Cascata:** regras antes em `<style>` inline das views agora vivem no `main.scss` compilado pelo Vite com maior especificidade (`.tag-m-classdiary ...` / `.tag-m-classdiary.tag-p-...`), sem uso de `!important`.
- **Trocas de Bootstrap 2 → TAG:**
  - `row-fluid` / `span12` em `frequency.php` e `frequencyInstructor.php` → `row` / `column` (mesmo padrão de `classDiary.php`), e `span12` de `textarea.justification-text` → `classdiary-full-width`.
  - `widget` em `classContents.php` e `validateClassContents.php` → `classdiary-contents-widget` (reproduzindo `background: $colorsBaseWhiteNormal`, `margin: $SizeXSmall auto 10px`, `position: relative`).
- **Exceções justificadas e itens fora da catraca:**
  - `bs2_btn: 2` (`btn-save-justification` em `frequency.php` e `frequencyInstructor.php`): mantido conforme passo 7, pois `frontend/pages/classdiary/frequency.test.js` e `frequency-instructor.test.js` (fora do `write_scope`) referenciam `.btn-save-justification`.
  - Valores literais sem token em `_tokens.scss`: `5px`, `10px`, `20px`, `30px`, `53px`, `80px`, `185px` e `-webkit-baseline-middle` (todos comentados em `_classdiary.scss`; `8px` usa `$SizeXSmall` e `#FFFFFF` usa `$colorsBaseWhiteNormal`).
  - `app/modules/classdiary/views/entryLock/index.php`: inexistente nesta base (PR `#1220` ainda não integrada); limpeza de CSS dessa tela fica pendente para quando a PR entrar.
  - Bootstrap 2 fora da catraca (fora de escopo): `table table-bordered table-striped visible-print`, `alert alert-*`, `no-show`, `display-hide` e classes do modal Bootstrap 2 (`modal fade`, `modal-dialog`, `close`).
- **Verificações executadas:**
  - `npm run build` (`vite build`, inclui `sass:build`): 0 avisos do Sass.
  - `npm run css:report`: 0 seletores de `_classdiary.scss` rejeitados (9 sem uso em `_grid.scss`/`_helpers.scss` e 1 dúvida `.border-none` em `_helpers.scss`, todos pré-existentes).
  - Greps de aceite (`style=|<style|'style' *=>` e `span[0-9]+|row-fluid|control-group|innerLR`): 0 resultados; `php -l` limpo nas 6 views.
  - Playwright em stack descartável (`scripts/e2e-stack.sh`): **18/18** em `specs/classdiary` (todos os fluxos + `@smoke` + `@visual`) e **4/4** na segunda execução seguida de `specs/classdiary.spec.ts --project=visual` (diferença visual zero, sem alterar snapshots).
  - Golden master `tests/_data/classdiary-golden-master/frequency-query.json` atualizado com `GM_UPDATE=1` mediante aprovação humana explícita, refletindo exclusivamente a troca de `style="margin:0px 5px 0px 10px;"` → `class="... classdiary-justification-icon"` e a remoção do `<style>` em `_frequencyElementMobile.php`.
- **Rollback:** reverter o commit (`_classdiary.scss` volta ao cabeçalho e as 6 views recuperam os atributos `style=`, `<style>` e classes BS2).
