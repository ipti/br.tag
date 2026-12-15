---
id: R5-GRADES-02
title: "grades (SEC-2): EntryController com papel, turma da escola ou do professor e POST nas actions que gravam"
release: R5
module: grades
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/grades/controllers/EntryController.php
  - phpstan/baseline/grades.neon
  - tests/Integration/Grades/Security/GradesEntryAccessRulesTest.php
  - tests/acceptance/R5Grades02AccessSmoke.py
read_only:
  - app/modules/grades/components/GradesClassroomGuard.php
  - app/modules/grades/controllers/DefaultController.php
  - app/components/auth/TRole.php
  - docs/seed_usuarios_teste.md
  - app/modules/grades/usecases/**
  - app/modules/grades/views/entry/**
  - tests/Integration/Grades/Security/GradesAccessRulesTest.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter GradesEntryAccessRules"
  - "python tests/acceptance/R5Grades02AccessSmoke.py: visitante 302, perfil sem papel 403, turma de outra escola 404, GET em saveGrades 400, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-02 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-02: grades (SEC-2): EntryController com papel, turma da escola ou do professor e POST nas actions que gravam

## Contexto
Segundo card SEC do [R5-GRADES](R5-GRADES.md). O `EntryController` (`app/modules/grades/controllers/EntryController.php`, 391 linhas, 8 actions) é a segunda rota de lançamento. **O README e o épico o descrevem como cópia do `DefaultController`; o código não confirma.** Hoje:
- `grades` (≈L38), `reportCard` (≈L63) e `gradesRelease` (≈L88) só listam turmas (como no `default`, mas devolvem `listData`); as duas últimas têm a **mesma view** e o mesmo JS do `default` desde o R4-GRADES-01 (só o `getDisciplines` vem de `entry`).
- `getDisciplines` (≈L113–146) **difere** do `default` (issue #1351): sem `requires_exam = 1`, sem a opção "Selecione..." para instrutor.
- `grades` + `getGrades` (≈L269–347) + `saveGrades` (≈L211–267) são **outra tela**: tabela plana por modalidade (sem unidade, sem recuperação parcial), com `saveGrades` transacional que grava `grade` ou `grade_concept_fk` por `grade_unity_modality_fk` e **não recalcula `grade_results`**. É o JS de `js/enrollment/grades/` (257 + 23 linhas).
- `saveGradesReportCard` (≈L148–209) e `calculateFinalMedia` (≈L349–385) são **diferentes** do `default` e parecem **quebradas**: o primeiro chama `new ChageStudentStatusByGradeUsecase($gradeResult, $gradeRules, count(...))` com 3 argumentos, e o construtor exige 4 (`$stage`); o segundo passa `$enrollment->id` onde o construtor espera o `GradeResults`. Nada no menu nem no JS atual as chama (o JS `grades-release.js` e `report-card.js` chamam as do `default`). **Hipótese a confirmar no GM-3 e no GM-4**, não aqui.
- Nenhum menu aponta para `grades/entry/*` (o `_admin_menu.php` e o `_superuser_menu.php` usam `grades/default/*`); só o JS de `js/enrollment/grades/_initialization.js` e os specs E2E chamam essas rotas.

Mesma situação de segurança do `DefaultController` (card 01): `'users' => ['@']` em todas as actions, nenhuma checagem de turma (`$_POST['classroom']`, `classroomId` e `disciplineId` direto no ≈L115, ≈L151, ≈L275 e ≈L351), e `saveGrades` aceita `enrollmentId` e `modalityId` sem conferir que são da turma. Aqui o `findByAttributes` por matrícula, disciplina e modalidade evita o IDOR por `grade['id']`, mas a matrícula continua sem checagem.

O destino da rota `entry` (manter, unificar ou remover) é decisão de produto (pergunta 7 do épico) e só é executado no SVC-9. **Este card protege a rota como ela existe**, sem mexer em comportamento; se a rota for removida depois, o trabalho vira um `deny` a menos.

## Objetivo
Cada action do `EntryController` exige o papel decidido, só opera turma da escola da sessão (ou do professor) e matrículas da própria turma, e as que gravam só respondem a POST.

## Passos
1. **Matriz de partida:** `tests/acceptance/R5Grades02AccessSmoke.py` (mesmo formato do card 01, turma `ZZ-SMOKE-*`), contra o código atual; guarde as respostas das 8 actions por perfil no Handoff.
2. **Papéis:** use os grupos do card 01 (`LEITURA_NOTAS` para `grades`, `reportCard`, `gradesRelease`, `getDisciplines`, `getGrades`; `ESCRITA_NOTAS` para `saveGrades`, `saveGradesReportCard`, `calculateFinalMedia`), com `TagUtils::checkAccess([...])` por regra e `deny` final. Não invente outra lista: copie o valor do card 01 e registre no Handoff (a extração para um lugar comum fica para o SVC-9).
3. **Turma e matrículas:** aplique `GradesClassroomGuard::assertCanAccess` (turma no `classroom` ou `classroomId` do POST) e `assertEnrollmentsBelong` (em `saveGrades` e `saveGradesReportCard`), sem alterar o guarda. Se precisar mudar o guarda, pare e abra um card (ele é do card 01).
4. **POST:** `postOnly + saveGrades, saveGradesReportCard, calculateFinalMedia`. Confirme os chamadores (`js/enrollment/grades/_initialization.js` já envia POST).
5. **Teste:** `GradesEntryAccessRulesTest` (mesmo padrão do `GradesAccessRulesTest`): nomes de `accessRules()` existem como action, `postOnly` cobre as três, sem `'*'`, e o guarda barra turma de outra escola.
6. **Baseline do PHPStan:** apague só o que deixou de existir. **Rebase antes do PR** (arquivo compartilhado).
7. Registre a matriz depois da mudança e **confirme com uma chamada isolada (sem gravar)** se `saveGradesReportCard` e `calculateFinalMedia` de `entry` terminam em erro 500 (a hipótese do Contexto); guarde o resultado para o GM-3 e o GM-4.

## Fora de escopo
- Corrigir a assinatura de `ChageStudentStatusByGradeUsecase` nas chamadas de `entry`, mudar regra de nota ou unificar com o `default` (SVC-9).
- Remover a rota `entry` (depende da decisão de produto).
- JS e views.

## Critérios de aceite
- [ ] Matriz registrada antes e depois: visitante 302; perfil sem papel 403; turma de outra escola 404; instrutor em turma que não é dele 403.
- [ ] `saveGrades` e `saveGradesReportCard` com matrícula de outra turma respondem 400 e não gravam.
- [ ] GET em `saveGrades`, `saveGradesReportCard` e `calculateFinalMedia` responde 400.
- [ ] A tela `grades/entry/grades` e as duas telas que usam `entry/getDisciplines` continuam funcionando (conferência manual com aprovação, ou o spec do R5-GRADES-21).
- [ ] O Handoff diz se as duas actions de `entry` estão quebradas e com que erro.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter GradesEntryAccessRules     # esperado: verde
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_admin>" "http://localhost/?r=grades/entry/saveGrades"   # esperado: 400 (GET)
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5Grades02AccessSmoke.py    # esperado: APROVADO, 0 falhas
```
Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
