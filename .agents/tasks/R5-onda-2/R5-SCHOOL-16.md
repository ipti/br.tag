---
id: R5-SCHOOL-16
title: "school (SVC-6): relatórios da escola sem consulta dentro da view (cabeçalho lido pela action)"
release: R5
module: school
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-15, R5-SCHOOL-10]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/modules/school/controllers/SchoolController.php
  - phpstan/baseline/school.neon
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
  - tests/Integration/School/Security/SchoolReportViewsTest.php
  - app/src/School/Application/GetSchoolReportHeaderService.php
  - app/src/School/Application/GetSchoolReportHeaderResult.php
  - app/src/School/Domain/ReportTitle.php
  - app/src/School/Infrastructure/Yii/SchoolReportHeaderQuery.php
  - app/modules/school/views/school/MonthlySummary.php
  - app/modules/school/views/school/MonthlyTransaction.php
  - app/modules/school/views/school/Record.php
  - app/modules/school/views/school/head.php
  - tests/Unit/School/Domain/ReportTitleTest.php
  - tests/Unit/School/Application/GetSchoolReportHeaderServiceTest.php
  - tests/Integration/School/ServiceParity/SchoolReportsParityTest.php
  - tests/_data/school-golden-master/reports.accepted-divergences.json
read_only:
  - tests/_data/school-golden-master/reports.snapshot.json
  - tests/e2e/specs/__snapshots__/school-report-*
  - tests/e2e/specs/school.spec.ts
  - tests/e2e/specs/school-flows.spec.ts
  - themes/default/views/layouts/reports.php
  - app/models/SchoolIdentification.php
  - app/models/SchoolStructure.php
  - app/models/ManagerIdentification.php
  - app/models/SchoolStages.php
  - app/models/SchoolRoom.php
  - app/models/Log.php
  - tests/Integration/School/GoldenMaster/**
  - tests/_data/school-golden-master/**
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - .agents/skills/tag-extract-service/SKILL.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/School/GoldenMaster/**
  - tests/_data/school-golden-master/*.snapshot.json
  - app/modules/school/views/school/_form.php
  - app/modules/school/views/school/index.php
acceptance:
  - "composer lint && composer analyse   (app/src/School no nível máximo, sem baseline)"
  - "composer test:unit -- --filter School"
  - "composer test:integration -- --filter 'SchoolReportsGoldenMaster|SchoolReportsParity|SchoolReportViews'   (golden master do card 10 sem alteração)"
  - "git grep -nE '::model\\(\\)' -- app/modules/school/views/school/MonthlySummary.php app/modules/school/views/school/MonthlyTransaction.php app/modules/school/views/school/Record.php app/modules/school/views/school/head.php   (sem resultados)"
  - "Playwright visual (com URL, credenciais e aprovação): as telas de relatório do card 17 sem diferença não aprovada"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-16 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-16: school (SVC-6): relatórios da escola sem consulta dentro da view (cabeçalho lido pela action)

## Contexto
**Pré-condição:** o golden master citado em `depends_on` está verde e os cards SEC (01 a 05) foram mesclados. Extrair não muda regra: o que o snapshot grava é o que o service deve gravar; o que os cards SEC mudaram de propósito está em `*.accepted-divergences.json`. As linhas são da árvore de 2026-12-15; reconfira.

Sexto e último card SVC. Tira dos quatro arquivos de relatório a consulta ao banco (a regra da casa: a view mostra, não consulta) e leva a escolha do título para o domínio.

O que há hoje: `MonthlySummary.php` L3–4, `MonthlyTransaction.php` L3–4, `Record.php` L3–4 e `head.php` L5 fazem `SchoolIdentification::model()->findByPk(Yii::app()->user->school)` (e `EdcensoUf`, `SchoolStructure`) dentro da view; as actions já carregam `$model` pelo `$id` e **o passam à view sem que ela o use**. O `switch ($type)` dos títulos está duplicado na action e na view.

**Divergência a decidir (pergunta 9 do épico):** a view mostra a escola **da sessão**, não a do `$id`. Para o usuário de uma escola só, é igual; para o de várias escolas que abre `?id=<outra escola dele>` mostra o cabeçalho da escola errada. **Sem decisão, preserve** (o service recebe o `inep` da sessão, como hoje) e registre a divergência no Handoff; **com decisão** de corrigir, o service recebe o `id` e a mudança entra em `reports.accepted-divergences.json`.

**Atenção ao layout:** as telas usam `layouts.reports`, que não carrega o bundle do Vite (só `bodyClass`); este card **não muda estilos** nem scripts (isso é dos cards 22 e 23, bloqueados por contrato do layout).

## Objetivo
As views de relatório só renderizam o que a action entrega; o cabeçalho e o título vêm de um service e de uma regra de domínio.

## Passos
1. **Confirme a rede:** `composer test:integration -- --filter SchoolReportsGoldenMaster` verde; o visual dos relatórios (card 17) passa antes de mexer.
2. **`Domain`:** `ReportTitle` (o `type` vira título, com a mesma lista e a grafia de hoje, inclusive "Hitórico"; os dois `switch` somem). **`Application`:** `GetSchoolReportHeaderService` (escola, UF e estrutura em um `Result`). **`Infrastructure/Yii`:** `SchoolReportHeaderQuery`.
3. **Actions:** as três chamam o service e passam `$header` e `$title` à view; **as views não leem mais `Yii::app()->user->school`** (ou, sem decisão, o service lê a sessão).
4. **Teste de view:** `SchoolReportViewsTest` confere que nenhuma das quatro views usa `::model()` nem `Yii::app()->user`, e que as parciais (`_initial_year`, `_end_year`, `_child_education`, `_regular_education`, `_education_eja`) continuam sendo renderizadas por `type`. **O teste que lê as views fica no `write_scope`.**
5. **Paridade** `SchoolReportsParityTest` sobre `reports.snapshot.json`; Playwright visual dos relatórios sem diferença (snapshots `school-report-*` do card 17 só mudam por decisão de uma pessoa).
6. **Baseline e `SchoolAccessRulesTest`:** como no card 11.

## Fora de escopo
- `<style>` e `<script>` das views (cards 22 e 23).
- Imprimir dados reais nos relatórios (a funcionalidade não existe; são formulários em branco).
- O módulo `schoolreport`.

## Critérios de aceite
- [ ] Nenhuma consulta nas quatro views e nenhum `switch` de título duplicado.
- [ ] `SchoolReportsGoldenMaster` passa **sem alteração**; a paridade confere o snapshot.
- [ ] O visual dos relatórios não tem diferença não aprovada.
- [ ] O Handoff registra a decisão sobre escola da sessão x `id` (pergunta 9).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter School
composer test:integration -- --filter 'SchoolReportsGoldenMaster|SchoolReportsParity|SchoolReportViews'   # esperado: verde
git grep -nE "::model\(\)|Yii::app\(\)->user" -- app/modules/school/views/school/MonthlySummary.php app/modules/school/views/school/MonthlyTransaction.php app/modules/school/views/school/Record.php app/modules/school/views/school/head.php   # esperado: sem resultados
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
