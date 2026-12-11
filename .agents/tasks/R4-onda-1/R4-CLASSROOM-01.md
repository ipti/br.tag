---
id: R4-CLASSROOM-01
title: "classroom (SEC-1): fechar o acesso por papel, o SQL do loadModel e a leitura de turma de outra escola"
release: R4
module: classroom
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R0-SQL-08, R2-SEC-01, R2-SEC-02, R4-REFINE-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 1, pacote SEC)"
write_scope:
  - app/modules/classroom/controllers/DefaultController.php
  - app/modules/classroom/ClassroomRoutes.php
  - frontend/routes/classroom.js
  - phpstan/baseline/classroom.neon
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/acceptance/R4ClassroomAccessSmoke.py
read_only:
  - app/components/utils/TagUtils.php
  - app/components/Controller.php
  - app/components/auth/TRole.php
  - app/components/auth/RbacSeeder.php
  - scripts/lib/Inventory/AccessRuleEvaluator.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - docs/seed_usuarios_teste.md
  - app/models/Classroom.php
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
  - "php scripts/inventory-actions.php --module=classroom: 18 actions (ou 16, se a pergunta 4 do épico remover view e admin), withoutAccessControl 0"
  - "python tests/acceptance/R4ClassroomAccessSmoke.py: visitante 302, perfil sem papel 403, id malicioso 400, turma de outra escola 404, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R4-CLASSROOM-01 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSROOM-01: classroom (SEC-1): fechar o acesso por papel, o SQL do loadModel e a leitura de turma de outra escola

## Contexto
**Pré-condição:** o PR ipti/br.tag#1354 (SEDSP depreciado) precisa estar mesclado e o R4-REFINE-01 aprovado (ver o épico, seção "Refinamento"). As linhas deste card valem para a árvore depois do #1354.

