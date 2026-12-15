---
id: R5-INSTRUCTOR-26
title: "instructor (CSS-3): levar o estilo da aba de histórico (_history.php) para _instructor.scss"
release: R5
module: instructor
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-25]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, CSS)"
write_scope:
  - sass/scss/pages/_instructor.scss
  - app/modules/instructor/views/default/_history.php
  - metrics/baseline/instructor.json
  - tests/e2e/specs/__snapshots__/instructor-*
  - tests/Integration/Instructor/Security/InstructorHistorySecurityTest.php
  - tests/Integration/Instructor/Security/InstructorWriteSecurityTest.php
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - themes/default/css/template.css
  - app/modules/instructor/views/default/_form.php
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
  - "php scripts/frontend-metrics --module=instructor   (inline_style de _history.php de 39 para 0, sem violação)"
  - "git grep -nE \"style=|<style\" -- app/modules/instructor/views/default/_history.php   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): a aba Histórico do professor de seed sem diferença não aprovada, duas execuções seguidas sem diferença"
---

# R5-INSTRUCTOR-26: instructor (CSS-3): levar o estilo da aba de histórico (_history.php) para _instructor.scss

## Contexto
Terceiro card de CSS do [R5-INSTRUCTOR](R5-INSTRUCTOR.md): só o parcial `_history.php` (168 linhas, **39 `style=`** na catraca; sem Bootstrap 2 e sem `<script>`), a aba "Histórico" que o `_form.php` renderiza (≈L2029, `tab-pane` `#instructor-history`) para o professor em edição: tabela de vínculos (escola, turma, ano, período, cargo, contrato) com links para `printHistory` e `printYearHistory` (≈L57, ≈L120 e ≈L151) e mapas de cargo e período em PHP (≈L10–35). Fica separado do formulário porque tem escopo próprio (um arquivo, uma tabela) e porque `_form.php` só tem o `renderPartial`. Roda depois do [card 25](R5-INSTRUCTOR-25.md) (parcial e catraca em série).

O escape da saída desta view é do [SEC-3](R5-INSTRUCTOR-03.md) (`_history.php` está no `write_scope` dele); os dados vêm de `teachingHistory` (consulta de `actionUpdate`, depois o service do card 17).

## Objetivo
Zero `style=` em `_history.php`, o estilo em `_instructor.scss` (escopado, com tokens) e a tabela no padrão `tag-table-*`, sem diferença visual não aprovada.

## Passos
1. **Meça antes** (`composer front:metrics -- --module=instructor`) e confirme que o spec do card 19 tem a **aba Histórico** do professor de seed com vínculos (snapshot-base). Se não tiver, **acrescente** a captura no spec do card 19 só por pedido à pessoa (o `write_scope` deste card não inclui o spec; abra card de testes e **pare**).
2. **Meça o CSS efetivo** do layout `fullmenu` (`bootstrap`, `template.css`, `main.scss`) na aba, não só o Bootstrap, e compare o `getComputedStyle` antes e depois.
3. **Parcial:** em `_instructor.scss`, dentro de `.tag-m-instructor`, com `@use '../abstracts' as *;` e tokens; os 39 `style=` são repetições (linhas da tabela, badges de cargo): crie uma classe por padrão, não 39. Troque a tabela e os selos pelas classes verificadas por `git grep` (`tag-table-primary`, `t-badge-*`); **preserve** os textos e a ordem das colunas.
4. **Testes que leem a view:** ajuste só o que citar `style=`.
5. **Catraca** (`composer front:metrics:update -- --module=instructor`, **rebase antes do PR**) e **snapshots** só por decisão de uma pessoa.
6. **Handoff:** catraca (antes → depois), CSS movido, classes trocadas, visual (e diferenças aprovadas), rollback.

## Fora de escopo
- O restante do formulário (cards 27 e 28), as fichas (card 24) e o conteúdo da aba.
- JS e controller.

## Critérios de aceite
- [ ] `_history.php` sem `style=` (ou justificado); os padrões repetidos viraram classes.
- [ ] A aba sem diferença visual não aprovada, medida sobre o CSS efetivo.
- [ ] A catraca de `_history.php` caiu a zero e foi commitada.

## Como verificar
```bash
composer run sass:build
php scripts/frontend-metrics --module=instructor                       # esperado: sem violação, _history.php com inline_style 0
git grep -nE "style=|<style" -- app/modules/instructor/views/default/_history.php    # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-26 --base=origin/docs/plano-modernizacao
```
Visual: `npx playwright test --project=visual instructor` (duas vezes), com URL, credenciais e aprovação.

## Handoff
_Preenchido por quem executar._
