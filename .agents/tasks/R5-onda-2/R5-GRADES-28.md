---
id: R5-GRADES-28
title: "grades (CSS-2): levar o estilo da estrutura, do conceito e do fechamento em lote para _grades.scss e trocar o Bootstrap 2"
release: R5
module: grades
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-27, R5-GRADES-25, R5-GRADES-24, R5-GRADES-23]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_grades.scss
  - app/modules/grades/views/structure/gradesStructure.php
  - app/modules/grades/views/structure/index.php
  - app/modules/grades/views/concept/index.php
  - app/modules/grades/views/concept/_form.php
  - app/modules/grades/views/default/batchclose.php
  - frontend/pages/grades/structure/**
  - frontend/pages/grades/batch-close.js
  - frontend/pages/grades/batch-close.test.js
  - tests/Integration/Grades/Security/GradesStructureAccessRulesTest.php
  - tests/Integration/Grades/Security/GradesConceptAccessRulesTest.php
  - tests/e2e/specs/__snapshots__/grades-structure-*
  - tests/e2e/specs/__snapshots__/grades-concept-*
  - tests/e2e/specs/__snapshots__/grades-batch-close*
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
  - tests/e2e/specs/grades-structure-flows.spec.ts
  - tests/e2e/specs/grades-concept-flows.spec.ts
  - tests/e2e/specs/grades-batch-close-flows.spec.ts
  - css/sagres.css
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
  - "php scripts/frontend-metrics --module=grades   (zero inline_style e zero bs2_* no módulo, ou o resto justificado; sem violação)"
  - "git grep -nE 'style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b' -- app/modules/grades/views frontend/pages/grades   (sem resultados, salvo o justificado)"
  - "Playwright visual (com URL, credenciais e aprovação): estrutura, conceito e fechamento em lote sem diferença não aprovada, duas execuções seguidas"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-28 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-28: grades (CSS-2): levar o estilo da estrutura, do conceito e do fechamento em lote para _grades.scss e trocar o Bootstrap 2

## Contexto
Segundo e último card de CSS do [R5-GRADES](R5-GRADES.md), depois do 27 (os dois dividem `sass/scss/pages/_grades.scss` e `metrics/baseline/grades.json`, por isso rodam em série) e dos cards de JS 23 a 25 (que já deixaram o JS fora das views e dos handlers). Telas e números da catraca (`metrics/baseline/grades.json`, conferir com `composer front:metrics -- --module=grades`):
- `views/structure/gradesStructure.php` (209 linhas): `inline_style` 9, `bs2_btn` 4.
- `views/structure/index.php`: `bs2_row_fluid` 2, `bs2_span` 2, `bs2_widget` 1, `inline_style` 1 (mais `style=` em `htmlOptions` do `CGridView`, que a catraca não conta, e o `<p style=...>` do modal de cópia).
- `views/concept/index.php`: `bs2_widget` 1. `views/concept/_form.php`: nada na catraca; confira `style=`.
- `views/default/batchclose.php`: `inline_style` 1 e o `registerCssFile('css/sagres.css')` (≈L7): **o CSS de um módulo que não é este**; meça se a tela usa alguma regra dele antes de tirar o registro (o visual é o árbitro).
- O HTML que o JS da estrutura monta (`frontend/pages/grades/structure/markup.js`, do card 23) também pode carregar `style=`; o card inclui esse arquivo no escopo.
Não há tabela Bootstrap 2 → TAG completa: cada troca é verificada por `git grep` do uso já existente (por exemplo `classroom/views/default/index.php` para `row` + `column clearfix` e o `student/index.php`).


**Arquivos compartilhados (rebase antes do PR e serialize):** `tests/e2e/seed/**` (`fixtures.sql`, `generate-fixtures.mjs`, `ids.json`), `tests/e2e/jqmigrate/jqmigrate.spec.ts`, `eslint-suppressions.json`, `frontend/types/plugins.d.ts` e `metrics/baseline/grades.json` são editados por cards de outros módulos; faça merge da base antes do PR e não rode dois cards que os tocam ao mesmo tempo.

## Objetivo
Zero `style=`, `<style>` e Bootstrap 2 nas views de estrutura, conceito e fechamento, o estilo em `_grades.scss` escopado, sem diferença visual não aprovada.

## Passos
1. **Meça antes:** `composer front:metrics -- --module=grades`; guarde por arquivo no Handoff.
2. **Rede visual:** o card 22 e o card 21 têm os snapshots-base de estrutura, conceito e fechamento; confirme que passam **antes** de mexer.
3. **Parcial:** acrescente a `_grades.scss` (já criada pelo card 27) as regras da estrutura, do conceito e do fechamento, dentro de `.tag-m-grades`, com tokens; preserve os seletores que o JS usa (`js-grades-structure-container`, `unity-*`, `js-open-copy-modal` e outros: `git grep` em `frontend/pages/grades` e nos testes).
4. **Views:** troque `btn btn-*`, `row-fluid`, `span*` e `widget` por classes do design system verificadas; mova cada `style=`. Não mexa na estrutura do `CGridView` além do necessário.
5. **Fechamento em lote:** decida o `css/sagres.css` pelo visual (com e sem o registro); registre os valores efetivos medidos nos CSS que o layout carrega.
6. **Meça depois e baixe a catraca:** `composer front:metrics:update -- --module=grades` (só sem violação) e commite `metrics/baseline/grades.json` (**rebase antes do PR**: arquivo compartilhado).
7. **Visual é o árbitro:** o Playwright visual (com URL, credenciais e aprovação) tem de dar **diferença zero**; mude snapshot só por decisão de uma pessoa, com o diff de imagens no PR. **Meça o CSS efetivo carregado pelo layout** (`template*.css` e o `css/` que a página registra), não só o bootstrap, antes de trocar cada classe (`row-fluid`, `span12`, `widget`, `btn`): registre os valores medidos no Handoff.
8. **Handoff:** catraca por arquivo (antes → depois), CSS movido (de onde para onde) e o que mudou na cascata, as trocas de classe com o uso que as justificou, o resultado do visual, o relatório do PurgeCSS e o rollback.

## Fora de escopo
- Telas de lançamento, boletim e Notas (card 27).
- Remover o dropdown Bootstrap do vendor se não houver equivalente no TAG (card de contrato, se necessário).
- `sass/scss/main.scss` e `pages/_index.scss`.

## Critérios de aceite
- [ ] Nenhum `style=`, `<style>` ou classe Bootstrap 2 nas views do card, salvo o justificado no Handoff.
- [ ] O visual de estrutura, conceito e fechamento não tem diferença não aprovada; duas execuções seguidas dão diferença zero.
- [ ] A catraca do módulo caiu (`inline_style` e `bs2_*` zerados ou justificados) e a baseline foi commitada; `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=grades             # esperado: sem violação
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/grades/views frontend/pages/grades   # esperado: sem resultados (salvo o justificado no Handoff)
npm run css:report
cd tests/e2e && npx playwright test --project=visual grades    # esperado: sem diferença, duas execuções seguidas (com URL, credenciais e aprovação)
```
Visual: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff
_Preenchido por quem executar._
