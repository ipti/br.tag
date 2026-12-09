---
id: R4-CLASSDIARY-04
title: "SEC: proteger o DefaultController do diário do professor (papéis, turma, plano de curso e XSS nas views)"
release: R4
module: classdiary
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-andamento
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
_Preenchido por quem executar._
