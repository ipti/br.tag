---
id: R5-ENROLLMENTONLINE-16
title: "enrollmentonline (CSS-1): abrir a parcial _enrollmentonline.scss e levar o estilo do layout público para ela, medindo o CSS efetivo carregado"
release: R5
module: enrollmentonline
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-15, R5-ENROLLMENTONLINE-13]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_enrollmentonline.scss
  - app/modules/enrollmentonline/layouts/enrollmentonline.php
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
  - themes/default/css/bootstrap.min.css
  - themes/default/css/responsive.min.css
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
  - "php scripts/frontend-metrics --module=enrollmentonline (inline_style do layout em 0, sem violação)"
  - "Playwright visual (com URL, credenciais e aprovação): todas as telas do módulo sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-16 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-16: enrollmentonline (CSS-1): abrir a parcial _enrollmentonline.scss e levar o estilo do layout público para ela, medindo o CSS efetivo carregado

## Contexto
Primeiro dos três cards de CSS do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md). Os três dividem a parcial `sass/scss/pages/_enrollmentonline.scss` e o `metrics/baseline/enrollmentonline.json`, por isso rodam em série (16, 17, 18).

**Estado hoje (catraca e leitura do código):**
- O módulo **não tem arquivo CSS**: `sass/scss/pages/_enrollmentonline.scss` tem só o cabeçalho (escopo obrigatório `.tag-m-enrollmentonline`; o `@forward 'enrollmentonline'` já está em `sass/scss/pages/_index.scss`, linha 13). O corpo recebe `tag-m-enrollmentonline tag-p-enrollmentonline-<controller>-<ação>` pelo layout (`TFrontend::bodyClass()`; R3-CSS-01).
- O layout próprio do módulo (`app/modules/enrollmentonline/layouts/enrollmentonline.php`) carrega, nesta ordem: `bootstrap.min.css`, `responsive.min.css`, `template.css?v=1.0`, `template2.css`, `select2.css`, o tema do jQuery UI 1.12.1 e depois `styles/main.scss` (o design system TAG, via `TFrontend::registerStyle`). O `<body>` tem o logo `<img ... style="padding: 20px 20px;position: absolute;top: 0;left: 0;">` (**1 `style=`**, `inline_style` 1 da catraca) e o layout traz o script do **Hotjar** inline (`inline_script` 1). Decisão sobre o Hotjar: fora do card (pergunta 5 do épico; privacidade de dados de menores).
- **Quem decide o CSS efetivo desta tela é o conjunto `bootstrap.min.css` + `template.css` + `template2.css`, não só o Bootstrap** (lição do R4-CLASSROOM-21: `template2.css` zera o padding de `.widget-body`, `.innerLR` efetivo é `48px 10px 0`, etc.). Antes de trocar qualquer classe, **meça o valor computado** no navegador contra o CSS que o layout realmente carrega.
- O desligamento de `template.css`, `template2.css` e `bootstrap.min.css` do layout é **do R8-CSS-01** (F5); este card **não** os remove (o R8-CSS-01 e o R8-FRONT-02 listam este layout em `write_scope`).

## Objetivo
Zero `style=` no layout, o estilo do logo na parcial escopada, a parcial pronta (com `@use '../abstracts' as *;`) para os cards 17 e 18, e nenhuma diferença visual não aprovada.

## Passos
1. **Meça antes:** `php scripts/frontend-metrics --module=enrollmentonline` (guarde por arquivo no Handoff) e, no navegador, o estilo computado do logo (`position`, `top`, `left`, `padding`) e do `body` nas três telas de layout próprio (formulário público, `StudentList` e a ficha da gestão).
2. **Rede visual:** as telas do módulo estão no `enrollmentonline.spec.ts` (card 13) com snapshot-base. Confirme que passam **antes** de mexer (`npx playwright test --project=visual enrollmentonline`, com URL, credenciais e aprovação).
3. **Parcial:** em `_enrollmentonline.scss`, dentro de `.tag-m-enrollmentonline { ... }`, `@use '../abstracts' as *;` e os tokens de `_tokens.scss` (sem cor nem espaçamento avulso; se faltar token, **pare** e abra card de contrato). A regra do logo vira uma classe do layout (`enrollmentonline-logo`, escopada). **A cascata muda** (o CSS do `<style>`/`style=` entrava depois de todos; a folha do TAG entra antes de alguns): compare página a página.
4. **Layout:** troque o `style=` do `<img>` pela classe; **preserve** o `<body class>` e a ordem das folhas (não reordene as tags de CSS: o visual é o árbitro). Registre no Handoff que `template.css`, `template2.css` e `bootstrap.min.css` seguem carregados (R8-CSS-01). O Hotjar **fica** (`inline_script` 1 justificado).
5. **Relatório do PurgeCSS** (`npm run css:report`): só relatório; **não** remova regra sem `git grep` do nome e dos fragmentos montados por concatenação.
6. **Meça depois e baixe a catraca:** `composer front:metrics:update -- --module=enrollmentonline` (só grava sem violação) e commite a baseline. `metrics/baseline/enrollmentonline.json` é **compartilhado com os cards 14, 15, 17 e 18** (serial; rebase antes do PR).
7. **Snapshots visuais** só mudam por decisão de uma pessoa (`npm run update-snapshots` na imagem oficial, com revisão do diff). O logo é um elemento de todas as telas do módulo de layout próprio: o diff deve ser zero.
8. **Handoff:** catraca por arquivo (antes e depois), o CSS movido e o que mudou na cascata, medidas computadas, resultado do visual (duas execuções), relatório do PurgeCSS e rollback (reverter o commit; a parcial volta a ter só o cabeçalho).

## Fora de escopo
- As views (cards 17 e 18), o JS e o Hotjar.
- Remover `bootstrap.min.css`, `responsive.min.css`, `template.css`, `template2.css` ou o jQuery UI do layout (R8-CSS-01, R8-FRONT-02).
- `sass/scss/main.scss` (arquivo com dono; a parcial já está no `@forward`) e `themes/default/views/layouts/**`.

## Critérios de aceite
- [ ] Nenhum `style=` no layout; `inline_style` do layout em 0 na baseline.
- [ ] O visual de todas as telas do módulo não tem diferença não aprovada; duas execuções seguidas dão diferença zero.
- [ ] `composer run sass:build` sem avisos e a baseline commitada.

## Como verificar
```bash
composer run sass:build                                   # esperado: 0 avisos
php scripts/frontend-metrics --module=enrollmentonline    # esperado: sem violação
git grep -n "style=" -- app/modules/enrollmentonline/layouts   # esperado: sem resultados
npm run css:report
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-16 --base=origin/docs/plano-modernizacao
```
Visual: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff
_Preenchido por quem executar._
