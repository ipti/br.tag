---
id: R4-CLASSROOM-21
title: "classroom (CSS-1): levar o estilo da lista e das telas de lote para sass/scss/pages/_classroom.scss e trocar o Bootstrap 2"
release: R4
module: classroom
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-14, R4-CLASSROOM-20]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 1, CSS)"
write_scope:
  - sass/scss/pages/_classroom.scss
  - app/modules/classroom/views/default/index.php
  - app/modules/classroom/views/default/batchupdate.php
  - app/modules/classroom/views/default/batchupdatenrollment.php
  - app/modules/classroom/views/default/batchupdatetotal.php
  - app/modules/classroom/views/default/batchupdatetransport.php
  - metrics/baseline/classroom.json
  - tests/e2e/specs/__snapshots__/classroom-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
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
  - "php scripts/frontend-metrics --module=classroom   (inline_style e bs2_* das cinco views em queda, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/classroom/views/default/index.php app/modules/classroom/views/default/batchupdate*.php   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): lista e as telas de lote sem diferença não aprovada, duas execuções seguidas sem diferença"
---

# R4-CLASSROOM-21: classroom (CSS-1): levar o estilo da lista e das telas de lote para sass/scss/pages/_classroom.scss e trocar o Bootstrap 2

## Contexto
Primeiro card de CSS do [R4-CLASSROOM](R4-CLASSROOM.md): as cinco views pequenas (`index.php` e as quatro `batchupdate*.php`); o formulário grande fica para o [R4-CLASSROOM-22](R4-CLASSROOM-22.md). Os dois dividem a parcial `sass/scss/pages/_classroom.scss` e o `metrics/baseline/classroom.json`, por isso rodam em série. Depende do [R4-CLASSROOM-14](R4-CLASSROOM-14.md) (que mexeu nas telas de lote, para tirar a consulta de dentro delas) e do [R4-CLASSROOM-20](R4-CLASSROOM-20.md) (último a editar a baseline e a catraca de JS). Os números abaixo são da árvore sem a integração com o SEDSP (depreciada no PR #1354): a lista perdeu o modal e o botão de sincronização, e o JS da página.

**Estado hoje (catraca `metrics/baseline/classroom.json` e `git grep`):**
- O módulo **não tem nenhum arquivo CSS**: `sass/scss/pages/_classroom.scss` tem só o cabeçalho (escopo obrigatório `.tag-m-classroom`; o `@forward 'classroom'` já está em `sass/scss/pages/_index.scss`).
- `index.php` (159 linhas): nenhum `style=` no HTML e `bs2_btn` 2 (`btn-group` e `btn dropdown-toggle`, ≈L33–34), `bs2_row_fluid` 1 (≈L14), `bs2_span` 1 (`span12`, ≈L15), `bs2_widget` 1 (≈L59). Há ainda 2 opções `'style' => '...'` dentro da configuração do `CGridView` (≈L129, `margin-right: 20px`, e ≈L136, `text-align: center`) que a catraca **não** conta mas que geram `style` no HTML: leve-as para classes (ou `htmlOptions` com classe) no mesmo passo.
- Cada `batchupdate*.php`: 2 `style=` e **1 bloco `<style type="text/css" media="print">`** (`a[href]:after { content: "" !important; }`: `batchupdate.php` ≈L40–44, `batchupdatenrollment.php` ≈L30–34, `batchupdatetotal.php` ≈L40–44 e `batchupdatetransport.php` ≈L40–44), `bs2_btn` 3, `bs2_innerLR` 1, `bs2_row_fluid` 1, `bs2_widget` 2.
- Total desta fatia (soma por leitura da árvore pós-#1354; **confira** com `composer front:metrics -- --module=classroom` antes de começar): `inline_style` 0 + 4 × 3 = 12; `bs2_btn` 2 + 12 = 14; `bs2_row_fluid` 1 + 4 = 5; `bs2_widget` 1 + 8 = 9; `bs2_innerLR` 4; `bs2_span` 1.
- O corpo da página já recebe `tag-m-classroom tag-p-classroom-default-<ação>` (`TFrontend::bodyClass()`); confira no HTML renderizado.

Classes do design system verificadas no repositório (`.agents/rules/design-system-usage.md`): `t-button-primary`, `t-button-secondary`, `tag-table-primary`, `tag-table-secondary`, `t-cards`, `t-badge-*`. **Não há tabela Bootstrap 2 → TAG completa**: cada troca (`row-fluid`, `span12`, `widget`, `innerLR`, `btn btn-primary`, `table table-bordered table-striped`) é verificada por `git grep` no uso já existente do TAG antes de ser aplicada.

## Objetivo
Zero `style=` e zero `<style>` nas cinco views, o que for estilo do módulo em `_classroom.scss` (escopado), e as classes Bootstrap 2 trocadas por classes do design system, sem diferença visual não aprovada.

## Passos
1. **Meça antes:** `composer front:metrics -- --module=classroom`; guarde por métrica e por arquivo no Handoff.
2. **Rede visual:** as telas de lista e de lote estão no `classroom.spec.ts` (card 17) com snapshot-base. Confirme que passam **antes** de mexer (`npx playwright test --project=visual classroom`, com URL, credenciais e aprovação).
3. **Parcial:** em `sass/scss/pages/_classroom.scss`, dentro de `.tag-m-classroom { ... }`, com `@use '../abstracts' as *;` e os tokens de `_tokens.scss` (sem cor nem espaçamento avulso; se faltar token, **pare** e abra card de contrato). Mova os 4 blocos de impressão para `@media print { a[href]::after { content: none; } }` escopado. O `!important` do bloco original existe para vencer a regra de impressão do vendor: confira se ainda é preciso (**sem** `!important` se o escopo basta; se não bastar, deixe-o **e** registre o motivo). A **ordem da cascata muda** (o CSS da view entrava antes do do layout): compare página a página.
4. **Views, uma a uma:** troque `row-fluid`/`span12`/`widget`/`innerLR` e os botões `btn btn-*` por classes do design system verificadas; mova os `style=` para a parcial (`style=` solto de uma linha pode ficar, justificado); **preserve** os seletores que o JS usa (`js-tag-table`, ids como `#students`, `#StudentsList`, `data-*`) e o markup do `CGridView`.
5. **Relatório do PurgeCSS** (`npm run css:report`): só como relatório; **não** remova regra sem `git grep` do nome e dos fragmentos montados por concatenação, em um commit por parcial.
6. **Meça depois e baixe a catraca:** `composer front:metrics:update -- --module=classroom` (só grava sem violação) e commite `metrics/baseline/classroom.json`.
7. **Snapshots visuais** só mudam por decisão de uma pessoa (`npm run update-snapshots`, na imagem oficial, com revisão do diff de imagens no PR).
8. **Handoff:** a catraca por arquivo (antes → depois), o CSS movido (de onde para onde) e o que mudou na cascata, as trocas de classe e o uso que as justificou, o resultado do visual (e diferenças aprovadas, por quem), o relatório do PurgeCSS e o rollback (reverter o commit; a parcial volta a ter só o cabeçalho).

## Fora de escopo
- O `_form.php` e o JS (card 22 e cards 19 e 20), as views `create.php` e `update.php`.
- Remover o CSS de vendor do layout (R8-CSS-01) e reescrever o `CGridView`/datatable (R4-FRONT-01).
- `sass/scss/main.scss` (arquivo com dono; a parcial já está no `@forward`).

## Critérios de aceite
- [ ] Nenhum `style=`, `<style>` ou classe Bootstrap 2 (`span*`, `row-fluid`, `control-group`, `innerLR`) nas cinco views, salvo o justificado.
- [ ] O visual de lista e de lote não tem diferença não aprovada; duas execuções seguidas dão diferença zero.
- [ ] A catraca do módulo caiu e a baseline foi commitada.
- [ ] `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=classroom          # esperado: sem violação
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/classroom/views/default/index.php app/modules/classroom/views/default/batchupdate*.php   # esperado: sem resultados
npm run css:report
php scripts/check-task-scope --branch=task/R4-CLASSROOM-21 --base=origin/docs/plano-modernizacao
```
Visual: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff

**Feito**
- As 5 views (`index.php`, `batchupdate*.php`) sem `style=`, `<style>` e sem `row-fluid`/`span*`/`innerLR`/`widget`; o estilo do módulo foi para `sass/scss/pages/_classroom.scss`, escopado em `.tag-m-classroom`, com tokens onde existem. Os 4 `<style media="print">` viraram um `@media print { a[href]::after { content: none } }` escopado nas 4 classes de página de lote (sem `!important`: o escopo (0,2,1) vence a regra do vendor (0,1,1)). As 2 opções `'style'` do `CGridView` viraram classes (`classroom-action-edit`, `classroom-actions-col`).

**Catraca do módulo (antes → depois)**
| Métrica | Antes | Depois |
|---|---|---|
| inline_style | 24 | 12 |
| bs2_btn | 19 | 7 |
| bs2_innerLR | 4 | 0 |
| bs2_row_fluid | 8 | 3 |
| bs2_span | 3 | 2 |
| bs2_widget | 11 | 2 |
Por arquivo: os 4 `batchupdate*.php` saíram da baseline (tudo 0); `index.php` ficou só com `bs2_btn` 2 (o dropdown "Menu"). O que sobra (12 `inline_style`, 3 `row_fluid`, 2 `span`, 2 `widget`, 5 `btn`) é do `_form.php` (card 22).

**Trocas de classe e o uso que as justifica**
- `row-fluid` + `span12` (index) → `row` + `column clearfix`: mesmo mapeamento do R4-STUDENT-28 (`student/index.php`).
- `widget clearmargin`/`widget-body` (index) → `classroom-list-panel`; `innerLR` (lote) → `classroom-batch`; `widget` (lote) → `classroom-batch-panel`/`classroom-students-panel`; `row-fluid` (lote) → `classroom-batch-row`; `display: table` → `classroom-students-table`: não há classe equivalente no TAG, o padrão é o do `.student-table-panel`/`.classdiary-contents-widget`.
- `btn btn-icon btn-primary` (submit) → `t-button-primary classroom-batch-submit`: precedente `schoolreport/views/default/login.php`; altura fixada em 30px nas telas de lote (a do botão antigo) para o rodapé da tabela não crescer 4px.
- Valores efetivos conferidos nos CSS que o layout carrega (`template2.css` zera o padding do `.widget-body`; `.innerLR` efetivo é `48px 10px 0`; `form-horizontal` mantida no container porque zera a margem dos `select`).

**Justificado e mantido**
- Dropdown "Menu" do `index.php` (`btn-group` e `btn dropdown-toggle`, `bs2_btn` 2): não há equivalente no TAG e o CSS responsivo do vendor depende dessas classes (mesmo uso em instructor, professional, stages, curricularcomponents). Precisa de card de contrato.
- `table table-bordered table-striped` e `form-horizontal` nos lotes: não entram na catraca nem no `git grep` do aceite; trocar por `tag-table-*` mudaria o aspecto e não há mapeamento verificado.

**Visual (Playwright, stack descartável, sem atualizar snapshot)**
- 1ª rodada com o CSS inicial: lista e 3 lotes divergiam (padding extra de 10px e 48 vs 55px do `innerLR`, `form-horizontal` removida, botão 4px mais alto). Corrigido no CSS por decisão da pessoa (diferença = ajustar o CSS, sem regravar snapshot).
- Versão final: visual de classroom 6/6 duas vezes seguidas com diferença zero; smoke de classroom 18/18; classroom-flows 9/9. Nenhum snapshot foi alterado.

**Gates**
| Comando | Resultado |
|---|---|
| `composer run sass:build` | falhou no container (erro de montagem do Docker); `npm run build` equivalente sem avisos do Sass |
| `php scripts/frontend-metrics --module=classroom` | sem violação, baseline baixada |
| `git grep` do aceite nas 5 views | sem resultados |
| `npm run css:report` | 10 seletores em 2 parciais, 0 em `_classroom.scss`; nada removido |
| `php -l`, php-cs-fixer nas views | OK |
| Playwright visual/smoke/flows | ver acima |

**Pendências e issues sugeridas**
- Card de contrato para o dropdown (`btn-group`/`dropdown-toggle`) do `index.php`.

**Riscos e rollback**
- A altura de 30px do botão e os paddings foram ajustados medindo diffs, sem token. Rollback: reverter o commit (a parcial volta a ter só o cabeçalho).
