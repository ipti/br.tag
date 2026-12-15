---
id: R5-SCHOOL-06
title: "school (GM-1): golden master de criar escola (identificação, estrutura, gestor, etapas) e a base de teste do módulo"
release: R5
module: school
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-02]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/School/GoldenMaster/SchoolGoldenMasterTestCase.php
  - tests/Integration/School/GoldenMaster/SchoolCreateGoldenMasterTest.php
  - tests/Integration/School/GoldenMaster/LegacyCreateSchoolRunner.php
  - tests/Support/Builders/SchoolGoldenMasterDatasetBuilder.php
  - tests/_data/school-golden-master/create.snapshot.json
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
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - phpunit.xml.dist
acceptance:
  - "composer test:integration -- --filter SchoolCreateGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes (vazio: nenhum arquivo de produção mudou)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-06 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-06: school (GM-1): golden master de criar escola (identificação, estrutura, gestor, etapas) e a base de teste do módulo

## Contexto
**Pré-condição:** o card SEC citado em `depends_on` foi mesclado; o golden master caracteriza o código **depois** dele (o runner copia o controller atual, não o texto do épico). As linhas são da árvore de 2026-12-15; reconfira antes de copiar.

Primeiro card do pacote GM do [R5-SCHOOL](R5-SCHOOL.md). Cria a **base** que os golden masters 07 a 10 reaproveitam (caso de teste com a aplicação Yii mínima e o construtor do dataset) e caracteriza `actionCreate` (`app/modules/school/controllers/SchoolController.php`, L183–249), a gravação mais larga do módulo. O controller não é chamável em teste (`render`, `redirect`), então o golden master segue o padrão do `LegacyCreateClassroomRunner` (R4-CLASSROOM-05): um **runner** que copia, literal e comentado, a orquestração de gravação e devolve um array. O harness (CWebApplication mínima com `db` compartilhada, `user` com `school`, controller falso para o `TLog`) é o de `ClassroomGoldenMasterTestCase`.

O que a action faz hoje (a ser gravado como está, inclusive o que parece defeito):
- **Entrada:** `$_POST['SchoolIdentification']`, `['SchoolStructure']` e `['ManagerIdentification']`, os três obrigatórios (L192).
- **Escolas compartilhadas** (L193–201): `SchoolStructure[shared_school_inep_id_1]` chega como array e é distribuído em `shared_school_inep_id_1` a `_6` (índices 0 a 5, `null` onde falta).
- **Gestor** (L207–210): `cpf`, `filiation_1_cpf` e `filiation_2_cpf` perdem `.` e `-`; `school_inep_id_fk` do gestor e da estrutura recebem o `inep_id` da identificação.
- **Validação e local de funcionamento** (L222–238): valida os três models; exige **ao menos um dos 9 locais** (`operation_location_building`, `_temple`, `_businness_room`, `_instructor_house`, `_other_school_room`, `_barracks`, `_socioeducative_unity`, `_prison_unity`, `_other`); senão adiciona o erro `operation_location_building` na estrutura.
- **Gravação** (L224–234): `save()` das três tabelas e depois um `SchoolStages` por item de `stages` (L225–230), **sem transação**; `Log::model()->saveAction('school', inep, 'C', nome)`; flash "Escola adicionada com sucesso!"; `redirect(['index'])`.
- **Falhas hoje (sem transação):** `stages` ausente (aviso de índice) depois de gravar as três tabelas; etapa inexistente (FK `school_stages_ibfk_1`) lança `CDbException` depois de gravar as três; `inep_id` repetido (chave primária) lança `CDbException` no primeiro `save()`. Depois do card SEC-2 (R5-SCHOOL-02) a ausência de `stages` vira 400 **antes** de gravar.

Tabelas do esquema de teste (`tests/_data/schema.sql`): `school_identification`, `school_structure`, `manager_identification`, `school_stages`, `school_room`, `edcenso_stage_vs_modality`, `edcenso_uf`, `edcenso_city`, `edcenso_district` e `log` existem; **confira** quais linhas de `edcenso_*` o dataset precisa semear (UF, cidade e distrito são obrigatórios na identificação). Os validadores de `app/extensions/Validator/School*Validation.php` rodam no `validate()` e entram na caracterização.

