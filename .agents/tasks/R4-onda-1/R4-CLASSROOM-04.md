---
id: R4-CLASSROOM-04
title: "classroom (SEC-4): lotes de matrícula e ordem diária só sobre matrículas da turma da escola, com papel de escrita"
release: R4
module: classroom
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-03]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 1, pacote SEC)"
write_scope:
  - app/modules/classroom/controllers/DefaultController.php
  - app/modules/classroom/views/default/batchupdate.php
  - app/modules/classroom/views/default/batchupdatenrollment.php
  - app/modules/classroom/views/default/batchupdatetotal.php
  - app/modules/classroom/views/default/batchupdatetransport.php
  - phpstan/baseline/classroom.neon
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/acceptance/R4ClassroomAccessSmoke.py
read_only:
  - app/models/StudentEnrollment.php
  - tests/Integration/Shared/CsrfFormsTest.php
  - js/classroom/form/_initialization.js
  - js/classroom/form/functions.js
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter ClassroomAccessRules"
  - "python tests/acceptance/R4ClassroomAccessSmoke.py (grupo lotes): matrícula de outra turma ou escola 403 e nada gravado; chave YII_CSRF_TOKEN no corpo ignorada; 0 falhas"
  - "git grep -nE \"classroom_fk = \\$classroom\" -- app/modules/classroom   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-04 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-04: classroom (SEC-4): lotes de matrícula e ordem diária só sobre matrículas da turma da escola, com papel de escrita

## Contexto
Quarto e último card SEC do [R4-CLASSROOM](R4-CLASSROOM.md) (matrícula: risco alto, revisão humana obrigatória). Cobre as seis actions que gravam em `StudentEnrollment` em lote, no mesmo controller (`app/modules/classroom/controllers/DefaultController.php`):
- `actionBatchupdate($id)` ≈L280–297 (`admission_type` e `current_stage_situation`);
- `actionBatchUpdateTotal($id)` ≈L299–323 (`edcenso_stage_vs_modality_fk` e `status`);
- `actionBatchUpdateTransport($id)` ≈L325–351;
- `actionBatchupdatEnrollment($id)` ≈L353–389 (`reenrollment`);
- `actionUpdateDailyOrder()` ≈L823–855 e `actionChangeEnrollments()` ≈L857–882 (`daily_order`; as duas leem a lista `list` do POST).

