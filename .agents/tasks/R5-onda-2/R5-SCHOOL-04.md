---
id: R5-SCHOOL-04
title: "school (SEC-4): salas da escola (criar, atualizar, excluir) só na escola do usuário, exclusão por POST e CSRF no modal"
release: R5
module: school
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-03]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/school/controllers/SchoolController.php
  - app/modules/school/views/school/_roomForm.php
  - app/modules/school/views/school/_form.php
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
  - tests/Integration/School/Security/SchoolViewContractTest.php
  - tests/acceptance/R5SchoolAccessSmoke.py
  - phpstan/baseline/school.neon
read_only:
  - app/models/SchoolRoom.php
  - tests/_data/schema.sql
  - app/src/School/Domain/SchoolAccessPolicy.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter 'SchoolAccessRules|SchoolViewContract'"
  - "python tests/acceptance/R5SchoolAccessSmoke.py (grupo room): GET em deleteRoom 400; perfil sem papel 403; sala de escola de outro usuário 404; POST com school_inep_fk de outra escola 403; 0 falhas"
  - "git grep -n 'SchoolRoom::model()->findByPk' -- app/modules/school/controllers/SchoolController.php: toda busca de sala passa pelo carregador com escola"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-04 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-04: school (SEC-4): salas da escola (criar, atualizar, excluir) só na escola do usuário, exclusão por POST e CSRF no modal

## Contexto
**Pré-condição:** o R5-REFINE-01 foi aprovado por uma pessoa (a quebra do épico). As linhas valem para a árvore de 2026-12-15 (`SchoolController.php` com 693 linhas e 19 actions); confira com `php scripts/inventory-actions.php --module=school` antes de começar e registre no Handoff o que mudou.

Quarto card SEC do [R5-SCHOOL](R5-SCHOOL.md): as três actions de sala, `actionCreateRoom` (L592–618), `actionUpdateRoom` (L624–650) e `actionDeleteRoom` (L656–680). Depende do R5-SCHOOL-03 (mesmo controller e `_form.php`).

**O que há hoje, conferido no código:**
- **Sem escola do usuário nas três.** `createRoom` aceita `$_GET['school_id']` (L596–598) e o POST (`SchoolRoom[school_inep_fk]`, L601, campo `hiddenField` em `_roomForm.php`): dá para criar sala **em qualquer escola**. `updateRoom` e `deleteRoom` fazem `SchoolRoom::model()->findByPk($id)` sem conferir a escola da sala (um gerente edita e apaga sala de outra escola); `updateRoom` ainda aceita trocar `school_inep_fk` pelo POST (`attributes =`, L633), movendo a sala.
- **`deleteRoom` por GET.** Não há `postOnly`; o botão da lista (`CButtonColumn` de `_form.php` ≈L4481–4485, URL `school/school/deleteRoom`) usa o POST do `CGridView` (`ajaxUpdate => false`), mas qualquer `<img>` externo exclui. A action responde `redirect` (HTML) ou JSON `{status, message}` conforme `isAjaxRequest`; a chamada da grade (AJAX do `CButtonColumn`) cai no ramo JSON.
- **Modal por AJAX** (`_form.php` L4607–4653, `<script>` inline): abre o modal com `$('#room-modal-container').load(url)` por GET em `createRoom`/`updateRoom` (que respondem o parcial `_roomForm`) e envia o formulário com `$.ajax` `POST` + `form.serialize()`. O `CActiveForm` do parcial inclui `YII_CSRF_TOKEN`, então o POST já leva o token; **confirme** com o formulário real (R2-SEC-03/06).
- **Erro bruto no banco:** `school_room` tem `UNIQUE (school_inep_fk, number)` (`3.8.0.sql`); número repetido na mesma escola dá `CDbException` no `save()` (o model não valida unicidade) e a resposta é 500. É comportamento a **preservar e registrar** (issue), não a corrigir aqui (exigiria validação em `app/models/SchoolRoom.php`, arquivo com dono; ver pergunta 8 do épico).

