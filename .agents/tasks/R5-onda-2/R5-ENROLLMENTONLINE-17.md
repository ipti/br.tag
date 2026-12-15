---
id: R5-ENROLLMENTONLINE-17
title: "enrollmentonline (CSS-2): levar o estilo das listas (eventos, pedidos, turmas e lista do responsável) para _enrollmentonline.scss e trocar o Bootstrap 2"
release: R5
module: enrollmentonline
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-16, R5-ENROLLMENTONLINE-12]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_enrollmentonline.scss
  - app/modules/enrollmentonline/views/default/index.php
  - app/modules/enrollmentonline/views/enrollmentonlinepreenrollmenteventonline/index.php
  - app/modules/enrollmentonline/views/enrollmentonlinepreenrollmenteventonline/_form.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/index.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/studentlist.php
  - metrics/baseline/enrollmentonline.json
  - tests/e2e/specs/__snapshots__/enrollmentonline-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - tests/e2e/specs/enrollmentonline.spec.ts
  - tests/e2e/specs/enrollmentonline-flows.spec.ts
  - themes/default/css/template.css
  - themes/default/css/template2.css
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/enrollmentonline/controllers/**
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=enrollmentonline (inline_style e bs2_* das cinco views em queda, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/enrollmentonline/views/default app/modules/enrollmentonline/views/enrollmentonlinepreenrollmenteventonline app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/index.php app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/studentlist.php   (sem resultados, salvo o justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): telas de lista sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-17 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-17: enrollmentonline (CSS-2): levar o estilo das listas (eventos, pedidos, turmas e lista do responsável) para _enrollmentonline.scss e trocar o Bootstrap 2

## Contexto
Segundo card de CSS do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md): as telas de **lista** do módulo, que usam o layout `fullmenu` do TAG (exceto o `StudentList`, que usa o design system direto). O formulário grande da pré-matrícula e o do evento (`_form.php` do aluno) ficam para o [card 18](R5-ENROLLMENTONLINE-18.md). Roda depois do [card 16](R5-ENROLLMENTONLINE-16.md) (parcial pronta) e do [card 12](R5-ENROLLMENTONLINE-12.md) (que mexeu em `studentlist.php`).

**Estado hoje (catraca `metrics/baseline/enrollmentonline.json`, conferir com `composer front:metrics -- --module=enrollmentonline` antes de começar):**
- `views/default/index.php`: `bs2_row_fluid` 1, `bs2_span` 1 (`span12`), `bs2_widget` 1 (`widget clearmargin`/`widget-body`); colunas `raw` do `CGridView` (escapadas no card 04) e `updateButtonOptions`/`htmlOptions` com `'style' => '...'` (opções do `CGridView` que a catraca **não** conta mas geram `style` no HTML: leve-as para classes).
- `views/enrollmentonlinepreenrollmenteventonline/index.php`: `bs2_row_fluid` 2, `bs2_span` 2, `bs2_widget` 1, mais as opções `'style'` do `CGridView` (`margin-right: 20px`, `text-align: center`).
- `views/enrollmentonlinepreenrollmenteventonline/_form.php`: `inline_style` 1 (`style="width:100%;"` do botão de salvar, ≈L134).
- `views/enrollmentonlinestudentidentification/index.php`: `bs2_row_fluid` 1, `bs2_span` 1, `bs2_widget` 1.
- `views/enrollmentonlinestudentidentification/studentlist.php`: `inline_style` 1 (`style="flex-wrap: wrap;"`).
- Soma desta fatia: `inline_style` 2, `bs2_row_fluid` 4, `bs2_span` 4, `bs2_widget` 3. O que **sobra** na baseline depois deste card é do `_form.php` do aluno (card 18) e do layout (card 16 já zerou o dele).
- **Medir o CSS efetivo:** as listas rodam no layout `fullmenu` (carrega `bootstrap.min.css`, `template.css`, `template2.css`, `main.css`/`styles/main.scss`, etc.), **não** no layout próprio do módulo. Meça o valor computado de `.widget`, `.widget-body`, `.row-fluid` e `.span12` **na tela real**, não no Bootstrap isolado (lição da onda 1: `template2.css` zera o padding do `.widget-body`).
- Classes do design system verificadas no repositório (`.agents/rules/design-system-usage.md`): `t-button-primary`, `t-button-secondary`, `tag-table-primary`, `tag-table-secondary`, `t-cards`, `t-badge-*`. **Não há tabela Bootstrap 2 → TAG completa**: cada troca (`row-fluid`, `span12`, `widget`) é conferida por `git grep` no uso **já existente** do TAG antes de aplicar. Mapeamentos já usados pelo R4 (verifique de novo, não copie às cegas): `row-fluid` + `span12` → `row` + `column clearfix` (R4-STUDENT-28, `student/index.php`), `widget`/`widget-body` → classe do módulo escopada (padrão de `.classroom-list-panel`).

## Objetivo
Zero `style=` e zero classe Bootstrap 2 contada pela catraca nas cinco views, o estilo do módulo na parcial escopada e nenhuma diferença visual não aprovada.

## Passos
1. **Meça antes:** `composer front:metrics -- --module=enrollmentonline`; guarde por métrica e por arquivo no Handoff.
2. **Rede visual:** confirme que as telas de lista do `enrollmentonline.spec.ts` (card 13) passam **antes** de mexer.
3. **Parcial:** em `_enrollmentonline.scss`, dentro de `.tag-m-enrollmentonline`, com os tokens de `_tokens.scss` (sem valor avulso; se faltar token, **pare** e abra card de contrato). Os estilos de lista ficam sob as classes de página (`.tag-p-enrollmentonline-...`) quando forem de uma tela só.
4. **Views, uma a uma:** troque `row-fluid`/`span12`/`widget` por classes do design system verificadas ou por classes do módulo; mova os `style=` e as opções `'style'` do `CGridView` para a parcial; **preserve** os seletores que o JS e o E2E usam (`js-student-table-container`, `js-tag-table`, `js-filter-enrollment-status`, ids como `#mainPage`, `.alert`, `data-*`) e o markup do `CGridView`.
5. **Relatório do PurgeCSS** (`npm run css:report`): só relatório; **não** remova regra sem `git grep` dos fragmentos montados por concatenação.
6. **Meça depois e baixe a catraca:** `composer front:metrics:update -- --module=enrollmentonline` (só grava sem violação). `metrics/baseline/enrollmentonline.json` é **compartilhado** com 16 e 18: serial, rebase antes do PR.
7. **Snapshots visuais** só mudam por decisão de uma pessoa (`npm run update-snapshots`, na imagem oficial, com revisão do diff). Diferença no visual = ajuste de CSS, não regravar.
8. **Handoff:** catraca por arquivo (antes e depois), CSS movido (de onde para onde) e o que mudou na cascata, trocas de classe e o uso que as justificou, valores computados medidos, resultado do visual (e diferenças aprovadas, por quem), PurgeCSS e rollback.

## Fora de escopo
- `studentidentification/_form.php` e `update.php`/`create.php` (card 18), o layout (16) e o JS.
- Trocar `btn-group`/`dropdown-toggle` por componente novo (não existe equivalente no TAG; justifique e abra card de contrato se aparecer).
- Remover o CSS de vendor do layout (R8-CSS-01) e reescrever o `CGridView` (R4-FRONT-01).

## Critérios de aceite
- [ ] Nenhum `style=`, `<style>` ou classe Bootstrap 2 (`span*`, `row-fluid`, `control-group`, `innerLR`) nas cinco views, salvo o justificado.
- [ ] O visual de listas não tem diferença não aprovada; duas execuções seguidas dão diferença zero.
- [ ] A catraca do módulo caiu e a baseline foi commitada; `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=enrollmentonline   # esperado: sem violação
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/enrollmentonline/views/default app/modules/enrollmentonline/views/enrollmentonlinepreenrollmenteventonline app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/index.php app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/studentlist.php   # esperado: sem resultados
npm run css:report
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-17 --base=origin/docs/plano-modernizacao
```
Visual: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff
_Preenchido por quem executar._
