---
id: R4-CLASSROOM-11
title: "classroom (SVC-2): extrair UpdateClassroomService (a maior action do módulo) e deixar actionUpdate magra"
release: R4
module: classroom
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-10, R4-CLASSROOM-06]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3, services) e seção 8.6 (onda 1, SVC-n)"
write_scope:
  - app/src/Classroom/Domain/ClassroomChangeAudit.php
  - app/src/Classroom/Application/UpdateClassroomInput.php
  - app/src/Classroom/Application/UpdateClassroomResult.php
  - app/src/Classroom/Application/UpdateClassroomService.php
  - app/src/Classroom/Application/CreateClassroomInput.php
  - app/src/Classroom/Application/TeachingAssignmentInput.php
  - app/src/Classroom/Application/ClassroomAuditLog.php
  - app/src/Classroom/Infrastructure/Yii/ClassroomWriteRepository.php
  - app/src/Classroom/Infrastructure/Yii/TeachingDataWriteRepository.php
  - app/src/Classroom/Infrastructure/Yii/ClassroomGradeRulesRepository.php
  - app/src/Classroom/Infrastructure/Yii/ClassroomEnrollmentReader.php
  - app/src/Classroom/Infrastructure/Yii/YiiClassroomAuditLog.php
  - app/modules/classroom/controllers/DefaultController.php
  - phpstan/baseline/classroom.neon
  - tests/Unit/Classroom/Domain/ClassroomChangeAuditTest.php
  - tests/Unit/Classroom/Application/UpdateClassroomInputTest.php
  - tests/Unit/Classroom/Application/UpdateClassroomServiceTest.php
  - tests/Unit/Classroom/Application/CreateClassroomServiceTest.php
  - tests/Integration/Classroom/ServiceParity/UpdateClassroomParityTest.php
  - tests/Integration/Classroom/ServiceParity/UpdateClassroomInfrastructureTest.php
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/_data/classroom-golden-master/update.accepted-divergences.json
read_only:
  - app/modules/classroom/views/default/_form.php
  - app/src/Classroom/Domain/AssistanceType.php
  - app/src/Classroom/Domain/DisciplineColumns.php
  - app/src/Classroom/Domain/ComplementaryActivitySlots.php
  - app/src/Classroom/Domain/ClassroomSchoolPolicy.php
  - app/models/Classroom.php
  - app/models/StudentEnrollment.php
  - tests/Integration/Classroom/GoldenMaster/**
  - tests/_data/classroom-golden-master/update.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Classroom/GoldenMaster/**
  - tests/_data/classroom-golden-master/update.snapshot.json
acceptance:
  - "composer lint && composer analyse   (app/src/Classroom no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Classroom"
  - "composer test:integration -- --filter 'ClassroomUpdateGoldenMaster|UpdateClassroomParity|ClassroomCreateGoldenMaster|CreateClassroomParity'   (golden masters 05 e 06 sem alteração)"
  - "git grep -nE 'Yii::app\\(\\)|\\$_(POST|GET|REQUEST)' -- 'app/src/Classroom/Domain/*' 'app/src/Classroom/Application/*'   (sem resultados)"
  - "composer test:integration -- --filter ContainerServices"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-11 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-11: classroom (SVC-2): extrair UpdateClassroomService (a maior action do módulo) e deixar actionUpdate magra

## Contexto
Segundo card SVC do [R4-CLASSROOM](R4-CLASSROOM.md). Reaproveita as peças do [R4-CLASSROOM-10](R4-CLASSROOM-10.md) (`AssistanceType`, `DisciplineColumns`, `ComplementaryActivitySlots`, `ClassroomSchoolPolicy`, repositórios e a porta do log, que este card **amplia**, por isso estão no `write_scope`) e tem o golden master de atualizar ([R4-CLASSROOM-06](R4-CLASSROOM-06.md)) como árbitro.

`actionUpdate` (`app/modules/classroom/controllers/DefaultController.php` ≈L494–638, **145 linhas**, 16 usos de `$_POST`, 1 ponto de SQL cru no bloco `gradeRulesStages` de ≈L613–625, igual ao de criar; linhas da árvore sem a integração com o SEDSP, depreciada no PR #1354) faz, em ordem:
1. carrega a turma, os vínculos de professor e `modelEnrollments` (≈L496–509, com `getCurrentStatus()`);
2. se vier POST: **apaga os vínculos de professor** (≈L513–516), distribui as atividades complementares (≈L518–526), atribui os atributos e decide o tipo de atendimento (≈L528–532), aplica as disciplinas (≈L534–535) e exige um dia da semana (≈L536–546);
3. valida e grava a turma (≈L552), refaz as regras de nota (≈L554), registra `classroom_calendar` e `classroom_grade_rules` quando mudam (≈L556–561), recria os vínculos de professor e de matriz (≈L563–607);
4. registra o log `'U'` (≈L603), seta o flash "Turma atualizada com sucesso!" e redireciona.

Peças novas e a origem de cada uma:
- `ClassroomChangeAudit`: quando gravar `classroom_calendar` e `classroom_grade_rules`, **com a comparação frouxa** `!=` entre o id gravado e o texto do POST (≈L559);
- `ClassroomEnrollmentReader`: a lista `modelEnrollments` (≈L498–509), devolvendo o mesmo array que a view lê (`enrollmentId`, `studentId`, `studentName`, `dailyOrder`, `status`), sem ActiveRecord fora da pasta.

## Objetivo
`actionUpdate` só carrega o que a tela precisa, monta o `Input`, chama o `UpdateClassroomService` e responde; a regra tem testes e o comportamento é idêntico ao golden master.

## Passos
1. **Confirme a rede:** os golden masters de criar e de atualizar verdes no código atual, duas vezes, sem mudar snapshot.
2. **`Domain/`** com testes unitários de provider de dados: `ClassroomChangeAudit` (calendário e regra com `null`, texto e inteiro).
3. **`Application/`:** `UpdateClassroomInput::fromArray` (as mesmas validações de `CreateClassroomInput`, cuja leitura de `disciplines` e `teachingData` pode ser compartilhada; `grade_rules` por etapa em mapa), `UpdateClassroomResult`, `UpdateClassroomService::handle(Input, UserContext)`: valida **antes** de qualquer escrita e aplica os passos 2 e 3 do Contexto. Amplie `TeachingAssignmentInput` (o `instructor_inep_id` que a atualização grava e a criação não) e a porta do log.
4. **Transação e ordem (pergunta 3 do épico):** com a decisão de atomicidade, validar antes de apagar e gravar tudo numa transação corrige os defeitos de integridade registrados no card 06 (vínculos apagados antes de validar; turma gravada sem professores). Esses cenários passam a **divergir do snapshot**: registre-os em `update.accepted-divergences.json` (cenário, comportamento antigo, novo, quem aprovou), **sem tocar** em `update.snapshot.json`. Sem a decisão, preserve o comportamento atual (apagar antes de validar) e deixe a pendência.
5. **`Infrastructure/Yii/`:** amplie os repositórios do card 10 (substituir vínculos, regras por etapa, leitor de matrículas); a consulta de `gradeRulesStages` passa a ser a do `ClassroomGradeRulesRepository` (o mesmo método do card 10).
6. **Action:** `loadClassroomOfSession` (SEC) para a turma, o `Input`, o service, a tradução da exceção com o `ExceptionMapper` e a renderização do formulário com as variáveis de hoje (`stages`, `gradeRules`, `gradeRulesStages`, `modelClassroom` com erros, `modelTeachingData`, `modelEnrollments`, `edcensoStageVsModalities`). Remova `defineAssistanceType`, `setDisciplines`, `verifyDiscipline` e `saveClassroomVsGradeRules` do controller; `getAllModalitys` e `getSchoolStagesModels` ficam como ajudantes de dados de tela.
7. **Testes:** unitários do `Input` e do service (repositórios falsos, `FakeTransactionManager`) e **paridade** `UpdateClassroomParityTest` contra `update.snapshot.json` (só leitura), exceto o que está em `update.accepted-divergences.json`.
8. **Baseline do PHPStan:** apague as entradas que deixaram de existir; `app/src/Classroom` no nível máximo, sem baseline.

## Fora de escopo
- Criar (card 10), excluir (12), lotes e consultas.
- Corrigir os defeitos do card 06 sem a decisão da pergunta 3.
- `app/models/**`; as views e o JS.

## Critérios de aceite
- [x] `actionUpdate` não grava e só lê `$_POST` para entregá-lo ao `Input`.
- [x] Os golden masters 05 e 06 passam sem alteração; a paridade passa, e qualquer divergência aceita tem decisão registrada.
- [x] `Domain` e `Application` limpos (`Yii::app()`, `::model()`, superglobais, `echo`); PHPStan máximo sem baseline.
- [x] Cobertura de pelo menos 80% no código novo.
- [x] A pessoa responsável revisou o diff do controller e a decisão da pergunta 3.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Classroom
composer test:integration -- --filter "ClassroomUpdateGoldenMaster|UpdateClassroomParity|ClassroomCreateGoldenMaster|CreateClassroomParity"   # esperado: verde
git grep -nE "Yii::app\(\)|\$_(POST|GET|REQUEST)" -- "app/src/Classroom/Domain/*" "app/src/Classroom/Application/*"   # esperado: sem resultados
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/Classroom/GoldenMaster tests/_data/classroom-golden-master/update.snapshot.json   # esperado: vazio
```
Atualizar uma turma pela tela na base de desenvolvimento e comparar `classroom`, `instructor_teaching_data`, `teaching_matrixes`, `classroom_vs_grade_rules` e `log` antes e depois do PR, com o mesmo POST: iguais. Navegador: `.agents/rules/e2e-testing.md`.

## Handoff
- **Feito:**
  - `Domain`: `ClassroomChangeAudit` (quando gravar `classroom_calendar` e `classroom_grade_rules`, com comparação frouxa equivalente ao `!=` do legado).
  - `Application`: `UpdateClassroomInput`, `UpdateClassroomResult`, `UpdateClassroomService::handle()`; `ClassroomAuditLog` ampliada (`updated`, `calendarChanged`, `gradeRuleChanged`); `TeachingAssignmentInput` ganhou `inep`; `CreateClassroomInput` teve a leitura de `disciplines`, `teachingData`, `grade_rules_N` e `text()` extraída para estáticos públicos reaproveitados (create idêntico).
  - `Infrastructure/Yii`: `ClassroomEnrollmentReader` (mesmo array que a view lê); métodos novos em `ClassroomWriteRepository` (`stateForUpdate`, `validateUpdate`, `update`), `ClassroomGradeRulesRepository` (`firstRuleOf`) e `TeachingDataWriteRepository` (`validateForUpdate`, `replaceAll`); `YiiClassroomAuditLog` ampliada.
  - `actionUpdate` magra; `defineAssistanceType`, `setDisciplines`, `verifyDiscipline` e `saveClassroomVsGradeRules` removidos do controller (sem chamador); `getAllModalitys` e `getSchoolStagesModels` mantidos; `teachingDataOfRejectedClassroom` generalizado (create e update).
  - Testes: 62 unitários novos (Domain, Input, service com fakes), `UpdateClassroomParityTest`, `UpdateClassroomInfrastructureTest`, `update.accepted-divergences.json`; `ClassroomAccessRulesTest` reapontado; baseline `classroom.neon` só diminuiu.
- **Decisões:**
  - **Atomicidade (decisão do usuário em 2026-12-11, pergunta 3 do épico):** o update valida TUDO antes de gravar e grava em `TransactionManager::transactional`; os vínculos de professor deixam de ser apagados antes de validar (issues #1426 e #1445). Divergências do golden master aceitas, em `update.accepted-divergences.json` (`update.snapshot.json` intacto): **e1 e e2** (#1448: os warnings de foreach sobre `null` somem, dados iguais), **f** (vínculos e 3 linhas de `teaching_matrixes` ficam como antes da requisição) e **g1** (nada gravado). Não divergem: a1, a2, b, c1, c2, d, e3, g2.
  - **Preservado de propósito:** #1446 (`!=` frouxo e só a primeira regra gravada na comparação do log; `<=>` com `!== 0` no lugar de `!=` por exigência do PHPStan estrito, equivalente), #1447 (`->id` sobre `null`: leitura nativa com `E_WARNING` e `@phpstan-ignore property.nonObject` justificado, sem `trigger_error`).
  - A premissa de cascata foi confirmada pelo QA no schema: `teaching_matrixes` referencia `instructor_teaching_data` com `ON DELETE CASCADE`.
  - A action usa `loadModel` (que embrulha `loadClassroomOfSession`) porque a view precisa do array de atividades complementares; o service ainda confere a escola da turma (`NotFoundException` vira 404, SEC-2).
  - `gradeRulesStages` vale `'' | int` (antes `'' | GradeRules`); `CHtml::listOptions` aceita os dois e o HTML sai igual.
  - O log de auditoria segue por parâmetro opcional (issue #1499).
  - **Ampliações do `write_scope` aprovadas pelo usuário:** `ClassroomAccessRulesTest` (3 testes de update liam por texto o corpo antigo; reapontados mantendo as garantias SEC-1/2), `UpdateClassroomInfrastructureTest` (novo) e `CreateClassroomServiceTest` (3 métodos no-op no dublê da porta do log ampliada, sem mudar asserção).
  - POST malformado (fora do golden master): elemento de `teachingData` que não é objeto, id de componente não numérico e `Classroom` que não é array viram 400 (antes erro de PHP); lista complementar enviada como texto vira lista vazia; `isSubmission` do update não exige `events`.
- **Gates (QA, MySQL 8.0 descartável, PHP 8.3.13):**
  | Comando | Resultado |
  |---|---|
  | GM e paridade de update e create, infraestrutura, `ClassroomAccessRules` | OK, 67 testes (8 incompletos de bugs conhecidos dos GMs) |
  | `ContainerServices` | OK |
  | Unit completa | OK, 858 testes |
  | Integration completa 2x | OK, 387 testes, 0 falhas (2 skipped preexistentes de ClassDiary) |
  | PHPStan `phpstan.src.neon` e `phpstan.legacy.neon` | OK (legacy: só ruído de caminhos `C:\` do sedsp) |
  | `git grep` de `Yii::app()` e superglobais em Domain e Application | vazio |
  | php-cs-fixer src e dist (controller) | limpo |
  | `check-task-scope` | OK, 23 arquivos no `write_scope` |
  | Cobertura pcov `app/src/Classroom` | 100% de linhas; `ClassroomEnrollmentReader` 94,44% (linhas defensivas) |
  | Diff do GM e dos snapshots contra a base | vazio |
  | Guardião | APROVADO COM RESSALVAS (sem bloqueante) |
- **Pendências e issues:** nenhuma issue nova; #1499 (contrato do log de auditoria) segue valendo. O card 12 (delete) reaproveita a porta do log.
- **Riscos:**
  - O controller mudou de forma: **revisão humana obrigatória do diff** (`actionUpdate`, em especial o bloco de recusa que reaplica o formulário na ordem `setAttributes`, computados, `addErrors`; a troca de `GradeRules` por id em `gradeRulesStages`; e a decisão da pergunta 3).
  - Não verificado: a `actionUpdate` real por HTTP ou navegador (a paridade simula a action em volta do service), a comparação "mesmo POST antes e depois" na base de desenvolvimento pedida pelo card, e o tratador de erros do Yii diante do warning do #1447 em produção (se virar exceção, a transação agora é desfeita; antes a turma já estava gravada).
  - Baixo: `teachingDataOfRejectedClassroom` não preenche `instructor_inep_id` nos modelos recusados (a view não o usa); `ClassroomEnrollmentReader` faz um `findByPk` extra; erro real de banco no update mostra a tela sem mensagem, igual ao legado; o dataset do `UpdateClassroomParityTest` é cópia do golden master (classe `final`) e precisa acompanhá-lo se mudar.
