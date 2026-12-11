---
id: R4-CLASSROOM-07
title: "classroom (GM-3): golden master de excluir turma (matrículas, professores vinculados e registros de AEE)"
release: R4
module: classroom
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-05, R4-CLASSROOM-03]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Classroom/GoldenMaster/ClassroomDeleteGoldenMasterTest.php
  - tests/Integration/Classroom/GoldenMaster/LegacyDeleteClassroomRunner.php
  - tests/_data/classroom-golden-master/delete.snapshot.json
read_only:
  - app/modules/classroom/controllers/DefaultController.php
  - app/models/Classroom.php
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
  - "composer test:integration -- --filter ClassroomDeleteGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-07 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-07: classroom (GM-3): golden master de excluir turma (matrículas, professores vinculados e registros de AEE)

## Contexto
Terceiro golden master do [R4-CLASSROOM](R4-CLASSROOM.md): a exclusão de turma, ação destrutiva, sobre a base do [R4-CLASSROOM-05](R4-CLASSROOM-05.md) e **depois** do SEC-3 (o R4-CLASSROOM-03 exige POST, papel e escola da sessão). A exclusão remota e as sincronizações com o SEDSP saíram do módulo com a depreciação do SEDSP (PR #1354): o que sobrou é regra local, sem rede e sem dublê.

Comportamento atual (`app/modules/classroom/controllers/DefaultController.php`, `actionDelete` ≈L677–709): carrega a turma e os vínculos de professor por `loadModel` (≈L679–680) e abre a transação (≈L681). Confere, no banco, matrículas (≈L683–687, "Não foi possível excluir a turma porque existem alunos matriculados.") e **depois** professores (≈L689–691, "Não se pode remover turma com professores vinculados."): com os dois, vale a mensagem das matrículas. Apaga os `StudentAeeRecord` da turma (≈L693), apaga a turma, grava o log `'D'` e confirma (≈L695–698). `delete()` falso lança "Falha ao excluir a turma." (≈L700); qualquer exceção desfaz a transação, registra o erro em `system.controllers.ClassroomController` e devolve `valid=false` com a mensagem (≈L702–708). Responde JSON com `valid` e `message`.

## Objetivo
Um snapshot do que excluir grava e devolve em cada cenário, para o service (R4-CLASSROOM-12) provar paridade.

## Passos
1. **Cenários de exclusão** (semente fixa **20260404**, base do card 05): (a) sem matrículas e sem professores; (b) com matrículas; (c) com professores e sem matrículas; (d) com matrículas **e** professores (vale a mensagem das matrículas); (e) com registros de AEE e sem matrículas (os registros somem junto); (f) falha do `$classroom->delete()` (`Falha ao excluir a turma.`), se o esquema de teste permitir provocá-la (senão registre como não coberto).
2. **Runner** `LegacyDeleteClassroomRunner`: cópia literal de ≈L679–708, com o `$id` montado pelo teste e a saída capturada em vez de `echo`.
3. **Snapshot** `delete.snapshot.json`: o JSON devolvido, as tabelas afetadas (`classroom`, `student_aee_record`, `log`) antes e depois, e se a transação confirmou ou desfez. Chaves ordenadas, ids trocados por rótulos, sem timestamps.
4. **Teste** `ClassroomDeleteGoldenMasterTest` com `GM_UPDATE=1` só sob aprovação humana; duas execuções seguidas.
5. **Bugs** que o snapshot revelar (por exemplo, registros de AEE apagados sem aviso): teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e issue sugerida no Handoff. Não corrija.

## Fora de escopo
- Alterar produção (R4-CLASSROOM-12).
- Lotes e ordem diária (card 08) e criação e atualização (05 e 06).

## Critérios de aceite
- [x] Os cenários do passo 1 estão no snapshot.
- [x] O teste passa duas vezes e o snapshot não muda.
- [x] Nenhum dado real, timestamp ou id gerado no snapshot.

## Como verificar
```bash
composer test:integration -- --filter ClassroomDeleteGoldenMaster      # esperado: verde (duas vezes)
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes            # esperado: vazio
```
Requer `tag-app` e `mysql-test`.

## Handoff

**Feito:** golden master de `actionDelete` (cenários a–f do card mais 5 extras: a2 regra de nota, b2 matrícula não ativa, e2 AEE de outra turma preservado, g1 outra escola 404, g2 id inválido 400; 11 chaves, semente 20260404). Arquivos: `ClassroomDeleteGoldenMasterTest`, `LegacyDeleteClassroomRunner`, `delete.snapshot.json`. Nada em `app/**`, `themes/**` nem nos arquivos dos cards 05/06.

**Decisões:** runner copia `actionDelete` atual (L743–775; o card citava ≈L677–709). Única adaptação: `SAVEPOINT` no lugar de `beginTransaction` (o `IntegrationTestCase` já mantém transação aberta); Guardião confirmou equivalência de commit/rollback. Runner importa `application.modules.aeerecord.models.*` (o harness não roda `ClassroomModule::init()`). Cenário f provoca `delete()` falso com o papel `reader` dublado no `authManager` (única forma no esquema atual). `postOnly`/acesso (SEC-3) ficam nos filtros e não são cobertos aqui. A primeira gravação do snapshot (`GM_UPDATE=1`) foi feita pelo QA; revisar no PR.

**Gates:**
| Comando | Resultado |
|---|---|
| `GM_UPDATE=1` uma vez + teste 2x (MySQL descartável) | verde, snapshot estável |
| Suíte Integration completa | 313 testes OK (2 skipped, 17 incomplete) |
| php-cs-fixer (config src) | limpo |
| Guardião | APROVADO COM RESSALVAS (sem bloqueante) |
| `check-task-scope`, PHPStan | não rodados localmente (CI roda) |

**Issues:** #1451 (turma com regra de nota não exclui por FK), #1452 (mensagem crua do banco no JSON), #1453 (AEE apagado sem aviso e sem log), #1454 (só o primeiro impedimento é informado).

**Riscos:** a mensagem do MySQL 1451 está literal no snapshot (texto do MySQL 8.0, como no CI); mudar de versão ou usar MariaDB pode quebrar sem mudança de comportamento. Se instabilizar, normalizar para `SQLSTATE[23000]: 1451` + constraint. Não cobertas: outras tabelas filhas sem cascata, `classroom_schedule` em cascata, concorrência, diferença entre schema de teste e produção.
