---
id: R5-SCHOOL-10
title: "school (GM-5): golden master das consultas do formulário (UF, cidade, distrito, órgão regional, gestor) e dos relatórios"
release: R5
module: school
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-06, R5-SCHOOL-05]
size: M
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/School/GoldenMaster/SchoolFormLookupsGoldenMasterTest.php
  - tests/Integration/School/GoldenMaster/LegacySchoolLookupsRunner.php
  - tests/Integration/School/GoldenMaster/SchoolReportsGoldenMasterTest.php
  - tests/Integration/School/GoldenMaster/LegacySchoolReportsRunner.php
  - tests/_data/school-golden-master/lookups.snapshot.json
  - tests/_data/school-golden-master/reports.snapshot.json
  - tests/_data/school-golden-master/reports.accepted-divergences.json
read_only:
  - app/modules/school/controllers/SchoolController.php
  - app/models/SchoolIdentification.php
  - app/models/SchoolStructure.php
  - app/models/ManagerIdentification.php
  - app/models/SchoolStages.php
  - app/models/SchoolRoom.php
  - app/extensions/Validator/SchoolIdentificationValidation.php
  - app/extensions/Validator/SchoolStructureValidation.php
  - tests/Support/IntegrationTestCase.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/_data/schema.sql
  - tests/Integration/School/GoldenMaster/SchoolGoldenMasterTestCase.php
  - tests/Support/Builders/SchoolGoldenMasterDatasetBuilder.php
  - app/modules/school/views/school/MonthlySummary.php
  - app/modules/school/views/school/MonthlyTransaction.php
  - app/modules/school/views/school/Record.php
  - app/modules/school/views/school/head.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - phpunit.xml.dist
  - tests/Integration/School/GoldenMaster/SchoolCreateGoldenMasterTest.php
acceptance:
  - "composer test:integration -- --filter 'SchoolFormLookupsGoldenMaster|SchoolReportsGoldenMaster' (duas execuções seguidas, verde)"
  - "git status --short tests/_data (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes (vazio)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-10 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-10: school (GM-5): golden master das consultas do formulário (UF, cidade, distrito, órgão regional, gestor) e dos relatórios

## Contexto
**Pré-condição:** o card SEC citado em `depends_on` foi mesclado; o golden master caracteriza o código **depois** dele (o runner copia o controller atual, não o texto do épico). As linhas são da árvore de 2026-12-15; reconfira antes de copiar.

Quinto golden master do pacote GM do [R5-SCHOOL](R5-SCHOOL.md): as consultas que o formulário dispara por AJAX e a escolha de cabeçalho e título dos relatórios.

**Consultas** (todas por POST depois do SEC-1; devolvem texto, que o JS lê):
- `actionUpdateUfDependencies` (L85–108): JSON `{City, Regional}`; `City` vem de `actionGetCities` (`<option value="">Selecione a cidade</option>` e uma `option` por cidade da UF, nome com `CHtml::encode`); `Regional` é um `CDbCriteria` com `LEFT JOIN edcenso_city` ordenado por `name` (`Selecione o órgão` e os órgãos da UF).
- `actionUpdateCityDependencies` (L71–82): JSON `{District}` com `actionGetDistricts` (`Selecione o distrito`, distritos da cidade, **valor = `code`**).
- `actionGetManagerCities` (L162–177): `<option>` por cidade da UF, **sem a opção vazia** e sem JSON.
- `getCities` e `getDistricts` chamadas direto pela URL devolvem página vazia (retornam, não dão `echo`).

**Relatórios** (`actionReports`, `actionReportsMonthlyTransaction`, `actionRecord`, L518–587; depois do SEC-5): o título sai de um `switch` (`1` "ENSINO FUNDAMENTAL - ANOS INICIAIS", `2` "... ANOS FINAIS", `3` "EDUCAÇÃO INFANTIL - PRÉ-ESCOLA"; histórico `1` "Hitórico Ensino Regular" (com o erro de digitação), `2` "Histórico Ensino EJA"); as views leem o cabeçalho da **escola da sessão** (`user->school`), não do `$id`. O golden master caracteriza **título por `type`** e **a escola do cabeçalho** (para sessão A e `id` B, o cabeçalho é de A: divergência que o SVC-6 pode mudar, pergunta 9 do épico); não renderiza o HTML inteiro (os formulários em branco não têm dado).

## Objetivo
Snapshots das saídas das consultas do formulário e do título e da escola de cabeçalho de cada relatório.

## Passos
1. **Dataset:** UF com 2 cidades, uma sem distrito, uma com dois distritos; órgãos regionais de duas UFs; nomes com acento, aspas e `<` (para provar o escape); escolas A e B.
2. **Consultas (`SchoolFormLookupsGoldenMasterTest`):** UF válida, UF sem cidade, UF inexistente (depois do SEC-1: 400, divergência aceita), `city` vazia, `getManagerCities` com e sem UF, e o HTML devolvido byte a byte.
3. **Relatórios (`SchoolReportsGoldenMasterTest`):** `type` 1, 2 e 3 (movimentação) e 1 e 2 (histórico) com o título esperado; `type=99` (400 depois do SEC-5); cabeçalho da escola A com sessão A e `id` de B.
4. **Runners:** cópia literal das actions de consulta (L71–177) e da parte de título dos relatórios (L530–587), com os `echo` capturados.
5. **Snapshots** `lookups.snapshot.json` e `reports.snapshot.json`; as mudanças dos cards SEC-1 e SEC-5 em `reports.accepted-divergences.json`.
- **Snapshot:** chaves ordenadas, listas com ordem definida, ids do banco trocados por rótulos (`escola-A`, `sala-1`), **sem timestamps** (mascare `created_at` e `updated_at`), `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Dados sintéticos (semente fixa 20260415, `FakerFactory::create`): nenhum dado real de escola, gestor ou CPF (use CPFs de teste inválidos para o `Faker`/dígitos fixos).
- **Teste:** recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, só com aprovação humana registrada no card). Rode **duas vezes** e confira `git status --short tests/_data`.
- **Bugs achados:** teste do comportamento esperado marcado `markTestIncomplete('Bug: <issue>')`, com a issue sugerida no Handoff; o que o card SEC mudou de propósito entra em `<fluxo>.accepted-divergences.json` (lição da onda 1: divergência aceita, nunca no snapshot). Não corrija nada em `app/**`.

## Fora de escopo
- Alterar `app/**`; renderizar o HTML completo das telas de impressão (é visual, do card 17).
- Mudar a escola de cabeçalho dos relatórios (card 16, sujeito à pergunta 9 do épico).

## Critérios de aceite
- [ ] Os dois testes passam duas vezes seguidas e os snapshots não mudam.
- [ ] O HTML das consultas está igual byte a byte ao de hoje (com o escape de nomes com `<` e aspas).
- [ ] O cabeçalho de sessão A com `id` de B está registrado como comportamento atual.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter 'SchoolFormLookupsGoldenMaster|SchoolReportsGoldenMaster'      # esperado: verde
composer test:integration -- --filter 'SchoolFormLookupsGoldenMaster|SchoolReportsGoldenMaster'      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes             # esperado: vazio
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. O snapshot só é reproduzível com `sql_mode=''`, como no CI.

## Handoff
_Preenchido por quem executar._
