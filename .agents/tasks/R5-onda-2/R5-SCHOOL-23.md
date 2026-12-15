---
id: R5-SCHOOL-23
title: "school (CSS-3): levar os estilos das telas de impressão (head, resumo, movimentação e histórico) para o SCSS"
release: R5
module: school
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-22, R5-SCHOOL-16, R5-PLATAFORMA-01]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_school.scss
  - app/modules/school/views/school/head.php
  - app/modules/school/views/school/MonthlySummary.php
  - app/modules/school/views/school/MonthlyTransaction.php
  - app/modules/school/views/school/Record.php
  - app/modules/school/views/school/_education_eja.php
  - app/modules/school/views/school/_regular_education.php
  - app/modules/school/views/school/_initial_year.php
  - app/modules/school/views/school/_end_year.php
  - app/modules/school/views/school/_child_education.php
  - metrics/baseline/school.json
  - tests/Integration/School/Security/SchoolReportViewsTest.php
  - tests/e2e/specs/__snapshots__/school-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - themes/default/views/layouts/reports.php
  - themes/default/css/print.css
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
  - "php scripts/frontend-metrics --module=school   (inline_style das telas de impressão em zero, sem violação)"
  - "git grep -nE 'style=|<style' -- app/modules/school/views/school/head.php app/modules/school/views/school/MonthlySummary.php app/modules/school/views/school/MonthlyTransaction.php app/modules/school/views/school/Record.php app/modules/school/views/school/_education_eja.php app/modules/school/views/school/_regular_education.php   (sem resultados, salvo o justificado)"
  - "Playwright visual (com URL, credenciais e aprovação): os seis relatórios de impressão sem diferença não aprovada, na tela e em modo de impressão (emulateMedia print)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-23 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-23: school (CSS-3): levar os estilos das telas de impressão (head, resumo, movimentação e histórico) para o SCSS

## Contexto
**Pré-condição:** o card de testes E2E (R5-SCHOOL-17) está mesclado: ele grava os snapshots-base e os fluxos que provam que a migração não mudou o comportamento. As linhas e os números são da árvore de 2026-12-15 (`php scripts/frontend-metrics --module=school`); **confira** antes de começar cada card e guarde o antes e o depois, por métrica e por arquivo, no Handoff.

Terceiro card de CSS do [R5-SCHOOL](R5-SCHOOL.md): as telas de impressão. Estado hoje (catraca e leitura): `<style>` em `head.php` (L8), `MonthlySummary.php` (L171), `MonthlyTransaction.php` (L278, com mais de 450 linhas de regras, incluindo `@media print`) e `Record.php` (L111); `style="width: ..."` em `MonthlyTransaction.php` (L221, L244, L247) e `style="width: 180px;"` em `_education_eja.php` (L10) e `_regular_education.php` (L10). Total `inline_style`: 1 + 1 + 4 + 1 + 1 + 1 = 9 dos 13 do módulo (os demais são do `_form.php`, card 21). As telas não têm Bootstrap 2.

Nada neste CSS é "de formulário": é o estilo da folha impressa (tamanhos, bordas, `@media print`, quebras de página). O plano (seção F5) manda `print-reports.css` virar `styles/print.scss`; aqui os blocos vão para `_school.scss` escopado pela classe de página (`tag-p-school-school-reports`, `...-reportsMonthlyTransaction`, `...-record`) **ou** para `styles/print.scss`, conforme o contrato do layout.

**Depende do contrato [R5-PLATAFORMA-01](R5-PLATAFORMA-01.md)** (aberto na consolidação do refinamento). O layout `themes/default/views/layouts/reports.php`, usado pelas telas de impressão (`actionReports`, `actionReportsMonthlyTransaction` e `actionRecord` mudam `$this->layout` para `webroot.themes.default.views.layouts.reports`), **não carrega o bundle do Vite**: conferido hoje, só chama `TFrontend::bodyClass()` (L199) e não tem `registerStyle('styles/main.scss')` (que o `fullmenu.php` tem, ≈L86) nem `registerEntry`/`legacyBridgeTag`. Estilo e script que o módulo `school` levar para `sass/scss/pages/_school.scss` e para `frontend/pages/school/` **não chegariam** a essas páginas. O layout é arquivo com dono (`themes/default/views/layouts/**`, `forbidden` deste card) e é **compartilhado por 4 controllers de 3 módulos** (`instructor`, `school` e `schoolreport`; os demais módulos de impressão usam o `reportsclean`, que já carrega o `main.scss`), então a correção é **card de contrato transversal** (fazer o layout `reports` carregar o bundle da página e o `styles/print.scss` previsto na seção F5 do plano), aberto como R5-PLATAFORMA-01. Enquanto ele não estiver mesclado, este card **não inicia**; a alternativa é manter o `<style>` e o `<script>` como estão (são formulários de impressão em branco), o que a pessoa que aprova pode decidir (pergunta 10 do épico).

