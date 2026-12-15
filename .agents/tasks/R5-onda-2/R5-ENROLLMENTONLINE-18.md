---
id: R5-ENROLLMENTONLINE-18
title: "enrollmentonline (CSS-3): levar o estilo do formulário da pré-matrícula (público e da gestão) para _enrollmentonline.scss e trocar o Bootstrap 2"
release: R5
module: enrollmentonline
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-17]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_enrollmentonline.scss
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/_form.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/create.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/update.php
  - metrics/baseline/enrollmentonline.json
  - tests/e2e/specs/__snapshots__/enrollmentonline-*
  - tests/Integration/EnrollmentOnline/Security/PublicFormCsrfTest.php
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - frontend/pages/enrollmentonline/form.js
  - tests/e2e/specs/enrollmentonline.spec.ts
  - tests/e2e/specs/enrollmentonline-flows.spec.ts
  - app/modules/enrollmentonline/layouts/enrollmentonline.php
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
  - "php scripts/frontend-metrics --module=enrollmentonline: inline_style 0 e bs2_* 0 no módulo (ou o justificado), sem violação"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/_form.php   (sem resultados, salvo o justificado no Handoff)"
  - "Playwright visual e smoke (com URL, credenciais e aprovação): formulário público e ficha da gestão sem diferença não aprovada nem pageerror, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-18 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-18: enrollmentonline (CSS-3): levar o estilo do formulário da pré-matrícula (público e da gestão) para _enrollmentonline.scss e trocar o Bootstrap 2

## Contexto
Último card de CSS do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md): o `studentidentification/_form.php` (651 linhas), compartilhado pelo **formulário público** (layout próprio, sem menu) e pela **ficha da gestão** (`update`, layout `fullmenu`). Roda depois do [card 17](R5-ENROLLMENTONLINE-17.md) (mesma parcial e mesma baseline).

**Estado hoje (catraca e leitura; conferir com `composer front:metrics -- --module=enrollmentonline`):**
- 6 `style=` no HTML: botões `.prev` e `.last` com `style="display:none;"` (≈L43, ≈L46, ≈L618, ≈L623, este com `width:100%`), `style="margin-left: 1em;"` em `.t-tabs` (≈L61) e `style="display:none;"` em `.js-hide-filiation` (≈L325); **1 bloco `<style>`** no fim (≈L635–651) com `#content.enrolment-online-content { margin-top: 80px; }`, `span.required { display: none; }`, `.t-field-text .show-password-icon { position: inherit; }` e `.t-field-text__password { display: flex; }` (`inline_style` 7 na catraca). Bootstrap 2: `control-group` 1 (`t-field-checkbox-group control-group deficiencies-container`, ≈L205).
- **O JS controla `display`**, e é a pegadinha deste card: `pagination.js`/`form.js` chamam `.hide()`/`.show()` em `.prev`, `.next` e `.last`, e `hideFiliationFields` usa `.css('display','flex')`/`.hide()` em `.js-hide-filiation`. Hoje o estado inicial vem do `style="display:none;"` inline; ao mover para classe, `.show()` do jQuery passa a restaurar o `display` **calculado pela folha** (pode virar `inline` em vez de `inline-block`/`block`). **Conferir** o `display` efetivo antes e depois, em cada estado (aba 1, intermediária, última, `update`) e escolher a classe inicial (`.js-initially-hidden { display: none }` escopada, ou o atributo `hidden`) que preserve o comportamento; o spec do card 13 passa pelas abas.
- **CSS efetivo:** o formulário **público** carrega `bootstrap.min.css`, `responsive.min.css`, `template.css`, `template2.css`, `select2.css`, o tema do jQuery UI e `styles/main.scss`; a ficha da gestão carrega o `fullmenu`. **Meça os dois** (valores computados), não só o Bootstrap; o `margin-top: 80px` do `#content` existe por causa do logo `position: absolute` do layout próprio (card 16).
- `span.required { display: none; }` esconde o asterisco do Yii (os rótulos obrigatórios usam `t-field-text__label--required`).
- `create.php` e `update.php` têm `$this->breadcrumbs` e `$this->menu` em inglês ("List...", "Create...", "Update"), boilerplate do gerador do Yii; não são deste card (anote se aparecerem na tela).