Primeiro card do pacote SEC do [R4-CLASSROOM](R4-CLASSROOM.md). O módulo tem **um controller** (`app/modules/classroom/controllers/DefaultController.php`, 896 linhas, 18 actions, na árvore sem a integração com o SEDSP, depreciada no PR #1354) e todo o acesso é decidido nele. Os quatro cards SEC (01 a 04) editam esse arquivo em série; este fecha a base que os outros reutilizam.

**O que já está fechado (não repetir):**
- `filters()` devolve `accessControl` (≈L9–14) e o fim de `accessRules()` tem o `deny` (≈L51–54). O inventário (`php scripts/inventory-actions.php --module=classroom`, conferido na árvore pós-#1354) dá `withoutAccessControl: 0` e `publicRoutes: 0`: nenhuma action está aberta a visitante e nada do módulo precisa de `app/config/public-routes/`. A `AccessPolicy` (R2-SEC-02) já separa visitante de logado; falta a autorização **por papel e por escola**.
- O R0-SQL-08 trocou a condição de `actionBatchupdatEnrollment` (`ctype_digit` + `:classroom_fk`, ≈L355 e ≈L380) e o `NOT IN` de `actionUpdateComplementaryActivity` (≈L172–173).

**O que continua aberto, conferido hoje:**
- **Qualquer usuário logado alcança tudo.** A regra `'users' => ['@']` (≈L19–45) libera as 18 actions, inclusive criar, alterar e excluir turma, para instrutor, responsável e nutricionista. O menu só mostra "Turmas" a `ADMIN`, `MANAGER` e `READER` (`themes/default/views/layouts/menus/_admin_menu.php` ≈L41–45, tarefa `TASK_CLASSROOM_MANAGE`), e o `RbacSeeder.php` concede a tarefa a `MANAGER` (≈L274) e a `COORDINATOR` (≈L296); nenhum controller consulta isso. As funcionalidades `FEAT_CLASSROOM_*` (`app/components/auth/TFeature.php` ≈L22–29) também não são lidas por ninguém no módulo.
- **Nomes de action que não existem** na regra: `getcomplementaryactivitytype` (≈L30), `move` (≈L34), `updateDisciplines` (≈L37) e `getCalendars` (≈L41). O mapa de nomes mistura caixa (`updateDailyOrder`, `GetGradesRulesClassroom`); o Yii compara em minúsculas.
- **`loadModel` concatena o id no SQL** (≈L761 `'classroom_id_fk = ' . $classroom` e ≈L765 `'classroom_fk = ' . $classroom`). O R0-SQL-08 varreu o arquivo com um padrão que só olhava `condition`/`createCommand`, e estes dois `findAll('...' . $x)` ficaram de fora. Alcance: `actionUpdate` (≈L497) e `actionDelete` (≈L680) chamam `loadModel($id, $this->modelTeachingData)` com o `$id` da URL; o `findByPk($id)` anterior (≈L738) compara `12 OR 1=1` como `12` e passa. **Mesma falha do R0-SQL-08, em outro ponto.** (A ramificação de `modelStudentEnrollment` não tem chamador.)
- **`loadModel` sem checagem de escola nem de nulo:** `Classroom::model()->findByPk($id)` (≈L738) devolve turma de qualquer escola; com id inexistente, `$return->complementary_activity_type_1` (≈L740) derruba a action antes do 404 de ≈L769–771. Só `search()` (`app/models/Classroom.php` ≈L377–393, escola em ≈L386 e ano em ≈L393) filtra por escola e ano da sessão, e só a listagem passa por ele.
- **Consultas do formulário sem validação:** `actionGetGradesRulesClassroom` lê `classroom_id` do POST (≈L77) e devolve as regras de avaliação de qualquer turma; `actionGetAssistanceType` busca a `SchoolStructure` pela escola enviada no POST (≈L117–118); `actionUpdateDisciplinesAndCalendars` usa `bindParam($_POST['id'])` (≈L812 e ≈L818), que já é parametrizado, mas um `id` em array derruba a action.
- **`actionView` e `actionAdmin` não têm view** (`app/modules/classroom/views/default/` só traz `batchupdate*`, `create`, `index`, `update` e `_form`; não há override em `themes/default/views/`). Nenhuma tela as chama (grep em `app`, `themes`, `js`, `frontend`): hoje respondem 500. A regra de `admin` (≈L46–50) usa `'users' => ['admin']`, que compara o **nome de usuário** `admin`.

Papéis e usuários de teste: `docs/seed_usuarios_teste.md` (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_coordinator`, `teste_instructor`, `teste_reader`, `teste_guardian`...). `manager`, `coordinator` e `instructor` ficam presos a **uma** escola (`users_school`), o que permite o teste de turma de outra escola.

**Coordenação com o R4-API-02:** o [R4-API-02](R4-API-02.md) declara `tests/Integration/Classroom/**` e `tests/Unit/Classroom/**` no `write_scope`, mais largo do que os arquivos que ele cria. Os arquivos deste card são distintos dos dele (estão listados um a um no `write_scope`); se os dois PRs estiverem abertos ao mesmo tempo, o segundo a mergear rebasa no primeiro. A pergunta 5 do épico propõe estreitar o escopo do R4-API-02.

## Objetivo
Cada action do grupo de leitura exige o papel decidido, `loadModel` não concatena SQL e só devolve turma da escola da sessão, e as consultas do formulário validam o que recebem.

## Passos
1. **Matriz de partida (antes de mexer).** Crie `tests/acceptance/R4ClassroomAccessSmoke.py` no formato do `tests/acceptance/R0Admin02AccessSmoke.py` (usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`). Rode-a contra o código atual e guarde no Handoff a resposta de cada perfil nas 9 actions do grupo: `index`, `view`, `admin`, `getGradesRulesClassroom`, `getAssistanceType`, `updateAssistanceTypeDependencies`, `updateComplementaryActivity`, `updateTime` e `updateDisciplinesAndCalendars`. O script só envia POST com corpo mínimo e **nunca** chama actions de gravação com perfil autorizado.
2. **Mapa de papéis** (proposta, a confirmar na pergunta 1 do épico; para afrouxar, mude só as duas listas): `LEITURA = [SUPERUSER, ADMIN, MANAGER, COORDINATOR, READER]` e `ESCRITA = [SUPERUSER, ADMIN, MANAGER, COORDINATOR]`. Reescreva `accessRules()` com uma regra `allow` por grupo (`'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como no card R0-SYSADMIN-01), terminando no `deny`. Neste card entram na regra de leitura as 9 actions acima; as demais ações ficam, por enquanto, na lista de escrita (os cards 02 a 04 as ajustam). **Não** use `Yii::app()->user->checkAccess()` nem o nome de usuário.
3. **Limpe os nomes mortos** (os quatro de ≈L30, L34, L37 e L41) e, se a pergunta 4 confirmar, remova `actionView` e `actionAdmin` com a regra do usuário `admin`; regere as rotas: `composer run routes:generate -- classroom` (atualiza `ClassroomRoutes.php` e `frontend/routes/classroom.js`; não edite os dois à mão).
4. **`loadModel` seguro:**
   - valide `$id` com `ctype_digit((string) $id)` antes de qualquer consulta (400, como no R0-SQL-08);
   - troque as duas concatenações por `findAllByAttributes(['classroom_id_fk' => (int) $id])` e `findAllByAttributes(['classroom_fk' => (int) $id])`;
   - `findByPk` nulo vira 404 **antes** de ler `complementary_activity_type_1`;
   - turma cuja `school_inep_fk` difere de `Yii::app()->user->school` vira 404 (não revela que existe). Extraia isso num método privado reutilizável (`loadClassroomOfSession($id)`) e **não** crie classe em `app/src` neste card: a política de escola vira `Domain` no R4-CLASSROOM-10.
5. **Consultas do formulário:** `getGradesRulesClassroom` aceita `classroom_id` vazio (turma nova) ou de turma da escola da sessão (senão 404); `getAssistanceType` usa a escola da sessão e ignora a do POST; `updateDisciplinesAndCalendars` exige `id` inteiro (400). Não mude o formato das respostas.
6. **Teste** `ClassroomAccessRulesTest` (integração, sem HTTP): carrega `DefaultController::accessRules()` e confere (a) o `deny` final, (b) que todo nome de action da regra existe no controller, (c) que as ações de leitura e de escrita estão nos grupos propostos, (d) que `loadModel` não tem concatenação (grep no arquivo, como o `AccessPolicyCoverageTest` lê código). Reaproveite o `AccessRuleEvaluator` de `scripts/lib/Inventory/`.
7. **Baseline do PHPStan:** rode `composer analyse`; apague de `phpstan/baseline/classroom.neon` só as entradas que deixaram de existir (o arquivo falha com `reportUnmatchedIgnoredErrors`).

## Fora de escopo
- Create, update, delete e lotes (cards 02, 03 e 04), inclusive o papel exigido por eles.
- Regra de negócio, formato das respostas e views.
- Mover as checagens para `app/src/Classroom` (R4-CLASSROOM-10 em diante).
- Corrigir `updateTime` com `SchoolConfiguration` nula (≈L788–801): anote como defeito, não corrija aqui.
- A janela de ligar o `enforce` da `AccessPolicy` (R3-SEC-01).

## Critérios de aceite
- [x] Nenhuma action do módulo responde a perfil fora do mapa; visitante continua em 302 e perfil sem papel em 403 (a matriz do passo 1 está no Handoff, antes e depois).
- [x] `git grep -nE "'classroom_(id_)?fk = ' \." -- app/modules/classroom` não retorna nada.
- [x] `id=<turma> OR 1=1` e `id=<turma> AND SLEEP(3)` em `update` respondem 400 em menos de 3 s.
- [x] Turma de outra escola e id inexistente respondem 404 em `update` (e `loadModel` não derruba a action).
- [x] Os quatro nomes sem action saíram de `accessRules()`.
- [x] A pessoa responsável confirmou o mapa de papéis (registrado no Handoff).

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter ClassroomAccessRules      # esperado: verde
php scripts/inventory-actions.php --module=classroom            # esperado: withoutAccessControl 0, publicRoutes 0
git grep -nE "'classroom_(id_)?fk = ' \." -- app/modules/classroom   # esperado: sem resultados

T=<id de turma da escola do teste>; O=<id de turma de outra escola>
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_manager>" "http://localhost/?r=classroom/default/update&id=$O"    # esperado: 404
time curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_manager>" -G "http://localhost/" --data-urlencode "r=classroom/default/update" --data-urlencode "id=$T AND SLEEP(3)"   # esperado: 400, < 3 s
```
O smoke (`TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R4ClassroomAccessSmoke.py`) deve terminar em `APROVADO, 0 falhas`. Não rode o ramo de gravação (POST) de `update`. Teste de navegador segue `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação); aqui basta o smoke HTTP.

## Handoff
- **Feito:** `accessRules()` com duas regras `allow` (`'@'` + `TagUtils::checkAccess`) e `deny` final; `loadModel` com `ctype_digit` (400), `findAllByAttributes` e `loadClassroomOfSession` (404 para turma inexistente ou de outra escola, antes de ler propriedade); `getGradesRulesClassroom`, `getAssistanceType` e `updateDisciplinesAndCalendars` validam a entrada; `actionView` e `actionAdmin` removidas; rotas regeradas; baseline do PHPStan só diminuiu. Testes: `ClassroomAccessRulesTest` (13 testes) e o smoke `R4ClassroomAccessSmoke.py`.
- **Decisões (confirmadas pela pessoa responsável em 2026-12-11):** LEITURA = SUPERUSER, ADMIN, MANAGER, COORDINATOR, READER; ESCRITA = SUPERUSER, ADMIN, MANAGER, COORDINATOR; remover `actionView` e `actionAdmin` (16 actions). Escolhas do refatorador: `switch` no lugar do `if/elseif` em `loadModel` (mantém a comparação frouxa; evita falso positivo do regex do teste) e o 400 também dentro de `loadClassroomOfSession` (entrada malformada em `getGradesRulesClassroom` agora responde 400, não lista vazia).
- **Gates:**

| Comando | Resultado |
|---|---|
| `phpunit --testsuite Integration --filter ClassroomAccessRules` | verde, 13 testes (antes da mudança: 10 falhas) |
| `inventory-actions --module=classroom` | 16 actions, `withoutAccessControl` 0, `publicRoutes` 0 |
| `git grep` das concatenações `'classroom_(id_)?fk = ' .` | vazio |
| PHPStan legacy (`phpstan.legacy.neon`) | OK após `--fix` do baseline (6 contagens reduzidas, nenhuma entrada nova) |
| Smoke na stack descartável, linha de base (controller original) | REPROVADO, 81 falhas |
| Smoke, depois da mudança, 2 rodadas | APROVADO, 0 falhas, resultados iguais |
| Auditor de segurança (`tag-security-auditor`) | 0 achados Crítico/Alto no escopo do card |
| Guardião | APROVADO COM RESSALVAS (nada alto nem médio) |

- **Matriz antes → depois (HTTP, stack descartável):** visitante 302 em todas as 16 actions (igual). Leitura: superuser/admin/manager/coordinator/reader 200 → 200; instructor/guardian/nutritionist/foodserviceworker 200 → 403. Escrita com perfil sem papel (reader e os 4 acima): `create` 200 → 403; `update`, `delete`, `batch*` 500 → 403; `updateDailyOrder`/`changeEnrollments` 200 → 403. `view&id=1` 500 → 404; `admin` 403 → 404. Manager: `update` com id inexistente 500 → 404; `id=9001 OR 1=1` 200 → 400; `id=9001 AND SLEEP(3)` 200 em 3,25 s → 400 em menos de 3 s; turma de outra escola 200 → 404; `getGradesRulesClassroom` de outra escola 200 → 404; `updateDisciplinesAndCalendars` com `1 OR 1=1` 200 → 400.
- **Não verificado:** `composer lint` e `analyse:src` (dependem do docker de desenvolvimento; o php-cs-fixer local no Windows acusa diferença de fim de linha, inconclusivo; a CI confere); `check-task-scope` (rodado pela CI); o ramo de gravação com perfil autorizado; `ACCESS_POLICY_MODE`/`CSRF_MODE` estão em `log` na stack, então a prova de CSRF não vale para `enforce`.
- **Pendências para os cards 02 a 04 (provadas pelo auditor, NÃO corrigidas aqui, fora do `write_scope`):**
  - P1 (Crítico): `batchupdatEnrollment`, `batchupdate`, `batchUpdateTransport` e `batchUpdateTotal` usam o `$_POST` inteiro como lista de matrículas sem checar turma nem escola: manager da escola 1 alterou matrícula da escola 2.
  - P2 (Crítico): `updateDailyOrder` e `changeEnrollments` aceitam `list[]` de matrícula de outra escola, alteram `daily_order` e devolvem o nome do aluno.
  - P3 (Crítico): `actionUpdate` e `actionCreate` fazem mass assignment de `school_inep_fk`: manager moveu a turma 9001 para outra escola.
  - P4 (Alto, XSS armazenado): `Classroom[name]` é gravado cru e impresso sem escape em `_form.php` (≈L669, L936, L985) e em `batchupdate*.php` (≈L36–L46).
  - P5 (Médio, só por leitura de código): `actionUpdate` apaga `teachingData` (≈L514–L516) antes do `validate()`.
  - P6 (Baixo): `updateTime` com `SchoolConfiguration` nula (já anotado no card).
  - Sugestão: considerar antecipar P1 e P3 antes de ligar o `enforce` (R3-SEC-01).
- **Pontos para a pessoa que revisa:** `loadClassroomOfSession` filtra só por escola, não por `school_year` (o card só pede escola; fica para o R4-CLASSROOM-10). `admin` e `superuser` só alcançam turmas da escola ativa da sessão (comportamento do card). Seed do E2E sem segunda escola: o smoke aceita `PULADO` sem `TAG_OTHER_SCHOOL_CLASSROOM_ID`; na validação, a escola 29999902 e a turma 9002 foram criadas só no banco descartável.
- **Riscos:** quem hoje usa instrutor, responsável ou nutricionista nas telas de turma passa a receber 403 (era acesso indevido, mas é mudança visível). Rollback: reverter o commit; nenhuma migration.
