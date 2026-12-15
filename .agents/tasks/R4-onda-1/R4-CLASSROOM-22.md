---
id: R4-CLASSROOM-22
title: "classroom (CSS-2): levar o estilo do formulário da turma para _classroom.scss e trocar o Bootstrap 2 do _form.php"
release: R4
module: classroom
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-21]
size: M
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 1, CSS)"
write_scope:
  - sass/scss/pages/_classroom.scss
  - app/modules/classroom/views/default/_form.php
  - metrics/baseline/classroom.json
  - tests/e2e/specs/__snapshots__/classroom-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - frontend/pages/classroom/**
  - tests/e2e/specs/classroom.spec.ts
  - tests/e2e/specs/classroom-flows.spec.ts
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classroom/controllers/**
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=classroom   (zero inline_style no módulo e bs2_* em queda, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/classroom/views/default   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright (com URL, credenciais e aprovação): formulário (nova e edição), fluxos de criar e editar e a aba de alunos sem diferença visual não aprovada; o JS continua alternando os campos escondidos"
---

# R4-CLASSROOM-22: classroom (CSS-2): levar o estilo do formulário da turma para _classroom.scss e trocar o Bootstrap 2 do _form.php

## Contexto
Último card de CSS do [R4-CLASSROOM](R4-CLASSROOM.md), depois do [R4-CLASSROOM-21](R4-CLASSROOM-21.md) (que tirou o estilo de lista e lotes e criou o começo de `sass/scss/pages/_classroom.scss`) e de todo o JS ([R4-CLASSROOM-19](R4-CLASSROOM-19.md) e [R4-CLASSROOM-20](R4-CLASSROOM-20.md)): o `_form.php` só pode mudar de classe depois que o JS parou de depender dos seletores atuais, e os dois cards de JS e este mexem no mesmo arquivo, por isso rodam em série.

**Estado hoje** (`git grep` na árvore sem a integração com o SEDSP, depreciada no PR #1354; confira com a catraca): `_form.php` (≈1146 linhas) tem **11 `style=`** e **1 bloco `<style type="text/css" media="print">`** (≈L895–899, o mesmo `a[href]:after { content: "" !important; }` dos lotes), com `bs2_btn` 5, `bs2_control_group` 10, `bs2_row_fluid` 3, `bs2_span` 2 e `bs2_widget` 2 (`inline_style` 12). Os `style=`, por tipo (linhas de hoje):
- **escondidos que o JS alterna** (`display:none`): `.loading-disciplines` (≈L211, também `position: fixed` e margem), `.reports_cards` (≈L774) e `.regent-teacher-container` (≈L1049); o JS usa `.show()`, `.hide()`, `.fadeIn()` e `.css("display", ...)`;
- **escondidos decididos no PHP** (≈L281 e ≈L299): `style="<?= condição ? '' : 'display:none;' ?>"`;
- **tabela e cartão** (`display: table` ≈L900, `margin-top` ≈L891);
- **ícones**: `margin: 0` nos ícones de ajuda (≈L364 comentado, ≈L440 e ≈L1012) e cor do ícone (≈L945).

Classes do design system verificadas: `t-button-primary`, `t-button-secondary`, `tag-table-primary`, `tag-table-secondary`, `t-cards`, `t-badge-*`; o formulário já usa `t-field-*` e `t-tabs__*`. **Não invente** equivalências para `control-group`, `row-fluid`, `span*`, `widget`, `btn btn-*`: `git grep` o uso existente de cada classe do TAG antes de aplicar. Há uma classe utilitária `no-show` em uso (`alert classroom-alert no-show`, ≈L54); confirme em `sass/scss` se serve para os "escondidos" antes de criar outra.

## Objetivo
Zero `style=` e zero `<style>` no `_form.php`, o estilo do formulário em `_classroom.scss` (escopado), e as classes Bootstrap 2 trocadas, sem diferença visual não aprovada e **sem quebrar o que o JS mostra e esconde**.

## Passos
1. **Meça antes** (`composer front:metrics -- --module=classroom`) e confirme o visual atual: **edição** da turma de seed, **nova** turma, aba de alunos e o formulário de lote já migrado (card 21). O visual é o árbitro; o diálogo de professor só aparece por interação (o spec de fluxos do card 17 o abre).
2. **Parcial:** em `_classroom.scss`, dentro de `.tag-m-classroom { ... }` (ou `.tag-p-classroom-default-update` onde for só da edição), com tokens e sem `!important` para vencer a cascata. O bloco de impressão segue a decisão do card 21.
3. **Escondidos pelo JS:** troque `style="display:none"` por uma classe que a parcial define como `display: none`, **e confirme em Vitest/Playwright que `.show()`, `.fadeIn()` e `.css("display", ...)` dos cards 19 e 20 continuam funcionando** (jQuery restaura o `display` padrão; o `.loading-disciplines` é forçado para `inline-block` pelo JS). Se algum caso exigir mudar o JS, **pare** e abra card (o JS não está no `write_scope` deste).
4. **Escondidos pelo PHP** (≈L281 e ≈L299): troque o `style` condicional por uma classe condicional (`<?= condição ? '' : 'no-show' ?>` ou a equivalente confirmada) e confirme que o `change` de etapa (que mostra e esconde `#prosic-container` e `#turma-alternancia-container`) segue funcionando.
5. **Trocas de classe** (Bootstrap 2 → TAG) view a view, com captura visual antes e depois quando mexer em grade (`row-fluid`/`span*`); preserve ids e classes `js-*` que o JS e o spec usam (`#Classroom_week_days`, `.js-assistance-types-container`, `#teachingdata-dialog-form`, `#js-t-sortable`, `#js-alphabetic-order`...). Os modais usam o JS do Bootstrap 2 (`data-toggle`, `modal`): **mantenha** as classes que o plugin precisa (`modal fade`, `modal-dialog`, `close`, `data-dismiss`).
6. **Relatório do PurgeCSS** só como relatório, e só remova regra com `git grep` do nome e dos fragmentos montados por concatenação, em um commit por parcial.
7. **Catraca:** `composer front:metrics:update -- --module=classroom` e commite `metrics/baseline/classroom.json`; o módulo fecha com `inline_style` zero e `bs2_*` em queda (zero onde der).
8. **Snapshots visuais** só mudam por decisão de uma pessoa (imagem oficial do Playwright, diff de imagens no PR).
9. **Handoff:** catraca por arquivo (antes → depois), CSS movido e mudança de cascata, trocas de classe e o uso que as justificou, os escondidos e como foram verificados, visual (e diferenças aprovadas, por quem), PurgeCSS, e rollback (reverter o commit).

## Fora de escopo
- O JS e os controllers (cards 19 e 20; se um escondido exigir mudar o JS, abra card).
- As telas de lista e lote (card 21), `create.php` e `update.php`.
- Remover o CSS de vendor do layout (R8-CSS-01); trocar jQuery UI ou o modal do Bootstrap.
- `sass/scss/main.scss` (arquivo com dono).

## Critérios de aceite
- [ ] Nenhum `style=`, `<style>` ou classe Bootstrap 2 no `_form.php` (e no módulo, somando o card 21), salvo o justificado.
- [ ] Os campos que o JS mostra e esconde continuam funcionando (spec de fluxos verde).
- [ ] O visual da edição e da nova turma não tem diferença não aprovada; duas execuções seguidas dão diferença zero.
- [ ] A catraca do módulo caiu e a baseline foi commitada; `sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=classroom          # esperado: sem violação, inline_style 0
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/classroom/views/default   # esperado: sem resultados
npm run css:report
php scripts/check-task-scope --branch=task/R4-CLASSROOM-22 --base=origin/docs/plano-modernizacao
```
Visual e fluxos: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff

**Feito**
- `_form.php` sem `style=`, `<style>` e `'style' =>` em arrays PHP; o estilo foi para `sass/scss/pages/_classroom.scss` (escopado em `.tag-m-classroom`, tokens `$colorsBaseWhiteNormal`/`$colorsBaseProductNormal` (e `$SizeXSmall` do card 21); valores sem token comentados). O `<style media="print">` seguiu o padrão do card 21 (`@media print { a[href]::after { content: none } }`, escopado em `tag-p-classroom-default-create`/`update`, sem `!important`).

**Catraca do módulo (antes → depois)**
| Métrica | Antes | Depois |
|---|---|---|
| inline_style | 12 | 0 |
| bs2_control_group | 10 | 0 |
| bs2_row_fluid | 3 | 0 |
| bs2_span | 2 | 0 |
| bs2_widget | 2 | 0 |
| bs2_btn | 7 | 4 |
Por arquivo: `_form.php` zerou tudo exceto `bs2_btn` 5→2 (botões dos modais); `index.php` segue com `bs2_btn` 2 (dropdown, card 21).

**Trocas de classe (todas viram classes escopadas, pois não há classe TAG com o mesmo efeito; o efeito efetivo foi lido nos CSS que o layout carrega: bootstrap.min, template, template2, home, print)**
- `widget widget-tabs border-bottom-none` → `classroom-form-panel`; `widget-body form-horizontal` → `form-horizontal` (mantida: zera a margem dos `select`).
- `control-group` → `classroom-form-group` (formulário; com `:last-child { margin-bottom: 0 }`, como o tema) e `classroom-dialog-group` (diálogo de professor, fora do `.form-horizontal`); `control-group hidden` → `hidden`.
- `row-fluid` → `classroom-form-row` (com `padding-bottom: 40px` em `.tab-pane`, que o tema aplicava ao `.row-fluid`); `span12` → `classroom-form-col`.
- `widget` + `margin-top` (`#widget-StudentsList`) e `display: table` → `classroom-students-panel`/`classroom-students-table` (do card 21).
- Ícones de ajuda → `classroom-help-icon` (25x25, `margin: 0`); `fa-eye` → `classroom-student-file-icon` (token); label do regente → `classroom-inline-label`.
- `'style' => 'width: ...'` em 9 selects com `t-field-select__input` removido (`sass/scss/components/_field-select2.scss` impõe `width: 100% !important` no `.t-field-select`); nos 2 selects de regra de avaliação, `classroom-grade-rules-select`.

**Escondidos e como foram verificados**
- Pelo JS: `.loading-disciplines`, `.regent-teacher-container` viraram classe `display: none`; o JS (`.show()`, `.hide()`, `.css('display', ...)`) segue funcionando (inline vence a classe). `.reports_cards` não tem JS que o mostre: `no-show`.
- Pelo PHP (`#prosic-container`, `#turma-alternancia-container`): classe condicional `no-show`; o `change` de etapa usa `.show()`/`.hide()` (mesmo padrão de `.classroom-alert no-show`).
- Nenhum caso exigiu mudar o JS. Conferido por leitura de `frontend/pages/classroom/shared/**`, Vitest (67/67) e pelo `classroom-flows` (9/9) no Playwright.
- `no-show` vem de `themes/default/css/home.css` (carregado pelo layout `fullmenu.php`), não de `sass/scss`: dependência registrada.

**Mantido e justificado**
- Dropdown "Menu" do `index.php` (`btn-group`/`dropdown-toggle`) e Bootstrap-JS dos modais (`modal fade`, `data-toggle`, `close`, `data-dismiss`): sem equivalente no TAG; card de contrato sugerido para o dropdown.
- `table table-bordered table-striped` e `form-horizontal`: fora da catraca e do aceite.
- `!important` único: `.classroom-grade-rules-select { width: 100% !important }`. O select2 (`width: 'resolve'`) copia o `width` do atributo `style` para um estilo inline no contêiner; só `!important` vence um estilo inline do plugin (o `.t-field-select__input` faz o mesmo).

**Visual (Playwright, stack descartável, snapshots intactos)**
- 1ª rodada (commit inicial): classroom-form e classroom-edit divergiam 20px (o último `.control-group` tinha margem 0 no tema) e as abas 3 e 4 ficavam 40px mais curtas (padding do `.tab-pane .row-fluid`, fora do snapshot, achado por medição contra a base). Corrigido no CSS por decisão da pessoa (diferença = ajustar o CSS).
- Final: visual de classroom 6/6 duas vezes com diferença zero; smoke 6/6; classroom-flows 9/9. Abas 2, 3, 4 e 5 e o diálogo de professor conferidos por medida contra a base (idênticos).

**Gates**
| Comando | Resultado |
|---|---|
| `npm run build` | sem avisos do Sass (o `composer run sass:build` falha localmente por montagem do Docker) |
| `php scripts/frontend-metrics --module=classroom` | sem violação, baseline baixada |
| `git grep` do aceite em `views/default` | sem resultados |
| `npm run css:report` | 10 seletores em 2 parciais (`_grid`, `_helpers`), 0 em `_classroom.scss`; nada removido |
| `php -l`, php-cs-fixer em `_form.php` | OK |
| Playwright | ver acima |

**Pendências e issues sugeridas**
- Card de contrato para o dropdown do `index.php`; remover `no-show` do `home.css` para o design system quando o R8-CSS-01 chegar.

**Riscos e rollback**
- Diálogo com "professor regente" visível e impressão não foram capturados. Rollback: reverter o commit.
