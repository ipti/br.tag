---
id: R5-TIMESHEET-02
title: "timesheet (SEC-1): fechar o acesso por papel, as actions sem dono e o POST das escritas"
release: R5
module: timesheet
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/timesheet/controllers/TimesheetController.php
  - app/modules/timesheet/TimesheetRoutes.php
  - frontend/routes/timesheet.js
  - phpstan/baseline/timesheet.neon
  - tests/Integration/Timesheet/Security/TimesheetAccessRulesTest.php
  - tests/acceptance/R5TimesheetAccessSmoke.py
read_only:
  - app/components/Controller.php
  - app/components/utils/TagUtils.php
  - app/components/auth/TRole.php
  - app/models/Schedule.php
  - app/models/Classroom.php
  - app/components/auth/RbacSeeder.php
  - scripts/lib/Inventory/AccessRuleEvaluator.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - app/config/public-routes/**
  - app/modules/timesheet/views/timesheet/index.php
  - app/modules/timesheet/resources/common/js/**
  - tests/acceptance/R0Admin02AccessSmoke.py
  - docs/seed_usuarios_teste.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter TimesheetAccessRules"
  - "php scripts/inventory-actions.php --module=timesheet   (15 actions depois de tirar saveSubstituteInstructorDay do roteamento, withoutAccessControl 0, publicRoutes 0)"
  - "python tests/acceptance/R5TimesheetAccessSmoke.py   (visitante 302 ou 401, perfil sem papel 403, leitor sem escrita 403, 0 falhas)"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-02 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-02: timesheet (SEC-1): fechar o acesso por papel, as actions sem dono e o POST das escritas

## Contexto
Primeiro card do pacote SEC do [R5-TIMESHEET](R5-TIMESHEET.md). O módulo tem **um controller** (`app/modules/timesheet/controllers/TimesheetController.php`, 1143 linhas, 16 actions; `php scripts/inventory-actions.php --module=timesheet`, 2026-12-15) e os três cards SEC (02 a 04) editam esse arquivo em série.

**A premissa do épico estava errada, e é a descoberta mais séria do módulo.** O épico diz que `removeSchedule`, `addSchedule`, `substituteInstructor` e `getInstructors` "seriam recusadas pelo `deny` final". Lendo o `accessRules()` (≈L21–63): a **primeira regra** é `allow` com `'actions' => []` e `'users' => ['*']`. No Yii 1.1, `CAccessRule::isActionMatched` trata lista vazia como **todas as actions**; logo as 16 actions são liberadas a **qualquer pessoa, visitante inclusive**, e o `deny` do fim nunca é alcançado (a terceira regra, `admin`, também tem `actions => []`). O inventário (`access: restricted` para as quatro) não pega isso porque o `AccessRuleEvaluator` (≈L116) lê `[]` como "nenhuma action". O que sobra de proteção:
- a `AccessPolicy` (R2-SEC-02) em `Controller::runActionWithFilters`, hoje `ACCESS_POLICY_MODE=log` (`docker-compose.yml`, `.env.example`): **só registra** o visitante fora da lista pública; não bloqueia;
- o `Controller::init()` devolve 401 a visitante **só em requisição AJAX**.
**Conferir em ambiente descartável** (curl sem sessão, POST em `generateTimesheet`) antes de afirmar; se o enforce já estiver ligado onde o card rodar, a leitura é a mesma para qualquer usuário logado: **nenhum controle por papel**, um instrutor, responsável ou nutricionista gera, troca e apaga o quadro de qualquer turma.

**O que mais continua aberto (conferido no código):**
- **Nomes sem action** na regra (≈L33–36): `GetInstructorDisciplines`, `addInstructors`, `loadUnavailability`, `addinstructorsdisciplines` e `ChangeInstructor`. Em sentido contrário, `removeSchedule`, `addSchedule`, `substituteInstructor` e `getInstructors` não estão na lista (hoje sem efeito, pela regra de `actions => []`; passam a ser recusadas quando a regra for reescrita, por isso a lista tem de ser completa).
- **`actionSaveSubstituteInstructorDay($instructorId, $scheduleId)` (≈L773) é uma action roteável**: o Yii preenche os parâmetros pela query string, então `?r=timesheet/timesheet/saveSubstituteInstructorDay&instructorId=..&scheduleId=..` grava o professor substituto por **GET**, sem `postOnly`, sem transação e sem token. Só a `actionAddSubstituteInstructorDay` (≈L747, por `self::`) deveria chamá-la; ela existe em `TimesheetRoutes.php` e `frontend/routes/timesheet.js`.
- **`filters()`** só tem `postOnly + delete` (≈L13), e **não existe** action `delete`. As oito escritas (`generateTimesheet`, `changeSchedules`, `changeUnavailableSchedule`, `removeSchedule`, `addSchedule`, `addSubstituteInstructorDay`, `deleteSubstituteInstructorDay`, mais `fixBuggedUnavailableDaysFor2024`) aceitam GET. Todos os `$.ajax` das telas (`timesheet.js` ≈L5, L53, L332, L395, L452, L528; `substituteInstructors.js`) já usam `type: "POST"`.
- **`actionFixBuggedUnavailableDaysFor2024` (≈L1105):** correção pontual de 2024, **sem chamador** (views, JS, menus), alcançável por GET, percorre as turmas de 2024 de **todas** as escolas da instância, faz `Schedule::model()->updateAll` e termina em `var_dump('Fim de código')`. A condição (≈L1126) está invertida (`start_date >= data && end_date <= data`), então só casa eventos de um dia exato: é provável que nunca tenha feito o que o comentário diz.
- **`actionInstructors` (≈L69)** renderiza a view `instructors`, que **não existe** (`views/timesheet/` só tem `index.php` e `substituteInstructor.php`): responde 500. Nenhuma tela a liga; `resources/common/js/instructors.js` não é registrado em lugar nenhum.
- **CSRF:** `index.php` tem o campo oculto do token em cinco `<form>` (≈L148, L212, L247, L272, L309), mas os cinco são markup morto do antigo cadastro de professores (o `action` de ≈L147 aponta para `timesheet/addInstructorsDisciplines`, que não existe); os POST reais saem do `$.ajax` e dependem do mecanismo global de CSRF dos cards R2-SEC-03/04/06. **Confirme** no smoke que `timesheet.js` e `substituteInstructors.js` enviam o token.

**Papéis do menu:** o item "Quadro de Horário" (`_admin_menu.php` ≈L92–97) aparece a `ADMIN`, `MANAGER` e `READER` com `TTask::TASK_CURRICULUM_ACCESS`; o `RbacSeeder` concede essa tarefa também a outros papéis (≈L277–307). Nenhum controller consulta isso. Usuários de teste: `docs/seed_usuarios_teste.md`.

## Objetivo
Toda action do quadro exige o papel decidido (e visitante é barrado), nenhuma escrita aceita GET, a action roteável do substituto deixa de existir como rota e as ações órfãs ou de correção pontual ficam fechadas.

## Passos
1. **Matriz de partida (antes de mexer).** Crie `tests/acceptance/R5TimesheetAccessSmoke.py` no formato do `tests/acceptance/R0Admin02AccessSmoke.py` (usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`). Rode-a contra o código atual e guarde no Handoff a resposta de cada perfil, **inclusive visitante sem sessão**, nas 16 actions. O script só envia POST com corpo vazio ou inválido às escritas (quebram com 500 sem gravar) e **nunca** chama a escrita com perfil autorizado e dados válidos. Isso prova (ou desmente) a leitura do `actions => []`.
2. **Mapa de papéis** (proposta; a confirmar na pergunta 2 do épico; para afrouxar, mude só as duas listas): `LEITURA = [SUPERUSER, ADMIN, MANAGER, COORDINATOR, READER]` (`index`, `getTimesheet`, `substituteInstructor`, `getFrequency`, `getDisciplines`, `getInstructors`) e `ESCRITA = [SUPERUSER, ADMIN, MANAGER, COORDINATOR]` (`generateTimesheet`, `changeSchedules`, `changeUnavailableSchedule`, `removeSchedule`, `addSchedule`, `addSubstituteInstructorDay`, `deleteSubstituteInstructorDay`). Reescreva `accessRules()` com **uma regra `allow` por grupo** (`'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como no R0-SYSADMIN-01), **sem nenhuma regra com `actions => []`** e terminando no `deny`. **Não** use `Yii::app()->user->checkAccess()` nem o nome de usuário `admin`. `getDisciplines` tem um ramo para o papel `instructor` (≈L1001); se a pergunta 2 liberar o instrutor para ler, inclua `INSTRUCTOR` só em `getDisciplines`, `getInstructors`, `getFrequency` e `getTimesheet`.
3. **Limpe os cinco nomes sem action** da regra. A action `instructors` (500) fica como está, sob a regra de leitura, até a pergunta 4 do épico (sem decisão, não a remova).
4. **Tire `saveSubstituteInstructorDay` do roteamento:** transforme em método `private function saveSubstituteInstructorDay($instructorId, $scheduleId)` (mesmo corpo, **sem** mudar o comportamento) e troque a chamada `self::actionSaveSubstituteInstructorDay(...)` em `actionAddSubstituteInstructorDay`. Regere as rotas: `composer run routes:generate -- timesheet` (atualiza `TimesheetRoutes.php` e `frontend/routes/timesheet.js`; não edite os dois à mão). O `GM-4` (card 08) caracteriza o corpo dessa função pela `actionAddSubstituteInstructorDay`.
5. **`postOnly`** nas oito escritas (conferindo no código o `type:` de cada `$.ajax`) e também em `getFrequency`, `getDisciplines`, `getInstructors` e `getTimesheet` (as telas só as chamam por POST; `getTimesheet` ainda aceita `$classroomId` por parâmetro porque o `generateTimesheet` a chama internamente: mantenha). Troque `'postOnly + delete'` por `'postOnly + ...'` com a lista.
6. **`fixBuggedUnavailableDaysFor2024`:** sem decisão (pergunta 3 do épico), restrinja a `SUPERUSER` e a POST e **não** mexa no corpo (o `var_dump` e a condição invertida ficam; registre como defeito). Com decisão de remover, apague a action e regere as rotas.
7. **Teste** `TimesheetAccessRulesTest` (integração, sem HTTP): carrega `TimesheetController::accessRules()` e confere (a) o `deny` final, (b) **nenhuma regra com `actions` vazio** (cite o `CAccessRule` real do Yii na verificação; **não** reaproveite o `AccessRuleEvaluator` do inventário, que lê `[]` ao contrário), (c) todo nome da regra existe como action, (d) todas as actions públicas do controller estão em algum grupo, (e) nenhuma action pública declara parâmetros obrigatórios (reflexão), (f) as oito escritas estão no `postOnly`.
8. **Baseline do PHPStan:** rode `composer analyse`; apague de `phpstan/baseline/timesheet.neon` só as entradas que deixaram de existir.
9. Rode o smoke de novo e guarde a matriz "depois" no Handoff. A pessoa responsável confirma o mapa de papéis.

## Fora de escopo
- Escola e ano das turmas postadas (card 03) e as consultas de leitura (card 04).
- Regra de negócio, formato das respostas e views (as views são dos cards de JS e CSS).
- Corrigir o `AccessRuleEvaluator` do inventário (`scripts/lib/Inventory/**`, fora do escopo): registre uma issue.
- A janela de ligar o `enforce` da `AccessPolicy` (R3-SEC-01).

## Critérios de aceite
- [ ] Nenhuma regra do `accessRules()` tem `actions` vazio; todo nome da regra existe como action e toda action está em um grupo.
- [ ] Visitante recebe 302 (ou 401 em AJAX), perfil fora do mapa 403 e leitor não escreve (matriz antes e depois no Handoff).
- [ ] `saveSubstituteInstructorDay` não responde mais por GET nem por POST direto (a rota saiu de `TimesheetRoutes.php`); o fluxo de adicionar substituto continua gravando.
- [ ] Nenhuma escrita aceita GET.
- [ ] `fixBuggedUnavailableDaysFor2024` só responde ao `SUPERUSER` por POST (ou foi removida com aprovação).
- [ ] A pessoa responsável confirmou o mapa de papéis (registrado no Handoff).

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter TimesheetAccessRules      # esperado: verde
php scripts/inventory-actions.php --module=timesheet             # esperado: withoutAccessControl 0, publicRoutes 0
python tests/acceptance/R5TimesheetAccessSmoke.py                # esperado: 0 falhas (contra ambiente descartável)
curl -s -o /dev/null -w "%{http_code}\n" "http://localhost/?r=timesheet/timesheet/saveSubstituteInstructorDay&instructorId=1&scheduleId=1"   # esperado: 404 (sem sessão e com sessão)
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
