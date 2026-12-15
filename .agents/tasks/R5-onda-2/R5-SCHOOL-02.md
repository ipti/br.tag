---
id: R5-SCHOOL-02
title: "school (SEC-2): criar, atualizar e excluir escola só com papel, por POST e sem acessar escola alheia"
release: R5
module: school
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/school/controllers/SchoolController.php
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
  - tests/Integration/School/Security/SchoolViewContractTest.php
  - tests/acceptance/R5SchoolAccessSmoke.py
  - phpstan/baseline/school.neon
read_only:
  - app/modules/school/views/school/_form.php
  - app/modules/school/views/school/index.php
  - app/models/SchoolIdentification.php
  - app/models/SchoolStructure.php
  - app/models/ManagerIdentification.php
  - app/models/SchoolStages.php
  - app/src/School/Domain/SchoolAccessPolicy.php
  - app/extensions/Validator/SchoolIdentificationValidation.php
  - tests/_data/schema.sql
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter SchoolAccessRules"
  - "python tests/acceptance/R5SchoolAccessSmoke.py (grupo delete e create): GET em delete 400; perfil sem papel 403; escola de outro usuário 404; 0 falhas"
  - "git grep -n 'stages' -- app/modules/school/controllers/SchoolController.php: toda leitura de $_POST stages passa por isset"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-02 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-02: school (SEC-2): criar, atualizar e excluir escola só com papel, por POST e sem acessar escola alheia

## Contexto
**Pré-condição:** o R5-REFINE-01 foi aprovado por uma pessoa (a quebra do épico). As linhas valem para a árvore de 2026-12-15 (`SchoolController.php` com 693 linhas e 19 actions); confira com `php scripts/inventory-actions.php --module=school` antes de começar e registre no Handoff o que mudou.

Segundo card SEC do [R5-SCHOOL](R5-SCHOOL.md). Cobre `actionCreate` (L183–249), `actionUpdate` (L256–349) e `actionDelete` (L356–364). Depende do R5-SCHOOL-01 (papel e `loadModel` com escola do usuário; o mesmo controller).

**Exclusão é o ponto de maior dano do módulo.** `actionDelete` apaga `SchoolStructure`, `SchoolIdentification` e `ManagerIdentification` em sequência, **sem transação e sem `postOnly`** (um `<img src>` externo exclui por GET) e, **pelo esquema do banco, em cascata**: `tests/_data/schema.sql` tem 33 chaves estrangeiras para `school_identification(inep_id)`; 24 com `ON DELETE CASCADE` (`classroom_ibfk_1`, `school_stages`, `school_room`, `manager_identification_ibfk_5`, `log_school_fkey`, estoque `inventory_*`, merenda, instrutores, calendário), 1 com `SET NULL` (`fk_professional_allocation_school`) e 8 **sem ação de exclusão** (`fk_course_plan_1`, `fk_enrollment_online_enrollment_solicitation_1`, `fk_school_inventory`, `food_request_school_fk`, `professional_school_identification_fk`, `fk_school_configuration_1`, `student_aee_record_school_fk`, `fk_users_school_1`), que **bloqueiam** a exclusão com erro de integridade (500). Ou seja, excluir uma escola sem usuário, configuração, plano de curso ou estoque vinculado leva junto **turmas, salas, etapas, log e vínculos**; com esses vínculos, falha no meio (a estrutura já apagada). Hoje isso está liberado a qualquer logado (a lista de `index.php` ≈L47–58 mostra o ícone de excluir do `CButtonColumn`, que já envia POST por AJAX do `CGridView`; o chamador legítimo não muda).

**Criar e atualizar, conferido hoje:**
- `actionCreate` grava `SchoolIdentification`, `SchoolStructure` e `ManagerIdentification` (L224) e depois um laço de `SchoolStages` (L225–230) **sem transação**; **lê `$_POST[SchoolStructure]['stages']` sem `isset`** (L225): formulário sem etapa derruba a action depois de gravar as três tabelas. A regra de "local de funcionamento" é **diferente nas duas actions**: a criação aceita 9 flags (`operation_location_building`, `_temple`, `_businness_room`, `_instructor_house`, `_other_school_room`, `_barracks`, `_socioeducative_unity`, `_prison_unity`, `_other`, L223) e a atualização só 6 (L303–306: faltam templo, sala comercial e casa do instrutor). É comportamento a preservar (golden master), não a corrigir aqui.
- `actionUpdate` lê `$_POST[SchoolIdentification]['number_ato']` sem `isset` (L282) e `$_POST[SchoolStructure]['stages']` (L314), que dá **aviso e `deleteAll` de todas as etapas** quando o campo não veio (a comparação `!= ''` com `null` cai no `else`, L327–329). O campo `inep_id` é `disabled` no formulário de edição (`_form.php` ≈L166–176), mas **o POST pode enviá-lo**: `inep_id` tem regras (`required`, `length`) e por isso é atributo seguro para `attributes =` (L278); o `save()` do ActiveRecord atualiza pela chave primária **antiga**, então um POST com `SchoolIdentification[inep_id]=<novo>` **renomeia a chave da escola**, com `ON UPDATE CASCADE` na maioria das 33 chaves estrangeiras (um INEP já existente falha por chave duplicada). A estrutura e o gestor herdam o novo valor em `school_inep_id_fk` (L298–300).
- Em ambas, `$modelSchoolStructure->attributes = $_POST[...]` e `$modelManagerIdentification->attributes = ...` são atribuição em massa a models com dezenas de atributos `safe`; **não há CSRF próprio** (o formulário usa `CActiveForm`, que já inclui `YII_CSRF_TOKEN`; o R2-SEC-03 cuida da validação global).

