---
id: R4-CLASSROOM-22
title: "classroom (CSS-2): levar o estilo do formulário da turma para _classroom.scss e trocar o Bootstrap 2 do _form.php"
release: R4
module: classroom
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-andamento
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
_Preenchido por quem executar._
