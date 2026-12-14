---
id: R4-CLASSDIARY
title: "classdiary: levar o diário de classe (frequência, conteúdo e justificativas) ao critério de módulo pronto"
release: R4
module: classdiary
type: epico
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R4-REFINE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas), seção 7 (F4, item 4) e seção 8.6 (onda 1)"
write_scope:
  - app/modules/classdiary/**
  - app/src/ClassDiary/**
  - tests/**/ClassDiary/**
  - frontend/pages/classdiary/**
  - sass/scss/pages/_classdiary.scss
  - app/config/public-routes/classdiary.php
  - metrics/baseline/classdiary.json
  - phpstan/baseline/classdiary.neon
read_only:
  - app/models/**
  - app/modules/instructor/controllers/DefaultController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse (app/src/ClassDiary no nível máximo, sem baseline)"
  - "scripts/inventory-actions.php --module=classdiary mostra zero actions críticas com SQL cru ou superglobal"
  - "Golden master e testes unitários de ClassDiary verdes, com cobertura de pelo menos 80% no código novo"
  - "Catraca do módulo classdiary: zero ?r= literais, zero globais novos e Bootstrap 2 em queda"
---

# R4-CLASSDIARY: classdiary: levar o diário de classe (frequência, conteúdo e justificativas) ao critério de módulo pronto

## Contexto
O `classdiary` é o diário de classe: o professor lança a **frequência** por aluno e aula, registra o **conteúdo** ministrado ligado ao plano de curso e dá **justificativa** de faltas. Não há `docs/modules/classdiary.md`; a descrição vem do código. É o módulo com mais PRs de correção em 24 meses (seção 6, B3) e a base do app mobile (frequência e turmas).

**Inventário do README (2026-11-27):** 3 controllers, 1561 LOC, 30 actions, 0 sem `accessControl`, 102 superglobais, 24 `createCommand`, 11 JSON, 18 views, 15 `style=`, 10 Bootstrap 2, 9 JS (1790 LOC), 0 CSS, 0 models, 21 services/usecases.
- **Divergência para o refinamento:** a árvore atual tem também `EntryLockController` (113 LOC, 1 action, `TagUtils::isAdmin()`), do bloqueio de lançamentos. Com ele são 4 controllers e 1713 LOC. Confirmar as contagens com `scripts/inventory-actions.php`.

**Controllers (LOC; actions):** `ClassesController` (1035; 13), `DefaultController` (377; 13), `ClassFaultsController` (188; 6, com cara de CRUD gerado pelo Gii), `EntryLockController` (113; 1). As maiores actions: `actionGetClassContents` (≈L173–476), `actionSaveClassContents` (≈L477–650) e `actionGetFrequency` (≈L683–785).
- **Duplicidade:** o salvar frequência existe duas vezes. `ClassesController::actionSaveFrequency` e `actionSaveFrequencies` (≈L786–882, lógica inline, `classroomId`) e `DefaultController::actionSaveFresquency` (≈L300, com typo, via usecase `SaveFrequency`, `classroom_id`). O salvar conteúdo também (`ClassesController` ≈L477 e `DefaultController` ≈L194).
- **Regra de matrícula:** `verifyStatusEnrollment` (≈L884–917) decide por status (1, 2, 13, 11) se o aluno recebe falta na data.

**JS** (`app/modules/classdiary/resources/`, publicado por `assetManager`): `legacy/classes/frequency/_initialization.js` (453) e `_initialization_instructor.js` (430), `legacy/classes/class-contents/_initialization.js` (302), `classDiary/functions.js` (285), `class-contents/functions.js` (111) e `validateFunctions.js` (99), `classDays/_initialization.js` (90), `entry-lock-notice.js` (59) e `index/*` (46). São 23 `?r=` literais. As views não registram arquivos do `js/` raiz.
**CSS:** nenhum arquivo. Há `<style>` em `classes/classContents.php`, `classes/validateClassContents.php` e `default/_frequencyElementMobile.php`. Mais `style=`: `classes/frequency.php` (4), `frequencyInstructor.php`, `classContents.php` e `validateClassContents.php` (3 cada).
**Sem `accessControl`:** nenhum. **Regras abertas:** `ClassFaultsController` libera `index` e `view` para `'*'` (≈L31–32).
**Models:** nenhum local; usa `Classroom`, `ClassFaults`, `ClassContents`, `Schedule` e `StudentEnrollment` de `app/models/`.
**Services e usecases existentes:** 6 services (`ClassesService`, `StudentService`, `CourseClassService`, `InstructorService`, `DisciplineService`, `DiaryEntryLock`) e 16 usecases de ~22 linhas, que só delegam aos services.

## Objetivo
Frequência, conteúdo e justificativa passam a ter regra em `app/src/ClassDiary/`, com testes, sem duplicidade de implementação, e as páginas do módulo vão para `frontend/pages/classdiary/`.

## Passos
1. O card de refinamento ([R4-REFINE-01](R4-REFINE-01.md)) quebra este épico em cards executáveis. Os pacotes abaixo são a ordem e os alvos.
2. **SEC (acesso, SQL e CSRF)**
   - [ ] Fechar `index` e `view` do `ClassFaultsController` (`'*'`) ou listá-los em `app/config/public-routes/classdiary.php`, se houver uso público; descobrir se a tela é usada.
   - [ ] Remover do `ClassesController` as regras de `admin` e `delete` sem action correspondente, ou confirmar que existem.
   - [ ] Conferir o bind nos `createCommand` de `ClassesController` (≈L197–395 e ≈L980–1027) e de `EntryLockController`; `ClassesService` já usa `bindValue`.
   - [ ] CSRF nos formulários e nos POST AJAX de frequência e conteúdo (a ponte do R3-FRONT-04 acrescenta o token).
3. **GM (fluxos a caracterizar antes de mexer)**
   - [ ] Lançar e remover falta de um aluno e de toda a turma, para etapa menor e maior (`checkIsStageMinorEducation`), e o efeito de `DiaryEntryLock::assertUnlocked`.
   - [ ] Regra de matrícula por status (1, 2, 11, 13), caracterizando `case '13'` (≈L905–907) sem corrigir.
   - [ ] Salvar conteúdo com e sem `hasNewClassContent`; justificativa de falta.
4. **SVC (contexto `app/src/ClassDiary`)**
   - [ ] `SaveFrequencyService`, unificando `ClassesController::actionSaveFrequency(ies)` e `DefaultController::actionSaveFresquency`, com `TransactionManager` (hoje o `deleteAll` e os inserts rodam sem transação) e o `Domain` da regra de matrícula.
   - [ ] `GetFrequencyService`, `SaveClassContentsService`, `GetClassContentsService` e `SaveJustificationService`.
   - [ ] Levar o `DiaryEntryLock` para `Domain` e `Application`, mantendo o 403.
   - [ ] Os usecases viram fachadas até serem removidos.
5. **API (só se o app precisar):** os endpoints de frequência ficam no [R5-API-01](../R5-onda-2/R5-API-01.md). Este épico garante apenas que os services não leem `$_POST` nem sessão.
6. **JS (`frontend/pages/classdiary/`)**
   - [ ] `frequency` e `frequency-instructor` (453 e 430 linhas, provavelmente com lógica repetida).
   - [ ] `class-contents` (com `validateFunctions.js`), `class-days`, `class-diary` e `entry-lock-notice`.
   - [ ] Trocar os 23 `?r=` pelo `url()` gerado e `var x = <?= ?>` por `jsonScript`.
7. **CSS (`sass/scss/pages/_classdiary.scss`)**
   - [ ] Mover os 3 blocos `<style>` e os `style=` das 6 views com mais ocorrências; trocar as 10 ocorrências de Bootstrap 2 por classes TAG verificadas.

## Fora de escopo
- Os endpoints de frequência da API (R5-API-01) e a tela de professor `instructor/frequency` (épico R5-INSTRUCTOR).
- Mudar regra de frequência, de bloqueio de lançamentos ou de conteúdo.
- Editar models de `app/models/**` (arquivos com dono).

## Critérios de aceite
- [ ] **SEC:** toda action está protegida ou listada em `app/config/public-routes/classdiary.php`; o SQL usa bind; os formulários enviam CSRF.
- [ ] **GM:** frequência, conteúdo e justificativa têm golden master ou teste de caracterização.
- [ ] **SVC:** as actions críticas são magras; uma única implementação de salvar frequência e de salvar conteúdo; regras em `app/src/ClassDiary/` com 80% de cobertura.
- [ ] **JS:** páginas em `frontend/pages/classdiary/`; zero `?r=` literais e zero globais novos na catraca.
- [ ] **CSS:** `_classdiary.scss`, zero blocos `<style>` nas views e Bootstrap 2 em queda.

## Como verificar
```bash
php scripts/inventory-actions.php --module=classdiary       # actions críticas sem SQL cru nem superglobal
composer analyse && composer lint
composer test:unit -- --filter ClassDiary          # confirmar os nomes dos scripts no R1-TEST-01
composer test:integration -- --filter ClassDiary
npx playwright test tests/e2e/classdiary
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Achado de QA (R1-FRONT-01, 2026-11-30)
`classdiary/default/index` dispara um `pageerror` e fica com o **corpo em branco** (só o título "Diário de Classe") na suíte E2E, com a base semeada e logado como `teste_superuser`:

```
Cannot read properties of undefined (reading 'reduce')
```

- **Causa confirmada (lendo o código, 2026-12-02):** não é falta de dados. A tela chama `POST classdiary/default/getclassrooms` no `document.ready` (`app/modules/classdiary/resources/index/_initialization.js`) e o callback de `renderClasroomsCards` (`resources/index/functions.js` L12 e L24) faz `result["classrooms"].reduce(...)` e `result["minorSchoolingClassroom"].reduce(...)`. Só `ClassesService::getClassroomsInstructor()` devolve `{valid, classrooms, minorSchoolingClassroom}`. Para **qualquer perfil que não seja professor** (superuser, admin, gestor, coordenador...), `ClassesService::getClassrooms()` devolve a lista crua de `Classroom` (`findAll`), sem essas chaves, e o `.reduce` roda em `undefined`. O erro **acontece para todo não-professor, com ou sem turmas**, e a tela fica em branco; o professor não é afetado. Corrigir no serviço (mesmo formato para os dois ramos) e cobrir os dois perfis no teste.
- Sobre a oscilação do smoke (issue #1334): o erro nasce no callback de `getclassrooms`, então conferir antes da resposta fazia o `knownIssue` "passar" e reprovar de forma intermitente. A correção (`awaitsResponse` em `PageDef`, usado em `tests/e2e/specs/classdiary.spec.ts`) vem no PR #1340; ao tirar o `knownIssue`, tire junto o `awaitsResponse` dessa página.
- A página está marcada como `knownIssue` em `tests/e2e/specs/classdiary.spec.ts` (`classdiary-index`): o smoke roda como **falha esperada** e o visual é pulado, para não gravar uma página em branco como baseline.
- **Ao concluir este épico:** corrigir, tirar o `knownIssue`, rodar o smoke e gravar o snapshot-base. A página `classdiary/classes/frequency` já passa no smoke e tem snapshot-base.

## Refinamento (R4-REFINE-01, 2026-12-02)
Base: `php scripts/inventory-actions.php --module=classdiary` (2026-12-02), `metrics/baseline/classdiary.json`, a leitura dos três controllers, das views e dos JS do módulo, e o `.agents/tasks/R4-onda-1/R4-CLASSDIARY-01.md` a `-26.md`. O Contexto acima **não foi alterado**; esta seção registra o que mudou desde o README de 2026-11-27 e como o épico foi aberto em cards.

### 1. Divergências

**Números do Contexto (JS de frequência):** o Contexto acima cita `frequency` e `frequency-instructor` com 453 e 430 linhas (e 302 e 285 nos outros dois arquivos); esses números vêm da branch da PR #1220, que mexe em `entry-lock-notice.js`. Na árvore atual são **445, 422, 299 e 278**. Os cards filhos usam os números da árvore atual.

**Números do inventário (README × JSON de hoje):**
- Iguais: 3 controllers, 30 actions, 1561 linhas (174 + 1013 + 374), 0 actions sem `accessControl`, 11 saídas JSON, 18 views, 9 arquivos JS (1790 linhas).
- Superglobais: o README diz 102 (contagem no arquivo todo: 11 + 64 + 27); o JSON soma 90 porque só conta o corpo das actions.
- SQL cru: o README diz 24 `createCommand` (15 em `ClassesController` e 9 nos services: `ClassesService` 7, `DisciplineService` 1, `InstructorService` 1); o JSON soma 20 chamadas cruas em **3 actions** (`actionGetClassContents` 12, `actionGetMonthsAndDisciplines` 4 e `actionGetDisciplines` 4).
- Actions: o inventário vê 30 e o `DefaultController` tem **13 reais, não 12**: `actionclassDays` (com `c` minúsculo) é invisível à expressão do inventário. Conferir o nome ao mexer nas rotas.
- Rotas públicas: **2** (`classfaults/index` e `classfaults/view`, também em `tests/_data/access-baseline.json`). `app/config/public-routes/classdiary.php`, citado no `write_scope` do épico, **não existe e não é necessário**.
- O Contexto cita `EntryLockController` (113 linhas), `ClassesController` 1035/13, `DefaultController` 377/13 e `ClassFaultsController` 188/6. Esses números vêm da **branch do bloqueio** (PR #1220); nesta árvore são 1013/12, 374/13 e 174/6.

**Regras abertas que o Contexto não detalhava (todas conferidas no código):**
- `ClassesController` e `DefaultController` só exigem login (`accessRules()` sem perfil), não validam a turma contra a escola, o ano e o professor da sessão e imprimem dados sem escapar; o `ClassFaultsController` (Gii) tem `index` e `view` abertos a visitantes e `create`/`update` com atribuição em massa para qualquer logado (cards 01 a 04).
- O salvar frequência existe **três vezes** (`actionSaveFrequency`, `actionSaveFrequencies` e o usecase), com regras de status e de elegibilidade duplicadas e divergentes: o `StudentService` não considera o status 1; `available` é calculado por mês num lugar e por data noutro (cards 06, 07 e 11).
- `class_faults` não tem chave única em `(schedule_fk, student_fk)`: a falta não é idempotente (decisão 6).
- Defeitos de contrato pequenos: o campo `hasNewClassContent` chega como a string `"false"`, o limite da justificativa é 200 num lado e 500 noutro, e `StudentService::saveStudentDiary` tem `var_dump` e `exit` (decisão 10).
- **`getclassrooms` quebra para qualquer perfil que não seja professor** (causa confirmada na seção "Achado de QA"): `ClassesService::getClasses()` devolve a lista crua, sem as chaves `classrooms` e `minorSchoolingClassroom`. O card 16 corrige. `getClassroomsInstructor` e `getMinorSchoolingClassrooms` não filtram por escola (decisão 7).
- **Código sem chamador:** `ClassesController::actionSaveFrequencies`, `actionSaveJustifications` e `actionGetDisciplines`; `DefaultController::actionRenderFrequencyElementDesktop` (a view que ela renderiza não existe: o arquivo é `_frequencyElementDesktop.php`); o CRUD de `ClassFaults` (Gii, sem tela). Vão para o card 26.

**JS e CSS** (baseline `metrics/baseline/classdiary.json`): `route_literal` 23, `js_toplevel` 21, `jquery_legacy` 4, `register_script_file` 10; `inline_style` 18 (15 `style=` e 3 blocos `<style>`), `bs2_btn` 2, `bs2_row_fluid` 4, `bs2_span` 6, `bs2_widget` 2. Há mais 7 opções `'style' =>` de `CHtml` que a catraca não conta. O módulo **não tem CSS próprio**: `sass/scss/pages/_classdiary.scss` só tem o cabeçalho.

**O que outros cards já fizeram ou vão tocar:**
- Os cards 10, 18 e 24 dependem do bloqueio de lançamentos (PR #1220), que **não está nesta árvore** (`EntryLockController`, `DiaryEntryLock`, `entry-lock-notice.js`, `views/entryLock/`, `views/shared/_entryLockNotice.php` e `components/_entry-lock.scss` existem só na branch `feat/bloqueio-lancamentos-ano-letivo`). Ficam `bloqueado` até a decisão 1, e o 26 também (depende do 18).
- O [R4-CLASSROOM-17](R4-CLASSROOM-17.md) depende do [R4-CLASSDIARY-05](R4-CLASSDIARY-05.md) (a semente de E2E).
- `eslint-suppressions.json` e `frontend/types/plugins.d.ts` são editados também pelos cards de JS da turma: rebase antes de abrir o PR.
- Os services de `app/src/ClassDiary` (cards 11 a 18) são reaproveitados pela API do R5 (R5-API-01); a frequência do instrutor do R5-INSTRUCTOR repete a de `frequencyInstructor`. **Conferir** os IDs ao renumerar os cards dos outros épicos.

### 2. Cards filhos

| ID | Pacote | Título curto | Depende de | Status | human_review |
|---|---|---|---|---|---|
| [R4-CLASSDIARY-01](R4-CLASSDIARY-01.md) | SEC | Fechar o `ClassFaultsController` (CRUD do Gii, sem uso) para administradores | R4-REFINE-01 | pronto | obrigatoria |
| [R4-CLASSDIARY-02](R4-CLASSDIARY-02.md) | SEC | Criar o `AuthorizeClassroomAccessService` (autorização por turma) em `app/src/ClassDiary` | R4-REFINE-01 | pronto | obrigatoria |
| [R4-CLASSDIARY-03](R4-CLASSDIARY-03.md) | SEC | Proteger o `ClassesController` (perfis, turma, SQL ligado, saída escapada) | 02 | pronto | obrigatoria |
| [R4-CLASSDIARY-04](R4-CLASSDIARY-04.md) | SEC | Proteger o `DefaultController` (perfis, turma, plano de curso, XSS) | 03 | pronto | obrigatoria |
| [R4-CLASSDIARY-05](R4-CLASSDIARY-05.md) | testes | Ampliar a semente de E2E (calendário, quadro de horários, vínculo do professor) | R4-REFINE-01 | pronto | obrigatoria |
| [R4-CLASSDIARY-06](R4-CLASSDIARY-06.md) | GM | Golden master do salvar frequência (3 entradas) e base dos testes | 01, 04 | pronto | obrigatoria |
| [R4-CLASSDIARY-07](R4-CLASSDIARY-07.md) | GM | Golden master da consulta de frequência e da regra de elegibilidade por status | 06 | pronto | obrigatoria |
| [R4-CLASSDIARY-08](R4-CLASSDIARY-08.md) | GM | Golden master da justificativa e da observação do aluno | 06 | pronto | obrigatoria |
| [R4-CLASSDIARY-09](R4-CLASSDIARY-09.md) | GM | Golden master dos conteúdos de aula e do plano de curso | 06 | pronto | obrigatoria |
| [R4-CLASSDIARY-10](R4-CLASSDIARY-10.md) | GM | Golden master do bloqueio de lançamentos (`DiaryEntryLock`/`EntryLockController`) | 06 | bloqueado | obrigatoria |
| [R4-CLASSDIARY-11](R4-CLASSDIARY-11.md) | SVC | `SaveFrequencyService` e `FaultEligibilityPolicy` | 06, 07 | pronto | obrigatoria |
| [R4-CLASSDIARY-12](R4-CLASSDIARY-12.md) | SVC | `GetFrequencyService` | 11 | pronto | obrigatoria |
| [R4-CLASSDIARY-13](R4-CLASSDIARY-13.md) | SVC | `SaveJustificationService` e observação do aluno | 12, 08 | pronto | obrigatoria |
| [R4-CLASSDIARY-14](R4-CLASSDIARY-14.md) | SVC | `SaveClassContentsService` | 13, 09 | pronto | obrigatoria |
| [R4-CLASSDIARY-15](R4-CLASSDIARY-15.md) | SVC | Consultas de conteúdo e de plano de curso | 14 | pronto | recomendada |
| [R4-CLASSDIARY-16](R4-CLASSDIARY-16.md) | SVC | Lista de turmas e correção do `getclassrooms` para quem não é professor | 15 | pronto | recomendada |
| [R4-CLASSDIARY-17](R4-CLASSDIARY-17.md) | SVC | Navegação de meses, dias e disciplinas (e `DEFAULT_CLASSDAYS`) | 16 | pronto | recomendada |
| [R4-CLASSDIARY-18](R4-CLASSDIARY-18.md) | SVC | `DiaryEntryLock` e a tela de bloqueio para `app/src/ClassDiary` | 17, 10 | bloqueado | obrigatoria |
| [R4-CLASSDIARY-19](R4-CLASSDIARY-19.md) | JS | Páginas `index` e `class-days` | 17, 05 | pronto | recomendada |
| [R4-CLASSDIARY-20](R4-CLASSDIARY-20.md) | JS | Página `class-diary` | 19 | pronto | obrigatoria |
| [R4-CLASSDIARY-21](R4-CLASSDIARY-21.md) | JS | Página `frequency` (gestor) e módulos compartilhados | 20 | pronto | obrigatoria |
| [R4-CLASSDIARY-22](R4-CLASSDIARY-22.md) | JS | Página `frequency-instructor` | 21 | pronto | obrigatoria |
| [R4-CLASSDIARY-23](R4-CLASSDIARY-23.md) | JS | `class-contents` e `validate-class-contents` | 22 | pronto | obrigatoria |
| [R4-CLASSDIARY-24](R4-CLASSDIARY-24.md) | JS | `entry-lock-notice` e a tela de administração do bloqueio | 25, 18 | bloqueado | obrigatoria |
| [R4-CLASSDIARY-25](R4-CLASSDIARY-25.md) | CSS | `_classdiary.scss`: estilo das telas e troca do Bootstrap 2 | 23 | pronto | recomendada |
| [R4-CLASSDIARY-26](R4-CLASSDIARY-26.md) | limpeza | Remover as actions sem chamador e, se aprovado, o CRUD de `ClassFaults` | 17, 18, 23 | bloqueado | obrigatoria |

(Dependências sem o prefixo `R4-CLASSDIARY-`; "n/d" = sem dependência.) Pacotes: SEC (segurança), GM (golden master), SVC (services em `app/src/ClassDiary`), JS (`frontend/pages/classdiary/`), CSS e limpeza. Não há pacote API: o diário não tem endpoint JSON próprio nesta onda (a API do R5 reaproveita os services). Os **cards 25 e 26 foram criados neste refinamento** (os cards 19 a 24 já os citavam). As decisões das perguntas abaixo **não** bloqueiam a partida dos cards `pronto`; as que travam um card estão citadas nele.

### 3. Ordem e paralelismo
- **Segurança abre a fila:** os cards 01 e 02 rodam em paralelo; o 03 espera o 02 e o 04 espera o 03 (os dois editam `accessRules()` e o mesmo `phpstan/baseline/classdiary.neon`).
- **O 05 (semente de E2E) é independente** e deve entrar cedo: o card 19 e o [R4-CLASSROOM-17](R4-CLASSROOM-17.md) dependem dele, e a semente é compartilhada com o R4-STUDENT e o R4-CLASSROOM (decisão 8).
- **Golden master:** o 06 espera o 01 e o 04 (para não travar a base de testes numa action sem proteção); os cards 07, 08 e 09 rodam **em paralelo** depois dele (arquivos de snapshot distintos). O 10 está bloqueado.
- **Uma só corrente nos controllers:** 11 → 12 → 13 → 14 → 15 → 16 → 17 (→ 18, bloqueado). Os cards editam o mesmo `ClassesController`, o `DefaultController` e o baseline do PHPStan; **não dá para paralelizar**.
- **JS em série:** 19 → 20 → 21 → 22 → 23 (compartilham `frontend/routes`, `eslint-suppressions.json` e `frontend/types`), cada um sobre o anterior. Só começa depois do 17 (rotas e contratos dos services estáveis) e do 05.
- **CSS depois do JS:** o 25 vem depois do 23 (as views já com `data-page`) e **antes do 24**, que depende dele; os dois dividem `metrics/baseline/classdiary.json` e as views do aviso de bloqueio.
- **Limpeza:** o 26 vem depois do 17, do 18 e do 23 (o 18 edita os mesmos controllers e a baseline do PHPStan: o `write_scope` dos dois se sobrepunha e o 26 espera o 18; não há mais edição concorrente de controllers nem de `frontend/routes/classdiary.js`) e pode rodar **em paralelo com o 25** (escopos disjuntos: o 25 é de views, SCSS e specs de E2E; o 26, de controllers, `app/src`, testes de PHP e rotas geradas; **conferir** o `write_scope` dos dois se algum card for reaberto).
- **Caminho crítico:** 02 → 03 → 04 → 06 → 07 → 11 → 12 → 13 → 14 → 15 → 16 → 17 → 19 → 20 → 21 → 22 → 23 → 25 (e 26). Os cards 10, 18 e 24 ficam fora até a decisão 1.
- **Entre épicos:** o R4-API-02 cria `app/src/Classroom` (sem conflito de arquivo com `app/src/ClassDiary`); o R5-API-01 consome os services dos cards 11 a 17; o R5-INSTRUCTOR repete a tela de frequência do instrutor.

### 4. Perguntas para a pessoa que aprova
1. **Bloqueio de lançamentos (PR #1220):** integrar a PR (que traz `EntryLockController`, `DiaryEntryLock`, `entry-lock-notice.js`, as views e o `_entry-lock.scss` com o `@use` em `main.scss`) antes ou depois deste épico? Enquanto não, os cards 10, 18, 24 e 26 ficam `bloqueado` (o 26 espera o 18 porque os `write_scope` dos dois se cruzam). Se a decisão for **não** integrar a PR, o 10, o 18 e o 24 saem do épico e o 26 precisa ser refeito sem depender do 18 (ver a decisão 4).
2. **Matriz de perfis** do `ClassesController` e do `DefaultController`: quais perfis podem **ler** e quais podem **gravar** cada action (cards 03 e 04). Em especial, a tela de validação de conteúdos tem o botão `#save-button-mobile` com o mesmo tratador que posta `saveClassContents`; a matriz proposta nega `saveClassContents` ao coordenador, então decida se o botão some, fica desligado ou a matriz muda (card 23).
3. **Autorização por turma:** o acesso a uma turma exige escola e ano da sessão **e**, para professor, que ele lecione ali? Resposta negada: 403 ou 404? No mesmo critério, o plano de curso de outro professor deixa de aparecer no `renderAccordion` (cards 02 e 04).
4. **CRUD de `ClassFaults`** (Gii, sem tela, sem menu): aprovar a remoção no card 26 (`ClassFaultsController` e `views/classFaults/**`; o modelo fica)? O card 01 só o fecha para administradores. Se aprovada, os cards 10 e 18 deixam de cobrir esse controller.
5. **Regra de status da matrícula:** qual versão vale para elegibilidade de falta (a do `StudentService`, que ignora o status 1, ou a do usecase)? E o `available` é por mês ou por data? O golden master registra as duas e o card 11 só implementa depois da resposta (cards 07, 11 e 12).
6. **Falta idempotente e consulta por aluno:** `class_faults` não tem chave única em `(schedule_fk, student_fk)`; gravar de novo duplica? Vale criar a chave (card de migração à parte) ou a regra fica no service? E a elegibilidade não é consultada ao gravar a falta de **um** aluno: manter ou aplicar a mesma regra do dia inteiro (cards 11, 21 e 22)?
7. **Filtro por escola em `getclassrooms`:** `getClassroomsInstructor` e `getMinorSchoolingClassrooms` não filtram por escola. O correto é filtrar pela escola da sessão (cards 02 e 16)?
8. **Semente de E2E compartilhada:** o card 05 mexe em `tests/e2e/seed/`, que o R4-STUDENT e o R4-CLASSROOM também alteram. Quem serializa os PRs e em que ordem (card 05)?
9. **Remoção de código morto e de seus golden masters:** aprovar a remoção de `actionSaveFrequencies`, `actionSaveJustifications`, `actionGetDisciplines` e `actionRenderFrequencyElementDesktop`, **com** os cenários e bugs conhecidos de golden master que as cobrem (frequência e justificativa do "dia inteiro") e os campos de service que só elas usam? Sem essa aprovação, o card 26 fecha sem remover nada (§5.3 da skill `tag-golden-master`).
10. **Defeitos de contrato pequenos:** (a) o campo `hasNewClassContent` chega como `"false"` (string): tratar como falso; (b) o limite da justificativa: 200 ou 500 caracteres; (c) o `var_dump` e o `exit` de `StudentService::saveStudentDiary`: trocar por exceção de validação (muda o status e o corpo da resposta de erro)? Sem decisão, o card 13 **preserva** o `var_dump`/`exit` na fachada legada e só o passo 8 do card 13 faz a troca, com a decisão registrada (o épico ligava a decisão aos cards 13, 14, 20, 21, 22 e 23).

## Handoff

### Decisões registradas (perguntas da seção 4)

**2026-12-14 — aprovadas por Igor Gonçalves (coordenador de TI, GitHub `igorgoncalves`), em sessão de execução do R4-CLASSDIARY-26:**

- **Decisão 1 (PR #1220, bloqueio de lançamentos):** integrar **depois** deste épico. O card 26 roda agora **sem depender do 18** (dependência removida). Quando a PR #1220 entrar, os cards 10 e 18 devem ser reescritos **sem** as actions removidas pelo 26 e sem o `ClassFaultsController`; o `write_scope` deles precisa ser revisto por quem os desbloquear.
- **Decisão 4 (CRUD de `ClassFaults`):** **aprovada a remoção** de `ClassFaultsController` e `views/classFaults/**` no card 26. O modelo `app/models/ClassFaults.php` **fica** (a frequência o usa). A issue #1356 (`justification` não-`safe`) sai junto com o CRUD.
- **Decisão 9 (código morto + golden masters):** **aprovada a remoção completa** de `actionSaveFrequencies`, `actionSaveJustifications`, `actionGetDisciplines` (ClassesController) e `actionRenderFrequencyElementDesktop` (DefaultController), **com** os cenários e bugs conhecidos de golden master que as cobrem (frequência e justificativa do "dia inteiro") e os campos de service que só elas usam. Cada linha de snapshot removida é listada no Handoff do 26 e revisada por uma pessoa no diff do PR.
