---
id: R5-INSTRUCTOR-25
title: "instructor (CSS-2): levar o estilo da lista, de e-mails, de frequência e de criar/editar para _instructor.scss e trocar o Bootstrap 2"
release: R5
module: instructor
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-24, R5-INSTRUCTOR-18]
size: M
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, CSS)"
write_scope:
  - sass/scss/pages/_instructor.scss
  - app/modules/instructor/views/default/index.php
  - app/modules/instructor/views/default/updateEmails.php
  - app/modules/instructor/views/default/frequency.php
  - app/modules/instructor/views/default/create.php
  - app/modules/instructor/views/default/update.php
  - metrics/baseline/instructor.json
  - tests/e2e/specs/__snapshots__/instructor-*
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
  - tests/Integration/Instructor/Security/InstructorWriteSecurityTest.php
  - tests/Integration/Instructor/Security/InstructorFrequencySecurityTest.php
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - themes/default/css/template.css
  - frontend/pages/instructor/frequency.js
  - frontend/pages/instructor/update-emails.js
  - tests/e2e/specs/instructor.spec.ts
  - tests/e2e/specs/instructor-flows.spec.ts
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/instructor/controllers/**
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=instructor   (inline_style e bs2_* de index.php, updateEmails.php, frequency.php, create.php e update.php em queda, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/instructor/views/default/index.php app/modules/instructor/views/default/updateEmails.php app/modules/instructor/views/default/frequency.php app/modules/instructor/views/default/create.php app/modules/instructor/views/default/update.php   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): lista, e-mails, frequência e formulário vazio sem diferença não aprovada, duas execuções seguidas sem diferença"
---

# R5-INSTRUCTOR-25: instructor (CSS-2): levar o estilo da lista, de e-mails, de frequência e de criar/editar para _instructor.scss e trocar o Bootstrap 2

## Contexto
Segundo card de CSS do [R5-INSTRUCTOR](R5-INSTRUCTOR.md), nas cinco views pequenas (o formulário grande `_form.php` e o `_history.php` ficam para os cards 26 a 28). Roda depois do [card 24](R5-INSTRUCTOR-24.md) (parcial e catraca em série) e do [card 18](R5-INSTRUCTOR-18.md) (que tirou a consulta do controller; o controller **não** está no `write_scope` daqui). Os JS destas páginas já foram migrados (cards 20 e 21), então os `id` e classes `js-*` que o JS novo usa são **contrato**: preserve-os.

**Estado hoje (catraca `metrics/baseline/instructor.json`, conferir com `php scripts/frontend-metrics --module=instructor`):**
- `index.php` (104 linhas): `bs2_btn` 2 (o `btn-group pull-right` e o `btn dropdown-toggle` do "Menu", ≈L25–28), `bs2_row_fluid` 1 (≈L18), `bs2_span` 1 (`span12`), `bs2_widget` 1 (≈L52), nenhum `style=` no HTML; **mas** a configuração do `CGridView` gera `style` pelas opções `'updateButtonOptions' => ['style' => 'margin-right: 20px;']`, `'deleteButtonOptions' => ['style' => 'cursor: pointer;']` e `'htmlOptions' => [..., 'style' => 'text-align: center']` (≈L82–95), que a catraca **não** conta: leve-as para classes.
- `updateEmails.php` (56): `bs2_row_fluid` 1; os `label for="instructor"` repetem o `for` (a classe `t-field-text` já é do design system).
- `frequency.php` (146): `inline_style` 6 (o `display:flex` do cabeçalho, larguras de `label`, `display:none` do botão de impressão e do `img` de carregamento, `style` do botão `close` do modal), `bs2_btn` 5, `bs2_row_fluid` 2, `bs2_span` 3 (≈L22–24, o modal em ≈L100–120). O JS novo mostra e esconde `#printYearFrequency` e `.loading-frequency`: troque o `style="display:none"` por uma classe de oculto **que o JS já use** (`hidden`/`no-show`, conferir no `frequency.js` novo; **não** mude o JS).
- `update.php` (28): `inline_style` 1 (`padding-right: 1em` em `.columnone`); `create.php` não tem.
- O corpo recebe `tag-m-instructor tag-p-instructor-default-<ação>` (`TFrontend::bodyClass()`); confirme no HTML renderizado.

Classes do design system verificadas (`.agents/rules/design-system-usage.md`): `t-button-primary`, `t-button-secondary`, `tag-table-primary`, `tag-table-secondary`, `t-cards`, `t-badge-*`. **Não há tabela Bootstrap 2 → TAG completa**: cada troca (`row-fluid`, `span12`, `widget`, `btn-group`, `dropdown-menu`) é verificada por `git grep` no uso já existente do TAG antes de ser aplicada. O `dropdown` do "Menu" depende do **Bootstrap-JS** (`data-toggle="dropdown"`), que fica (a troca do dropdown é issue, como a #1562 da turma).

## Objetivo
Zero `style=` e zero `<style>` nas cinco views, o que for estilo do módulo em `_instructor.scss` (escopado) e as classes Bootstrap 2 trocadas por classes do design system, sem diferença visual não aprovada.

## Passos
1. **Meça antes:** `composer front:metrics -- --module=instructor` e guarde por métrica e por arquivo no Handoff.
2. **Rede visual:** `instructor-list`, `instructor-form` (novo), `instructor-frequency` e `instructor-update-emails` estão no spec do card 19 com snapshot-base. Confirme que passam **antes** de mexer (com URL, credenciais e aprovação). **Meça o CSS efetivo carregado pelo layout** (`fullmenu`: `bootstrap.min.css`, `responsive.min.css`, `template.css` e o `main.scss`), não só o Bootstrap: o `template.css` redefine `.row-fluid`/`.span12` em algum breakpoint? Compare o `getComputedStyle` antes e depois.
3. **Parcial:** em `_instructor.scss`, dentro de `.tag-m-instructor { ... }`, com `@use '../abstracts' as *;` e os tokens (sem valor avulso; faltou token: **pare** e abra card de contrato). A **ordem da cascata muda** (o CSS da view entrava antes do do layout): compare página a página.
4. **Views, uma a uma:** troque `row-fluid`/`span*`/`widget` e os botões por classes verificadas; mova os `style=` para a parcial (`style=` solto de uma linha pode ficar, justificado); leve as opções `'style'` do `CGridView` para classes (`htmlOptions` com `class`); **preserve** os seletores do JS (`js-tag-table`, `#instructor`, `#month`, `#classesSearch`, `#frequency-container`, `#printYearFrequency`, `#save-justification-modal`, `#save-emails`, o `data-page`) e o markup do `CGridView`.
5. **Testes que leem a view** (`InstructorAccessRulesTest`, `InstructorWriteSecurityTest`, `InstructorFrequencySecurityTest`): ajuste só o que fizer referência a `style=` ou classe trocada, sem enfraquecer.
6. **Relatório do PurgeCSS**, **catraca** (`composer front:metrics:update -- --module=instructor`, **rebase antes do PR**) e **snapshots** só por decisão de uma pessoa (`npm run update-snapshots`, imagem oficial, revisão do diff de imagens).
7. **Handoff:** catraca por arquivo (antes → depois), CSS movido e o que mudou na cascata, trocas de classe e o uso que as justificou, resultado do visual (diferenças aprovadas e por quem), relatório do PurgeCSS e rollback (reverter o commit; a parcial volta ao estado do card 24).

## Fora de escopo
- O servidor e o JS (`frontend/pages/instructor/**`); trocar o dropdown do Bootstrap-JS ou o modal.
- `_form.php`, `_history.php` e as fichas (cards 24, 26, 27 e 28).

## Critérios de aceite
- [ ] Zero `style=` e `<style>` nas cinco views (ou justificado); as opções `'style'` do `CGridView` viraram classes.
- [ ] O visual das telas sem diferença não aprovada, medido sobre o CSS efetivo do layout.
- [ ] A catraca das cinco views caiu e foi commitada; os seletores do JS foram preservados (spec de fluxo verde).

## Como verificar
```bash
composer run sass:build && npm run css:report
php scripts/frontend-metrics --module=instructor                       # esperado: sem violação, queda por arquivo
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid)\b" -- app/modules/instructor/views/default/index.php app/modules/instructor/views/default/updateEmails.php app/modules/instructor/views/default/frequency.php app/modules/instructor/views/default/create.php app/modules/instructor/views/default/update.php   # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-25 --base=origin/docs/plano-modernizacao
```
Visual e fluxos: `npx playwright test --project=visual instructor` (duas vezes) e `--project=smoke instructor`, com URL, credenciais e aprovação (`.agents/rules/e2e-testing.md`).

## Handoff
_Preenchido por quem executar._
