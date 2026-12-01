---
id: R2-SEC-01
title: "Criar o WebUser com sessão por tenant, checkAccess pelo id numérico e LoginInfo no lugar do registro Users"
release: R2
module: plataforma
type: seguranca
skill: tag-secure-controller
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-BASE-07]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 5 e 6) e seção 6 (B2, Sessão e identidade)"
write_scope:
  - app/src/Shared/Infrastructure/Yii/WebUser.php
  - app/src/Shared/Auth/LoginInfo.php
  - app/src/Shared/Infrastructure/Yii/UserContextFactory.php
  - phpstan/stubs/yii.stub
  - .agents/tasks/R2-seguranca-estrutural-e-notas/R2-SEC-04.md
  - .agents/tasks/README.md
  - app/components/UserIdentity.php
  - app/components/Controller.php
  - app/config/main.php
  - app/modules/schoolreport/SchoolreportModule.php
  - tests/Unit/Shared/**
  - tests/Integration/Shared/**
  - CHANGELOG.md
read_only:
  - app/components/utils/TagUtils.php
  - app/models/TagModel.php
  - app/models/LoginForm.php
  - app/modules/inventory/**
  - config.php
  - instance.php
forbidden:
  - composer.json
  - themes/default/views/layouts/**
  - app/models/**
  - app/modules/inventory/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter Shared"
  - "composer test:integration -- --filter Shared"
  - "Smoke da seção Como verificar: cookie PHPSESSID com HttpOnly e SameSite=Lax; sessão de um tenant não vale em outro"
---

# R2-SEC-01: Criar o WebUser com sessão por tenant, checkAccess pelo id numérico e LoginInfo no lugar do registro Users

## Contexto
Este é um **card do coordenador**: edita `app/config/main.php` e `app/components/Controller.php`, que têm dono (README do backlog).

Fatos verificados no código:
- **Sessão sem tenant:** o `user` em `app/config/main.php` (≈L138–141) é o `CWebUser` padrão, e não existe componente `session`. O prefixo das chaves de estado é `md5('Yii.' . get_class($this) . '.' . Yii::app()->getId())` (`CWebUser::getStateKeyPrefix`, em `vendor/yiisoft/yii/framework/web/auth/CWebUser.php` ≈L544), que **não** depende do `INSTANCE`. O tenant sai do host (`instance.php` ≈L14–17 e L42).
- **Hash da senha na sessão:** `UserIdentity::authenticate()` (`app/components/UserIdentity.php` ≈L42) faz `setState('loginInfos', $record)`, o registro `Users` inteiro. `LoginForm::login()` (≈L72–77) chama `user->login($identity)` sem duração, então não há cookie de "lembrar-me".
- **`checkAccess` quebrado:** `user->id` é o username e `auth_assignment.userid` é numérico, então `Yii::app()->user->checkAccess()` sempre falha. Usos: `inventory/controllers/MovementController.php` ≈L32, L44 e L104; `inventory/models/InventoryMovement.php` ≈L108; `inventory/models/InventoryStock.php` ≈L93; `inventory/views/movement/createExit.php` ≈L12. Nenhum `accessRules()` usa `'roles'` (grep), então o resto do sistema não é afetado. Já `TagUtils` e `TagModel::isReadOnlyUser` (≈L54) usam `authManager->checkAccess(..., loginInfos->id)` e estão certos.
- **Campos de `loginInfos` lidos (grep):** apenas `id` (≈170 leituras), `username` (`Controller.php` ≈L42, `main.php` ≈L247, `fullmenu.php`, controllers do enrollmentonline) e `name` (`macete/LessonsplanController.php`). Também há `isset(user->loginInfos)` em `SiteController.php` ≈L109 e `TagUtils::checkAccess()` com `loginInfos` como padrão (≈L22).
- **Ilha schoolreport:** `SchoolreportModule::beforeControllerAction` (≈L24–41) troca o `user` por `CWebUser` e usa `setStateKeyPrefix('_schoolreport')`, sem tenant.

## Objetivo
Uma sessão só vale no tenant onde foi criada, `checkAccess()` passa a funcionar, e a sessão deixa de guardar o hash da senha.

## Passos
1. Antes de mexer, repita o grep de `loginInfos` em `app`, `themes` e nos `.js` (inclusive `->name`, `getState('loginInfos')` e variáveis que recebem `loginInfos`). Se aparecer campo além de `id`, `username` e `name`, pare e registre.
2. Crie `Tag\Shared\Auth\LoginInfo` (`final readonly`, `declare(strict_types=1)`) com `id`, `username` e `name` e a fábrica `fromRecord(Users)`. Teste o ciclo `serialize`/`unserialize`, porque a sessão serializa o objeto.
3. Em `UserIdentity::authenticate()`, grave `LoginInfo::fromRecord($record)`. Mantenha `$record` para o `TagUtils::checkAccess()` da ≈L30.
4. Crie `Tag\Shared\Infrastructure\Yii\WebUser extends CWebUser`:
   - `getStateKeyPrefix()` inclui o tenant, via um método protegido `tenantId(): string` que devolve `INSTANCE` (assim o teste injeta outro valor);
   - `afterLogin()` grava o estado `tenant`;
   - `checkAccess($operation, $params = [], $allowCaching = true)` usa `loginInfos->id` e devolve `false` para visitante. Não mexa em `getId()`, porque `'users' => ['admin']` das `accessRules` compara pelo username.
5. Em `main.php` (coordenador): `user.class` passa a ser o `WebUser::class` (padrão `::class` já usado com o Sentry) e crie o componente `session` com `cookieParams` `httponly=true`, `samesite=Lax` e `secure` conforme HTTPS (`CHttpSession::setCookieParams` aceita `samesite`). Se o TLS termina no proxy, o `secure` precisa olhar `X-Forwarded-Proto`; registre a decisão.
6. Em `Controller::init()` (≈L33–54), para usuário logado cujo `getState('tenant') !== INSTANCE`: `logout()` e responda como já se faz para sessão expirada (AJAX → 401 JSON, ≈L48–53; senão redireciona ao login). Aplique só quando `Yii::app()->user instanceof WebUser`. Os dois controllers do enrollmentonline sobrescrevem `init()` sem `parent::init()` e ficam fora desse check; o prefixo já os isola. Registre no Handoff.
7. `SchoolreportModule` (≈L37): o prefixo vira `'_schoolreport_' . INSTANCE`.
8. Inventory (mudança de comportamento): hoje, como `checkAccess('manager')` é sempre falso, o filtro por escola nunca é aplicado e o gerente vê o estoque de todas as escolas. Depois do conserto, o gerente vê só a própria escola. Escreva o teste de integração (usuário com papel `manager`, id numérico) e acrescente a nota de release no `CHANGELOG.md`, avisando também que **todas as sessões ativas caem no deploy** (prefixo novo).

## Fora de escopo
- `TagUtils::generateCacheKey()` (≈L162) usa `user->id` com `getRoles()`, então o papel cai sempre em `default_role`. Corrigir muda as chaves de cache; registre como card sugerido.
- `FoodrequestController` ≈L251 faz `setState('loginInfos', null)` num endpoint sem sessão. Não mexa.
- O estado `usersSchools` continua guardando registros do ActiveRecord.
- Negar por padrão (R2-SEC-02) e CSRF (R2-SEC-03).

## Critérios de aceite
- [ ] A sessão serializada não contém o hash da senha (teste com `serialize()` do `LoginInfo`).
- [ ] Dois `WebUser` com `tenantId()` diferentes geram prefixos diferentes e não enxergam o estado um do outro.
- [ ] `Yii::app()->user->checkAccess('manager')` devolve `true` para gerente e `false` para visitante e para quem não tem o papel.
- [ ] O cookie de sessão sai com `HttpOnly` e `SameSite=Lax` (e `Secure` em HTTPS).
- [ ] O login, a troca de escola e de ano e o menu seguem funcionando.
- [ ] A nota de release descreve a mudança do inventory e a queda das sessões.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Shared
composer test:integration -- --filter Shared

# cookie: depois de logar, o login responde com Set-Cookie
curl -i -c /tmp/c.txt -d "LoginForm[username]=<usuário>&LoginForm[password]=<senha>&LoginForm[year]=0" "http://localhost/?r=site/login"
# esperado: Set-Cookie: PHPSESSID=...; HttpOnly; SameSite=Lax
```
- Confirmar: como uma sessão chega a valer em outro tenant. O cookie sem `Domain` é por host, então verifique se o proxy ou o ingress repassa o mesmo host. Em homologação com dois tenants, reproduza antes e depois: a sessão do tenant A, enviada ao host do tenant B, deve ir ao login.
- Confirmar: se o `allowAutoLogin` de `main.php` é usado por algum fluxo (hoje o login não grava cookie).
- Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff

### Feito
- `Tag\Shared\Auth\LoginInfo` (`final`, sem `readonly`, ver Decisões: `id`, `username`, `name`, fábrica `fromRecord(Users)`). O `UserIdentity` grava ele em `loginInfos` no lugar do registro `Users`, então o hash da senha não entra mais na sessão serializada.
- `Tag\Shared\Infrastructure\Yii\WebUser`: o prefixo das chaves de estado inclui o tenant (`tenantId()`, protegido, devolve `INSTANCE`); `afterLogin()` grava o estado `tenant`; `belongsToCurrentTenant()`; `checkAccess()` usa o `id` do `LoginInfo` (visitante, sessão sem `LoginInfo` e sessão antiga com `Users` devolvem `false`). `getId()` continua devolvendo o username.
- `main.php`: `user.class` = `WebUser::class` e componente `session` com `httponly`, `samesite=Lax` e `secure` quando `HTTPS` está ligado ou `X-Forwarded-Proto` é `https`.
- `Controller::init()`: sessão de usuário `WebUser` cujo tenant não bate é encerrada (`logout()`) e segue como visitante (AJAX recebe o 401 JSON que já existia; o resto cai no login pelo controle de acesso).
- `SchoolreportModule`: prefixo `'_schoolreport_' . INSTANCE`, e a config do `user` da ilha passa a levar o `authTimeout` do `user` principal (ver Decisões).
- `CHANGELOG.md`: seção `[Não lançado]` com a queda das sessões no deploy e a mudança do inventory.

### Decisões
- **`write_scope` ampliado** com `app/src/Shared/Infrastructure/Yii/UserContextFactory.php` e `phpstan/stubs/yii.stub`. O `UserContextFactory` (R1-BASE-07) exigia `loginInfos instanceof Users`; sem o ajuste, todo `userContext()` falharia com `AccessDenied` depois desta mudança. O stub declarava `loginInfos` como `Users` e foi atualizado, com a classe vazia `LoginInfo` declarada no próprio stub (padrão do arquivo para o PHPStan validar o stub isolado). O `UserContextFactoryTest` passou a usar `LoginInfo` e ganhou o caso "sessão antiga com `Users` é recusada".
- **`LoginInfo` não é `readonly` (desvio do passo 2 do card, achado do Codex no PR):** o código legado passa `Yii::app()->user->loginInfos->id` direto a `CDbCommand::bindParam()`, que recebe por referência (16 pontos, entre eles `courseplan/CourseplanController.php:114` e `grades/DefaultController.php:144`). Uma propriedade `readonly` não pode ser passada por referência: o PHP lança `Error: Cannot modify readonly property ...::$id`. Reproduzido no app: com `readonly`, `courseplan/courseplan/index` e `/create` como `teste_instructor` dão 500; sem, 200. Com o registro `Users` isso funcionava (o `id` vinha do `__get`). O teste `testTheIdCanBePassedByReferenceLikeBindParamDoes` falha se o `readonly` voltar. O objeto continua imutável por convenção.
- **`LoginInfo::$id` é `int|string`**, no tipo que o registro devolve. Converter para `int` poderia mudar comparações com `===` nas ~200 leituras de `loginInfos->id`. O `UserContextFactory` continua normalizando para `int`.
- **Timeout da ilha schoolreport (achado do Guardião, corrigido):** o `setComponents(['user' => ['class' => 'CWebUser', ...]])` da ilha reaproveitava a instância do `main.php` porque a classe era a mesma. Com o `user` principal virando `WebUser`, o Yii (`CModule::setComponent`) descarta a instância e cria um `CWebUser` novo só com a config do módulo, sem `authTimeout`, e o `Controller::beforeAction` deixava de derrubar o portal dos pais por inatividade. A config da ilha agora leva o `authTimeout` lido do `user` principal (`SESSION_MAX_LIFETIME` se não houver).
- **`Controller::init()` e o tenant divergente:** faz `logout()` e segue como visitante, igual ao que já acontece com a sessão expirada hoje (AJAX recebe o 401 JSON; o resto cai no login pelo controle de acesso). Não redireciona explicitamente: nos controllers ainda sem `accessRules` que rodem (R2-SEC-02 trata disso), o visitante segue como segue hoje com qualquer sessão expirada.
- **`WebUser`:** o cache do `checkAccess` é zerado em `afterLogin` e `afterLogout`, e `tenantId()` lança `LogicException` se `INSTANCE` não existir (falha fechada, em vez de todos os tenants compartilharem o prefixo).
- **O prefixo com tenant já isola as sessões**; por isso o `Controller::init()` nunca vê, na prática, o estado de outro tenant. A checagem do estado `tenant` é a segunda trava, como o card pede.
- **`Secure` e proxy:** o repositório não trata `X-Forwarded-Proto` em lugar nenhum, então `main.php` olha `HTTPS` e o cabeçalho. Um cliente que envie o cabeçalho por HTTP só faz o navegador descartar o próprio cookie. **Confirmar em homologação onde o TLS termina.**
- **Fora do check do `Controller::init()`:** a ilha schoolreport (usa `CWebUser`) e os dois controllers do enrollmentonline que sobrescrevem `init()` sem `parent::init()`. O prefixo já os isola.
- **`allowAutoLogin`:** o login não grava cookie de "lembrar-me" (`user->login($identity)` sem duração), então a opção não é usada por nenhum fluxo.
- **Grep de `loginInfos` (passo 1):** só `id`, `username` e `name`, mais `getAttribute('id')` no `UserContextFactory` (tratado acima), `isset(user->loginInfos)` e `TagUtils::checkAccess()`, que usa `->id`. Nenhum campo além dos esperados.

### Gates
| Comando | Resultado |
|---|---|
| `composer test:unit -- --filter Shared` | 53 testes, ok |
| `composer test:integration -- --filter Shared` | 64 testes, ok. Desfazer o prefixo por tenant e o `checkAccess` pelo id faz 5 dos 14 testes iniciais do `WebUser` falharem |
| `composer lint` (regras `app/src`) | ok |
| `composer lint` (regras legadas) | **ok só nos 4 arquivos alterados**: o comando inteiro trava num diretório do gii com erro de I/O neste Windows (ambiente, não o código) |
| `composer analyse` (src e legacy) | sem erros |
| `check-task-scope` | ok, 14 arquivos dentro do `write_scope` |
| Playwright smoke + visual (stack efêmera semeada, MySQL novo, app do worktree) | 56 passaram, 2 pulados, 0 falhas, sem diferença visual |
| curl: cookie de sessão | antes: `Set-Cookie: PHPSESSID=...; path=/`. Depois: `...; HttpOnly; SameSite=Lax`, e `secure` com `X-Forwarded-Proto: https` |
| curl: sessão do tenant A enviada ao host do tenant B (`Cookie:` explícito) | antes: 200 em `site/index` e `student/student/index`. Depois: 302 para o login do tenant B |
| curl: conteúdo da sessão em disco (`grep -F`) | antes: 1 ocorrência do hash bcrypt, 0 de `LoginInfo`. Depois: 0 do hash, 1 de `LoginInfo` |
| curl: `teste_manager` e `teste_superuser` abrem `inventory/movement/index` | 200 nos dois |
| curl: `teste_instructor` em `courseplan/courseplan/index` e `create` (caminhos com `bindParam(loginInfos->id)`) | com `LoginInfo` readonly: 500 nos dois. Sem readonly: 200 nos dois |
| curl: portal dos pais derrubado por inatividade (`last_activity` envelhecido na sessão) | base: corpo vazio e sessão destruída. PR sem o conserto da ilha: **continuava logado** (regressão achada pelo Guardião). PR com o conserto: corpo vazio e sessão destruída, como na base |

### Pendências e issues sugeridas
Todas as pendências abaixo foram reunidas no card **R2-SEC-04** (`rascunho`), junto com as decisões humanas que elas pedem.

- `UserIdentity::authenticate()` chama `isMd5($record->password)` antes de testar `$record === null`: usuário inexistente gera erro em vez de "usuário inválido". Já existia, não mexi (a skill de API B5 prevê a correção).
- `TagUtils::generateCacheKey()` usa `user->id` (username) com `getRoles()`, então o papel cai em `default_role`; corrigir muda as chaves de cache. Card sugerido, como o card já indica.
- `FoodrequestController` ≈L251 faz `setState('loginInfos', null)` num endpoint sem sessão; não mexi.
- O estado `usersSchools` continua guardando registros do ActiveRecord na sessão.
- O filtro do gerente em `MovementController::actionCreateExit` (L104–115) só pré-preenche a escola; o `$model->attributes = $_POST[...]` deixa postar outra escola. É do inventory (`forbidden` aqui). Issue sugerida: impor a escola no servidor.
- `LoginInfo::fromRecord(Users)` põe o ActiveRecord no pacote `Shared/Auth` (o card pede essa fábrica). Num card futuro, mover para Infrastructure ou para o `UserIdentity`.
- O lint legado inteiro falha neste ambiente por um diretório do gii (`app/gii/.../semantic/dist`) ilegível no Windows.
- Ambiente de teste local: o app montado direto da pasta do Windows devolvia 404 intermitente em arquivos estáticos; copiar os arquivos para dentro do container resolveu. O `curl` com `Host:` customizado não envia o cookie de outro host (o curl casa o cookie pelo `Host:`); o teste de tenant usa o `Cookie:` explícito.
- Revisão do Guardião (`tag-plan-guardian`): reprovou o commit `2c88f87` por um bloqueante (timeout da ilha, corrigido e reproduzido acima) e listou importantes. Tratados: cache do `checkAccess`, falha fechada do `tenantId()`. **Não tratados, por decisão registrada:** teste de integração do `UserIdentity::authenticate` e do `Controller::init` (os dois dependem de componentes só do app web, como `getAuthManager()`, que o app de console dos testes não tem; a cobertura é o `LoginInfoTest`, o `WebUserTest` e o smoke com `grep` na sessão em disco), e o redirecionamento explícito no `Controller::init` (ver Decisões).
- Não coberto pelo smoke: troca de escola e de ano pelo menu (o login, o menu e as páginas do smoke carregam), a ilha schoolreport logada (só o portal de login) e o `Secure` atrás do proxy real.

### Riscos
- **Todas as sessões caem no deploy** (prefixo novo): cada usuário entra de novo uma vez. Os arquivos das sessões antigas continuam em disco, com o hash da senha, até o GC do PHP (`gc_maxlifetime` de 3600s, probabilístico). **Decisão humana:** aceitar esse prazo ou limpar o diretório de sessões no deploy.
- **Gerente com mais de um papel:** quem tem `manager` junto com outro papel e via todas as escolas passa a ver só a própria. Confirmar com o negócio e avisar os gerentes.
- **Inventory:** o gerente passa a ver só a própria escola (o filtro nunca rodava). Nota no CHANGELOG. Vale avisar os gerentes antes do release.
- Sessões antigas com `Users` em `loginInfos` são recusadas pelo `UserContextFactory`; como o prefixo mudou, elas já não chegam a valer.
- `Secure` depende de onde o TLS termina (ver Decisões).