Papéis (`TRole`, `docs/seed_usuarios_teste.md`): `teste_superuser`, `teste_admin`, `teste_manager`, `teste_coordinator`, `teste_instructor`, `teste_reader`, `teste_guardian`. `manager`, `coordinator` e `instructor` ficam presos a escolas de `users_school` (a sessão guarda as escolas como `SchoolRef`, lidas por `Yii::app()->user->schoolRefs()`), o que permite o teste de **escola de outro usuário**.

## Objetivo
Criar e excluir escola só por quem tem papel para isso, exclusão só por POST, atualização restrita à escola do usuário e sem estado parcial gravado por falta de campo.

## Passos
1. **Matriz de partida:** estenda `tests/acceptance/R5SchoolAccessSmoke.py` com GET e POST de `create`, `update` e `delete` por perfil. **Nunca** com perfil autorizado e escola real: o script cria uma escola `ZZ-SMOKE-*` de INEP próprio e a exclui no fim (ou só pede 400/403/404 antes de qualquer gravação). Registre no Handoff a resposta de cada perfil antes e depois.
2. **Exclusão:** `filters()` ganha `'postOnly + delete'`; `delete` fica no grupo `CRIAR_EXCLUIR` (`SUPERUSER`, `ADMIN`, pergunta 3 do épico); `actionDelete` carrega a escola por `loadModel` do card 01 (404 se for de outra escola). **Não mude** a regra (ordem das três exclusões, flash e `redirect(['index'])`, o `CHttpException(404)` do `else`): isso é do golden master (card 08) e do SVC-3.
3. **Criação:** `create` no grupo `CRIAR_EXCLUIR`. Leia `stages` com `isset` e trate ausência como 400 **antes** de gravar qualquer linha (hoje a action grava três tabelas e quebra depois).
4. **Atualização:** o POST exige `ESCRITA` (confira dentro da action, 403) e a escola do usuário (card 01). **Ignore `SchoolIdentification[inep_id]` do POST** na atualização (o campo é `disabled` no formulário, então nenhum fluxo legítimo o envia): antes de `attributes =`, remova a chave do array postado, ou restaure `inep_id` do registro carregado depois (o `inep_id` da URL é o único válido). Sem decisão sobre renomear INEP (pergunta 3 do épico), valem a proposta e o 400 quando vier valor diferente do da URL. `number_ato` e `stages` lidos com `isset`; ausência de `stages` **não apaga** as etapas (hoje apaga): só o campo presente e vazio apaga. Registre cada um no Handoff como mudança de comportamento intencional, com o cenário do golden master que a cobre (o card 07 caracteriza o comportamento antigo como divergência aceita).
5. **Teste:** estenda `SchoolAccessRulesTest` (`postOnly` em `delete`, grupo de `create` e `delete`, `isset` em `stages`/`number_ato`, ausência de `inep_id` do POST em `update`) e crie `SchoolViewContractTest` conferindo que `index.php` mantém o botão de excluir do `CButtonColumn` (POST). **Teste de texto que lê a view fica no `write_scope`** (lição da onda 1).
6. **Baseline do PHPStan:** apague só as entradas que deixaram de existir.

## Fora de escopo
- Transação e atomicidade de criar, atualizar e excluir (SVC-1 a SVC-3, cards 11 a 13).
- Recusar a exclusão quando a escola tem turmas, matrículas ou estoque (decisão da pergunta 5 do épico; sem decisão, a cascata do banco continua).
- Logo, salas e relatórios (cards 03 a 05).
- Editar `app/models/School*.php` ou `ManagerIdentification.php` (arquivos com dono).

## Critérios de aceite
- [ ] GET em `delete` responde 400 e não executa nada; perfil fora do grupo recebe 403; escola de outro usuário, 404.
- [ ] `create` só por `SUPERUSER` e `ADMIN`; o formulário sem `stages` responde 400 e **não grava** nenhuma tabela.
- [ ] `update` não renomeia o INEP pelo POST e ausência de `stages` não apaga etapas (cenário coberto no golden master do card 07 como divergência aceita).
- [ ] Excluir pela lista (`index.php`) continua funcionando (conferência manual com URL, credenciais e aprovação, ou o spec do card 17).
- [ ] A pessoa responsável confirmou quem cria e quem exclui escola (pergunta 3 do épico) ou o Handoff registra que valeu a proposta.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter SchoolAccessRules      # esperado: verde
T=<escola ZZ-SMOKE criada pelo script>
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_admin>" "http://localhost/?r=school/school/delete&id=$T"   # esperado: 400 (GET)
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_manager>" -X POST "http://localhost/?r=school/school/delete&id=$T"   # esperado: 403
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5SchoolAccessSmoke.py   # esperado: APROVADO, 0 falhas
```
O POST sem o token de CSRF vale 200 enquanto `CSRF_MODE=log`; use o token do formulário ao simular. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
