---
id: R5-GRADES-27
title: "grades (CSS-1): levar css/grades.css e os style= das telas de lançamento, boletim e Notas para _grades.scss e trocar o Bootstrap 2"
release: R5
module: grades
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-26]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_grades.scss
  - css/grades.css
  - app/modules/grades/views/default/grades.php
  - app/modules/grades/views/default/gradesRelease.php
  - app/modules/grades/views/default/reportCard.php
  - app/modules/grades/views/entry/grades.php
  - app/modules/grades/views/entry/gradesRelease.php
  - app/modules/grades/views/entry/reportCard.php
  - frontend/pages/grades/shared/grade-markup.js
  - frontend/pages/grades/shared/grade-markup.test.js
  - frontend/pages/grades/grades-screen.test.js
  - tests/Integration/Grades/Security/GradesAccessRulesTest.php
  - tests/e2e/specs/grades-flows.spec.ts
  - tests/e2e/specs/__snapshots__/grades-*
  - metrics/baseline/grades.json
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - app/src/Shared/Frontend/BodyClass.php
  - .agents/rules/design-system-usage.md
  - scripts/css-report/**
  - tests/e2e/specs/grades.spec.ts
  - tests/e2e/specs/grades-screen-flows.spec.ts
  - app/modules/schoolreport/views/default/grades.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/grades/controllers/**
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=grades   (inline_style e bs2_* das seis views em queda, sem violação)"
  - "git grep -nE 'style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b|css/grades.css' -- app/modules/grades/views/default/grades.php app/modules/grades/views/default/gradesRelease.php app/modules/grades/views/default/reportCard.php app/modules/grades/views/entry   (sem resultados, salvo o justificado)"
  - "Playwright visual (com URL, credenciais e aprovação): telas Notas, lançamento e boletim sem diferença não aprovada, duas execuções seguidas"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-27 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-27: grades (CSS-1): levar css/grades.css e os style= das telas de lançamento, boletim e Notas para _grades.scss e trocar o Bootstrap 2

## Contexto
Primeiro card de CSS do [R5-GRADES](R5-GRADES.md). O módulo **não tem parcial de SASS preenchida**: `sass/scss/pages/_grades.scss` tem só o cabeçalho (escopo `.tag-m-grades`; o `@forward 'grades'` já está em `pages/_index.scss`, arquivo com dono). Todo o estilo das telas de lançamento vem de **`css/grades.css`** (112 linhas, na raiz), registrado por **seis views** (`default/grades.php` com `?v=`, `default/gradesRelease.php`, `default/reportCard.php`, `entry/grades.php`, `entry/gradesRelease.php`, `entry/reportCard.php`; as de `entry` só se o card 20 as manteve). O `schoolreport/views/default/grades.php` registra **outro** arquivo (`common/css/grades.css` do módulo `schoolreport`): não o confunda nem o toque.

O `css/grades.css` tem seletores **genéricos** que vazam: `.table td { border: 1px solid #465567 }`, `.table-title` (fundo `#3F45EA`, `!important`), `.grades-table thead th`, `#save`, `.calculate-media`, `.js-grades-alert` e `.main .js-grades-loading`. Ao escopar com `.tag-m-grades`, o que hoje vale em qualquer página que carregue o arquivo passa a valer só no módulo; **confirme com `git grep` que nenhuma outra tela dependia do vazamento** (o arquivo só é carregado por essas views).

**Estado da catraca (`metrics/baseline/grades.json`, só estas views):** `inline_style`: `default/grades.php` 3, `default/gradesRelease.php` 1, `default/reportCard.php` 1, `entry/grades.php` 1, `entry/gradesRelease.php` 1, `entry/reportCard.php` 1; Bootstrap 2: `entry/grades.php` `bs2_row_fluid` 1 e `bs2_span` 1. Há ainda **`style=` dentro do HTML montado por JS** (`frontend/pages/grades/shared/grade-markup.js`, o follow-up do R4-GRADES-01; o `grades-screen.test.js` e `grade-markup.test.js` conferem esse HTML), que a catraca **não** conta mas que o snapshot `grades-*-table-*.html` e o spec de fluxos comparam: mudá-lo mexe nos snapshots e na comparação canônica do `grades-flows.spec.ts` (por isso estão no `write_scope`).


**Arquivos compartilhados (rebase antes do PR e serialize):** `tests/e2e/seed/**` (`fixtures.sql`, `generate-fixtures.mjs`, `ids.json`), `tests/e2e/jqmigrate/jqmigrate.spec.ts`, `eslint-suppressions.json`, `frontend/types/plugins.d.ts` e `metrics/baseline/grades.json` são editados por cards de outros módulos; faça merge da base antes do PR e não rode dois cards que os tocam ao mesmo tempo.

## Objetivo
Zero `style=`, `<style>` e Bootstrap 2 nas seis views e no HTML que o JS monta, o estilo do módulo em `_grades.scss` escopado e `css/grades.css` apagado, sem diferença visual não aprovada.

## Passos
1. **Meça antes:** `composer front:metrics -- --module=grades`; guarde por métrica e por arquivo.
2. **Rede visual:** confirme que os specs de Notas, lançamento e boletim (cards 21 e R4) passam **antes**.
3. **Parcial:** em `sass/scss/pages/_grades.scss`, dentro de `.tag-m-grades { ... }`, com `@use '../abstracts' as *;` e os tokens de `_tokens.scss` (se faltar token, **pare** e abra card de contrato). Leve cada regra de `css/grades.css` e cada `style=` (das views e de `grade-markup.js`); resolva os seletores genéricos no escopo, preservando os que o JS usa (`js-grades-alert`, `js-grades-loading`, `grades-table`, `table-title`, `#save`).
4. **Views e `grade-markup.js`:** troque `row-fluid`/`span*` por classes do design system verificadas por `git grep` (mapeamento já usado em `classroom/views/default/index.php`: `row` + `column clearfix`), tire os `registerCssFile` de `grades.css` e os `style=`. Ao mudar o HTML do JS, atualize o teste unitário e **gere de novo** os snapshots `.html` da tabela e a comparação canônica do `grades-flows.spec.ts` (só o `style=` some; a árvore é a mesma).
5. **Apagar `css/grades.css`: passo com aprovação humana,** depois de `git grep -F 'css/grades.css'` não achar mais nada (a do `schoolreport` é outro caminho).
6. **Relatório do PurgeCSS** (`npm run css:report`): só como relatório; não remova regra sem `git grep` do nome e de fragmentos montados por concatenação.
7. **Meça depois e baixe a catraca:** `composer front:metrics:update -- --module=grades` (só sem violação) e commite `metrics/baseline/grades.json` (**rebase antes do PR**: arquivo compartilhado).
8. **Visual é o árbitro:** o Playwright visual (com URL, credenciais e aprovação) tem de dar **diferença zero**; mude snapshot só por decisão de uma pessoa, com o diff de imagens no PR. **Meça o CSS efetivo carregado pelo layout** (`template*.css` e o `css/` que a página registra), não só o bootstrap, antes de trocar cada classe (`row-fluid`, `span12`, `widget`, `btn`): registre os valores medidos no Handoff.
9. **Handoff:** catraca por arquivo (antes → depois), CSS movido (de onde para onde) e o que mudou na cascata, as trocas de classe com o uso que as justificou, o resultado do visual, o relatório do PurgeCSS e o rollback.

## Fora de escopo
- Estrutura, conceito e fechamento em lote (card 28).
- Mudar a lógica do JS além do HTML montado.
- `sass/scss/main.scss` e `pages/_index.scss` (arquivos com dono; a parcial já está no `@forward`), remover CSS de vendor do layout (R8-CSS-01).

## Critérios de aceite
- [ ] Nenhum `style=`, `<style>` ou classe Bootstrap 2 nas seis views e no HTML de `grade-markup.js`, salvo o justificado.
- [ ] `css/grades.css` apagado com aprovação registrada; nenhuma view o registra.
- [ ] O visual das telas de lançamento não tem diferença não aprovada; duas execuções seguidas dão diferença zero.
- [ ] A catraca do módulo caiu e a baseline foi commitada; `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=grades             # esperado: sem violação
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/grades/views/default/grades.php app/modules/grades/views/default/gradesRelease.php app/modules/grades/views/default/reportCard.php app/modules/grades/views/entry   # esperado: sem resultados (salvo o justificado no Handoff)
npm run css:report
cd tests/e2e && npx playwright test --project=visual grades    # esperado: sem diferença, duas execuções seguidas (com URL, credenciais e aprovação)
```
Visual: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff
_Preenchido por quem executar._
