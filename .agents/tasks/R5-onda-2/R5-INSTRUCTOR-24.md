---
id: R5-INSTRUCTOR-24
title: "instructor (CSS-1): levar o estilo das duas fichas impressas para sass/scss/pages/_instructor.scss e trocar o Bootstrap 2"
release: R5
module: instructor
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-23, R5-INSTRUCTOR-18]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, CSS)"
write_scope:
  - sass/scss/pages/_instructor.scss
  - app/modules/instructor/views/default/printHistory.php
  - app/modules/instructor/views/default/printYearHistory.php
  - app/modules/instructor/controllers/DefaultController.php
  - metrics/baseline/instructor.json
  - tests/e2e/specs/__snapshots__/instructor-*
  - tests/Integration/Instructor/Security/InstructorHistorySecurityTest.php
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - themes/default/views/layouts/reports.php
  - themes/default/views/layouts/reportsclean.php
  - themes/default/css/template.css
  - themes/default/css/print.css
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
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=instructor   (inline_style, inline_handler e bs2_* de printHistory.php e printYearHistory.php em queda, sem violação)"
  - "git grep -nE \"style=|<style|onclick=|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/instructor/views/default/printHistory.php app/modules/instructor/views/default/printYearHistory.php   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "composer test:integration -- --filter 'InstructorHistorySecurity|InstructorAccessRules'"
  - "Playwright visual (com URL, credenciais e aprovação): as duas fichas sem diferença não aprovada, duas execuções seguidas sem diferença"
---

# R5-INSTRUCTOR-24: instructor (CSS-1): levar o estilo das duas fichas impressas para sass/scss/pages/_instructor.scss e trocar o Bootstrap 2

## Contexto
Primeiro card de CSS do [R5-INSTRUCTOR](R5-INSTRUCTOR.md), nas **duas telas de impressão** (`printHistory.php`, 298 linhas, e `printYearHistory.php`, 269), que juntas têm **138 dos 191 `style=`** do módulo e a maior parte do CSS repetido (as duas fichas são quase cópias). A parcial `sass/scss/pages/_instructor.scss` existe com só o cabeçalho (escopo obrigatório `.tag-m-instructor`; o `@forward 'instructor'` já está em `sass/scss/pages/_index.scss`). Os cards 24 a 28 dividem a parcial e o `metrics/baseline/instructor.json` e rodam em série.

**Estado hoje (catraca `metrics/baseline/instructor.json`, conferir com `php scripts/frontend-metrics --module=instructor`):** `printHistory.php`: `inline_style` 72, `bs2_btn` 4, `bs2_row_fluid` 1, `inline_handler` 1; `printYearHistory.php`: `inline_style` 66, `bs2_row_fluid` 1, `inline_handler` 1 (o `onclick` do botão de imprimir). O épico cita `<style>` nas duas telas e 71 e 65 `style=` (a catraca conta o bloco `<style>` junto: 72 e 66).

**Divergência do épico (`styles/print.scss`):** o épico sugeria levar estas telas para `styles/print.scss`, mas **esse arquivo não existe** (`frontend/styles/` só tem `main.scss`). E o ponto crítico: as duas telas usam o layout **`reports`** (`$this->layout = 'webroot.themes.default.views.layouts.reports'`, ≈L923 e ≈L1025 do controller), que **não registra `styles/main.scss`** (`TFrontend::registerStyle('styles/main.scss')` só está em `fullmenu.php` e em `reportsclean.php`): CSS escrito em `_instructor.scss` **não chega** a essas telas. O `reports` carrega `bootstrap.min.css`, `responsive.min.css`, `template.css`, `print.css` (media print), `glyphicons`, `select2` e `jquery-ui`. O `reportsclean` carrega `bootstrap`, `template.css`, `print.css`, `font-awesome`, `glyphicons`, `select2`, `jquery-ui`, `form.css` **e** `main.scss`, e **não** tem a ponte legada do jQuery (`TFrontend::legacyBridgeTag()`), o CSS do `fullcalendar` nem o restante do `<head>` do `reports` (≈L69–195); a ficha só precisa disso se algum trecho usar jQuery: **confirme no HTML renderizado** (o `onclick="window.print()"` não precisa).

**Opções** (pergunta 7 do épico): **A (proposta e padrão sem decisão): trocar o layout das duas actions por `reportsclean`** (uma linha em cada action, dentro do `write_scope`) e mover o estilo para `_instructor.scss`; **B:** card de **contrato** para registrar `styles/main.scss` em `reports.php` (arquivo com dono, usado por vários módulos: transversal, descreva no Handoff do refinamento e abra o card antes; este card passa a depender dele). Sem decisão, execute a A **se o visual do passo 2 provar que o `reportsclean` não muda a ficha**; se mudar, **pare** e peça a decisão.

## Objetivo
Zero `style=`, zero `<style>` e zero `onclick` nas duas fichas, o estilo em `_instructor.scss` (escopado) e o Bootstrap 2 trocado por classes do design system, sem diferença visual não aprovada na tela nem na impressão.