Papéis (`TRole`, `docs/seed_usuarios_teste.md`): `teste_superuser`, `teste_admin`, `teste_manager`, `teste_coordinator`, `teste_instructor`, `teste_reader`, `teste_guardian`. `manager`, `coordinator` e `instructor` ficam presos a escolas de `users_school` (a sessão guarda as escolas como `SchoolRef`, lidas por `Yii::app()->user->schoolRefs()`), o que permite o teste de **escola de outro usuário**.

## Objetivo
Criar, atualizar e excluir sala só na escola do usuário e por quem tem papel de escrita; a exclusão só por POST; a sala nunca muda de escola pelo POST.

## Passos
1. **Matriz de partida:** estenda `tests/acceptance/R5SchoolAccessSmoke.py` com GET e POST de `createRoom`, `updateRoom` e `deleteRoom` por perfil, sempre sobre uma sala `ZZ-SMOKE-*` criada pelo script na escola `ZZ-SMOKE-*` do card 02 (ou só respostas 400/403/404 antes de gravar). Guarde no Handoff a resposta de hoje.
2. **Papel:** as três actions no grupo `ESCRITA` (já criado no card 01). `filters()` ganha `'postOnly + deleteRoom'`.
3. **Escola:** um carregador privado `loadRoomOfUser($id)` (400 se `$id` não é numérico, 404 se a sala não existe **ou** a escola dela não está na lista do usuário) usado por `updateRoom` e `deleteRoom`. Em `createRoom`, a escola vem de `$_GET['school_id']` **ou** do POST: valide com a `SchoolAccessPolicy` (400 se faltar, 404 se a escola não é do usuário) e **ignore** `SchoolRoom[school_inep_fk]` do POST depois de `attributes =` (restaure o valor validado). O mesmo em `updateRoom` (a sala não troca de escola).
4. **Respostas:** não mude o JSON `{status, message}` nem o parcial `_roomForm`; só os códigos de erro novos (400, 403, 404). O `deleteRoom` por POST sem AJAX continua com `redirect` para `update`.
5. **Confirme o CSRF do modal:** carregue o parcial pela tela real e confira que o `hiddenField` de `YII_CSRF_TOKEN` está no HTML do `#room-form`; se não estiver, inclua-o no parcial (`CHtml::beginForm` já o faz; ver o `CActiveForm` de `_roomForm.php`). O `<script>` inline do modal **não muda aqui** (card 19).
6. **Teste:** estenda `SchoolAccessRulesTest` (grupo, `postOnly`, uso do carregador) e `SchoolViewContractTest` (o botão de excluir da grade de salas continua `CButtonColumn` com `deleteRoom`, e o `#room-form` não perdeu o token). **O teste que lê `_form.php` e `_roomForm.php` fica no `write_scope`.**
7. **Baseline do PHPStan:** apague só as entradas que deixaram de existir.

## Fora de escopo
- A regra de gravar sala (validação de número único, capacidade): SVC-4 (card 14) preserva; a validação nova é do model (arquivo com dono; só com decisão).
- Mover o `<script>` do modal para `frontend/pages/school/` (card 19).
- Vínculo da sala com turma (`classroom.room_fk`), que é do épico R4-CLASSROOM.

## Critérios de aceite
- [ ] `deleteRoom` por GET responde 400 e não exclui; perfil fora do grupo recebe 403.
- [ ] Sala de outra escola e escola de outro usuário respondem 404 nas três actions; `school_inep_fk` do POST não muda a escola da sala.
- [ ] Criar, editar e excluir sala pelo modal da tela de edição continuam funcionando (conferência manual com URL, credenciais e aprovação, ou o spec do card 17).
- [ ] O token de CSRF está no formulário do modal (conferido no HTML) e o POST sem token é recusado quando `CSRF_MODE` estiver ligado.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter 'SchoolAccessRules|SchoolViewContract'   # esperado: verde
R=<sala ZZ-SMOKE criada pelo script>
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_manager>" "http://localhost/?r=school/school/deleteRoom&id=$R"   # esperado: 400 (GET)
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_manager>" -X POST "http://localhost/?r=school/school/deleteRoom&id=<sala de OUTRA escola>"   # esperado: 404
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5SchoolAccessSmoke.py   # esperado: APROVADO, 0 falhas
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