## Objetivo
Zero `style=` e zero `<style>` no `_form.php`, o estilo do módulo na parcial escopada, o `control-group` trocado por classe do design system, e nenhuma diferença visual não aprovada (e nenhum controle de aba que deixe de aparecer ou sumir).

## Passos
1. **Meça antes:** `composer front:metrics -- --module=enrollmentonline`; por métrica e por arquivo no Handoff. Tire também, no navegador, o `display` computado de `.prev`, `.next`, `.last` e `.js-hide-filiation` em cada aba.
2. **Rede visual e de fluxo:** o card 13 cobre as abas, a filiação e a visualização do formulário público e da ficha; confirme que passam **antes** de mexer.
3. **Parcial** (`_enrollmentonline.scss`, escopo `.tag-m-enrollmentonline`, `@use '../abstracts' as *;`, tokens de `_tokens.scss`; **pare** e abra card de contrato se faltar token). Mova os quatro blocos do `<style>` (os seletores `#content.enrolment-online-content`, `span.required`, `.t-field-text .show-password-icon` e `.t-field-text__password`, sob as classes de página do formulário), preserve a ordem de cascata, e a regra de `display` inicial discutida acima.
4. **View:** troque cada `style=` por classe (a largura `100%` do botão de salvar, a margem das abas, o estado inicial escondido) e o `control-group` por classe do design system **verificada** por `git grep` (as demais caixas de seleção do formulário já usam `t-field-checkbox-group`; confirme se `control-group` ainda dá algum estilo efetivo em `template*.css` antes de removê-lo). **Preserve** os ids e as classes `js-*` do JS e do E2E (`js-tab-control`, `js-hide-filiation`, `js-alert`, `#password`, `#Confirm`, `#showPassword`, `.next`, `.prev`, `.last`, `.save-student`) e o HTML dos campos.
5. **Relatório do PurgeCSS** (`npm run css:report`): só relatório; não remova regra sem `git grep`.
6. **Meça depois e baixe a catraca:** `composer front:metrics:update -- --module=enrollmentonline` (só grava sem violação). `metrics/baseline/enrollmentonline.json` é compartilhado com o 17: rebase antes do PR. `PublicFormCsrfTest` lê o `_form.php`: ajuste só o que mudar de lugar.
7. **Snapshots visuais:** só mudam por decisão de uma pessoa; diferença no visual = ajuste de CSS, não regravar.
8. **Handoff:** catraca por arquivo (antes e depois), CSS movido, o `display` computado antes e depois de cada controle, trocas de classe e o uso que as justificou, o resultado do visual e do smoke (e diferenças aprovadas, por quem), PurgeCSS e rollback.

## Fora de escopo
- O layout (16) e as listas (17); o JS (14 e 15); a marcação dos campos e a ordem das abas.
- Redesenhar o formulário, acessibilidade (rótulos, `aria-*`) e o `ReferenceError` de `validations.js` (issue do card 14).
- O Hotjar e o campo-isca (card 05; a classe que o esconde pode precisar de estilo aqui: se o card 05 deixou `hide`, mantenha).

## Critérios de aceite
- [ ] Nenhum `style=`, `<style>` nem `control-group` no `_form.php`, salvo o justificado.
- [ ] As abas (anterior, próxima, salvar) e os campos de filiação aparecem e somem como antes, nos dois layouts (verificado no Playwright e pelo `display` computado).
- [ ] O visual do formulário público e da ficha da gestão não tem diferença não aprovada; duas execuções seguidas dão diferença zero.
- [ ] A catraca do módulo caiu (`inline_style` e `bs2_*` em 0 ou justificados) e a baseline foi commitada; `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=enrollmentonline   # esperado: sem violação
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/_form.php   # esperado: sem resultados
composer test:integration -- --filter PublicFormCsrf   # esperado: verde
npm run css:report
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-18 --base=origin/docs/plano-modernizacao
```
Visual e smoke: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff
_Preenchido por quem executar._
