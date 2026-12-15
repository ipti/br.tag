---
id: R5-SCHOOL-09
title: "school (GM-4): golden master das salas (criar, atualizar e excluir sala, com número duplicado)"
release: R5
module: school
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-06, R5-SCHOOL-04]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/School/GoldenMaster/SchoolRoomGoldenMasterTest.php
  - tests/Integration/School/GoldenMaster/LegacySchoolRoomRunner.php
  - tests/_data/school-golden-master/rooms.snapshot.json
  - tests/_data/school-golden-master/rooms.accepted-divergences.json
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
  - "composer test:integration -- --filter SchoolRoomGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes (vazio)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-09 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-09: school (GM-4): golden master das salas (criar, atualizar e excluir sala, com número duplicado)

## Contexto
**Pré-condição:** o card SEC citado em `depends_on` foi mesclado; o golden master caracteriza o código **depois** dele (o runner copia o controller atual, não o texto do épico). As linhas são da árvore de 2026-12-15; reconfira antes de copiar.

Quarto golden master do pacote GM do [R5-SCHOOL](R5-SCHOOL.md): `actionCreateRoom` (L592–618), `actionUpdateRoom` (L624–650) e `actionDeleteRoom` (L656–680), depois do SEC-4 (escola do usuário, papel e `postOnly`).

O que as actions fazem hoje (depois do SEC-4):
- **Criar:** `SchoolRoom` novo; `school_inep_fk` da URL/POST validado; `attributes = $_POST['SchoolRoom']`; `save()`: em AJAX responde JSON `{status: 'success', message: 'Sala adicionada com sucesso!'}`; sem AJAX, flash e `redirect(['update', id])`; `save()` falso devolve o parcial `_roomForm` com os erros (nome obrigatório, `school_inep_fk` obrigatório; `capacity` e `number` livres).
- **Atualizar:** mesma estrutura (`Sala atualizada com sucesso!`); sala inexistente é 404.
- **Excluir:** `delete()` (retorno verdadeiro): JSON `{status, message: 'Sala excluída com sucesso!'}` em AJAX, ou flash e redirect; `false`: 500 em AJAX, flash de erro e redirect sem AJAX.
- **Unicidade:** `school_room` tem `UNIQUE (school_inep_fk, number)`; `number` repetido na mesma escola dá `CDbException` no `save()` (o model não valida), **500 sem mensagem** na tela; `number` nulo repetido é permitido (a restrição não vale para `NULL`).

## Objetivo
Um snapshot do que as três actions de sala gravam e respondem por cenário, incluindo o número duplicado.

## Passos
1. **Dataset:** duas escolas, com salas de números diferentes e uma sala sem número.
2. **Cenários:** criar válida (com e sem `number` e `capacity`), nome vazio, escola vazia, número duplicado na mesma escola (exceção registrada), o mesmo número em escolas diferentes (permitido), dois `number` nulos (permitido); atualizar nome, número para um já usado (exceção) e capacidade negativa (aceita? registre); excluir existente, inexistente e repetida; resposta AJAX e não AJAX em cada um.
3. **Runner** `LegacySchoolRoomRunner`: cópia literal das três actions (sem `render`, `redirect` nem `Yii::app()->end()`: viram registros).
4. **Snapshot** `rooms.snapshot.json` e `rooms.accepted-divergences.json` (o que o SEC-4 mudou: escola do POST ignorada, 404 de sala alheia).
- **Snapshot:** chaves ordenadas, listas com ordem definida, ids do banco trocados por rótulos (`escola-A`, `sala-1`), **sem timestamps** (mascare `created_at` e `updated_at`), `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Dados sintéticos (semente fixa 20260415, `FakerFactory::create`): nenhum dado real de escola, gestor ou CPF (use CPFs de teste inválidos para o `Faker`/dígitos fixos).
- **Teste:** recalcula e compara com o snapshot (`GM_UPDATE=1` regrava, só com aprovação humana registrada no card). Rode **duas vezes** e confira `git status --short tests/_data`.
- **Bugs achados:** teste do comportamento esperado marcado `markTestIncomplete('Bug: <issue>')`, com a issue sugerida no Handoff; o que o card SEC mudou de propósito entra em `<fluxo>.accepted-divergences.json` (lição da onda 1: divergência aceita, nunca no snapshot). Não corrija nada em `app/**`.

## Fora de escopo
- Alterar `app/**` ou `app/models/SchoolRoom.php`.
- Corrigir o 500 do número duplicado (issue sugerida: "sala com número repetido responde 500 sem mensagem").
- Criar, atualizar e excluir escola.

## Critérios de aceite
- [ ] O teste passa duas vezes seguidas e o snapshot não muda.
- [ ] Os cenários do passo 2 estão no snapshot, em AJAX e fora dele.
- [ ] O número duplicado e o nulo repetido estão registrados como comportamento atual, com issue sugerida.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer test:integration -- --filter SchoolRoomGoldenMaster      # esperado: verde
composer test:integration -- --filter SchoolRoomGoldenMaster      # esperado: verde de novo
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes             # esperado: vazio
composer lint
```
Requer os contêineres `tag-app` e `mysql-test` (mesmo ambiente do R1-TEST-01). Não use a base de desenvolvimento. O snapshot só é reproduzível com `sql_mode=''`, como no CI.

## Handoff
_Preenchido por quem executar._