## Objetivo
Zero `<style>` e `style=` nas telas de impressão, o estilo em SCSS, sem diferença visual não aprovada na tela nem na impressão.

## Passos
1. **Confirme que o contrato do layout `reports` existe** (mesclado) e que o CSS do bundle chega a essas páginas; se não, o card não inicia.
2. **Meça antes** e confirme a rede visual (card 17, incluindo `emulateMedia({ media: 'print' })` nas seis telas: **se o spec do card 17 só captura a tela, ampliá-lo é card de testes, não deste**).
3. **Mova os blocos** `<style>` de cada view para a parcial (ou `styles/print.scss`), um arquivo por vez, escopados pela classe de página; as parciais (`_initial_year`, `_end_year`, `_child_education`, `_regular_education`, `_education_eja`) herdam do escopo do pai. O CSS que **já vem do layout** (`print.css`, `template.css`) é medido: a cascata muda (o da view entrava depois).
4. **`style="width: ..."`** viram classes da parcial.
5. **Meça depois e baixe a catraca** (`composer front:metrics:update -- --module=school`). **Arquivos compartilhados:** `metrics/baseline/school.json` (editado por todos os cards de JS e CSS, em série pela `depends_on`), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (também editados por cards de outros módulos): **faça merge da base antes do PR** e não deixe a baseline divergir.
6. **Teste de texto e snapshots:** `SchoolReportViewsTest` (sem `<style>`/`style=` nas views); os snapshots `school-report-*` só mudam por decisão de uma pessoa.

## Fora de escopo
- O layout `reports` (card de contrato) e o JS (card 22).
- O CSS de impressão global (`print.css`, R8-CSS-01).

## Critérios de aceite
- [ ] Nenhum `<style>` nem `style=` nas telas de impressão do módulo, salvo o justificado.
- [ ] O visual dos seis relatórios não tem diferença não aprovada, na tela e na impressão; duas execuções dão diferença zero.
- [ ] A catraca do módulo caiu e a baseline foi commitada; `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=school             # esperado: sem violação
git grep -nE "style=|<style" -- app/modules/school/views/school/head.php app/modules/school/views/school/MonthlySummary.php app/modules/school/views/school/MonthlyTransaction.php app/modules/school/views/school/Record.php   # esperado: sem resultados
```
Visual: `.agents/rules/e2e-testing.md` (URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff
_Preenchido por quem executar._

**Motivo do bloqueio (refinamento, 2026-12-15):** O layout `themes/default/views/layouts/reports.php`, usado pelas telas de impressão (`actionReports`, `actionReportsMonthlyTransaction` e `actionRecord` mudam `$this->layout` para `webroot.themes.default.views.layouts.reports`), **não carrega o bundle do Vite**: conferido hoje, só chama `TFrontend::bodyClass()` (L199) e não tem `registerStyle('styles/main.scss')` (que o `fullmenu.php` tem, ≈L86) nem `registerEntry`/`legacyBridgeTag`. Estilo e script que o módulo `school` levar para `sass/scss/pages/_school.scss` e para `frontend/pages/school/` **não chegariam** a essas páginas. O layout é arquivo com dono (`themes/default/views/layouts/**`, `forbidden` deste card) e é **compartilhado por 4 controllers de 3 módulos** (`instructor`, `school` e `schoolreport`; os demais módulos de impressão usam o `reportsclean`, que já carrega o `main.scss`), então a correção é **card de contrato transversal** (fazer o layout `reports` carregar o bundle da página e o `styles/print.scss` previsto na seção F5 do plano), aberto como R5-PLATAFORMA-01. Enquanto ele não estiver mesclado, este card **não inicia**; a alternativa é manter o `<style>` e o `<script>` como estão (são formulários de impressão em branco), o que a pessoa que aprova pode decidir (pergunta 10 do épico).
