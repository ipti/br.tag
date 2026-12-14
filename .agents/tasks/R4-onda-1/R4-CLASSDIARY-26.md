---
id: R4-CLASSDIARY-26
title: "Limpeza final do diário: remover as actions sem chamador (saveFrequencies, saveJustifications, getDisciplines, renderFrequencyElementDesktop) e, se aprovado, o CRUD de ClassFaults"
release: R4
module: classdiary
type: refactor
skill: tag-module-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-17, R4-CLASSDIARY-23]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, código morto) e seção 8.6 (onda 1, limpeza final)"
write_scope:
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/classdiary/controllers/DefaultController.php
  - app/modules/classdiary/controllers/ClassFaultsController.php
  - app/modules/classdiary/views/classFaults/**
  - app/modules/classdiary/views/default/_frequencyElementDesktop.php
  - app/modules/classdiary/ClassdiaryRoutes.php
  - frontend/routes/classdiary.js
  - app/src/ClassDiary/Application/SaveFrequencyInput.php
  - app/src/ClassDiary/Application/SaveFrequencyService.php
  - app/src/ClassDiary/Application/SaveJustificationInput.php
  - app/src/ClassDiary/Application/SaveJustificationService.php
  - phpstan/baseline/classdiary.neon
  - tests/_data/access-baseline.json
  - tests/_data/classdiary-golden-master/**
  - tests/Unit/ClassDiary/**
  - tests/Integration/ClassDiary/**
  - tests/Support/ClassDiary/**
  - tests/acceptance/R4Classdiary01AccessSmoke.py
  - tests/acceptance/R4Classdiary03AccessSmoke.py
  - tests/acceptance/R4Classdiary04AccessSmoke.py
read_only:
  - app/models/ClassFaults.php
  - app/modules/classdiary/resources/**
  - frontend/pages/classdiary/**
  - scripts/generate-routes.php
  - .agents/skills/tag-golden-master/SKILL.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "Decisões 4 e 9 do épico registradas por escrito no Handoff, com o nome de quem aprovou (sem elas, o card fecha sem remover nada)"
  - "git grep -nE \"saveFrequencies|saveJustifications|classes/getDisciplines|CLASSES_GETDISCIPLINES|actionGetDisciplines|renderFrequencyElementDesktop|frequencyElementDesktop\" -- app/modules/classdiary frontend tests   (sem resultados)"
  - "composer run routes:generate -- classdiary   (sem diff depois de commitar ClassdiaryRoutes.php e frontend/routes/classdiary.js)"
  - "composer run lint && composer run analyse   (sem erro novo; contagens do phpstan/baseline/classdiary.neon atualizadas)"
  - "composer test:integration -- --filter ClassDiary && composer test:unit -- --filter ClassDiary   (verdes, sem os cenários das actions removidas)"
  - "composer test:integration -- --filter AccessPolicyCoverage   (verde, sem ACCESS_BASELINE_UPDATE)"
  - "php scripts/inventory-actions.php --module=classdiary   (sem as actions removidas; actionGetDisciplines fora das actions com SQL cru)"
  - "npm run typecheck && npm test"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-26 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-26: Limpeza final do diário: remover as actions sem chamador e, se aprovado, o CRUD de ClassFaults

## Contexto
Último card de código do [R4-CLASSDIARY](R4-CLASSDIARY.md). Os cards 01, 03, 04, 11 e 17 deixam de propósito **de pé** as actions que ninguém chama (para não mexer no que o golden master ainda cobre) e apontam a remoção para cá: este é o único card que apaga, e por isso roda **depois** de todos os que editam os mesmos controllers (SVC até o 17 e JS até o 23) e **exige aprovação humana** (decisões 4 e 9 das perguntas do épico).

**Estado hoje** (conferido em 2026-12-02; as linhas mudam com os cards anteriores, **reconfira**):
- **`ClassesController`** (1013 linhas): `actionSaveFrequencies` (≈L768, 10 linhas: grava a frequência do dia inteiro), `actionSaveJustifications` (≈L899, 12 linhas) e `actionGetDisciplines` (≈L985, 28 linhas, 4 consultas SQL cruas, imprime `<option>` com `htmlspecialchars`). Nenhuma view, nenhum JS (`resources/` nem `frontend/`) e nenhum teste de navegador chama as três; só as rotas geradas (`ClassdiaryRoutes.php` ≈L22, ≈L26 e ≈L29; `frontend/routes/classdiary.js` ≈L20, ≈L24 e ≈L27) e documentos históricos. Entradas de `accessRules()` a tirar: `SaveFrequencies` (≈L57), `getdisciplines` (≈L63) e `saveJustifications` (≈L66). A mesma lista tem o resto de uma regra de `admin`/`delete` (≈L70–L74) e um filtro `postOnly + delete` sem action `delete`: **conferir** se algum card anterior já os tirou; se não, o 03 é o dono, não este.
- **`DefaultController::actionRenderFrequencyElementDesktop`** (≈L292–L297) renderiza a view `frequencyElementDesktop`, que **não existe**: o arquivo é `views/default/_frequencyElementDesktop.php` (com `_`, 29 bytes, só `<div>frequencia desktop</div>`). A action quebra com `CException` se alguém a chamar; está em `accessRules()` (≈L38). Rotas geradas: `DEFAULT_RENDERFREQUENCYELEMENTDESKTOP` (`ClassdiaryRoutes.php` ≈L48, `frontend/routes/classdiary.js` ≈L46). **Não confundir** com `actionRenderFrequencyElementMobile` (≈L285) nem com `actionIndex`, que usa `GetDisciplines`/`InstructorService::getDisciplines`: esses **ficam**.
- **`ClassFaultsController`** (174 linhas, 6 actions: view, create, update, delete, index, admin; código gerado pelo Gii, `index` e `view` abertos até o card 01 fechá-lo para administradores): nenhuma tela, menu ou JS aponta para ele; a regra de falta de verdade passa por `ClassesController::actionSaveFrequency` e pelos usecases. As 7 views de `views/classFaults/` (`_form`, `_view`, `admin`, `create`, `index`, `update`, `view`) só servem a esse controller. **O modelo `app/models/ClassFaults.php` fica** (a frequência o usa). Só sai se a pessoa aprovar a **decisão 4**.
- **Efeito nos testes** (o ponto de atenção do card): o golden master do [R4-CLASSDIARY-06](R4-CLASSDIARY-06.md) tem o cenário de `actionSaveFrequencies` (dia de turma de etapa maior) e bugs conhecidos que o citam; o do [R4-CLASSDIARY-08](R4-CLASSDIARY-08.md) tem os cenários de `actionSaveJustifications` (dia inteiro, com e sem falta); os services dos cards 11 e 13 têm campos que **só** essas actions usam (o `allSchedulesOfDay` de `SaveFrequencyInput`; a variante "dia inteiro" de `SaveJustificationInput` e do `SaveJustificationService`; **conferir** os nomes exatos nos arquivos). O [R4-CLASSDIARY-10](R4-CLASSDIARY-10.md) (bloqueado) lista pontos de bloqueio nas duas actions e três no `ClassFaultsController`. Tudo isso sai junto, e **snapshot de golden master só muda por decisão humana** (`.agents/skills/tag-golden-master/SKILL.md`, §5.3): a **decisão 9** cobre exatamente isso.
- **Fumaça de acesso** (`R4Classdiary01AccessSmoke.py`, `03` e `04`): têm linhas para as rotas removidas (`classfaults/*`, `saveFrequencies`, `saveJustifications`, `getDisciplines`, `renderFrequencyElementDesktop`); **conferir** e trocar a expectativa por "404", sem afrouxar nenhuma outra linha.
- **PHPStan:** `phpstan/baseline/classdiary.neon` tem contagens por arquivo (o `reportUnmatchedIgnoredErrors` falha quando a contagem passa do real); as de `ClassesController` e `DefaultController` mudam com a remoção.

## Objetivo
Apagar o que ninguém chama (três actions, uma action sem view e, se aprovado, o CRUD gerado) com **a mesma mudança** nas rotas geradas, nas listas de acesso, nos testes e na baseline do PHPStan, sem tocar no que o diário usa.

## Passos
1. **Precondição.** Confirme que as **decisões 4 e 9** do épico estão registradas (quem aprovou, quando). Sem a 9, **não remova nada**: feche o card com o Handoff dizendo isso. Sem a 4, **não** apague `ClassFaultsController` nem `views/classFaults/**` (os demais passos seguem). Confirme os cards 17 e 23 concluídos.
2. **Releia os chamadores** (o inventário de hoje pode ter mudado): `git grep -nE "saveFrequencies|saveJustifications|classes/getDisciplines|CLASSES_GETDISCIPLINES|renderFrequencyElementDesktop|frequencyElementDesktop|classfaults" -- app frontend themes tests docs/migracao_modulos` (docs históricos não contam, anote). Se achar **qualquer** chamador novo, **pare** e registre; não remova a action. **Não** use `getDisciplines` genérico no grep: `InstructorService::getDisciplines`, o usecase `GetDisciplines` e os métodos dos modelos **ficam**.
3. **Testes primeiro (agente `tag-qa`).** Rode `composer test:integration -- --filter ClassDiary` e `composer test:unit -- --filter ClassDiary` e anote o número de testes. Remova os cenários e bugs conhecidos que só cobrem as actions removidas (frequência do dia inteiro no 06, justificativa do dia inteiro no 08, se o 10 já existir, os pontos de bloqueio das duas actions e, se a decisão 4 foi aprovada, os do ClassFaults), com o snapshot e o arquivo de diagnóstico correspondentes. **Cada linha de snapshot removida é listada no Handoff** e revisada por uma pessoa (diff do JSON no PR); não regenere snapshot de nenhum outro cenário.
4. **Código.** Remova as três actions de `ClassesController` e a de `DefaultController`, as entradas de `accessRules()` (e os `use`/constantes que ficarem sem uso: a lista de constantes no topo do `ClassesController` e as importações), a view `_frequencyElementDesktop.php` e, se aprovado, `ClassFaultsController.php` e `views/classFaults/**`. Dos services, apague **só** o que nenhum chamador restante usa (`allSchedulesOfDay`, a variante "dia inteiro" da justificativa), com os testes unitários correspondentes; se o campo tiver outro chamador, **fica**.
5. **Rotas geradas.** `composer run routes:generate -- classdiary` (o script aceita o filtro de módulo em `$argv[1]`; **conferir** que só `ClassdiaryRoutes.php` e `frontend/routes/classdiary.js` mudam). Commite os dois e rode de novo: sem diff.
6. **Listas de acesso.** `composer test:integration -- --filter AccessPolicyCoverage` **sem** `ACCESS_BASELINE_UPDATE`: deve passar. Se acusar linha órfã em `tests/_data/access-baseline.json` (o card 01 tira as de `classfaults/index` e `classfaults/view`; **conferir**), atualize a baseline **só para encolher** (`ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage`) e revise o diff à mão.
7. **PHPStan.** `composer run analyse`; baixe as contagens de `phpstan/baseline/classdiary.neon` que o `reportUnmatchedIgnoredErrors` apontar, nunca suba nem acrescente linha nova.
8. **Fumaça de acesso.** Atualize `tests/acceptance/R4Classdiary01AccessSmoke.py`, `03` e `04` (rotas removidas esperam 404; as demais linhas ficam como estão). A execução é do QA, com URL e senhas dos `teste_*` (`.agents/rules/e2e-testing.md`).
9. **Qualidade.** `composer run lint`, `composer run analyse`, `composer test:unit` e `composer test:integration`; `npm run typecheck && npm test` (as rotas geradas mudaram); `php scripts/inventory-actions.php --module=classdiary`: as 4 actions saíram e `actionGetDisciplines` deixou a lista das com SQL cru (de 3 para 2 actions, ≈20 → ≈16 chamadas cruas no JSON de 2026-12-02; **conferir**).
10. **Handoff:** decisões 4 e 9 (quem, quando), o que foi removido (arquivo por arquivo, linhas), os cenários e bugs conhecidos de golden master removidos (nome, snapshot), as contagens do PHPStan (antes → depois), o resultado da fumaça de acesso, o inventário (antes → depois), o que ficou (e por quê) e o rollback.

## Fora de escopo
- O que o diário **usa**: `actionSaveFrequency`, `actionSaveJustification`, `actionGetMonthsAndDisciplines`, `actionRenderFrequencyElementMobile`, `getDisciplines` do `InstructorService`, o modelo `ClassFaults`.
- Sobras de `accessRules()` que não são das actions removidas (regra de `admin`/`delete` e filtro `postOnly + delete` do `ClassesController`): são do card de segurança 03; se o 03 não os tirou, abra card.
- Documentos históricos (`docs/migracao_modulos/classdiary.md` e outros).
- O bloqueio de lançamentos (cards 10, 18 e 24, bloqueados pela decisão 1): se a PR #1220 entrar **depois** deste card, os cards 10 e 18 têm de ser reescritos **sem** as actions removidas e, se a decisão 4 foi aprovada, sem o `ClassFaultsController`; **o `write_scope` desses cards precisa ser revisto por quem os desbloquear**.
- Telas, CSS e JS (cards 19 a 25).

## Critérios de aceite
- [ ] As decisões 4 e 9 estão registradas no Handoff, com quem aprovou; sem elas, nada foi removido.
- [ ] As quatro actions (e, se a 4 foi aprovada, o `ClassFaultsController` e as views) não existem mais, nem a view `_frequencyElementDesktop.php`.
- [ ] `git grep` dos nomes removidos (comando em "Como verificar") sem resultado em `app/modules/classdiary`, `frontend` e `tests`.
- [ ] Rotas geradas regeneradas e sem diff; `AccessPolicyCoverage` verde sem variável de atualização; baseline do PHPStan com contagens menores, sem linha nova.
- [ ] Cada cenário de golden master removido está listado no Handoff e aprovado por uma pessoa; nenhum outro snapshot mudou.
- [ ] `composer test:unit`, `composer test:integration`, `composer run lint`, `composer run analyse`, `npm run typecheck` e `npm test` verdes.

## Como verificar
```bash
git grep -nE "saveFrequencies|saveJustifications|classes/getDisciplines|CLASSES_GETDISCIPLINES|actionGetDisciplines|renderFrequencyElementDesktop|frequencyElementDesktop" -- app/modules/classdiary frontend tests   # esperado: sem resultados
composer run routes:generate -- classdiary && git status --short app/modules/classdiary/ClassdiaryRoutes.php frontend/routes/classdiary.js   # esperado: sem mudança
composer run lint && composer run analyse
composer test:unit -- --filter ClassDiary
composer test:integration -- --filter ClassDiary
composer test:integration -- --filter AccessPolicyCoverage        # sem ACCESS_BASELINE_UPDATE
php scripts/inventory-actions.php --module=classdiary             # esperado: sem as 4 actions
npm run typecheck && npm test
php scripts/check-task-scope --branch=task/R4-CLASSDIARY-26 --base=origin/docs/plano-modernizacao
```
Fumaça de acesso: `R4Classdiary01/03/04AccessSmoke.py` com a URL e as senhas dos `teste_*` (pedir à pessoa).

Rollback: reverter o commit (a remoção é um commit só, com as rotas geradas, os testes e as baselines); nada de dados ou de schema muda.

## Handoff

### Decisões do épico (registradas por escrito)
- **Decisão 4** (remoção do CRUD `ClassFaults`): **aprovada** por **Igor Gonçalves** (coordenador de TI, GitHub `igorgoncalves`) em **2026-12-14**, em sessão de execução. Remove `ClassFaultsController` + `views/classFaults/**`; o modelo `app/models/ClassFaults.php` fica.
- **Decisão 9** (remoção de código morto + golden masters): **aprovada** por **Igor Gonçalves** em **2026-12-14**. Remove as 4 actions sem chamador com os cenários/bugs de golden master e os campos de service órfãos.
- **Decisão 1** (PR #1220): integrar **depois**; dependência do R4-CLASSDIARY-18 removida deste card. Ver Handoff do épico.

### O que foi removido (arquivo por arquivo)
**Controllers:**
- `ClassesController.php`: `actionSaveFrequencies` (13 linhas), `actionSaveJustifications` (13 linhas), `actionGetDisciplines` (28 linhas, 2 consultas SQL cruas); entradas `saveFrequencies`/`saveJustifications`/`getDisciplines` de `accessRules()`; constante `define('YEAR', ':year')` (só usada por `actionGetDisciplines`). 71 linhas a menos.
- `DefaultController.php`: `actionRenderFrequencyElementDesktop` (7 linhas) + entrada em `accessRules()`. 9 linhas a menos.
- `ClassFaultsController.php`: **arquivo removido** (174 linhas, 6 actions).

**Views:**
- `views/classFaults/**`: 7 arquivos removidos (`_form`, `_view`, `admin`, `create`, `index`, `update`, `view`).
- `views/default/_frequencyElementDesktop.php`: removido (29 bytes, view órfã).

**Services (campos órfãos `allSchedulesOfDay`, decisão 9):**
- `SaveFrequencyInput.php`: removido campo `allSchedulesOfDay`, parâmetro de `fromClassesRequest` e args dos construtores.
- `SaveFrequencyService.php`: removido o branch "lote na etapa maior" de `resolveTargetSchedules` (só `actionSaveFrequencies` o usava); import `ValidationFailedException` órfão removido; docblock atualizado (3→2 entradas).
- `SaveJustificationInput.php`: removido campo `allSchedulesOfDay`, parâmetro e args.
- `SaveJustificationService.php`: `resolveSchedules` agora usa só `$isMinor` (a etapa menor continua gravando o dia inteiro; o "dia inteiro" da etapa maior, que só `actionSaveJustifications` usava, saiu); docblock atualizado.

**Rotas geradas:** `ClassdiaryRoutes.php` e `frontend/routes/classdiary.js` regenerados com `php scripts/generate-routes.php classdiary` (12 constantes removidas: 3 de ClassesController, 6 de ClassFaults, 1 de DefaultController; bloco ClassFaults inteiro). Regeneração idempotente (sem diff na 2ª execução).

### Cenários e bugs de golden master removidos (decisão 9, revisar diff no PR)
- `FrequencySaveGoldenMasterTest.php`: 8 cenários `classes_save_frequencies_*` (minor_individual_fault_1/0, minor_all_empty_student_fault_1, minor_all_missing_student_fault_1, minor_all_fault_0, major_all_day_fault_1, other_school_403, nonexistent_classroom_404) + linha do docblock. Snapshots: `frequency-save.json` (278 linhas) e `frequency-save-diagnostics.json` (32 linhas) — 8 chaves cada.
- `FrequencySaveKnownBugsTest.php`: bug (d) `testSaveFrequenciesFiltersByDisciplineOnMajorStage` (#1378, 33 linhas). Os bugs (a) #1375, (b) #1376, (c) #1377, (e) #1379 ficam.
- `JustificationGoldenMasterTest.php`: closure `$saveJusts` + 3 cenários `classes_save_justifications_*` (minor_with_fault, minor_no_fault, other_school_403) + linha do docblock. Snapshots: `justification.json` (303 linhas) e `justification-diagnostics.json` (12 linhas) — 3 chaves cada.
- **Testes unitários:** `SaveFrequencyServiceTest::testMajorStageTargetsOnlyRequestedScheduleUnlessAllSchedulesOfDay` → renomeado para `testMajorStageTargetsOnlyRequestedSchedule` (parte "allDay" removida); `SaveJustificationServiceTest::testAllSchedulesOfDayVariantProcessesAllSchedulesOnMajorStage` removido.
- Nenhum outro snapshot foi regenerado; remoções são puras deleções (625 linhas nos 4 JSON, 0 inserções).

### PHPStan (antes → depois)
`phpstan/baseline/classdiary.neon`: 3 entradas → 1. Removidas as 2 de `ClassesController` (`Classroom::$edcenso_stage_vs_modality_fk` e `Classroom::$id`, count 1 cada — só existiam em `actionGetDisciplines`). Mantida a de `DefaultController` (`Classroom::$name`, count 1, ainda usada na linha 317). Nenhuma linha nova.

### Inventário de actions (antes → depois)
`php scripts/inventory-actions.php --module=classdiary`: 3 controllers → **2** (ClassFaultsController saiu); 21 actions; `actionsWithRawSql` **0** (actionGetDisciplines era a única com SQL cru no ClassesController). ClassesController com 9 actions, DefaultController com 12.

### Fumaça de acesso
- `R4Classdiary01AccessSmoke.py`: reescrito — como o CRUD foi removido, confirma que as 6 rotas `classdiary/classFaults/*` respondem **404** para visitante e autenticados.
- `R4Classdiary03AccessSmoke.py`: `getDisciplines` removido de `DATA_ACTIONS`; comentário da matriz atualizado. As rotas removidas deixam de ser exercitadas (o grep de aceite proíbe os nomes literais em `tests`).
- `R4Classdiary04AccessSmoke.py`: `renderFrequencyElementDesktop` removido de `GET_CLASSROOM_ACTIONS`.
- Execução HTTP pendente: requer URL e senhas dos `teste_*` (`.agents/rules/e2e-testing.md`).

### O que ficou (e por quê)
- `actionSaveFrequency`, `actionSaveJustification`, `actionGetMonthsAndDisciplines`, `actionRenderFrequencyElementMobile`, `actionSaveFresquency`, `actionStudentClassDiary`: têm chamador (frontend/views).
- `InstructorService::getDisciplines`, usecase `GetDisciplines`, `actionGetDisciplines` de outros módulos (courseplan, grades, macete, schoolreport, timesheet): não são do classdiary.
- Modelo `ClassFaults` e relações (`Schedule`, `StudentEnrollment`): a frequência e outros módulos usam.
- `access-baseline.json`: sem órfãos (as rotas removidas exigiam autenticação; não estavam na baseline de desprotegidas). `AccessPolicyCoverage` deve passar sem `ACCESS_BASELINE_UPDATE`.

### Gates
| Comando | Resultado |
|---|---|
| `php -l` (controllers + testes alterados) | OK, sem erros de sintaxe |
| `php scripts/generate-routes.php classdiary` (2ª execução) | sem diff (idempotente) |
| `git grep` de aceite (nomes removidos em app/modules/classdiary, frontend, tests) | sem resultados |
| `php scripts/inventory-actions.php --module=classdiary` | 2 controllers, 21 actions, 0 SQL cru |
| `composer lint` / `analyse` / `test:unit` / `test:integration` / `npm typecheck` / `npm test` | CI verde (PHPStan corrigido: removido `, false` residual de `fromClassesRequest`) |
| `AccessPolicyCoverage` | verde no CI |
| E2E visual classdiary (frequency, index, class-days, class-diary) | verde no CI |
| E2E smoke `student-enrollment-flows.spec.ts:57` | **falha pré-existente** (timeout 60s no accordion de exclusão de matrícula, módulo student). Confirmada em `task/R4-STUDENT-23` e `task/R4-CLASSROOM-17`. Fora do `write_scope` deste card. Issue **#1540**. |
| Fumaça HTTP (`R4Classdiary01/03/04`) | pendente — requer ambiente + credenciais |

### Rollback
Reverter o commit único (remoção + rotas geradas + testes + baselines). Nada de dados ou schema muda.

**Desbloqueio (2026-12-14, decisão 1 do épico):** a dependência do R4-CLASSDIARY-18 foi removida por aprovação de Igor Gonçalves — a PR ipti/br.tag#1220 será integrada **depois** deste card. Quando ela entrar, os cards 10 e 18 devem ser reescritos sem as actions removidas e sem o `ClassFaultsController` (`write_scope` revisto por quem os desbloquear). Decisões 4 e 9 aprovadas na mesma data (ver Handoff do épico).
