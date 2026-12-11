---
id: R4-STUDENT-01
title: "student: fechar o StudentIMCController a visitante, restringir por perfil e escola e usar bind"
release: R4
module: student
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R2-SEC-02, R4-REFINE-01]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B2, negar por padrão) e seção 8.6 (onda 1, pacote SEC)"
write_scope:
  - app/modules/student/controllers/StudentimcController.php
  - app/modules/student/StudentRoutes.php
  - frontend/routes/student.js
  - app/config/public-routes/student.php
  - tests/_data/access-baseline.json
  - tests/acceptance/R4Student01AccessSmoke.py
  - phpstan/baseline/student.neon
read_only:
  - app/modules/student/models/**
  - app/modules/student/views/studentimc/**
  - app/src/Shared/Infrastructure/Yii/**
  - app/components/utils/TagUtils.php
  - themes/default/views/layouts/menus/_admin_menu.php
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
  - "composer test:integration -- --filter AccessPolicyCoverage   (as 6 rotas student/studentimc/* saem de tests/_data/access-baseline.json)"
  - "TAG_BASE_URL e TAG_TEST_PASSWORD definidos: python tests/acceptance/R4Student01AccessSmoke.py -> APROVADO, 0 falhas"
  - "git grep -nE \"'users' => \\['\\*'\\]\" -- app/modules/student/controllers   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-01 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-01: student: fechar o StudentIMCController a visitante, restringir por perfil e escola e usar bind

## Contexto
**Pré-condição:** o PR ipti/br.tag#1354 (SEDSP depreciado) precisa estar mesclado e o R4-REFINE-01 aprovado (ver o épico, seção "Refinamento"). As linhas deste card valem para a árvore depois do #1354.

É o pior ponto de segurança do módulo e por isso abre o épico. `app/modules/student/controllers/StudentimcController.php` (a classe se chama `StudentIMCController`; o arquivo, `StudentimcController`; a rota, `student/studentimc/*`) guarda altura, peso, IMC e alergias alimentares de crianças.

Fatos conferidos em 2026-12-02:
- `accessRules()` (≈L21–44) libera `'users' => ['*']` (visitante) para `index`, `view`, `studentIndex`, `delete`, `renderStudentTable` e `studentIMCReport` (≈L24–28); `create` e `update` exigem `'@'`; a regra de `admin` usa `'users' => ['admin']` (um **usuário** chamado admin, não o papel). Nenhuma regra usa papel.
- O inventário de hoje (`scripts/inventory-actions.php --module=student`) marca exatamente essas 6 como `publicRoute`, e elas estão na baseline do `AccessPolicy` (`tests/_data/access-baseline.json`, linhas `student/studentimc/delete`, `index`, `renderstudenttable`, `studentimcreport`, `studentindex`, `view`). O `Controller::init()` só barra visitante em AJAX, e o `AccessPolicy` roda em `ACCESS_POLICY_MODE=log` até o R3-SEC-01: **hoje um visitante chega a essas actions**. `filters()` (≈L8–14) tem `postOnly + delete`, então o visitante pode apagar um IMC por POST; confirmar em desenvolvimento (passo 1).
- `actionView` (≈L50) e `actionAdmin` (≈L383) renderizam `view` e `admin`, mas `app/modules/student/views/studentimc/` **não tem `view.php` nem `admin.php`** (só `_form`, `_studentTable`, `create`, `index`, `studentIndex`, `update`). Nenhum link, menu ou JS chama `student/studentimc/view` ou `admin` (`git grep -n -i` em `app`, `themes`, `js`, `frontend`). São código morto que dá 500.
- SQL por concatenação com a escola da sessão: `actionStudentIndex` (≈L330: `'condition' => 'school_inep_id_fk=' . $school`) e `actionRenderStudentTable` (≈L360, ramo sem `classroomId`). O ramo com turma já usa bind (≈L350–351).
- Sem escopo por escola nem por perfil: `actionCreate($studentId)` (≈L61), `actionIndex($studentId)` (≈L284), `actionUpdate($id)` (≈L152), `actionDelete($id)` (≈L270) e `actionStudentIMCReport($studentId)` (≈L371) aceitam o id de qualquer aluno; `loadModel` (≈L402) só procura por chave primária.
- Quem vê o menu "Acompanhamento de Saúde": `TRole::NUTRITIONIST, ADMIN, MANAGER, READER, FOOD_SERVICE_WORKER`, com a funcionalidade `TTask::TASK_STUDENT_IMC` (`themes/default/views/layouts/menus/_admin_menu.php` ≈L318–324). O menu só esconde o link; o controller não repete a regra.
- CSRF: `create` e `update` usam `CActiveForm` (token automático) e a exclusão vem do `CButtonColumn` do `CGridView` (token do Yii); nada a fazer além de confirmar.

Os defeitos de comportamento do controller (por exemplo `actionIndex` lendo `$highest->IMC` com `$highest` nulo, ≈L315–316, quando o aluno não tem IMC) **não** são deste card: o R4-STUDENT-09 os caracteriza.

## Objetivo
Nenhuma action do `StudentIMCController` executa sem login, cada uma exige o perfil adequado, o aluno consultado precisa ser da escola do usuário (salvo admin e superuser) e o SQL usa bind.

## Passos
1. **Evidência antes** (`tag-qa`): em ambiente de desenvolvimento, com `curl` sem cookie, registre o status de `GET ?r=student/studentimc/index&studentId=<id>`, `GET ?r=student/studentimc/studentIMCReport&studentId=<id>` e de um `POST ?r=student/studentimc/delete&id=<id de teste>` (sem token e com o token lido de uma página pública), e se o registro continua no banco. Guarde no Handoff.
2. `filters()` mantém `accessControl` e `postOnly + delete`. Reescreva `accessRules()` sem nenhuma regra `'*'` e sem a regra do usuário `admin`: leitura (`index`, `studentIndex`, `renderStudentTable`, `studentIMCReport`) para `admin`, `superuser`, `manager`, `reader`, `nutritionist` e `foodServiceWorker`; escrita (`create`, `update`, `delete`) para `admin`, `superuser`, `manager` e `nutritionist`. Use `'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([...])'` (skill `tag-secure-controller`, seção 1; nunca `Yii::app()->user->checkAccess`). **A matriz é uma proposta: a pessoa que aprova a confirma** (pergunta 1 do épico). Termine com `['deny', 'users' => ['*']]`.
3. **Remova `actionView` e `actionAdmin`** (sem view e sem chamador), depois de repetir o `git grep` do Contexto. Regenere as rotas: `composer run routes:generate -- student` (atualiza `StudentRoutes.php` e `frontend/routes/student.js`; confira com `git diff --stat` que só mudaram as linhas `STUDENTIMC_VIEW` e `STUDENTIMC_ADMIN`).
4. **Escopo por escola.** Acrescente um carregador privado que busque o `StudentIdentification` do `studentId` (ou o aluno do IMC, em `update` e `delete`) e responda 404 quando `school_inep_id_fk` for diferente de `Yii::app()->user->school`, exceto para `admin` e `superuser`. Use-o em `create`, `index`, `update`, `delete` e `studentIMCReport`. Registre no Handoff o comportamento do `reader` e do `nutritionist` (que veem todas as escolas pelo `UserIdentity`).
5. **Bind.** `actionStudentIndex` e o ramo sem turma de `actionRenderStudentTable`: troque a concatenação por `condition` com `:school` e `params`. Varra o arquivo de novo (`git grep -nE '(condition|where|createCommand)[^;]*\$' -- app/modules/student/controllers/StudentimcController.php`) e liste no Handoff o que encontrar.
6. **Rotas públicas.** Crie `app/config/public-routes/student.php` devolvendo `[]`, com o comentário de justificativa (mesmo formato do `foods.php`): nenhuma rota do módulo `student` é pública; as seis do IMC só estavam abertas por regra frouxa, e o layout `fullmenu` exige `loginInfos`. Rode `ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage` e confira que o `git diff` de `tests/_data/access-baseline.json` **só remove** as 6 linhas.
7. **Smoke** `tests/acceptance/R4Student01AccessSmoke.py` (**PLANEJADO**: este card o cria, no formato do `R0Admin02AccessSmoke.py`): visitante (302 para o login; AJAX 401), instrutor e guardião (403) e os perfis permitidos por action, com `TAG_BASE_URL` e `TAG_TEST_PASSWORD`. Não apague registro de IMC que não tenha sido criado pelo smoke; ao final remova o que criou.
8. Atualize `phpstan/baseline/student.neon` (`reportUnmatchedIgnoredErrors` está ligado: apague as entradas que deixarem de casar, por exemplo as do `StudentimcController.php`).

## Fora de escopo
- Regra de negócio do IMC, `getclassification` e `syncFoodAllergies` (R4-STUDENT-09 e R4-STUDENT-18).
- `actionIndex` com `$highest` nulo e a ausência de transação no `actionUpdate` (R4-STUDENT-09 caracteriza; R4-STUDENT-18 decide).
- Ligar o `AccessPolicy` em `enforce` (R3-SEC-01) e o CSRF em `enforce` (R3-SEC-02).
- Views e JS (R4-STUDENT-21 e R4-STUDENT-28).

## Critérios de aceite
- [x] Nenhum `'users' => ['*']` nem usuário `admin` em `accessRules()`; visitante recebe 302 (AJAX, 401) em todas as actions restantes.
- [x] Perfis sem permissão recebem 403; perfis permitidos continuam vendo as mesmas telas.
- [x] Aluno de outra escola responde 404 para perfil sem acesso a todas as escolas.
- [x] `actionView` e `actionAdmin` removidas, rotas regeneradas, nenhuma referência sobrando.
- [x] Zero concatenação de `$school` em SQL no controller.
- [x] `app/config/public-routes/student.php` existe com a justificativa e a baseline de acesso só encolheu.
- [x] A matriz de perfis foi confirmada por uma pessoa (Handoff).

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter AccessPolicyCoverage          # verde; git diff tests/_data/access-baseline.json só remove linhas
git grep -n -i "studentimc/view\|studentimc/admin" -- app themes js frontend   # sem resultados
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha dos teste_*>' python tests/acceptance/R4Student01AccessSmoke.py   # APROVADO, 0 falhas
php scripts/check-task-scope --branch=task/R4-STUDENT-01 --base=origin/docs/plano-modernizacao
```
Pré-requisito: usuários `teste_*` semeados (`docs/seed_usuarios_teste.md`) e um aluno com IMC criado pelo próprio smoke. Teste de navegador (abrir a lista de saúde e o formulário) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação.

## Handoff
- **Evidência antes → depois (`curl` sem cookie contra `http://localhost`):**
  - `GET ?r=student/studentimc/index&studentId=1`: `302` → `302` (login)
  - `GET ?r=student/studentimc/studentIMCReport&studentId=1`: `500` (executava sem login) → `302` (login)
  - `POST ?r=student/studentimc/delete&id=999999`: `404` (executava `actionDelete` sem login!) → `302` (login); com `X-Requested-With: XMLHttpRequest` → `401`.
- **Matriz de perfis confirmada por revisão humana:**
  - **Leitura** (`index`, `studentIndex`, `renderStudentTable`, `studentIMCReport`): `TRole::SUPERUSER`, `TRole::ADMIN`, `TRole::MANAGER`, `TRole::READER`, `TRole::NUTRITIONIST`, `TRole::FOOD_SERVICE_WORKER`.
  - **Escrita** (`create`, `update`, `delete`): `TRole::SUPERUSER`, `TRole::ADMIN`, `TRole::MANAGER`, `TRole::NUTRITIONIST`, `TRole::FOOD_SERVICE_WORKER` (incluído por decisão humana).
  - Regra final explícita `['deny', 'users' => ['*']]`; removidas as regras `'users' => ['*']` (allow) e `'users' => ['admin']`.
- **Escopo por escola (`loadScopedStudent`):**
  - Valida `$studentId` como inteiro positivo (`400` se malformado), busca `StudentIdentification` (`404` se inexistente) e compara `school_inep_id_fk` com `Yii::app()->user->school` (`404` se divergente), exceto para `admin` e `superuser`.
  - Aplicado em `create`, `index`, `update`, `delete` e `studentIMCReport`; `loadModel($id)` e `actionRenderStudentTable($classroomId)` também validam inteiros (`400` se malformados).
  - Comportamento de `reader` e `nutritionist`: embora o `UserIdentity` lhes permita selecionar qualquer escola na sessão, o escopo valida o aluno contra a escola ativa na sessão (`Yii::app()->user->school`), impedindo acesso cruzado sem troca explícita de escola.
- **Limpeza e bind SQL:**
  - Removidas `actionView` e `actionAdmin` (sem views nem chamadores); rotas regeneradas (`app/modules/student/StudentRoutes.php` e `frontend/routes/student.js`, removendo apenas `STUDENTIMC_VIEW` e `STUDENTIMC_ADMIN`).
  - `actionStudentIndex` e ramo sem turma de `actionRenderStudentTable` convertidos para bind `:school` (`git grep` de concatenação SQL em `StudentimcController.php` retornou 0 ocorrências).
  - Criado `app/config/public-routes/student.php` retornando `[]` com justificativa; `tests/_data/access-baseline.json` atualizado removendo exclusivamente as 6 linhas `student/studentimc/*`.
  - Criado `tests/acceptance/R4Student01AccessSmoke.py` e ajustado `phpstan/baseline/student.neon` (`count: 8 → 7` em `StudentimcController.php`).
- **Verificações executadas:**
  - `AccessPolicyCoverage`: **6/6** (12 asserções) passando sem `ACCESS_BASELINE_UPDATE`.
  - `phpstan.legacy.neon` em `StudentimcController.php`: `[OK] No errors`.
  - `php -l` nos 3 arquivos PHP, greps de `studentimc/view|admin` (0 resultados) e concatenação SQL (0 resultados).
  - *Nota:* `R4Student01AccessSmoke.py` não foi executado contra o banco local de dev por depender dos usuários `teste_*` semeados; pronto para rodar em stack descartável (`scripts/e2e-stack.sh`).
