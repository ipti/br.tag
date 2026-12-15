---
id: R5-COURSEPLAN-18
title: "courseplan (CSS-3): levar o estilo da tela de validação para _courseplan.scss, tirar o <script> vazio e fechar o módulo"
release: R5
module: courseplan
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-17]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, CSS)"
write_scope:
  - sass/scss/pages/_courseplan.scss
  - app/modules/courseplan/views/courseplan/formValidate.php
  - metrics/baseline/courseplan.json
  - tests/e2e/specs/__snapshots__/courseplan-*
  - tests/Integration/CoursePlan/Security/CoursePlanViewsTest.php
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - themes/default/css/template.css
  - tests/e2e/specs/courseplan.spec.ts
  - tests/e2e/specs/courseplan-flows.spec.ts
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/courseplan/controllers/**
  - themes/default/css/**
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=courseplan   (inline_style 0, inline_script 0 e bs2_* em queda no módulo, sem violação)"
  - "git grep -nE \"style=|<style|<script|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/courseplan/views   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): courseplan-validate sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-18 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-18: courseplan (CSS-3): levar o estilo da tela de validação para _courseplan.scss, tirar o <script> vazio e fechar o módulo

## Contexto
Último card do [R5-COURSEPLAN](R5-COURSEPLAN.md) (depois do [R5-COURSEPLAN-17](R5-COURSEPLAN-17.md)): a tela de validação, `formValidate.php` (242 linhas). **Catraca de hoje** (confira com `php scripts/frontend-metrics --module=courseplan`): `inline_style` 10 (os `style=` e o `<style>` de ≈L234, que repete o ajuste do select2 do `_form.php`), `bs2_btn` 4, `bs2_span` 2, `bs2_control_group` 1, `bs2_widget` 1 e `inline_script` 1 (o `<script>` **vazio** de ≈L240, que só sobra de código antigo e **sai com este card**). O JS já saiu no card 15.

**Escopo e catraca.** `sass/scss/pages/_courseplan.scss` já existe, só com o cabeçalho (a regra é: toda regra dentro de `.tag-m-courseplan`, o body do módulo; tokens e mixins por `@use '../abstracts' as *;`) e já está no `@forward` de `pages/_index.scss`: **nenhum arquivo com dono precisa mudar** (`main.scss` e `_index.scss` ficam como estão). O CSS que a página carrega de fato vem do layout (`themes/default/css/template.css`, que o `fullmenu.php` registra), não só do Bootstrap: **meça o CSS efetivo**, e o visual (Playwright) é o árbitro.

**Regras do tema que o módulo usa e que não se movem aqui:** `themes/default/css/template.css` (≈L8823–8912) tem `.courseplan-ability-container`, `.courseplan-abilities-selected`, `.courseplan-abilities-selected .ability-panel-option`, `.courseplan-type-container` e `.form-horizontal .control-group.objective-input`; o `classdiary` usa `.courseplan-abilities-selected` (`frontend/pages/classdiary/class-diary.js` ≈L213 e ≈L250). Elas ficam no tema (arquivo fora do `write_scope`); se mover alguma for necessário, registre no Handoff e na pergunta 10 do épico.

## Objetivo
`formValidate.php` sem `style=`, `<style>`, `<script>` nem Bootstrap 2 contados, com o estilo em `_courseplan.scss`, e o módulo `courseplan` fechado nas catracas de JS e de CSS.

## Passos
1. **Rede:** `courseplan-validate` verde contra o código atual, duas vezes; o spec de validar (card 12) verde.
2. **Medir antes** (como no card 16) e **trocar** `btn`, `span*`, `control-group` e `widget` por classes do design system já em uso; mover os `style=` e o `<style>` para `_courseplan.scss` (o ajuste do select2 é **um só**, compartilhado com o formulário: se o card 17 já o levou, reuse, sem duplicar a regra).
3. **Remover o `<script></script>` vazio.**
4. **Build, relatório, visual e catraca** como no card 16 (rebase antes do PR).
5. **Fechamento do módulo (para o Handoff do épico):** rode `php scripts/frontend-metrics --module=courseplan` e anote o saldo final (`inline_style`, `inline_script`, `register_script_file`, `route_literal`, `js_toplevel`, `bs2_*`) e o que sobrou de `bs2_btn` justificado (dropdowns ou modais do Bootstrap-JS, se houver). `phpstan/baseline/courseplan.neon` deve estar vazio ou ausente (cards 03 e 08 a 11).

## Fora de escopo
- Lista e formulário (cards 16 e 17); JS, rotas e controllers; `template.css`.

## Critérios de aceite
- [ ] Nenhum `style=`, `<style>`, `<script>` ou classe do Bootstrap 2 contada pela catraca em `app/modules/courseplan/views`.
- [ ] Visual da validação sem diferença não aprovada, duas execuções iguais.
- [ ] `sass:build` sem aviso; o saldo final das catracas do módulo está no Handoff.

## Como verificar
```bash
composer run sass:build && npm run css:report
php scripts/frontend-metrics --module=courseplan
git grep -nE "style=|<style|<script|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/courseplan/views   # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-18 --base=origin/docs/plano-modernizacao
```
Playwright visual: `.agents/rules/e2e-testing.md` (URL, credenciais e aprovação antes de rodar).

## Handoff
_Preenchido por quem executar._
