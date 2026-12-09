---
id: R4-CLASSDIARY-04
title: "SEC: proteger o DefaultController do diário do professor (papéis, turma, plano de curso e XSS nas views)"
release: R4
module: classdiary
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-03]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (pacote SEC), seção 6 (B2, negar por padrão) e seção 8.5 (sempre com uma pessoa: segurança e frequência)"
write_scope:
  - app/modules/classdiary/controllers/DefaultController.php
  - app/modules/classdiary/services/ClassesService.php
  - app/modules/classdiary/views/default/classDays.php
  - app/modules/classdiary/views/default/classDiary.php
  - app/modules/classdiary/views/default/studentClassDiary.php
  - app/modules/classdiary/views/default/_accordion.php
  - app/modules/classdiary/views/default/_frequencyElementMobile.php
  - phpstan/baseline/classdiary.neon
  - tests/acceptance/R4Classdiary04AccessSmoke.py
read_only:
  - app/src/ClassDiary/**
  - app/components/utils/TagUtils.php
  - app/components/auth/TRole.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - themes/default/views/layouts/menus/_superuser_menu.php
  - app/modules/classdiary/usecases/**
  - app/modules/classdiary/services/CourseClassService.php
  - app/modules/classdiary/services/StudentService.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD=<senha> python tests/acceptance/R4Classdiary04AccessSmoke.py: APROVADO, 0 falhas (matriz de perfis, turma de outra escola, plano de curso de outro professor e parâmetro com <script>)"
  - "git grep -nE \"implode\\(\" -- app/modules/classdiary/services/ClassesService.php   (sem resultados)"
  - "php scripts/inventory-actions.php --module=classdiary: nenhuma action com SQL cru dinâmico"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-04 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-04: SEC: proteger o DefaultController do diário do professor (papéis, turma, plano de curso e XSS nas views)

## Contexto
`app/modules/classdiary/controllers/DefaultController.php` (374 linhas) serve o "Diário de Classe" do professor: escolher a turma, o mês e o dia, lançar frequência e conteúdo. O inventário conta 12 actions; **são 13**: `actionclassDays` (≈L90, com `c` minúsculo) escapa da regex do `scripts/inventory-actions.php` (divergência registrada no épico). Conferido em 2026-12-02:
- **Acesso por papel inexistente.** `filters()` (≈L10–L15) tem `accessControl` e `accessRules()` (≈L22–L49) libera as 13 actions a qualquer usuário logado. O menu só mostra "Diário de Classe" (`classdiary/default/`) para `INSTRUCTOR` (`themes/default/views/layouts/menus/_admin_menu.php` ≈L223–L229) e para o superuser (`_superuser_menu.php` ≈L237–L240). `$features = [TTask::TASK_DIARY_RECORD]` (≈L8) não é aplicado: o bloco está comentado em `Controller::beforeAction` (`app/components/Controller.php` ≈L168–L173).
- **Turma de qualquer um.** `actionGetMonths` (≈L101), `actionGetDates` (≈L136), `actionGetClassesContents` (≈L186), `actionSaveClassContents` (≈L199), `actionRenderFrequencyElementMobile`/`Desktop` (≈L285/≈L292), `actionSaveFresquency` (≈L302) e `actionStudentClassDiary` (≈L323) agem sobre qualquer turma, sem comparar escola, ano nem vínculo do professor (peça do R4-CLASSDIARY-02).
- **Plano de curso de qualquer um.** `actionRenderAccordion` (≈L276) lê `$_POST['id']` e `GetCourseClasses` → `CourseClassService::getCourseClasses` (`services/CourseClassService.php` ≈L5) faz `CoursePlan::model()->findByPk($coursePlanId)` (≈L7) e **devolve o plano inteiro** (objetivos, tipos, recursos, habilidades) com `echo json_encode(...)` (≈L36), sem checar dono nem escola. A lista que a tela mostra (`getCoursePlans`, ≈L39–L69 do mesmo arquivo) filtra por `users_fk` e escola da sessão.
- **XSS refletido.** As views imprimem parâmetros de URL e texto de banco sem escape:
  - `views/default/classDays.php` ≈L12–L13 (`$classroomName`, `$disciplineName`) e `views/default/classDiary.php` ≈L16–L17 (`$classroomName`, `$date`, `$disciplineName`): vêm de `actionclassDays($disciplineName, $classroomName)` (≈L90) e `actionClassDiary($disciplineName, $classroomName, $date, ...)` (≈L73), ou seja, do GET. Um link montado com `<script>` executa no navegador de quem clicar logado.
  - `views/default/_accordion.php` ≈L2 (`<?= $planName ?>`, de `$_POST['plan_name']`, ≈L281); `views/default/_frequencyElementMobile.php` ≈L22, ≈L24 e ≈L44 (`statusLabel`, `studentName`, `error`); `views/default/studentClassDiary.php` ≈L21 (`$student->name`).
  - O JS aplica `DOMPurify.sanitize` na resposta de `renderAccordion` e de `renderFrequencyElement` (`resources/classDiary/functions.js` ≈L17 e ≈L39), o que atenua, mas o servidor não pode depender disso.
- **SQL.** `DefaultController` não tem `createCommand`; as consultas usam critério com parâmetros. Em `services/ClassesService.php` o mesmo padrão frágil do `ClassesController`: `ClassContents::model()->deleteAll('id IN (' . implode(' , ', $contentsToExclude) . ')')` (≈L197–L199).
- **Fora deste card (SVC-3):** `StudentService::saveStudentDiary` imprime `var_dump($errors); exit();` quando o `save()` falha (`services/StudentService.php` ≈L296–L303, `var_dump` em ≈L301 e `exit()` em ≈L302). É vazamento de erro, mas mexer nele muda o comportamento do fluxo de observação do aluno; fica para o R4-CLASSDIARY-13.

## Objetivo
Cada action de `DefaultController` exige o papel certo, só age sobre turma da escola e do ano da sessão e sobre plano de curso do próprio professor, e nenhuma view imprime parâmetro ou dado de banco sem escape.

## Passos
1. **Matriz de papéis** (pergunta 2 do épico). Proposta: as 13 actions para `SUPERUSER` e `INSTRUCTOR`, que é quem o menu atende; `ADMIN`, `MANAGER`, `COORDINATOR` e `READER` recebem 403. Codifique com `'users' => ['@']` e `'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::INSTRUCTOR])'`, mantendo o `deny` no fim.
2. **Turma do usuário.** Nas actions listadas em "Contexto" (menos `actionClassDiary`, `actionclassDays`, `actionIndex` e `actionGetClassrooms`, que não recebem turma), chame o `AuthorizeClassroomAccessService` (R4-CLASSDIARY-02) com o id que a action já lê (`$_POST['classroom']`, `classroomFk`, `$_POST['classroom_id']`, `classroomId`) e traduza as exceções em `CHttpException` 403, 404 e 400, como no R4-CLASSDIARY-03. Mantenha o `echo json_encode(...)` e o cabeçalho JSON de `actionGetClassesContents` (≈L190) como estão.
3. **Plano de curso do dono.** Antes de `GetCourseClasses` em `actionRenderAccordion`, confira que `CoursePlan::model()->findByPk($_POST['id'])` existe, que `users_fk` é o usuário logado e que `school_inep_fk` é a escola da sessão; senão `CHttpException(403)` (404 se não existir). Peça confirmação de que o plano de outro professor nunca deve aparecer nessa tela (pergunta 3 do épico cobre o princípio).
4. **SQL.** Em `ClassesService::saveClassContents` (≈L197–L199), `deleteAll` com `CDbCriteria::addInCondition('id', $contentsToExclude)`. Não mexa em mais nada do arquivo (os cards SVC o reescrevem).
5. **Escape.** `CHtml::encode(...)` nas saídas listadas em "Contexto" (5 views). `$f['statusLabel']` e `$f['studentName']` passam a sair escapados: confirme visualmente que nome com acento e `&` continuam corretos (o escape não é duplo: `studentName` vem do banco como texto puro).
6. **PHPStan legado.** Atualize `phpstan/baseline/classdiary.neon` só se a contagem de uma entrada de `DefaultController.php` ou `ClassesService.php` mudar.
7. **Verificação.** Smoke por HTTP em `tests/acceptance/R4Classdiary04AccessSmoke.py` (formato do `R0Admin02AccessSmoke.py`): visitante, `teste_instructor`, `teste_manager`, `teste_coordinator`, `teste_reader`, `teste_admin`, `teste_superuser` nas actions de leitura; turma de outra escola 403; plano de curso de outro professor 403; `?r=classdiary/default/classDays&classroomName=<script>alert(1)</script>` volta com o texto escapado no HTML (não executa). Gravações só em ambiente descartável.

## Fora de escopo
- Extrair os services e deixar as actions magras (R4-CLASSDIARY-11 e seguintes).
- A action `actionGetClassrooms` quebrada para quem não é professor (R4-CLASSDIARY-16).
- `DefaultController::actionRenderFrequencyElementDesktop` aponta para a view `frequencyElementDesktop`, que **não existe** (o arquivo é `_frequencyElementDesktop.php` e está vazio): a action dá erro e não tem chamador. Remoção na limpeza final (R4-CLASSDIARY-26); aqui só entra na matriz de papéis.
- Bloqueio de lançamento (R4-CLASSDIARY-18), JS e CSS.

## Critérios de aceite
- [ ] Papel fora da matriz recebe 403 nas 13 actions; visitante é redirecionado (AJAX recebe 401).
- [ ] Turma de outra escola ou ano e plano de curso de outro professor recebem 403 e nada é lido nem gravado.
- [ ] Nenhuma das 5 views imprime parâmetro de URL, POST ou texto de banco sem `CHtml::encode`; o teste do `<script>` no parâmetro passa.
- [ ] Zero `implode(` em `ClassesService.php`.
- [ ] O Handoff registra a matriz final aprovada e a resposta sobre o plano de curso.

## Como verificar
```bash
composer lint && composer analyse
git grep -nE "implode\(" -- app/modules/classdiary/services/ClassesService.php         # esperado: sem resultados
git grep -nE "<\?= \\\$planName|echo \\\$classroomName|echo \\\$student->name" -- app/modules/classdiary/views   # esperado: sem resultados
php scripts/inventory-actions.php --module=classdiary
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha dos usuários teste_*>' python tests/acceptance/R4Classdiary04AccessSmoke.py
# esperado: APROVADO, 0 falhas
```
Pré-requisito: usuários `teste_*` semeados e o seed do E2E. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff

### Feito
- **`DefaultController.php`**:
  - `accessRules()` restringe todas as 13 actions (`index`, `getClassrooms`, `classDiary`, `classDays`, `getMonths`, `getDates`, `getClassesContents`, `saveClassContents`, `renderAccordion`, `renderFrequencyElementMobile`, `renderFrequencyElementDesktop`, `saveFresquency`, `studentClassDiary`) a `'users' => ['@']` com `'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN, TRole::MANAGER, TRole::INSTRUCTOR])'` e `deny` para `'*'` no final.
  - Adicionado `authorizeClassroom($classroomId)` usando `AuthorizeClassroomAccessService` (400/403/404) nas 8 actions que recebem turma (`actionGetMonths`, `actionGetDates`, `actionGetClassesContents`, `actionSaveClassContents`, `actionRenderFrequencyElementMobile`, `actionRenderFrequencyElementDesktop`, `actionSaveFresquency`, `actionStudentClassDiary`).
  - Adicionado `authorizeCoursePlan($coursePlanId)` (400 para id inválido, 404 para inexistente, 403 se `users_fk` ≠ usuário logado ou `school_inep_fk` ≠ escola da sessão) em `actionRenderAccordion` (antes de `GetCourseClasses`) e em `actionSaveClassContents` quando `$hasNewClassContent` é verdadeiro (antes de `SaveNewClassContent`).
  - Mantidos contratos de resposta e cabeçalhos existentes (inclusive `Content-Type: application/json; charset="UTF-8"` em `actionGetClassesContents`).
- **`ClassesService.php`**:
  - Substituído `deleteAll('id IN (' . implode(' , ', $contentsToExclude) . ')')` em `saveClassContents` por `CDbCriteria::addInCondition('id', $contentsToExclude)`.
- **5 views em `app/modules/classdiary/views/default/`**:
  - `classDays.php`, `classDiary.php`, `studentClassDiary.php`, `_accordion.php` (`$planName ?? $plan_name ?? ''`) e `_frequencyElementMobile.php`: todas as saídas de parâmetros de URL, POST e texto de banco passaram a usar `CHtml::encode(...)` sem escape duplo.
- **`tests/acceptance/R4Classdiary04AccessSmoke.py`**:
  - Criado smoke HTTP cobrindo visitante (GET -> 302 login; AJAX -> 401), matriz dos 6 perfis (`teste_*`) nas 13 actions, validação 400/404 em `renderAccordion`, turma de outra escola (403 via `TAG_OTHER_SCHOOL_CLASSROOM_ID`), plano de curso de outro professor (403 via `TAG_OTHER_USER_COURSE_PLAN_ID`) e XSS refletido em `classDays` e `classDiary`.

### Decisões (aprovadas pelo usuário)
- **Matriz de papéis final aprovada:** `SUPERUSER`, `ADMIN`, `MANAGER` e `INSTRUCTOR` têm acesso às 13 actions do `DefaultController`; `COORDINATOR` e `READER` recebem `403`; visitante é redirecionado ao login (`302`, ou `401` em AJAX).
- **Plano de curso:** confirmado que plano de curso de outro professor nunca deve ser acessível nessa tela — validado por dono (`users_fk`) e escola da sessão (`school_inep_fk`), retornando `400`/`404`/`403`. Aplicado também na criação de nova aula em `actionSaveClassContents` (`$hasNewClassContent`) após achado do Guardião.

### Gates
| Comando / Verificação | Resultado |
|---|---|
| `php-cs-fixer --config=.php-cs-fixer.dist.php --dry-run --diff` (7 arquivos alterados) | PASS (`0` diffs) |
| `composer run analyse` (`phpstan/run-src.sh` + `phpstan.legacy.neon`) | PASS (`[OK] No errors`, sem alteração de baseline) |
| `php -l` (7 arquivos PHP alterados) | PASS |
| `composer run test:unit -- --filter ClassDiary` | PASS (`20 tests, 20 assertions`) |
| `git grep -nE "implode\(" -- app/modules/classdiary/services/ClassesService.php` | PASS (sem resultados) |
| `git grep -nE "<\?= \$planName\|echo \$classroomName\|echo \$student->name" -- app/modules/classdiary/views` | PASS (sem resultados) |
| `php scripts/inventory-actions.php --module=classdiary` | PASS (`withoutAccessControl: 0`, `publicRoutes: 0`, `actionsWithDynamicSql: 0`) |
| Visitante `curl` (`GET index` / `AJAX getMonths` contra `http://localhost`) | PASS (`GET=302`, `AJAX=401`) |
| `TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD=<senha> python tests/acceptance/R4Classdiary04AccessSmoke.py` | Não executado localmente (requer senha dos usuários `teste_*` já semeados em `demo.tag.ong.br`); pronto para execução com `TAG_OTHER_SCHOOL_CLASSROOM_ID=706` e `TAG_OTHER_USER_COURSE_PLAN_ID=1`. |
| `tag-plan-guardian` | `APROVADO COM RESSALVAS` -> todos os 4 achados corrigidos nesta entrega. |

### Pendências e issues sugeridas
- `StudentService::saveStudentDiary` continua com `var_dump($errors); exit();` (fora de escopo, já mapeado para `R4-CLASSDIARY-13`).
- `DefaultController::actionRenderFrequencyElementDesktop` continua apontando para view inexistente `frequencyElementDesktop` (fora de escopo, mapeado para `R4-CLASSDIARY-26`).
- `DefaultController::actionRenderAccordion` passa `'plan_name' => $planName` enquanto `_accordion.php` lia `$planName`; o escape defensivo `$planName ?? $plan_name ?? ''` evita aviso em PHP 8.3 e garante escape.

### Riscos
- `human_review: obrigatoria` (segurança e frequência — seção 8.5 do plano).
- Executar o smoke HTTP autenticado com a senha dos usuários `teste_*` antes do merge para confirmar 0 falhas na matriz de perfis, turma de outra escola (`706`), plano de curso de outro professor (`1`) e XSS refletido.
