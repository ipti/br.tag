---
id: R4-CLASSDIARY-03
title: "SEC: proteger o ClassesController (papéis por action, turma do usuário, SQL com bind e saída escapada)"
release: R4
module: classdiary
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (pacote SEC), seção 6 (B2, negar por padrão) e seção 8.5 (sempre com uma pessoa: segurança e frequência)"
write_scope:
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/classdiary/views/classes/classContents.php
  - app/modules/classdiary/views/classes/validateClassContents.php
  - app/modules/classdiary/views/classes/frequency.php
  - app/modules/classdiary/views/classes/frequencyInstructor.php
  - phpstan/baseline/classdiary.neon
  - tests/acceptance/R4Classdiary03AccessSmoke.py
read_only:
  - app/src/ClassDiary/**
  - app/components/utils/TagUtils.php
  - app/components/auth/TRole.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - themes/default/views/layouts/menus/_superuser_menu.php
  - app/modules/classdiary/services/**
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
  - "TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD=<senha> python tests/acceptance/R4Classdiary03AccessSmoke.py: APROVADO, 0 falhas (matriz de perfis e turma de outra escola)"
  - "git grep -nE \"implode\\(|IN \\(\" -- app/modules/classdiary/controllers/ClassesController.php   (sem resultados)"
  - "php scripts/inventory-actions.php --module=classdiary: ClassesController sem action com SQL cru fora de bind"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-03 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-03: SEC: proteger o ClassesController (papéis por action, turma do usuário, SQL com bind e saída escapada)

## Contexto
`app/modules/classdiary/controllers/ClassesController.php` (1013 linhas, 12 actions) é o diário web de frequência, de conteúdo ministrado e de justificativa para o gestor, o coordenador e o professor. Conferido em 2026-12-02:
- **Acesso por papel inexistente.** `filters()` (≈L35–L41) tem `accessControl`, mas `accessRules()` (≈L48–L80) libera todas as actions a qualquer usuário logado (`'users' => ['@']`, ≈L51–L69). Nenhuma checa papel: o menu mostra "Frequência" e "Aulas Ministradas" para `ADMIN`, `MANAGER`, `INSTRUCTOR` e `READER`, e "Aulas Ministradas" de validação (`validateClassContents`) só para `COORDINATOR` (`themes/default/views/layouts/menus/_admin_menu.php` ≈L122–L145 e ≈L186–L191); o menu do superuser mostra tudo. A feature flag (`$features`) não é aplicada: o bloco que a usaria está comentado em `Controller::beforeAction` (`app/components/Controller.php` ≈L168–L173).
- **Regras sem action.** A lista inclui `'index'` (≈L54), e há regra para `admin` e `delete` (≈L70–L74, com `'users' => ['admin']`, que no Yii é o *nome de usuário*), além de `'postOnly + delete'` em `filters()` (≈L39). O controller **não tem** `actionIndex`, `actionAdmin` nem `actionDelete`: sobra do Gii.
- **Turma de qualquer um.** As actions que recebem a turma por POST (lista no R4-CLASSDIARY-02) não conferem escola, ano nem vínculo do professor.
- **SQL.** Os 15 `createCommand` (`≈L180–L265`, `≈L287–L333`, `≈L378`, `≈L958–L1005`) usam `bindParam`: não há concatenação de entrada. Sobra um padrão frágil: `ClassContents::model()->deleteAll('id IN (' . implode(', ', $contentsToExclude) . ')')` (`saveSchedule`, ≈L579–L581). Os ids vêm do banco (`array_column(..., 'id')`), mas a skill proíbe montar `IN (...)` à mão. `getInstructorFilter` (≈L740–L748) só concatena texto fixo.
- **Saída sem escape nas views** (`app/modules/classdiary/views/classes/`): `$school->inep_id`, `name`, `address`, `edcensoUfFk->name`, `edcensoCityFk->name` em `classContents.php` (≈L42–L50), `validateClassContents.php` (≈L41–L49) e `frequency.php` (≈L35–L43); `<?= $classroom->name ?>` em `classContents.php` (≈L116), `validateClassContents.php` (≈L110), `frequency.php` (≈L83) e `frequencyInstructor.php` (≈L58). Nome de escola, endereço e nome de turma são texto livre cadastrado por administrador.
- **CSRF já resolvido:** `R2-SEC-03`, `R2-SEC-04` e `R2-SEC-06` puseram o token nos formulários e o prefilter do jQuery (`frontend/legacy-bridge/ajax.js`) nos `$.ajax` das telas. Os `<form method="post">` de `classContents.php` (≈L179) e `validateClassContents.php` (≈L173) estão dentro de um `CActiveForm` (`docs/arquitetura/csrf-inventario.md`, seção 1b). Este card só **confere** isso com `CSRF_MODE=enforce` no passo 7.
- **Auditoria já existe:** `logFrequency` (≈L508–L530) e `Log::saveBatchAction` (≈L483–L489) gravam no log. Não mexa.

## Objetivo
Cada action de `ClassesController` exige o papel certo e só age sobre turma da escola e do ano da sessão (e, para o professor, em que ele leciona); o SQL não monta `IN (...)` à mão e as views escapam o que sai.

## Passos
1. **Matriz de papéis.** Obtenha a aprovação da matriz (pergunta 2 do épico). Proposta, que reproduz o menu e trata `READER` como somente leitura:

   | Action | SUPERUSER | ADMIN | MANAGER | COORDINATOR | INSTRUCTOR | READER |
   |---|---|---|---|---|---|---|
   | `frequency`, `classContents`, `getFrequency` | sim | sim | sim | não | sim | sim |
   | `validateClassContents` | sim | não | não | sim | não | não |
   | `getClassContents`, `getMonthsAndDisciplines`, `getDisciplines` (leitura usada pelas três telas) | sim | sim | sim | sim | sim | sim |
   | `saveFrequency`, `saveFrequencies`, `saveJustification`, `saveJustifications`, `saveClassContents` | sim | sim | sim | não | sim | não |

   Codifique com `'users' => ['@']` e `'expression' => 'TagUtils::checkAccess([TRole::...])'` em regras separadas por grupo (a skill exige o `'@'` junto da expressão). Nunca `Yii::app()->user->checkAccess()`.
2. **Limpe as regras.** Tire `'index'` da lista, apague a regra de `admin`/`delete` e o `'postOnly + delete'`; mantenha `['deny', 'users' => ['*']]` no fim. Troque `'SaveFrequencies'` e os ids em minúsculas por um padrão só (o Yii não diferencia caixa em id de action).
3. **Turma do usuário.** No início de cada action que recebe a turma (`getClassContents`, `saveClassContents`, `getFrequency`, `saveFrequencies`, `saveFrequency`, `saveJustifications`, `saveJustification`, `getMonthsAndDisciplines`, `getDisciplines`), chame `$this->service(AuthorizeClassroomAccessService::class)->handle(AuthorizeClassroomAccessInput::fromMixed($valor), $this->userContext())` (peça do R4-CLASSDIARY-02) e traduza `AccessDeniedException` e `NotFoundException` em `CHttpException(403)` e `CHttpException(404)`; `ValidationFailedException` em `CHttpException(400)`. As actions respondem hoje com `echo json_encode(...)` e sem cabeçalho: **não** troque por `renderJson` aqui. As três actions de página (`classContents`, `validateClassContents`, `frequency`) já filtram a lista por escola, ano e vínculo (≈L87–L109, ≈L121–L144, ≈L635–L652): não precisam do guard.
4. **SQL.** Troque o `deleteAll('id IN (...)')` de `saveSchedule` (≈L580) por `deleteAll` com `CDbCriteria::addInCondition('id', $ids)` (lista vazia já é tratada em ≈L579). Reconfirme com `git grep -nE "implode\(|IN \(" -- app/modules/classdiary/controllers/ClassesController.php` (sem resultados). Não reescreva as consultas que já têm `bindParam`.
5. **Saída escapada.** `CHtml::encode(...)` em cada saída de texto cadastrado listada em "Contexto" (as 4 views). Não mude marcação nem classes.
6. **PHPStan legado.** O `reportUnmatchedIgnoredErrors` obriga a atualizar `phpstan/baseline/classdiary.neon` se a contagem de alguma entrada de `ClassesController.php` cair; ajuste só isso.
7. **Verificação.** (a) Smoke por HTTP em `tests/acceptance/R4Classdiary03AccessSmoke.py`, no formato de `R0Admin02AccessSmoke.py` (visitante, `teste_instructor`, `teste_manager`, `teste_coordinator`, `teste_reader`, `teste_admin`, `teste_superuser`): só GET de página, e POST de leitura (`getFrequency`, `getClassContents`, `getMonthsAndDisciplines`) com a turma do seed e com um id de outra escola. Esperado: visitante 302 (AJAX 401); papel fora da matriz 403; turma de outra escola 403; as gravações só no ambiente descartável e desfeitas. (b) `CSRF_MODE=enforce` num ambiente descartável: o POST de `saveFrequency` pelo navegador passa (token pelo prefilter) e sem token dá 400.

## Fora de escopo
- Extrair a regra para `app/src/ClassDiary` e tornar as actions magras (cards SVC, R4-CLASSDIARY-11 e seguintes).
- Bloqueio de lançamento (`DiaryEntryLock`, R4-CLASSDIARY-18).
- Remover `actionSaveFrequencies`, `actionSaveJustifications` e `actionGetDisciplines` (sem chamador no repositório): limpeza final, R4-CLASSDIARY-26.
- JS e CSS das telas.

## Critérios de aceite
- [ ] Toda action existente tem papel explícito nas regras; nenhuma regra cita action inexistente.
- [ ] Papel fora da matriz recebe 403; visitante é redirecionado (AJAX recebe 401); turma de outra escola ou ano recebe 403 e nada é gravado.
- [ ] Zero `implode(` e zero `IN (` montados à mão no controller.
- [ ] As quatro views escapam nome de escola, endereço, cidade, UF e nome de turma.
- [ ] O Handoff registra a matriz final aprovada e o resultado do smoke com `CSRF_MODE=enforce`.

## Como verificar
```bash
composer lint && composer analyse
git grep -nE "implode\(|IN \(" -- app/modules/classdiary/controllers/ClassesController.php   # esperado: sem resultados
php scripts/inventory-actions.php --module=classdiary                                      # esperado: ClassesController sem SQL cru dinâmico
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha dos usuários teste_*>' python tests/acceptance/R4Classdiary03AccessSmoke.py
# esperado: APROVADO, 0 falhas
```
Pré-requisito: usuários `teste_*` semeados (`docs/seed_usuarios_teste.md`) e o seed do E2E (`scripts/e2e-seed.sh`). Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
