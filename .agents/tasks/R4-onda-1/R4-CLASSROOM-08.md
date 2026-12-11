---
id: R4-CLASSROOM-08
title: "classroom (GM-4): golden master dos lotes de matrícula e da ordem diária"
release: R4
module: classroom
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-andamento
depends_on: [R4-CLASSROOM-05, R4-CLASSROOM-04]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar em matrícula) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Classroom/GoldenMaster/ClassroomBatchGoldenMasterTest.php
  - tests/Integration/Classroom/GoldenMaster/LegacyBatchEnrollmentsRunner.php
  - tests/Integration/Classroom/GoldenMaster/LegacyDailyOrderRunner.php
  - tests/_data/classroom-golden-master/batches.snapshot.json
read_only:
  - app/modules/classroom/controllers/DefaultController.php
  - app/modules/classroom/views/default/batchupdate.php
  - app/modules/classroom/views/default/batchupdatetotal.php
  - app/modules/classroom/views/default/batchupdatetransport.php
  - app/modules/classroom/views/default/batchupdatenrollment.php
  - app/models/StudentEnrollment.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/Support/Builders/ClassroomGoldenMasterDatasetBuilder.php
forbidden:
  - composer.json
  - app/**
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - phpunit.xml.dist
acceptance:
  - "composer test:integration -- --filter ClassroomBatchGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-08 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-08: classroom (GM-4): golden master dos lotes de matrícula e da ordem diária

## Contexto
Quarto golden master do [R4-CLASSROOM](R4-CLASSROOM.md), sobre a base do [R4-CLASSROOM-05](R4-CLASSROOM-05.md) e **depois** do SEC-4 ([R4-CLASSROOM-04](R4-CLASSROOM-04.md)). Matrícula é dado crítico: revisão humana obrigatória. Os números de linha valem para a árvore sem a integração com o SEDSP (depreciada no PR #1354). Caracteriza o que seis actions de `app/modules/classroom/controllers/DefaultController.php` gravam em `student_enrollment`, na versão **já endurecida** pelo SEC-4 (só chaves inteiras do corpo, matrículas conferidas contra a turma e a escola, valores restritos às opções da tela). Os runners copiam essa versão.

Comportamento a gravar:
- **`actionBatchupdate`** (≈L280–297): `admission_type` e `current_stage_situation` por matrícula.
- **`actionBatchUpdateTotal`** (≈L299–323): `edcenso_stage_vs_modality_fk` e `status`; as opções de etapa vêm de um `SELECT` fixo (≈L313: ids 1, 2, 14 a 21, 39 a 41, 69, 70).
- **`actionBatchUpdateTransport`** (≈L325–351): marcado grava `public_transport = '1'`, `transport_responsable_government = '2'` e `vehicle_type_bus = '1'`; desmarcado grava `'0'` e **texto vazio** nas duas outras colunas.
- **`actionBatchupdatEnrollment`** (≈L353–389): `reenrollment` `'1'` ou `'0'`; a lista da tela vem de `StudentEnrollment` com `JOIN student_identification` ordenada por `s.name`.
- **`actionUpdateDailyOrder`** (≈L823–855): ordena os **nomes** com `sort()` (ordem de bytes: nome com acento vai depois de todos os sem acento) e dá `daily_order` pela posição do nome (`array_search`): **nomes iguais recebem a mesma posição**. Devolve JSON ordenado por `daily_order`.
- **`actionChangeEnrollments`** (≈L857–882): `daily_order` = posição na lista postada; devolve na ordem da lista.
- **As três telas de lote** (`batchupdate.php`, `batchupdatetotal.php` e `batchupdatetransport.php`) consultam as matrículas **dentro da view** (`$criteria`, linha 36 de cada, ordem `s.name`); o R4-CLASSROOM-14 leva essa consulta para fora. O golden master grava a lista que cada tela mostra (ids de matrícula na ordem), com o nome do aluno mascarado por rótulo.
- Cada gravação usa `update([...])` por atributo e roda em laço, **sem transação**: falha no meio deixa o lote pela metade (o SEC-4 valida tudo antes de gravar, mas o `update()` ainda pode falhar).

## Objetivo
Um snapshot de cada lote e da ordem diária (campos gravados, resposta, lista que a tela mostra e rejeições do SEC-4), para os services (R4-CLASSROOM-14 e 15) provarem paridade.

## Passos
1. **Dataset** (semente fixa **20260405**, no construtor do card 05): duas escolas, três turmas (duas na escola da sessão, uma de outra escola), 6 matrículas com alunos de nomes escolhidos para provar a ordem (`Ana`, `ana`, `Álvaro`, `Zeca`, dois `João Silva` iguais), com situações e etapas variadas.
2. **Cenários:** cada um dos quatro lotes com todos os campos marcados e desmarcados; `batchUpdateTotal` com etapa fora da lista (rejeição); `updateDailyOrder` com nomes repetidos e com acento; `changeEnrollments` com ids fora de ordem, repetidos e ausentes; **rejeições do SEC-4**: matrícula de outra turma, de outra escola, id inexistente, chave `YII_CSRF_TOKEN` ignorada e `list` inválida; e a lista de cada uma das quatro telas.
3. **Runners** `LegacyBatchEnrollmentsRunner` e `LegacyDailyOrderRunner`: cópia literal das actions (sem `render`), com o `$_POST` montado pelo teste, e o **antes e depois** das colunas alteradas lidas do banco.
4. **Snapshot** `batches.snapshot.json`: por cenário, o `status` HTTP que a action daria (200, 400, 403 ou 404), o JSON devolvido, as colunas antes e depois por matrícula (rótulo, sem id do banco) e as listas das telas.
5. **Teste** `ClassroomBatchGoldenMasterTest`; `GM_UPDATE=1` só sob aprovação humana; duas execuções seguidas.
6. **Bugs** (nomes iguais com a mesma posição; ordem de bytes com acento; `update()` em laço sem transação; transporte desmarcado grava texto vazio em vez de `null`): teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e issue sugerida no Handoff. Não corrija.

## Fora de escopo
- Alterar produção; o service e a paridade vêm nos R4-CLASSROOM-14 e 15.
- Corrigir a ordenação ou a posição de nomes iguais (decisão de produto, issue).
- JS de ordem diária e CSS das telas.

## Critérios de aceite
- [ ] O teste passa duas vezes e o snapshot não muda.
- [ ] Cada lote e a ordem diária têm cenário de sucesso e de rejeição; a lista das quatro telas está gravada.
- [ ] Nenhum dado real, timestamp ou id gerado no snapshot.
- [ ] A pessoa responsável revisou as rejeições (que viram o contrato do service).

## Como verificar
```bash
composer test:integration -- --filter ClassroomBatchGoldenMaster      # esperado: verde (duas vezes)
git status --short tests/_data                                         # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes           # esperado: vazio
```
Requer `tag-app` e `mysql-test`.

## Handoff
_Preenchido por quem executar._
