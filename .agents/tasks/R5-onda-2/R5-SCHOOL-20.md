---
id: R5-SCHOOL-20
title: "school (CSS-1): levar o estilo da lista de escolas para sass/scss/pages/_school.scss e trocar o Bootstrap 2 do index.php"
release: R5
module: school
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-19]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_school.scss
  - app/modules/school/views/school/index.php
  - metrics/baseline/school.json
  - tests/Integration/School/Security/SchoolViewContractTest.php
  - tests/e2e/specs/__snapshots__/school-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - tests/e2e/specs/school.spec.ts
  - tests/e2e/specs/school-flows.spec.ts
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/school/controllers/SchoolController.php
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=school   (inline_style e bs2_* de index.php em queda, sem violação)"
  - "git grep -nE 'style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b' -- app/modules/school/views/school/index.php   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): lista de escolas sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-20 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-20: school (CSS-1): levar o estilo da lista de escolas para sass/scss/pages/_school.scss e trocar o Bootstrap 2 do index.php

## Contexto
**Pré-condição:** o card de testes E2E (R5-SCHOOL-17) está mesclado: ele grava os snapshots-base e os fluxos que provam que a migração não mudou o comportamento. As linhas e os números são da árvore de 2026-12-15 (`php scripts/frontend-metrics --module=school`); **confira** antes de começar cada card e guarde o antes e o depois, por métrica e por arquivo, no Handoff.

Primeiro card de CSS do [R5-SCHOOL](R5-SCHOOL.md): a lista (`index.php`, 75 linhas). O formulário grande e o modal ficam para o card 21; as telas de impressão, para o card 23 (bloqueado). Os cards de CSS dividem a parcial `sass/scss/pages/_school.scss` (só o cabeçalho hoje; `@forward 'school'` já está em `pages/_index.scss`) e `metrics/baseline/school.json`, por isso rodam em série.

**Estado hoje** (catraca `metrics/baseline/school.json` e leitura): `index.php` tem `bs2_row_fluid` 1 (L13), `bs2_span` 1 (`span12`, L14) e `bs2_widget` 1 (L30–31, `widget clearmargin` e `widget-body`); **nenhum `style=`** no HTML, mas o `CGridView` (L36–58) passa duas opções que geram `style` e que a catraca **não** conta: `updateButtonOptions => ['style' => 'margin-right: 20px;']` (L53), `deleteButtonOptions => ['style' => 'cursor: pointer;']` (L54) e `htmlOptions => ['width' => '100px', 'style' => 'text-align: center']` (L55): leve-as para classes no mesmo passo. Há ainda um `<a ... class="t-button-primary" ... class="t-button-primary  ">` com atributo `class` duplicado (L19).
O corpo da página recebe `tag-m-school tag-p-school-school-index` (`TFrontend::bodyClass()`); **confira no HTML renderizado**.

Classes do design system verificadas (`.agents/rules/design-system-usage.md`): `t-button-primary`, `tag-table-primary`, `t-cards`, `t-badge-*`. **Não há mapeamento Bootstrap 2 → TAG completo**: cada troca (`row-fluid`/`span12` → `row`/`column clearfix`, como em `student/index.php` e `classroom/index.php`; `widget`/`widget-body` → classe do módulo) é verificada por `git grep` no uso já existente do TAG antes de aplicar. **O visual (Playwright) é o árbitro**, medido sobre o CSS efetivo que o `fullmenu` carrega (`template.css`, `template2.css`, `admin.css`, não só o bootstrap): na onda 1 o `template2.css` zerava paddings que o bootstrap sozinho não explicava.

## Objetivo
Zero `style=` e zero classe Bootstrap 2 em `index.php`, o que for estilo do módulo em `_school.scss` (escopado), sem diferença visual não aprovada.

## Passos
1. **Meça antes:** `php scripts/frontend-metrics --module=school`; guarde por métrica e por arquivo no Handoff.
2. **Rede visual:** a lista está no `school.spec.ts` (card 17) com snapshot-base. Confirme que passa **antes** de mexer.
3. **Parcial:** em `sass/scss/pages/_school.scss`, dentro de `.tag-m-school { ... }`, com `@use '../abstracts' as *;` e tokens de `_tokens.scss` (sem cor nem espaçamento avulso; se faltar token, **pare** e abra card de contrato). A **ordem da cascata muda** (o CSS da view entrava antes do do layout): compare a página.
4. **`index.php`:** troque `row-fluid`/`span12`/`widget` e leve os três `style` do `CGridView` para classes (`htmlOptions['class']`, `*ButtonOptions['class']`); **preserve** `js-tag-table` e as classes do `CGridView`; corrija o `class` duplicado do botão (verifique que o visual não muda).
5. **Relatório do PurgeCSS** (`npm run css:report`): só relatório; **não** remova regra sem `git grep` do nome e dos fragmentos montados por concatenação.
6. **Meça depois e baixe a catraca:** `composer front:metrics:update -- --module=school`. **Arquivos compartilhados:** `metrics/baseline/school.json` (editado por todos os cards de JS e CSS, em série pela `depends_on`), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (também editados por cards de outros módulos): **faça merge da base antes do PR** e não deixe a baseline divergir.
7. **Snapshots visuais** só mudam por decisão de uma pessoa (`npm run update-snapshots`, na imagem oficial, com revisão do diff); diferença = ajustar o CSS, não regravar.
8. **Handoff:** catraca por arquivo (antes e depois), CSS movido (de onde para onde) e o que mudou na cascata, trocas de classe e o uso que as justificou, resultado do visual, relatório do PurgeCSS e rollback.

## Fora de escopo
- `_form.php`, `_roomForm.php` e o JS (cards 18, 19 e 21); as telas de impressão (card 23).
- Remover o CSS de vendor do layout (R8-CSS-01) e reescrever o `CGridView` (R4-FRONT-01).
- `sass/scss/main.scss` (arquivo com dono; a parcial já está no `@forward`).

## Critérios de aceite
- [ ] Nenhum `style=`, `<style>` ou classe Bootstrap 2 (`span*`, `row-fluid`, `control-group`, `innerLR`, `widget`) em `index.php`, salvo o justificado.
- [ ] O visual da lista não tem diferença não aprovada; duas execuções dão diferença zero.
- [ ] A catraca do módulo caiu e a baseline foi commitada.
- [ ] `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=school             # esperado: sem violação
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/school/views/school/index.php   # esperado: sem resultados
npm run css:report
```
Visual: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff
_Preenchido por quem executar._
