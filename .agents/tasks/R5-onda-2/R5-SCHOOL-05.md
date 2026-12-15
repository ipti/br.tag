---
id: R5-SCHOOL-05
title: "school (SEC-5): relatórios da escola (resumo mensal, movimentação e histórico) com tipo validado e escola conferida"
release: R5
module: school
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-04]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/school/controllers/SchoolController.php
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
  - tests/acceptance/R5SchoolAccessSmoke.py
  - phpstan/baseline/school.neon
read_only:
  - app/modules/school/views/school/MonthlySummary.php
  - app/modules/school/views/school/MonthlyTransaction.php
  - app/modules/school/views/school/Record.php
  - app/modules/school/views/school/head.php
  - themes/default/views/layouts/reports.php
  - app/src/School/Domain/SchoolAccessPolicy.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter SchoolAccessRules"
  - "python tests/acceptance/R5SchoolAccessSmoke.py (grupo reports): type fora de 1 a 3 (movimentação) ou 1 a 2 (histórico) 400; perfil sem papel 403; escola de outro usuário 404; 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-05 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-05: school (SEC-5): relatórios da escola (resumo mensal, movimentação e histórico) com tipo validado e escola conferida

## Contexto
**Pré-condição:** o R5-REFINE-01 foi aprovado por uma pessoa (a quebra do épico). As linhas valem para a árvore de 2026-12-15 (`SchoolController.php` com 693 linhas e 19 actions); confira com `php scripts/inventory-actions.php --module=school` antes de começar e registre no Handoff o que mudou.

Quinto e último card SEC do [R5-SCHOOL](R5-SCHOOL.md): as três actions de relatório, `actionReports` (L518–528), `actionReportsMonthlyTransaction` (L530–559) e `actionRecord` (L561–587). Depende do R5-SCHOOL-04 (mesmo controller).

**Divergência importante em relação ao épico:** o épico fala em "consultas dos relatórios" e "bind". **Não há consulta nas actions**: elas só carregam a escola por `loadModel`, escolhem o título e renderizam `MonthlySummary`, `MonthlyTransaction` e `Record` com o layout `reports`. As views são em grande parte **formulários impressos em branco** (tabelas de movimentação e histórico para preencher à mão); a única leitura de banco é o cabeçalho: `MonthlySummary.php` L3–4, `MonthlyTransaction.php` L3–4, `Record.php` L3–4 e `head.php` L5 fazem `SchoolIdentification::model()->findByPk(Yii::app()->user->school)` (e `SchoolStructure` por `school_inep_id_fk`), **da escola da sessão e não da escola do `$id` da URL**. Ou seja, `?id=<outra escola>` hoje exibe o cabeçalho da escola da sessão (sem vazamento de dados de outra escola, mas o `$id` é ignorado).

**O que continua aberto:**
- Sem papel: as três ficam na segunda regra `'@'` (L57–62).
- **`$type` sem validação:** `reportsMonthlyTransaction` (L536–549) e `record` (L567–577) fazem `switch ($type)` com `default: break` (título vazio) e as views fazem outro `switch ($type)` que **não renderiza nenhuma parcial** para valor desconhecido (`MonthlyTransaction.php` L116–125 e `Record.php` L77–83): `type=99` devolve um relatório vazio com HTTP 200, e `type` ausente já responde 400 do Yii (parâmetro obrigatório da action). O `$title` é fixo (nenhuma entrada do usuário chega ao HTML), então não há XSS.
- O `<script>` inline de `MonthlyTransaction.php` L745–752 só alterna a classe `background-black` (sem dado do usuário).

Papéis (`TRole`, `docs/seed_usuarios_teste.md`): `teste_superuser`, `teste_admin`, `teste_manager`, `teste_coordinator`, `teste_instructor`, `teste_reader`, `teste_guardian`. `manager`, `coordinator` e `instructor` ficam presos a escolas de `users_school` (a sessão guarda as escolas como `SchoolRef`, lidas por `Yii::app()->user->schoolRefs()`), o que permite o teste de **escola de outro usuário**.

## Objetivo
Os três relatórios exigem o papel de leitura, só abrem para escola do usuário e rejeitam `type` fora da lista, sem mudar o que é impresso.

## Passos
1. **Matriz de partida:** estenda `tests/acceptance/R5SchoolAccessSmoke.py` com GET de `reports`, `reportsMonthlyTransaction` (`type` 1, 2, 3 e 99) e `record` (`type` 1, 2 e 99) por perfil. Guarde o HTTP de hoje no Handoff (o relatório vazio de `type=99` é a linha de partida).
2. **Papel e escola:** as três já estão no grupo `LEITURA` (card 01); confirme que `loadModel` devolve 404 para escola de outro usuário (card 01) e que o relatório **continua pedindo o `id`** (a view ainda lê a escola da sessão: o card 16 faz a view usar o `$model`; **não mude isso aqui**).
3. **`type`:** valide com `in_array((int) $type, [1, 2, 3], true)` (movimentação) e `[1, 2]` (histórico) e responda `CHttpException(400)` para o resto. Os títulos e o `switch` ficam iguais (o mapeamento vira `match` no SVC-6; aqui só a validação).
4. **Teste:** estenda `SchoolAccessRulesTest` (grupo, e que `type` é validado antes de `render`).
5. **Baseline do PHPStan:** apague só as entradas que deixaram de existir.

## Fora de escopo
- Trocar a escola das views para a do `$id` e tirar as consultas das views (SVC-6, card 16, depende da pergunta 9 do épico sobre a divergência `$id` x sessão).
- `<style>` e `<script>` das views de impressão (cards 22 e 23, bloqueados por contrato do layout `reports`).
- Os relatórios do módulo `schoolreport` (R6-SCHOOLREPORT).

## Critérios de aceite
- [ ] `type` fora da lista responde 400 e **não** renderiza relatório vazio; os valores válidos produzem a mesma página de hoje.
- [ ] Perfil fora do grupo de leitura recebe 403; escola de outro usuário, 404; visitante, 302.
- [ ] O relatório de cada `type` válido continua abrindo (conferência manual ou spec do card 17).

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter SchoolAccessRules      # esperado: verde
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_manager>" "http://localhost/?r=school/school/reportsMonthlyTransaction&id=<inep>&type=99"   # esperado: 400
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_instructor>" "http://localhost/?r=school/school/reports&id=<inep>"   # esperado: 403
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5SchoolAccessSmoke.py   # esperado: APROVADO, 0 falhas
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
