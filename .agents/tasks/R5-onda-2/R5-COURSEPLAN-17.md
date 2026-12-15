---
id: R5-COURSEPLAN-17
title: "courseplan (CSS-2): levar o estilo do formulário do plano para _courseplan.scss e trocar o Bootstrap 2 do _form.php"
release: R5
module: courseplan
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-16]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, CSS)"
write_scope:
  - sass/scss/pages/_courseplan.scss
  - app/modules/courseplan/views/courseplan/_form.php
  - app/modules/courseplan/views/courseplan/create.php
  - app/modules/courseplan/views/courseplan/update.php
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
  - "php scripts/frontend-metrics --module=courseplan   (inline_style e bs2_* de _form.php em queda, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/courseplan/views/courseplan/_form.php app/modules/courseplan/views/courseplan/create.php app/modules/courseplan/views/courseplan/update.php   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): courseplan-create e courseplan-edit sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-17 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-17: courseplan (CSS-2): levar o estilo do formulário do plano para _courseplan.scss e trocar o Bootstrap 2 do _form.php

## Contexto
Segundo card de CSS do [R5-COURSEPLAN](R5-COURSEPLAN.md): o formulário (`_form.php`, 308 linhas; `create.php` e `update.php` só o incluem). Depois do [R5-COURSEPLAN-16](R5-COURSEPLAN-16.md) (mesma parcial e mesma baseline).

**Estado do formulário** (catraca de hoje; confira com `php scripts/frontend-metrics --module=courseplan`): `inline_style` 15 (os `style=` mais o bloco `<style>` de ≈L304, que ajusta `.select2-container .select2-choice`), `bs2_btn` 8, `bs2_row_fluid` 2, `bs2_span` 2, `bs2_control_group` 1 e `bs2_widget` 1. As abas usam `t-tabs` (design system) e os botões `t-button-*` misturados com `btn`. `update.php` tem um defeito de marcação (`</h1>` no lugar de `<h1>` em "Atualizar Plano de Aula") e referências a `$model` indefinido (≈L13), que **não** são deste card (marcação preservada; registre issue).

**Escopo e catraca.** `sass/scss/pages/_courseplan.scss` já existe, só com o cabeçalho (a regra é: toda regra dentro de `.tag-m-courseplan`, o body do módulo; tokens e mixins por `@use '../abstracts' as *;`) e já está no `@forward` de `pages/_index.scss`: **nenhum arquivo com dono precisa mudar** (`main.scss` e `_index.scss` ficam como estão). O CSS que a página carrega de fato vem do layout (`themes/default/css/template.css`, que o `fullmenu.php` registra), não só do Bootstrap: **meça o CSS efetivo**, e o visual (Playwright) é o árbitro.

**Regras do tema que o módulo usa e que não se movem aqui:** `themes/default/css/template.css` (≈L8823–8912) tem `.courseplan-ability-container`, `.courseplan-abilities-selected`, `.courseplan-abilities-selected .ability-panel-option`, `.courseplan-type-container` e `.form-horizontal .control-group.objective-input`; o `classdiary` usa `.courseplan-abilities-selected` (`frontend/pages/classdiary/class-diary.js` ≈L213 e ≈L250). Elas ficam no tema (arquivo fora do `write_scope`); se mover alguma for necessário, registre no Handoff e na pergunta 10 do épico.

## Objetivo
O formulário sem `style=`, `<style>` nem Bootstrap 2, com o estilo em `_courseplan.scss` e o visual (campos, abas, tabela de aulas e painéis de habilidades e recursos) igual.

## Passos
1. **Rede:** `courseplan-create` e `courseplan-edit` verdes contra o código atual, duas vezes; o spec de fluxo (card 12) verde.
2. **Medir antes:** o CSS efetivo da página (`template.css`, select2, DataTables e o que o formulário injeta pelo JS: os painéis de habilidade e os detalhes da aula são HTML criado pelo JS em `frontend/pages/courseplan/shared/`; **o `style=` e as classes do Bootstrap 2 que o JS gera também contam**: confira com `git grep -nE "style=|btn |span[0-9]|row-fluid|control-group" -- frontend/pages/courseplan` e, se houver, leve para a parcial usando só classe, no card do JS ou aqui, com o `write_scope` ampliado e aprovado).
3. **Troque** `btn` por `t-button-primary` e `t-button-secondary` (procure o uso existente antes), `row-fluid`, `span*`, `control-group` e `widget` por classes do design system já em uso; mova o `<style>` e os `style=` para `_courseplan.scss`, escopados por `.tag-m-courseplan`, com os tokens. As regras `.courseplan-*` do `template.css` **continuam onde estão**.
4. **Build e relatório**, **visual** e **catraca** como no card 16 (rebase antes do PR).
5. **Estados:** confira o plano `APROVADO` (`readonly`), o do coordenador e o do instrutor; o screenshot do spec é só de um deles.

## Fora de escopo
- `formValidate.php` (card 18) e lista (16).
- JS, rotas, controllers; `template.css`.
- Corrigir o `</h1>` de `update.php` e o `$model` indefinido (issue).

## Critérios de aceite
- [ ] Nenhum `style=`, `<style>` ou classe do Bootstrap 2 contada pela catraca em `_form.php`, `create.php` e `update.php`.
- [ ] Visual sem diferença não aprovada, duas execuções iguais, nos três estados (editável, `readonly` do coordenador e plano aprovado).
- [ ] `sass:build` sem aviso.

## Como verificar
```bash
composer run sass:build && npm run css:report
php scripts/frontend-metrics --module=courseplan
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/courseplan/views/courseplan/_form.php app/modules/courseplan/views/courseplan/create.php app/modules/courseplan/views/courseplan/update.php   # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-17 --base=origin/docs/plano-modernizacao
```
Playwright visual: `.agents/rules/e2e-testing.md` (URL, credenciais e aprovação antes de rodar).

## Handoff
_Preenchido por quem executar._