## Passos
1. **Meça antes:** `composer front:metrics -- --module=instructor`; guarde por métrica e por arquivo no Handoff.
2. **Rede visual:** as fichas estão no `instructor.spec.ts` (card 19) com snapshot-base de **tela**; confira que passam antes de mexer. Como o `reports` e o `reportsclean` diferem, **meça o CSS efetivo carregado pelo layout** (o `template.css` e o `bootstrap.min.css` que a página realmente recebe, no DOM renderizado), e não só o Bootstrap: compare o `getComputedStyle` dos elementos que mais mudam (cabeçalho, tabelas, quebra de página). Gere também a captura **em modo impressão** (`page.emulateMedia({ media: 'print' })`) e guarde-a como referência no Handoff (se o spec do card 19 não a tiver, acrescente um snapshot `instructor-print-history-print.png`: está no `write_scope`).
3. **Layout:** aplique a opção A ou B conforme a decisão; o corpo da página recebe `tag-m-instructor tag-p-instructor-default-printhistory` e `...-printyearhistory` (`TFrontend::bodyClass()`); confirme no HTML renderizado.
4. **Parcial:** em `_instructor.scss`, dentro de `.tag-m-instructor { ... }`, com `@use '../abstracts' as *;` e os tokens de `_tokens.scss` (sem cor nem espaçamento avulso; se faltar token, **pare** e abra card de contrato). As duas fichas **compartilham** classes (cabeçalho do professor, tabela de vínculos, rodapé de assinatura): crie **uma** só vez cada uma e reaproveite nos dois arquivos. O que é de impressão (`page-break`, ocultar o botão) vai em `@media print`. A **ordem da cascata muda** (o CSS inline vence o do arquivo): compare elemento a elemento no passo 2.
5. **Views:** troque `row-fluid` e `btn` por classes do design system verificadas por `git grep` em uso (`t-button-primary`, `tag-table-primary`, `t-cards`, ...); troque o `onclick="window.print()"` por um `data-*` tratado por um handler delegado já existente (**procure antes** se há um padrão de imprimir em `frontend/ui/` ou `core/`; se não houver, **não** crie JS aqui: mantenha o `onclick` e justifique no Handoff, já que JS é de outro card). **Preserve** o conteúdo e a ordem do HTML (o SEC-6 e o card 17 dependem dos arrays que a view lê).
6. **Testes que leem a view:** `InstructorHistorySecurityTest` e `InstructorAccessRulesTest` (leitura de arquivo, lição da onda 1) podem checar `style=`/estrutura: ajuste-os junto, sem enfraquecer.
7. **Relatório do PurgeCSS** (`npm run css:report`): só como relatório; **não** remova regra sem `git grep` do nome e dos fragmentos montados por concatenação.
8. **Meça depois e baixe a catraca:** `composer front:metrics:update -- --module=instructor` (só grava sem violação) e commite `metrics/baseline/instructor.json` (**rebase antes do PR**: arquivo compartilhado com os outros cards de CSS e JS do módulo).
9. **Snapshots visuais** só mudam por decisão de uma pessoa (`npm run update-snapshots`, na imagem oficial, revisão do diff de imagens no PR).
10. **Handoff:** catraca por arquivo (antes → depois), CSS movido (de onde para onde) e o que mudou na cascata, a decisão do layout (A ou B), trocas de classe e o uso que as justificou, resultado do visual (tela e impressão), relatório do PurgeCSS e rollback (reverter o commit; voltar o `layout` de cada action).

## Fora de escopo
- O conteúdo das fichas, o cálculo (cards 11 e 17) e o escape (SEC-6).
- Editar `reports.php` ou `reportsclean.php` (arquivos com dono): a opção B exige card de contrato à parte.
- `_history.php` (card 26), `index.php`, `frequency.php` e `updateEmails.php` (card 25) e o formulário (cards 27 e 28).

## Critérios de aceite
- [ ] Zero `style=`, `<style>` e `onclick` (ou justificado) nas duas fichas; o estilo está em `_instructor.scss`, escopado por `.tag-m-instructor`.
- [ ] O visual em tela e em impressão sem diferença não aprovada (comparado com o CSS efetivo, não só o Bootstrap).
- [ ] A catraca de `printHistory.php` e `printYearHistory.php` caiu e foi commitada; a decisão do layout está no Handoff.

## Como verificar
```bash
composer run sass:build && npm run css:report
php scripts/frontend-metrics --module=instructor                       # esperado: sem violação, queda nas duas fichas
git grep -nE "style=|<style|onclick=" -- app/modules/instructor/views/default/printHistory.php app/modules/instructor/views/default/printYearHistory.php   # esperado: sem resultados
composer test:integration -- --filter 'InstructorHistorySecurity|InstructorAccessRules'
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-24 --base=origin/docs/plano-modernizacao
```
Visual: `npx playwright test --project=visual instructor` com URL, credenciais e aprovação (`.agents/rules/e2e-testing.md`), duas vezes.

## Handoff
_Preenchido por quem executar._
