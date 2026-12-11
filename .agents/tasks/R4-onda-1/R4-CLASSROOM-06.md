---
id: R4-CLASSROOM-06
title: "classroom (GM-2): golden master de atualizar turma (vínculos de professor, multietapa, calendário e regra de nota)"
release: R4
module: classroom
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-05, R4-CLASSROOM-02]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Classroom/GoldenMaster/ClassroomUpdateGoldenMasterTest.php
  - tests/Integration/Classroom/GoldenMaster/LegacyUpdateClassroomRunner.php
  - tests/_data/classroom-golden-master/update.snapshot.json
read_only:
  - app/modules/classroom/controllers/DefaultController.php
  - app/models/Classroom.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/Support/Builders/ClassroomGoldenMasterDatasetBuilder.php
  - tests/_data/classroom-golden-master/create.snapshot.json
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
  - "composer test:integration -- --filter ClassroomUpdateGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-06 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-06: classroom (GM-2): golden master de atualizar turma (vínculos de professor, multietapa, calendário e regra de nota)

## Contexto
Segundo golden master do [R4-CLASSROOM](R4-CLASSROOM.md). Reaproveita, sem alterar, o `ClassroomGoldenMasterTestCase` e o construtor de dataset do [R4-CLASSROOM-05](R4-CLASSROOM-05.md) e caracteriza `actionUpdate` (`app/modules/classroom/controllers/DefaultController.php` ≈L494–638), a maior action do módulo (145 linhas, 16 usos de `$_POST`), com o mesmo padrão: um **runner** com a cópia literal da orquestração de gravação (≈L496–609, sem `render` nem `redirect`). Os números de linha valem para a árvore sem a integração com o SEDSP (depreciada no PR #1354): a atualização não consulta nem sincroniza mais nada fora do banco.

O que a action faz hoje, e portanto o que o snapshot precisa gravar:
- **Dados de tela** (≈L496–509): `modelEnrollments` (id da matrícula, aluno, `daily_order` e `getCurrentStatus()`).
- **Os vínculos de professor são apagados antes de validar** (≈L513–516). Se a turma não valida (por exemplo, sem dia da semana, ≈L544–546) ou o JSON de professores é inválido, os vínculos antigos **já se foram** e a turma volta sem eles. Defeito de integridade: grave como está e abra a issue.
- **Distribuição das atividades complementares** (≈L518–526) e **`setDisciplines`** (≈L534–535): as mesmas regras do cadastro.
- **Registros de auditoria** (≈L556–561): `classroom_calendar` quando o calendário muda e `classroom_grade_rules` quando `$oldGradeRuleFk != $_POST['grade_rules']` (comparação frouxa entre id inteiro e texto do POST). Mais o `classroom` `'U'` ao final (≈L603).
- **Regras de nota** (`saveClassroomVsGradeRules` ≈L640–662): apaga os vínculos e grava a regra principal e, para turma multietapa, uma por etapa **das matrículas atuais** (`getAllModalitys`, ≈L664–675, que agrupa por nome de etapa), lendo `$_POST['grade_rules_<etapa>']`. Aqui, ao contrário da criação, a turma multietapa com matrículas exercita o ramo.
- **Professores recriados** (≈L567–578) com `instructor_inep_id` (a criação não grava) e `TeachingMatrixes` por componente (`->id` sobre `null` sem matriz, ≈L594).
- **Resultado:** o flash fixo "Turma atualizada com sucesso!" (≈L601), o log `'U'` e o `redirect(['index'])`.
- Nada disso roda em transação.

## Objetivo
Um snapshot do que `actionUpdate` grava e devolve em cada cenário, com o teste que o confere, antes de o R4-CLASSROOM-11 extrair o service.

## Passos
1. **Cenários** (uma turma por cenário, semente fixa **20260403**): (a) troca de nome e turno; (b) troca de calendário (log `classroom_calendar`); (c) troca e manutenção da regra de nota (log só na troca); (d) multietapa com matrículas em duas etapas (`grade_rules_<etapa>` por etapa); (e) professores substituídos, removidos e com componente sem matriz; (f) sem dia da semana (vínculos apagados, turma intacta); (g) vínculo inválido depois da turma gravada.
2. **Runner** `LegacyUpdateClassroomRunner`: cópia literal de ≈L496–609; mesmo tratamento de warnings do runner do card 05.
3. **Snapshot** `update.snapshot.json`, no formato do card 05, mais `modelEnrollments` de cada cenário.
4. **Teste** `ClassroomUpdateGoldenMasterTest` com `GM_UPDATE=1` só sob aprovação humana. Rode duas vezes.
5. **Bugs** (vínculos apagados antes de validar; comparação frouxa da regra de nota; `->id` sobre `null`): teste do comportamento esperado com `markTestIncomplete('Bug: <issue>')` e issue sugerida no Handoff. Não corrija.

## Fora de escopo
- Criar (card 05), excluir (07), lotes (08) e consultas (09).
- Mudar produção; o service e a paridade vêm no R4-CLASSROOM-11.

## Critérios de aceite
- [x] O teste passa duas vezes no código atual; o snapshot não muda na segunda.
- [x] Os sete cenários estão no snapshot, e o dos vínculos apagados (f) tem teste de bug incompleto.
- [x] Sem dado real, timestamp ou id gerado no snapshot.
- [x] Os arquivos do card 05 não foram alterados.

## Como verificar
```bash
composer test:integration -- --filter ClassroomUpdateGoldenMaster      # esperado: verde (duas vezes)
git status --short tests/_data                                          # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes            # esperado: vazio
```
Requer `tag-app` e `mysql-test`.

## Handoff

**Feito:** golden master de `actionUpdate` (7 cenários a–g, 12 chaves no snapshot: a1, a2, b, c1, c2, d, e1, e2, e3, f, g1, g2), seed 20260403. Arquivos: `ClassroomUpdateGoldenMasterTest`, `LegacyUpdateClassroomRunner`, `update.snapshot.json`. Nenhuma mudança em `app/**`, `themes/**` nem nos arquivos do card 05.

**Decisões:** runner copia a orquestração de `actionUpdate` atual (L555–673; o card citava ≈L496–638, árvore antiga). Ids viram rótulos; sem timestamp. Bugs ficam como `markTestIncomplete` apontando a issue, sem corrigir.

**Gates:**
| Comando | Resultado |
|---|---|
| `GM_UPDATE=1` uma vez + teste 2x (ambiente descartável) | verde, snapshot estável |
| Suíte Integration completa | 324 testes OK (2 skipped, 29 incomplete) |
| php-cs-fixer (config src) | limpo |
| Guardião | APROVADO COM RESSALVAS (sem bloqueante) |
| `check-task-scope`, `composer lint/analyse` | não rodados localmente (CI roda) |

**Divergências card × controller:** `$_POST['events']` não é exigido; SEC-2 devolve 400 antes do delete; `setDisciplines` roda depois dos atributos (nulos funcionam aqui); `teaching_matrixes` antigas somem junto com o vínculo.

**Issues:** #1445 (vínculos apagados antes de validar; relaciona #1426/#1439), #1446 (`!=` frouxo e regras por etapa), #1447 (componente sem matriz; relaciona #1440), #1448 (modelos apagados regravados).

**Riscos:** o cenário d grava `classroom_vs_grade_rules` na ordem de `getAllModalitys`, que tem `GROUP BY` sem `ORDER BY`; se o plano do MySQL mudar, o teste pode falhar sem mudança de comportamento. Aceito por ora; se instabilizar, ordenar por rótulo na serialização. Mensagens de warning dependem do PHP 8.x (CI usa 8.3).
