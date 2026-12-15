---
id: R5-GRADES-20
title: "grades (SVC-9): resolver a duplicidade entre as rotas entry e default, tirar as actions e os usecases sem chamador e regerar as rotas"
release: R5
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-19, R5-GRADES-08, R5-GRADES-09, R5-GRADES-16, R5-GRADES-17]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, piloto grades) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/modules/grades/controllers/DefaultController.php
  - app/modules/grades/controllers/EntryController.php
  - app/modules/grades/controllers/StructureController.php
  - app/modules/grades/views/entry/**
  - app/modules/grades/usecases/**
  - app/modules/grades/components/**
  - app/modules/grades/GradesRoutes.php
  - frontend/routes/grades.js
  - frontend/pages/grades/**
  - js/enrollment/grades/**
  - tests/e2e/specs/grades.spec.ts
  - tests/e2e/specs/grades-flows.spec.ts
  - tests/e2e/specs/__snapshots__/grades-*
  - app/src/Grades/**
  - tests/Unit/Grades/**
  - tests/Integration/Grades/Security/**
  - phpstan/baseline/grades.neon
  - metrics/baseline/grades.json
  - eslint-suppressions.json
read_only:
  - app/src/Shared/**
  - app/components/utils/TagUtils.php
  - app/modules/api/**
  - tests/Integration/Grades/GoldenMaster/**
  - tests/Integration/Shared/ContainerServicesTest.php
  - tests/Support/**
  - tests/_data/grades-golden-master/snapshot.json
  - tests/_data/grades-flows-golden-master/**
  - tests/_data/grades-structure-golden-master/**
  - themes/default/views/layouts/menus/_admin_menu.php
  - themes/default/views/layouts/menus/_superuser_menu.php
  - scripts/generate-routes.php
  - app/modules/classroom/views/default/_form.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/config/api.php
acceptance:
  - "composer analyse"
  - "composer routes:generate -- grades (sem diferença depois de regerar)"
  - "git grep -n 'grades/entry' -- app frontend js themes tests (só o que a decisão da pergunta 7 mantém)"
  - "composer test:integration -- --filter GradesGoldenMaster (e os golden masters dos cards 05 a 11, todos verdes sem regravar)"
  - "composer test:unit -- --filter Grades"
  - "npm run lint && npm run test && npm run entries:check (se a rota entry sair)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-20 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-20: grades (SVC-9): resolver a duplicidade entre as rotas entry e default, tirar as actions e os usecases sem chamador e regerar as rotas

## Contexto
Último card SVC do [R5-GRADES](R5-GRADES.md). Fecha o que o épico chamava de "`EntryController` duplica o `DefaultController`". **O código mostra que não é cópia** (ver o Contexto do [R5-GRADES-02](R5-GRADES-02.md) e os cards 07 e 08): `entry` tem uma tela plana de notas própria (`grades`, `getGrades`, `saveGrades`), um `getDisciplines` divergente (#1351), e duas actions provavelmente quebradas (`saveGradesReportCard`, `calculateFinalMedia`); as telas de boletim e de lançamento por unidade são as mesmas do `default` desde o R4-GRADES-01. Nenhum menu aponta para `entry`.

**Decisão do produto (pergunta 7 do épico): A, remover a rota `entry`, aprovada pela pessoa responsável em 2026-12-15** (na aprovação do R5-REFINE-01). A opção A é a que este card executa; as outras duas ficam só como registro. Antes de apagar, confirme com o Handoff dos cards 02, 07 e 08 e com `git grep` que nada chama `grades/entry` (menus, JS, views, `themes/**`); se achar chamador, **pare** e registre. Opções:
- **(A) Remover a rota `entry`:** apague `EntryController`, `views/entry/**`, `js/enrollment/grades/**` e as constantes `ENTRY_*` (regerando `GradesRoutes.php` e `frontend/routes/grades.js` com `composer routes:generate -- grades`; **arquivos gerados**), e atualize os specs de navegador que usam a rota `entry` e os snapshots (`grades-entry.png`, `grades-release-entry*`, `grades-report-card-entry`, `grades-report-entry-table`).
- **(B) Manter só a tela plana:** apague as actions `reportCard`, `gradesRelease`, `saveGradesReportCard` e `calculateFinalMedia` de `entry` (e as views `entry/gradesRelease.php` e `entry/reportCard.php`, apontando o `getDisciplines` das telas para o `default`) e unifique o `getDisciplines` (resolvendo o #1351 **na direção que o produto escolher**).
- **(C) Sem decisão** (não vale mais; a decisão é A): **não remova rota nem muda comportamento**. Só tire o que o próprio código prova morto: a action `getModalities` do `default` (ninguém chama; a tela de aluno usa a rota do `student`), o nome `CheckEnrollmentDelete` da regra, e os usecases e as classes de resultado sem nenhum chamador (`git grep`). Registre no Handoff o que ficou e por quê.

Os usecases que sobraram em `app/modules/grades/usecases/` (`ApplyFormulaOnGradesUsecase`, `CalculateFinalMediaUsecase`, `ChageStudentStatusByGradeUsecase`, `ChangeEnrollmentStatusUsecase`, `CalculateNumericGradeUsecase`, `CalculateConceptGradeUsecase`, `CalculateGradeResultsUsecase`...) são fachadas dos cards anteriores e do R2; **a fachada só sai quando `git grep` não achar chamador** (o runner do golden master do R2 e `ClassroomClosureRepository` ainda a usam: por isso o card não apaga o que o R2 deixou sem alterar o runner, que é teste e está fora do `write_scope`).

## Objetivo
Não existe action duplicada ou morta entre `entry` e `default` conforme a decisão do produto (ou, sem decisão, só o que o código prova morto sai), e as rotas e os JS acompanham.

## Passos
1. **Confirme a decisão** (pergunta 7) e o Handoff dos cards 02, 07 e 08. A decisão é a opção A: execute-a e liste no Handoff cada arquivo apagado. Além da remoção da rota, aplique o que a opção C pedia (tirar `getModalities` do `default`, o nome `CheckEnrollmentDelete` da regra e os usecases e classes de resultado sem chamador).
2. **Remoções** conforme a opção, sempre com `git grep` antes (PHP, JS, views, `themes/**`, `frontend/**`, specs) e `git grep -F 'grades/entry'` e `'?r=grades/entry'` nos menus e no estado ativo. **A aprovação humana para apagar arquivo é um passo explícito:** liste no Handoff cada arquivo apagado e quem aprovou.
3. **Rotas geradas:** `composer routes:generate -- grades`; commit só se houver diferença; `GradesRoutes.php` e `frontend/routes/grades.js` não se editam à mão.
4. **E2E e snapshots:** ajuste `grades.spec.ts`, `grades-flows.spec.ts` e os snapshots das rotas removidas **no mesmo PR**; o visual do que ficou não pode mudar (`--update-snapshots` só nos removidos).
5. **Guarda e papéis:** se `entry` ficar, a lista de papéis que o card 02 copiou passa a vir de um lugar só (constante em `GradesClassroomGuard` ou trait do módulo); registre no Handoff.
6. **Catraca e supressões:** `metrics/baseline/grades.json` e `eslint-suppressions.json` descem o que a remoção tirar (**rebase antes do PR**; arquivos compartilhados).
7. **Baseline do PHPStan:** apague as entradas que deixaram de existir (`reportUnmatchedIgnoredErrors` ligado). **Rebase antes do PR**: `phpstan/baseline/grades.neon` e `app/src/Grades/**` são compartilhados com o R5-API-02.

## Fora de escopo
- Mudar regra de nota ou o comportamento de qualquer action que fica.
- Corrigir o #1351 ou os erros de `entry` sem decisão do produto.
- Remover os módulos `gradeconcept` e `gradestructure` de `app/config/main.php` (R6-PEQUENOS, arquivo com dono).
- Mover os cards de JS e de CSS (cards 23 a 28).

## Critérios de aceite
- [ ] A decisão A (remover `entry`) está registrada no Handoff, com quem a tomou e quando (2026-12-15).
- [ ] `git grep` não acha chamador de nenhuma action, view, JS ou usecase removido.
- [ ] `composer routes:generate -- grades` não produz diferença.
- [ ] Todos os golden masters (R2 e cards 05 a 11) verdes sem regravar; E2E das telas que ficaram sem diferença de pixel.
- [ ] O `scripts/inventory-actions.php --module=grades` lista só actions com chamador.

## Como verificar
```bash
composer lint && composer analyse
composer routes:generate -- grades && git status --short app/modules/grades/GradesRoutes.php frontend/routes/grades.js   # esperado: sem diferença
git grep -n -F "grades/entry" -- app frontend js themes tests            # esperado: só o que a decisão mantém
composer test:integration -- --filter "GradesGoldenMaster|GoldenMaster"    # esperado: verde, sem regravar
npm run lint && npm run test && npm run entries:check
php scripts/inventory-actions.php --module=grades
```
Os specs de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação (stack descartável; uma por vez). Notas exigem revisão humana.

## Handoff
_Preenchido por quem executar._
