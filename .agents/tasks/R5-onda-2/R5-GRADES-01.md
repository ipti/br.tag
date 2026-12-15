---
id: R5-GRADES-01
title: "grades (SEC-1): DefaultController com papel, turma da escola ou do professor e matrículas da turma, e POST nas actions que gravam"
release: R5
module: grades
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R0-SQL-03, R2-SEC-01, R2-SEC-02, R4-GRADES-01, R5-REFINE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/grades/controllers/DefaultController.php
  - app/modules/grades/components/GradesClassroomGuard.php
  - app/modules/grades/GradesModule.php
  - phpstan/baseline/grades.neon
  - tests/Integration/Grades/Security/GradesAccessRulesTest.php
  - tests/acceptance/R5Grades01AccessSmoke.py
read_only:
  - app/components/Controller.php
  - app/components/auth/TRole.php
  - app/components/auth/RbacSeeder.php
  - scripts/lib/Inventory/AccessRuleEvaluator.php
  - docs/seed_usuarios_teste.md
  - app/modules/grades/controllers/EntryController.php
  - app/modules/grades/usecases/**
  - app/src/Grades/**
  - app/modules/grades/views/default/batchclose.php
  - app/modules/classroom/views/default/_form.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - app/models/Classroom.php
  - app/models/Grade.php
  - app/models/StudentEnrollment.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter GradesAccessRules"
  - "php scripts/inventory-actions.php --module=grades: DefaultController com withoutAccessControl 0 e nenhuma regra com nome de action inexistente"
  - "python tests/acceptance/R5Grades01AccessSmoke.py: visitante 302, perfil sem papel 403, turma de outra escola 404, matrícula de outra turma 400, GET em action de gravação 400, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-01 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-01: grades (SEC-1): DefaultController com papel, turma da escola ou do professor e matrículas da turma, e POST nas actions que gravam

## Contexto
Primeiro card SEC do [R5-GRADES](R5-GRADES.md) e a base dos outros três: define o papel por grupo de action e o guarda de turma que o `EntryController` (card 02) reaproveita. O `DefaultController` (`app/modules/grades/controllers/DefaultController.php`, 661 linhas, 17 actions) já tem `accessControl` e `deny` final, e o SQL já usa bind (o R0-SQL-03 trocou o `"stage = $stage"` de `actionGetModalities` ≈L61–83 por `:stage` com `filter_var`; as 6 chamadas de `createCommand` dos controllers usam `bindParam`; as concatenações de `usecases/` só juntam constantes de classe e `array_map('intval')`). **SQL: nada a corrigir neste card; só registrar.**

**O que continua aberto, conferido em 2026-12-15:**
- **Qualquer usuário logado alcança tudo.** A regra `'users' => ['@']` (≈L25–48) libera as 17 actions a instrutor, responsável e nutricionista, inclusive `classClosure` e `batchClassClose` (fechamento de turma) e `calculateFinalMedia`. A segunda regra, `'users' => ['admin']` para `admin` (≈L49–53), compara o **nome de usuário** e aponta para uma action que não existe. A lista cita `CheckEnrollmentDelete` (não existe aqui) e `getmodalities`, que **ninguém chama** (a tela de aluno usa a rota do módulo `student`: `frontend/pages/student/shared/stage-modality.js`).
- **Nenhuma checagem de turma.** As actions que recebem `classroom` do POST (`getClassroomStages` ≈L108, `getDisciplines` ≈L139, `getUnities` ≈L174, `getReportCardGrades` ≈L331, `getGradesRelease` ≈L411, `getGrades` ≈L578, `saveGrades` ≈L490, `saveGradesReportCard` ≈L258, `saveGradesRelease` ≈L315, `calculateFinalMedia` ≈L628 e `classClosure` ≈L598) leem ou gravam a turma de **qualquer escola**. As telas só listam as turmas da escola da sessão e, para instrutor, as dele (`actionGrades` ≈L85–106), mas o servidor não confere.
- **`saveGrades` grava por id vindo do POST:** `Grade::model()->findByPk($grade['id'])` (≈L519 e ≈L541) altera a nota de **qualquer matrícula** que tenha esse id, sem comparar com `enrollmentId` nem com a turma. É a pior brecha do módulo (escrita de nota entre escolas). O `saveGradesReportCard` (≈L258–313) e o `saveGradesRelease` (service do R2) aceitam `students[*].enrollmentId` sem conferir que a matrícula é da turma enviada; **conferir no `SaveGradesReleaseService` se já valida** e registrar no Handoff.
- **Ação que muda estado por GET:** `filters()` só tem `accessControl`; `classClosure($classroomId)` (≈L598) fecha a turma (e pode calcular as médias) por GET. O chamador legítimo, `batchclose.php`, já usa POST com o token no header; o único link GET que sobra é o botão "Fechar Turma" do `classroom/views/default/_form.php` ≈L752, dentro de `div.reports_cards.no-show` (escondido). Com `postOnly`, esse link passa a responder 400 (pergunta 4 do épico).
- `actionClassClosureList` (≈L612) devolve `CJSON::encode($classrooms)` com **todos os atributos** de cada turma. A tela só usa `id` e `name`. Reduzir o JSON muda o contrato: fica na pergunta 5 (sem decisão, mantenha e registre no Handoff).
- **Fora do que este card muda:** `die(print_r($gradeResult->getErrors()))` (≈L299–301) em `saveGradesReportCard` e a regra de cálculo ficam para o GM-3 e o SVC-5.

**Pré-condição:** o PR #1220 (bloqueio de lançamentos, `DiaryEntryLock`) **não está na base** (`app/modules/classdiary/services/DiaryEntryLock.php` não existe; conferido em 2026-12-15). O texto do R5-API-02 descreve um `saveGrades` com `DiaryEntryLock::assertUnlocked` e `assertStudentsBelongToClassroom`; **nenhum dos dois existe hoje**. Se o #1220 for mesclado antes deste card, releia `saveGrades` e mantenha o bloqueio antes da gravação.

Papéis e usuários de teste: `docs/seed_usuarios_teste.md` (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_coordinator`, `teste_instructor`, `teste_reader`, `teste_guardian`). `manager`, `coordinator` e `instructor` ficam presos a **uma** escola (`users_school`), o que permite testar turma de outra escola.

**Coordenação com o R5-API-02:** o [R5-API-02](R5-API-02.md) declara `app/src/Grades/**` e `tests/**/Grades/**`; este card não toca em `app/src`, só em `tests/Integration/Grades/Security/` e `tests/acceptance/`. A regra de acesso por turma da API é do R5-API-01 (`ClassroomAccessPolicy`); o guarda deste card é só da tela web e não é reaproveitado pela API.

## Objetivo
Cada action do `DefaultController` exige o papel decidido, só opera turma da escola da sessão (ou do professor, se for instrutor) e matrículas e notas da própria turma, e as que gravam só respondem a POST.

## Passos
1. **Matriz de partida (antes de mexer).** Crie `tests/acceptance/R5Grades01AccessSmoke.py` no formato do `tests/acceptance/R4ClassroomAccessSmoke.py` (usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`). Rode contra o código atual e guarde no Handoff a resposta de cada perfil nas 17 actions. O script envia POST com corpo mínimo e **nunca** chama uma action de gravação com perfil autorizado em turma real: use turma `ZZ-SMOKE-*` criada pelo próprio script (sem matrícula).
2. Mapa de papéis proposto (a confirmar na pergunta 1 do épico; para afrouxar, mude só as listas): `LEITURA_NOTAS = [SUPERUSER, ADMIN, MANAGER, COORDINATOR, INSTRUCTOR, READER]` (o menu mostra "Notas" e "Lançamento de Notas" a `ADMIN`, `MANAGER`, `INSTRUCTOR` e `READER`: `themes/default/views/layouts/menus/_admin_menu.php` ≈L146–168; o `RbacSeeder` dá `TASK_DIARY_GRADING` a `COORDINATOR` e `INSTRUCTOR`), `ESCRITA_NOTAS = [SUPERUSER, ADMIN, MANAGER, COORDINATOR, INSTRUCTOR]` e `FECHAMENTO = [SUPERUSER, ADMIN, MANAGER, COORDINATOR]` (pergunta 3: hoje o instrutor também fecha turma). Reescreva `accessRules()` com uma regra `allow` por grupo (`'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como em `app/modules/classroom/controllers/DefaultController.php` ≈L63 e ≈L79), terminando no `deny`. Leitura: `grades`, `reportCard`, `gradesRelease`, `getClassroomStages`, `getDisciplines`, `getUnities`, `getGrades`, `getGradesRelease`, `getReportCardGrades`. Escrita: `saveGrades`, `saveGradesRelease`, `saveGradesReportCard`, `calculateFinalMedia`. Fechamento: `classClosure`, `classClosureList`, `batchClassClose`. Tire da lista `CheckEnrollmentDelete`, a regra de `admin` e (se a pergunta 6 aceitar) `getmodalities`. **Não** use `Yii::app()->user->checkAccess()` nem o nome de usuário.
3. **Guarda de turma.** Crie `app/modules/grades/components/GradesClassroomGuard.php` (e `'grades.components.*'` no `setImport` do `GradesModule.php`): `assertCanAccess($classroomId)` devolve a turma ou lança `CHttpException`: id não inteiro positivo, 400; turma inexistente, de outra escola ou de outro ano da sessão, 404; para instrutor (`checkAccess('instructor', ...)`, como ≈L90), sem vínculo em `instructor_teaching_data`, 403. `assertEnrollmentsBelong($classroomId, $enrollmentIds)` confere por uma consulta com bind que todas as matrículas são da turma (400 se não). Aplique nas actions listadas no Contexto; em `saveGrades` confira também que cada `grade['id']` pertence a uma matrícula da turma (consulta única, sem laço) **antes** de abrir a transação.
4. **POST nas actions que gravam:** `filters()` passa a `['accessControl', 'postOnly + saveGrades, saveGradesRelease, saveGradesReportCard, calculateFinalMedia, classClosure']`. Confirme os chamadores (o Contexto já listou o único link GET, escondido). Não mude `batchClassClose` (renderiza a página) nem `classClosureList`.
5. **Respostas:** erros do guarda saem como o `CHttpException` padrão (as telas já tratam 403 em `showSaveError`, R4-GRADES-01, decisão A); não altere o corpo dos acertos.
6. **Teste:** `tests/Integration/Grades/Security/GradesAccessRulesTest.php` lê o texto do controller e confere que todo nome de `accessRules()` existe como action, que o `postOnly` cobre as cinco actions, que não há `'*'` nem `'users' => ['admin']`, e exercita `GradesClassroomGuard` (turma da sessão, de outra escola, instrutor sem vínculo, matrícula de outra turma, `grade['id']` de outra turma) contra o MySQL de teste.
7. **Baseline do PHPStan:** apague de `phpstan/baseline/grades.neon` só as entradas que deixaram de existir (`reportUnmatchedIgnoredErrors` está ligado). **Rebase antes do PR**: o arquivo é editado por todos os cards de `grades` que mexem em PHP.
8. Registre no Handoff a matriz perfil x rota x escola x turma **depois** da mudança (as 17 actions por 7 perfis, mais turma da própria escola, de outra escola e, para instrutor, turma dele e de colega) e o resultado da conferência do `saveGradesRelease`.

## Fora de escopo
- Mudar regra de nota, de média ou de situação, a ordem dos cálculos, as mensagens de sucesso ou o JSON que as telas leem.
- O `EntryController` (card 02), a estrutura e o conceito (cards 03 e 04).
- Mover regra para `app/src/Grades` (pacote SVC) e tratar `die(print_r(...))`.
- CSRF em modo enforce (R3-SEC-02): aqui só se confirma que os POST das telas já levam o token (jQuery pelo prefilter da ponte, `fetch` pelo header `X-CSRF-Token`).

## Critérios de aceite
- [ ] Matriz perfil x rota x escola x turma registrada antes e depois no Handoff: visitante 302; perfil sem papel 403; turma de outra escola 404; instrutor em turma que não é dele 403.
- [ ] `saveGrades` com `grade['id']` ou `enrollmentId` de outra turma responde 400 e **não grava** (conferido no teste de integração e no smoke).
- [ ] GET em `saveGrades`, `saveGradesRelease`, `saveGradesReportCard`, `calculateFinalMedia` e `classClosure` responde 400 e não executa nada.
- [ ] Os POST das telas de lançamento e de fechamento continuam funcionando (mesmo corpo, mesmo JSON) e levam o token de CSRF (conferido no log de CSRF ou no header).
- [ ] Nenhuma regra cita action inexistente; a decisão sobre `getmodalities` e sobre o link escondido de `classroom` está no Handoff.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter GradesAccessRules      # esperado: verde
php scripts/inventory-actions.php --module=grades            # esperado: DefaultController, withoutAccessControl 0
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_admin>" "http://localhost/?r=grades/default/classClosure&classroomId=<ZZ-SMOKE>"   # esperado: 400 (GET)
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5Grades01AccessSmoke.py    # esperado: APROVADO, 0 falhas
```
O POST sem o token de CSRF vale 200 enquanto `CSRF_MODE=log`; ao simular, envie o `YII_CSRF_TOKEN`. Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