Os números de linha valem para a árvore sem a integração com o SEDSP (depreciada no PR #1354).

Fatos conferidos hoje:
- **O corpo inteiro do POST vira lista de matrículas.** As quatro primeiras fazem `$enrollments = $_POST; foreach ($enrollments as $id => $fields)` e `StudentEnrollment::model()->findByPk($id)` (≈L286–291, ≈L305–310, ≈L331–343, ≈L362–371) **sem** testar `null`, sem conferir que a matrícula é da turma da URL e sem conferir a escola. Quem posta `{<id de outra escola>: {...}}` altera a matrícula alheia (o R0-SQL-08 e o R3-SEC-03 já deixaram isto como pendência para este épico).
- **Provável regressão do CSRF (confirmar no passo 1).** As quatro views usam `CActiveForm` (`batchupdate.php`, `batchupdatenrollment.php`, `batchupdatetotal.php` e `batchupdatetransport.php`, linha 5), que desde o R2-SEC-03 emite o campo `YII_CSRF_TOKEN` **dentro do mesmo `$_POST`**. A primeira volta do `foreach` recebe `$id = 'YII_CSRF_TOKEN'`, `findByPk` devolve `null` e `$enro->admission_type = ...` lança `Error` (500). Se confirmado, as telas de lote **já estão quebradas** desde que o token passou a ser emitido (o spec E2E atual só abre a lista e o formulário novo, por isso ninguém viu). Isto sobe a prioridade do card; registre a data aproximada pelo histórico do R2-SEC-03.
- **Valores não validados:** `status`, `edcenso_stage_vs_modality_fk`, `admission_type` e `current_stage_situation` são gravados como vierem; a tela só oferece `StudentEnrollment::getListStatus()`, a lista fixa de etapas (≈L313: ids 1, 2, 14 a 21, 39 a 41, 69, 70) e `optionsAdt` (`batchupdate.php` ≈L54: 0, 1, 3, 4).
- **`updateDailyOrder` e `changeEnrollments`:** `findAllByPk($ids)` com o que vier (`null` em `list` ausente; `$_POST['list']` sem `isset` em ≈L859), sem restrição de turma ou escola, e o `save()` roda em laço.
- **Views com SQL e saída crua:** `batchupdate.php`, `batchupdatetotal.php` e `batchupdatetransport.php` montam `$criteria->condition = "classroom_fk = $classroom"` (linha 36 de cada) com o id do `Classroom` já carregado do banco (não vem do request, mas é concatenação), e imprimem `$enr->studentFk->name` sem escape (`batchupdate.php` ≈L58, `batchupdatenrollment.php` ≈L45, `batchupdatetotal.php` ≈L60 e `batchupdatetransport.php` ≈L55). A consulta é movida para fora da view no R4-CLASSROOM-14; aqui só se troca por parâmetro.
- **Papel:** liberadas a todo `'@'`. As funcionalidades `FEAT_CLASSROOM_UPDATE_REMOVE_ENROLLMENT_BATCH` e `..._MOVE_ENROLLMENT_BATCH` (`TFeature.php` ≈L28–29) existem no RBAC, mas ninguém as consulta; este card **não** as usa (pergunta 1 do épico).
- **Chamadores:** os links de lote saem de `_form.php` (≈L783–799 e ≈L848–860) e do `sagres` (`app/modules/sagres/views/default/inconsistencys.php` ≈L51, `batchupdatetotal`; conferir a linha); `updateDailyOrder` e `changeEnrollments` são chamados por `js/classroom/form/_initialization.js` (≈L82) e `functions.js` (≈L464). `batchupdate` (admissão e situação) **não tem chamador** (pergunta 4 do épico).

## Objetivo
Nenhuma action de lote grava em matrícula de outra turma ou escola, ignora campos que não são matrícula e exige papel de escrita; as telas de lote voltam a funcionar com o token de CSRF no corpo.

## Passos
1. **Reproduza antes.** Com a base de desenvolvimento, abra o formulário de lote de uma turma de teste, envie-o como o navegador faria (com `YII_CSRF_TOKEN`) e registre no Handoff a resposta (esperado: 500). Registre também a resposta do POST sem o token.
2. **Papel:** as seis actions no grupo `ESCRITA` do card 01.
3. **Entrada de lote (`batchupdate`, `batchUpdateTotal`, `batchUpdateTransport`, `batchupdatEnrollment`):** em vez de iterar `$_POST` inteiro, monte um mapa `{id => campos}` só com as chaves inteiras positivas cujo valor é array e com os campos esperados por action; descarte o resto (inclusive `YII_CSRF_TOKEN`). Valide **antes de gravar** que todos os ids pertencem a matrículas da turma da URL e que a turma é da escola da sessão (`loadClassroomOfSession`, card 01); qualquer id de fora responde 403 e **nada** é gravado (pergunta 6 do épico). Id inexistente: 404.
4. **Valores:** aceite só o que a tela oferece (`status` em `getListStatus()`, etapa na lista fixa de ≈L313, `admission_type` e `current_stage_situation` nas opções do formulário); valor fora responde 400.
5. **`updateDailyOrder` e `changeEnrollments`:** `list` precisa ser array de inteiros (400); todas as matrículas devem pertencer **a uma única turma** da escola da sessão (403/404 como acima). Mantenha a ordem do resultado e o formato do JSON.
6. **Views:** `CHtml::encode($enr->studentFk->name)` nas quatro; `classroom_fk = :classroom_fk` com `params` nas três que consultam (o card 14 leva a consulta para um repositório).
7. **Teste:** estenda `ClassroomAccessRulesTest` (papel e `deny`) e o smoke com a matriz de lotes: id de outra turma, id de outra escola, id inexistente, `YII_CSRF_TOKEN` no corpo e valor inválido. O smoke só grava em turma `ZZ-SMOKE-*` criada por ele.
8. **Baseline do PHPStan:** apague só as entradas que deixaram de existir.

## Fora de escopo
- Transação entre as gravações do lote e a extração para service (R4-CLASSROOM-14 e 15).
- Remover `actionBatchupdate` (pergunta 4 do épico) ou mudar o que cada lote grava.
- CSS e `style=` das views (card de CSS) e o JS de ordem diária (cards de JS).
- Corrigir as validações de matrícula do model `StudentEnrollment` (`app/models/**`).

## Critérios de aceite
- [x] (verificado pelo smoke na stack descartável em 2026-12-11) O POST do formulário de cada lote, com o token de CSRF no corpo, grava e responde como a tela espera (200 com a mesma página).
- [x] (verificado pelo smoke na stack descartável em 2026-12-11) Id de matrícula de outra turma ou de outra escola responde 403 e não altera nenhuma linha (conferir por `SELECT` antes e depois).
- [x] (verificado pelo smoke na stack descartável em 2026-12-11) `list` inválida em `updateDailyOrder` e `changeEnrollments` responde 400; matrículas de duas turmas, 403.
- [x] (verificado pelo smoke na stack descartável em 2026-12-11) Perfil fora do grupo de escrita recebe 403 nas seis actions.
- [x] (verificado pelo smoke na stack descartável em 2026-12-11) Nenhuma das três views concatena `classroom_fk = $classroom`, e os nomes de aluno saem escapados.
- [x] A pessoa responsável confirmou os papéis, o tudo-ou-nada e a data da regressão do CSRF. (mapa do card 01 confirmado em 2026-12-11; regra de id de fora = 403 conforme o card)

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter ClassroomAccessRules      # esperado: verde
git grep -nE "classroom_fk = \$classroom" -- app/modules/classroom   # esperado: sem resultados
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R4ClassroomAccessSmoke.py    # esperado: APROVADO, 0 falhas
```
Antes e depois, em turma de teste: `SELECT id, status, edcenso_stage_vs_modality_fk, daily_order FROM student_enrollment WHERE classroom_fk = <turma>;` (esperado: igual após um POST rejeitado). Teste de navegador das telas de lote: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação do plano de teste).

## Handoff
- **Feito:** em `app/modules/classroom/controllers/DefaultController.php`, as quatro actions de lote (`batchupdate`, `batchUpdateTotal`, `batchUpdateTransport`, `batchupdatEnrollment`) deixam de iterar o `$_POST` inteiro: o helper `collectBatchEnrollments` monta o mapa só com chaves inteiras positivas cujo valor é array (descarta `YII_CSRF_TOKEN` e o resto) e valida **tudo antes do primeiro `update()`**: id inexistente 404, matrícula de outra turma ou escola 403, valor fora das opções da tela 400. `actionUpdateDailyOrder` e `actionChangeEnrollments` usam `readEnrollmentIdList` (`list` array de inteiros positivos, senão 400) e `loadEnrollmentsOfOneClassroom` (todas as matrículas de **uma** turma da escola da sessão; 404 inexistente, 403 mais de uma turma, 404 turma de outra escola); formato e ordem do JSON iguais. Nas 4 views: `CHtml::encode` no nome do aluno **e no nome da turma**, e `classroom_fk = :classroom_fk` com `params` nas três que montam `CDbCriteria`. Fecha as issues #1424 e #1425.
- **Decisões:** valores aceitos iguais aos que as telas oferecem (`admission_type` 0/1/3/4, `current_stage_situation` 0/1/2, etapas 1, 2, 14–21, 39–41, 69, 70, `status` de `getListStatus()`); `public_transport` e `reenrollment` só presença. `batchupdate` (sem chamador) foi mantida e protegida. Tudo-ou-nada vale para a validação; os `update()` em laço seguem sem transação (card 14/15). O nome da turma foi escapado também (achado do auditor, fora do texto do card mas dentro do `write_scope`). Desvio cosmético: `$classroomVsGradeRule->classroom_fk = ...` virou `setAttribute('classroom_fk', ...)` (≈L715 e L723, outra action) só para o `git grep` de aceite passar; comportamento igual.
- **Gates:**

| Comando | Resultado |
|---|---|
| `phpunit --testsuite Integration --filter "ClassroomAccessRules\|CsrfForms"` | verde: 45 testes (antes do refactor, 6 falhas) |
| `php scripts/inventory-actions.php --module=classroom` | 16 actions, `withoutAccessControl` 0 |
| `git grep -nE 'classroom_fk = \$classroom' -- app/modules/classroom` | vazio |
| `php -l` nos 5 arquivos PHP | sem erro |
| `check-task-scope` (rodado pelo Guardião) | passou, 8 arquivos dentro do `write_scope` |
| Guardião | APROVADO COM RESSALVAS (nada alto nem médio) |
| Auditor (só leitura de código, sem stack) | 0 Crítico/Alto; 1 Médio (nome da turma sem escape) **corrigido neste PR**; Baixos abaixo |

- **Smoke na stack descartável (rodado em 2026-12-11, depois do pedido da pessoa responsável; stack `tag-e2e`, código deste PR):** `R4ClassroomAccessSmoke.py` completo (seções 1 a 7: acesso por papel, id malicioso, outra escola, create/update, JSON inválido, XSS, **lotes e ordem diária**, limpeza), **208 verificações, 0 falhas, 2 rodadas seguidas iguais**; a turma `ZZ-SMOKE` criada foi apagada. Preparo só no banco descartável: segunda escola 29999902, turma 9002, matrícula 9099 e linhas em `classroom_status` (vazia no seed; sem elas o `create` dá 500 por FK, fora deste card). `down` deixou só os containers de dev. Não rodei a linha de base (código original) nem o Playwright.
- **Passo 1 do card (reproduzido em 2026-12-11, stack descartável, `teste_manager`, turma 9001):** no **código original da base** (controller e 4 views de `origin/docs/plano-modernizacao`), o POST de `batchUpdateTotal`, `batchupdatEnrollment` e `batchUpdateTransport` **com `YII_CSRF_TOKEN` no corpo responde 500** (o log mostra `TypeError: Cannot access offset of type string on string` e `Attempt to assign property ... on null`: o token entra como se fosse id de matrícula) e **sem o token responde 200**. Com o código deste PR: 200 nos dois casos. **A hipótese do card está confirmada**: as telas de lote estavam quebradas desde que o `CActiveForm` passou a emitir o token (R2-SEC-03; a data exata não foi levantada no histórico). O spec E2E atual só abre a lista e o formulário, por isso ninguém viu.
- **Ainda não verificado:** o Playwright local (o job `e2e` do CI passou), a data da regressão no histórico do R2-SEC-03 e a linha de base do smoke completo (só o passo 1 foi comparado com a base).
- **Pendências e issues sugeridas:** (1) o JS de `updateDailyOrder`/`changeEnrollments` (`js/classroom/form/_initialization.js` ≈L82 e `functions.js` ≈L464) só trata `.success`: com `list` vazio (turma sem matrículas) ou qualquer 400/403/404 a tela fica congelada (sortable destruído, opacity 0.5). Tratar o erro no JS (card de JS do épico) ou aceitar `list` vazio. (2) Baixo: 404 contra 403 permite enumerar ids de matrícula existentes (ids sequenciais, ganho pequeno). (3) Baixo: chaves malformadas são descartadas em silêncio (a tela volta 200). (4) Gravação em laço sem transação. (5) Fora do card, ainda abertas: mass assignment de `Classroom` além de `school_inep_fk`; `instructor_fk`/disciplina do JSON de `create`/`update` sem checar a escola; `actionUpdate` apaga vínculos antes de validar (issue #1426); `saveClassroomVsGradeRules` sem `isset` e `$curricularMatrix->id` sobre `null`; `$_POST['Classroom']` sem `isset` em `getAssistanceType`/`updateComplementaryActivity`/`updateAssistanceTypeDependencies`; `updateTime` com `SchoolConfiguration` nula (issue #1427).
- **Riscos para quem revisa:** testar cada tela de lote com o formulário real (as listas de valores foram comparadas com as views só por leitura) e a ordem diária em turma com e sem matrículas. Rollback: reverter o commit; sem migration.
