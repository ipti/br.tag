---
id: R5-SCHOOL-08
title: "school (GM-3): golden master de excluir escola (o que a cascata do banco leva junto)"
release: R5
module: school
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-06, R5-SCHOOL-02]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/School/GoldenMaster/SchoolDeleteGoldenMasterTest.php
  - tests/Integration/School/GoldenMaster/LegacyDeleteSchoolRunner.php
  - tests/_data/school-golden-master/delete.snapshot.json
  - tests/_data/school-golden-master/delete.accepted-divergences.json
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
  - tests/_data/school-golden-master/create.snapshot.json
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
  - tests/_data/school-golden-master/create.snapshot.json
acceptance:
  - "composer test:integration -- --filter SchoolDeleteGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes (vazio)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-08 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-08: school (GM-3): golden master de excluir escola (o que a cascata do banco leva junto)

## Contexto
**Pré-condição:** o card SEC citado em `depends_on` foi mesclado; o golden master caracteriza o código **depois** dele (o runner copia o controller atual, não o texto do épico). As linhas são da árvore de 2026-12-15; reconfira antes de copiar.

Terceiro golden master do pacote GM do [R5-SCHOOL](R5-SCHOOL.md): `actionDelete` (L356–364), depois do SEC-2 (papel, POST e escola do usuário). **A pessoa que aprova revisa este card** (exclusão que, pelo banco, leva dados de outros módulos): ver pergunta 5 do épico.

O que a action faz hoje:
- `loadModel($id, 'SchoolStructure')->delete() && loadModel($id, 'SchoolIdentification')->delete() && loadModel($id, 'ManagerIdentification')->delete()`: nesta ordem, com `&&`; se uma exclusão devolve `false`, as seguintes não rodam; se todas devolvem `true`, flash "Escola excluída com sucesso!" e `redirect(['index'])`; senão `CHttpException(404)`.
- **`loadSchoolStruct` devolve um objeto novo (`new SchoolStructure()`) quando a escola não tem estrutura**; `delete()` num registro novo lança `CDbException` ("The active record cannot be deleted because it is new"). Idem para o gestor (`new ManagerIdentification()`). Esses casos **não passam** pelo `else` de 404: derrubam a action com 500.
- **Cascata do banco** (33 chaves estrangeiras para `school_identification(inep_id)`, `tests/_data/schema.sql`): 24 com `ON DELETE CASCADE` (`classroom`, `school_room`, `school_stages`, `manager_identification`, `log`, estoque, merenda, instrutores, calendário e outras), 1 com `SET NULL` (`professional_allocation`) e **8 sem ação de exclusão** (`course_plan`, `enrollment_online_enrollment_solicitation`, `school_inventory`, `food_request`, `professional`, `school_configuration`, `student_aee_record`, `users_school`), que **bloqueiam** a exclusão com erro de integridade. A exclusão da `SchoolStructure` vem **antes** e já foi feita quando a da identificação falha (sem transação). O golden master precisa registrar **quais tabelas perdem linhas** (contagem antes e depois, por tabela), com uma escola que tem turma, sala, etapa, log e gestor, e o que acontece com uma escola que tem `users_school` ou `school_configuration`.

## Objetivo
Um snapshot do resultado de `actionDelete` e das contagens de linhas por tabela antes e depois, para o SVC-3 provar que a exclusão não mudou.

## Passos
1. **Dataset:** escola completa (estrutura, gestor, três etapas, duas salas, uma turma, dois logs); escola sem estrutura; escola sem gestor; escola só com identificação.
2. **Cenários:** (a) escola completa (contagens por tabela antes e depois, em ordem fixa, incluindo `classroom`, `school_room`, `school_stages`, `manager_identification`, `log`); (b) sem estrutura (`CDbException` por registro novo, registrada); (c) sem gestor (idem); (d) escola inexistente (404 do SEC-1); (e) exclusão repetida; (f) escola com vínculo em `users_school` (FK sem ação de exclusão: erro de integridade registrado, com a `SchoolStructure` já apagada); (g) escola com `school_configuration`; (h) escola com `professional_allocation` (`SET NULL`).
3. **Runner** `LegacyDeleteSchoolRunner`: cópia literal de L356–364 (com `loadModel` depois dos cards SEC), grava o booleano de cada `delete()`, o flash, o redirect e as exceções.
4. **Snapshot** `delete.snapshot.json` e `delete.accepted-divergences.json` (o que o SEC-2 mudou: GET 400, papel e escola ficam fora do runner, que só mede a regra).
- **Snapshot:** chaves ordenadas, listas com ordem definida, ids do banco trocados por rótulos (`escola-A`, `sala-1`), **sem timestamps** (mascare `created_at` e `updated_at`), `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Dados sintéticos (semente fixa 20260415, `FakerFactory::create`): nenhum dado real de escola, gestor ou CPF (use CPFs de teste inválidos para o `Faker`/dígitos fixos).
- **Teste:** recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, só com aprovação humana registrada no card). Rode **duas vezes** e confira `git status --short tests/_data`.
- **Bugs achados:** teste do comportamento esperado marcado `markTestIncomplete('Bug: <issue>')`, com a issue sugerida no Handoff; o que o card SEC mudou de propósito entra em `<fluxo>.accepted-divergences.json` (lição da onda 1: divergência aceita, nunca no snapshot). Não corrija nada em `app/**`.

## Fora de escopo
- Alterar `app/**`.
- Decidir se a escola com turma pode ser excluída: o golden master só caracteriza (pergunta 5 do épico). Issue sugerida: "excluir escola apaga turmas e estoque em cascata sem aviso".
- Criar, atualizar, salas, consultas e relatórios.

## Critérios de aceite
- [ ] O teste passa duas vezes seguidas e o snapshot não muda.
- [ ] O snapshot lista, por tabela, as linhas antes e depois da exclusão da escola completa.
- [ ] Os casos sem estrutura e sem gestor estão registrados com a exceção atual.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter SchoolDeleteGoldenMaster      # esperado: verde
composer test:integration -- --filter SchoolDeleteGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes             # esperado: vazio
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. O snapshot só é reproduzível com `sql_mode=''`, como no CI.

## Handoff
_Preenchido por quem executar._
