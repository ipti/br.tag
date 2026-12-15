---
id: R5-SCHOOL-22
title: "school (JS-3): migrar o script da tela de movimentação mensal (relatório de impressão) para frontend/pages/school/report"
release: R5
module: school
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-16, R5-SCHOOL-21, R5-PLATAFORMA-01]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/school/report.js
  - frontend/pages/school/report.test.js
  - app/modules/school/views/school/MonthlyTransaction.php
  - metrics/baseline/school.json
  - eslint-suppressions.json
  - tests/Integration/School/Security/SchoolReportViewsTest.php
  - tests/e2e/specs/__snapshots__/school-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/school.js
  - frontend/routes/student.js
  - frontend/routes/instructor.js
  - frontend/pages/macete/**
  - frontend/pages/classroom/**
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/school.spec.ts
  - tests/e2e/specs/school-flows.spec.ts
  - themes/default/views/layouts/reports.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/school/controllers/SchoolController.php
  - js/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): a marcação Sim/Não da movimentação mensal funciona como antes, visual sem diferença"
  - "php scripts/frontend-metrics --module=school   (inline_script de MonthlyTransaction.php em zero)"
  - "git grep -n '<script' -- app/modules/school/views/school/MonthlyTransaction.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-22 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-22: school (JS-3): migrar o script da tela de movimentação mensal (relatório de impressão) para frontend/pages/school/report

## Contexto
**Pré-condição:** o card de testes E2E (R5-SCHOOL-17) está mesclado: ele grava os snapshots-base e os fluxos que provam que a migração não mudou o comportamento. As linhas e os números são da árvore de 2026-12-15 (`php scripts/frontend-metrics --module=school`); **confira** antes de começar cada card e guarde o antes e o depois, por métrica e por arquivo, no Handoff.

Terceiro card de JS do [R5-SCHOOL](R5-SCHOOL.md): o único script que sobra no módulo, em `MonthlyTransaction.php` L745–752: ao clicar num `.respClassrom` (o círculo "Sim" ou "Não" do campo de resposta da movimentação, L87–88), tira a classe `background-black` de todos e a põe no clicado. É uma marcação visual para **imprimir** o formulário; não envia nada.

**Depende do contrato [R5-PLATAFORMA-01](R5-PLATAFORMA-01.md)** (aberto na consolidação do refinamento). O layout `themes/default/views/layouts/reports.php`, usado pelas telas de impressão (`actionReports`, `actionReportsMonthlyTransaction` e `actionRecord` mudam `$this->layout` para `webroot.themes.default.views.layouts.reports`), **não carrega o bundle do Vite**: conferido hoje, só chama `TFrontend::bodyClass()` (L199) e não tem `registerStyle('styles/main.scss')` (que o `fullmenu.php` tem, ≈L86) nem `registerEntry`/`legacyBridgeTag`. Estilo e script que o módulo `school` levar para `sass/scss/pages/_school.scss` e para `frontend/pages/school/` **não chegariam** a essas páginas. O layout é arquivo com dono (`themes/default/views/layouts/**`, `forbidden` deste card) e é **compartilhado por 4 controllers de 3 módulos** (`instructor`, `school` e `schoolreport`; os demais módulos de impressão usam o `reportsclean`, que já carrega o `main.scss`), então a correção é **card de contrato transversal** (fazer o layout `reports` carregar o bundle da página e o `styles/print.scss` previsto na seção F5 do plano), aberto como R5-PLATAFORMA-01. Enquanto ele não estiver mesclado, este card **não inicia**; a alternativa é manter o `<style>` e o `<script>` como estão (são formulários de impressão em branco), o que a pessoa que aprova pode decidir (pergunta 10 do épico).

## Objetivo
A marcação Sim/Não da tela de movimentação mensal roda de `frontend/pages/school/report.js`, sem `<script>` na view.

## Passos
1. **Confirme que o contrato do layout `reports` existe** (mesclado) e que a página carrega os entries; se não, o card não inicia.
2. **Meça antes** (`php scripts/frontend-metrics --module=school`) e confirme o spec do relatório (card 17).
3. **Entry** `frontend/pages/school/report.js` (`onPage`, delegação em `document`) com teste Vitest; `MonthlyTransaction.php` troca o `<script>` por `registerEntry`.
4. **Catraca e supressões:** `composer front:metrics:update -- --module=school`. **Arquivos compartilhados:** `metrics/baseline/school.json` (editado por todos os cards de JS e CSS, em série pela `depends_on`), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (também editados por cards de outros módulos): **faça merge da base antes do PR** e não deixe a baseline divergir.
5. **Teste de texto e snapshots:** `SchoolReportViewsTest` (sem `<script>` na view; o entry registrado); os snapshots `school-report-*` só mudam por decisão de uma pessoa.

## Fora de escopo
- O layout `reports` e a decisão de carregar o bundle nele (card de contrato transversal).
- Os estilos das telas de impressão (card 23).

## Critérios de aceite
- [ ] `MonthlyTransaction.php` sem `<script>`; a marcação funciona como antes (spec).
- [ ] `npm run lint && npm run typecheck && npm test && npm run build` e `npm run entries:check` verdes.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=school          # esperado: inline_script do arquivo em zero
```
Playwright: `.agents/rules/e2e-testing.md` (URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._

**Motivo do bloqueio (refinamento, 2026-12-15):** O layout `themes/default/views/layouts/reports.php`, usado pelas telas de impressão (`actionReports`, `actionReportsMonthlyTransaction` e `actionRecord` mudam `$this->layout` para `webroot.themes.default.views.layouts.reports`), **não carrega o bundle do Vite**: conferido hoje, só chama `TFrontend::bodyClass()` (L199) e não tem `registerStyle('styles/main.scss')` (que o `fullmenu.php` tem, ≈L86) nem `registerEntry`/`legacyBridgeTag`. Estilo e script que o módulo `school` levar para `sass/scss/pages/_school.scss` e para `frontend/pages/school/` **não chegariam** a essas páginas. O layout é arquivo com dono (`themes/default/views/layouts/**`, `forbidden` deste card) e é **compartilhado por 4 controllers de 3 módulos** (`instructor`, `school` e `schoolreport`; os demais módulos de impressão usam o `reportsclean`, que já carrega o `main.scss`), então a correção é **card de contrato transversal** (fazer o layout `reports` carregar o bundle da página e o `styles/print.scss` previsto na seção F5 do plano), aberto como R5-PLATAFORMA-01. Enquanto ele não estiver mesclado, este card **não inicia**; a alternativa é manter o `<style>` e o `<script>` como estão (são formulários de impressão em branco), o que a pessoa que aprova pode decidir (pergunta 10 do épico).
