---
name: tag-secure-controller
description: >-
  Protege controllers Yii 1.1 do TAG contra acesso indevido, SQL injection e preparação para CSRF,
  com validação por matriz de perfis via curl e testes. Use em cards de segurança (R0, R2, R3) e ao
  endurecer controllers legados ou novos no módulo.
---

# TAG Secure Controller (`tag-secure-controller`)

Guia neutro de provedor para proteger controllers do TAG (Yii 1.1 + PHP 8.3) seguindo apenas padrões verificados no repositório.

## 1. Controle de acesso (RBAC no Yii 1.1 do TAG)
- Todo controller deve declarar `filters()` retornando `'accessControl'` (ex.: `return ['accessControl'];`).
  - **Atenção:** definir `accessRules()` sem `'accessControl'` em `filters()` faz com que o Yii **ignore** todas as regras.
- `accessRules()` deve sempre terminar com a regra explícita de bloqueio:
  ```php
  ['deny', 'users' => ['*']],
  ```
- Para restringir por papel, use `'expression'` com os helpers de `app/components/utils/TagUtils.php`, que consultam o `authManager` pelo `id` numérico (`Yii::app()->user->loginInfos->id`):
  - `TagUtils::isAdmin()`
  - `TagUtils::isSuperuser()`
  - `TagUtils::isInstructor()`
  - `TagUtils::isManager()`
  - `TagUtils::checkAccess([TRole::ADMIN, TRole::SUPERUSER])`
- **Sempre inclua `'users' => ['@']` na mesma regra da `'expression'`** (evita avaliar `Yii::app()->user->loginInfos` como nulo para visitantes).
  ```php
  [
      'allow',
      'actions' => ['index', 'create'],
      'users' => ['@'],
      'expression' => 'TagUtils::isAdmin() || TagUtils::isSuperuser()',
  ],
  ```
- **Nunca use `Yii::app()->user->checkAccess(...)`** no estado atual do TAG: ele consulta pelo `username` em vez do `id` numérico e retorna `false` (a correção está prevista em `R2-SEC-01`).
- **Rotas públicas:** só mantenha `'users' => ['*']` para rotas comprovadamente públicas (ex.: login/erro/portal público). A partir da R2, toda rota pública deve constar em `app/config/public-routes/<módulo>.php`.
- **Atribuição/alteração de papéis de usuário:** valide `$_POST['Role']` contra `TRole::tryFrom()` antes de `validate()`/`save()` e impeça que perfis que não sejam `superuser` criem, promovam ou alterem contas `superuser` (referências: `R0-ADMIN-01` e `R0-SYSADMIN-01`).

## 2. Proteção contra SQL Injection e validação de entrada
- **Nunca** concatene nem interpole `$_GET`, `$_POST`, `$_REQUEST`, `Yii::app()->user->school` ou `Yii::app()->user->year` em strings SQL (`createCommand(...)`, `queryAll()`, `queryRow()`, `execute()`) ou em `CDbCriteria->condition`.
- Use sempre:
  - parâmetros nomeados (`bindValue(':param', $val)` ou array `[':param' => $val]` em `queryAll(true, $params)` / `CDbCriteria->params`);
  - `CDbCriteria::addInCondition()` ou placeholders nomeados (`:id_0`, `:id_1`, ...) construídos a partir de inteiros validados para cláusulas `IN (...)`;
  - validação explícita de inteiros com `filter_var($raw, FILTER_VALIDATE_INT)` ou cast `(int)` quando apropriado, retornando `CHttpException(400, ...)` para entradas malformadas.
- **Trate `Yii::app()->user->school` e `Yii::app()->user->year` como não confiáveis em SQL:** esses valores vêm do estado de sessão gravado por `SiteController::actionChangeSchool()` / `actionChangeYear()` — sempre passe via bind parameter, mesmo após o endurecimento do `R0-SQL-01`.

## 3. CSRF (preparação gradual)
- A validação global de CSRF ainda está desligada em `app/config/main.php` (a ativação chega em R2/R3).
- Todo formulário novo ou refatorado deve usar `CHtml::beginForm()` ou `CActiveForm` (para gerar o campo oculto automaticamente quando o CSRF for ligado).
- Chamadas AJAX de escrita (`POST`/`PUT`/`DELETE`) devem estar preparadas para enviar o token CSRF sem quebrar quando `enableCsrfValidation` for ativado.

## 4. Verificação obrigatória
Antes de encerrar o card, valide com matriz de requisições `curl` contra o ambiente local (ou teste automatizado equivalente quando a infraestrutura de `R1-TEST-01` estiver disponível), sem alterar comportamento de fluxos válidos:
1. **Visitante (sem cookie de sessão):** resposta `302` redirecionando para `site/login` e **nenhum** efeito colateral no banco.
2. **Usuário autenticado sem permissão** (ex.: perfil `instructor` em rota administrativa): resposta `403`.
3. **Usuário autenticado autorizado** (ex.: `admin` ou `superuser`): resposta `200` com payload equivalente ao comportamento anterior (comparar com caracterização/golden master quando aplicável).
4. **Entradas maliciosas / SQLi** (ex.: `1 OR 1=1`, texto em campo numérico, papel inválido): resposta `400`/`403` sem vazamento de dados nem erro SQL.
5. **Limpeza:** remova qualquer usuário ou registro temporário criado durante os testes e rode os gates (`composer lint`, `composer analyse`, `php -l`, `git grep`).

> **Regra de E2E em navegador (`.agents/rules/e2e-testing.md`):** não execute testes interativos de navegador sem pedir antes URL base, credenciais e aprovação ao usuário.

## 5. Referências no repositório
- Card de referência de controle de acesso: `.agents/tasks/R0-seguranca/R0-SYSADMIN-01.md`
- Cards de segurança concluídos (B0): `.agents/tasks/R0-seguranca/R0-ADMIN-01.md`, `R0-SQL-01.md` a `R0-SQL-09.md`
- Helpers de permissão e papéis: `app/components/utils/TagUtils.php`, `app/components/auth/TRole.php`
- Plano de modernização: `docs/arquitetura/plano-modernizacao.md` (seção 2 e seção 6, blocos B0 e B2)