## Objetivo
Um snapshot JSON do que `actionCreate` grava e devolve em cada cenário, um teste que o confere e a base de teste reutilizável pelos outros golden masters do módulo.

## Passos
1. **Base** (`tag-qa`): `SchoolGoldenMasterTestCase` (abstrata, estende `IntegrationTestCase`, monta e desmonta a aplicação Yii mínima como o de classroom; `openSession(school, roles)`; `assertMatchesSnapshot`) e `SchoolGoldenMasterDatasetBuilder` (UF, cidade, distrito, etapas `edcenso_stage_vs_modality`, escolas, estruturas, gestores, salas e logs sintéticos; os outros golden masters pedem o que falta **neste mesmo arquivo do card 06**; se o 07 a 10 precisarem de dado novo, criam um arquivo de builder **próprio**, nunca editam este).
2. **Cenários de criação** (uma escola por cenário, com INEP próprio de 8 dígitos): (a) escola completa com um local de funcionamento, gestor e três etapas; (b) `shared_school_inep_id_1` com 0, 1, 3 e 6 escolas; (c) CPF do gestor e das duas filiações com pontos e traço; (d) nenhum local de funcionamento (erro, **nada gravado**); (e) somente `operation_location_temple` (aceito na criação, recusado na atualização: o card 07 usa o mesmo caso); (f) uma das três validações falha (nada gravado; mensagens de cada model); (g) `stages` ausente (depois do SEC-2: 400 sem gravar, registrar como divergência aceita); (h) etapa inexistente (exceção registrada, com o que ficou gravado); (i) `inep_id` repetido (exceção registrada); (j) etapas duplicadas no POST.
3. **Runner** `LegacyCreateSchoolRunner`: cópia literal de L192–238 (sem `render` nem `redirect`; o `redirect` vira o registro `redirect => 'index'`). Suprima warnings legados de forma escopada e **grave** exceções (`CDbException`, `TypeError`) em vez de deixá-las passar.
4. **Snapshot** `create.snapshot.json`: por cenário, as linhas de `school_identification`, `school_structure` (colunas `shared_school_inep_id_*` e `operation_location_*`), `manager_identification` e `school_stages`, as linhas de `log`, o flash, o destino do redirect, os erros por campo e a exceção, se houver.
- **Snapshot:** chaves ordenadas, listas com ordem definida, ids do banco trocados por rótulos (`escola-A`, `sala-1`), **sem timestamps** (mascare `created_at` e `updated_at`), `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Dados sintéticos (semente fixa 20260415, `FakerFactory::create`): nenhum dado real de escola, gestor ou CPF (use CPFs de teste inválidos para o `Faker`/dígitos fixos).
- **Teste:** recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, só com aprovação humana registrada no card). Rode **duas vezes** e confira `git status --short tests/_data`.
- **Bugs achados:** teste do comportamento esperado marcado `markTestIncomplete('Bug: <issue>')`, com a issue sugerida no Handoff; o que o card SEC mudou de propósito entra em `<fluxo>.accepted-divergences.json` (lição da onda 1: divergência aceita, nunca no snapshot). Não corrija nada em `app/**`.

## Fora de escopo
- Qualquer alteração em `app/**` (o service e a fachada vêm no card 11).
- Atualizar, excluir, salas, consultas e relatórios (cards 07 a 10).
- Comparar com o service novo: o teste de **paridade** nasce no card 11, lendo este snapshot sem alterá-lo.

## Critérios de aceite
- [ ] O teste passa duas vezes seguidas no código atual e o snapshot não muda.
- [ ] Os cenários (a) a (j) estão no snapshot, cada um com a regra que o motivou citada no teste.
- [ ] Nenhum dado real, nenhum timestamp e nenhum id gerado no snapshot.
- [ ] `SchoolGoldenMasterTestCase` e o construtor do dataset servem aos cards 07 a 10 sem alteração (conferido no Handoff deles).
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter SchoolCreateGoldenMaster      # esperado: verde
composer test:integration -- --filter SchoolCreateGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes             # esperado: vazio
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. O snapshot só é reproduzível com `sql_mode=''`, como no CI.

## Handoff
_Preenchido por quem executar._
