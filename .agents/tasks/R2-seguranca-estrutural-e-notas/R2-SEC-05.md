---
id: R2-SEC-05
title: "Tirar o ActiveRecord da sessão (usersSchools), impor no servidor a escola do gerente e desacoplar o LoginInfo do Users"
release: R2
module: plataforma
type: seguranca
skill: tag-secure-controller
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: concluido
depends_on: [R2-SEC-04]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 5 e 6) e seção 6 (B2, Sessão e identidade)"
write_scope:
  - app/components/UserIdentity.php
  - app/src/Shared/Auth/**
  - app/src/Shared/Infrastructure/Yii/**
  - phpstan/stubs/yii.stub
  - app/modules/inventory/controllers/MovementController.php
  - app/modules/foods/views/foodrequest/_form.php
  - app/modules/notifications/views/notifications/create.php
  - app/controllers/SiteController.php
  - themes/default/views/layouts/fullmenu.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - themes/default/views/layouts/menus/_superuser_menu.php
  - tests/Unit/Shared/**
  - tests/Integration/Shared/**
  - CHANGELOG.md
  - .agents/tasks/README.md
  - .agents/tasks/R2-seguranca-estrutural-e-notas/R2-SEC-07.md
read_only:
  - app/models/Users.php
  - app/modules/inventory/models/**
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter Shared"
  - "composer test:integration -- --filter Shared"
---

# R2-SEC-05: Tirar o ActiveRecord da sessão (usersSchools), impor no servidor a escola do gerente e desacoplar o LoginInfo do Users

## Contexto
Sobras do R2-SEC-01 que o R2-SEC-04 deixou de fora, porque mexem em contrato de sessão ou pedem confirmação de regra de negócio. Verifique cada linha antes de começar.

**Este é um card do coordenador:** o item 1 mexe em layouts (`fullmenu.php` e os menus), que têm dono; por isso eles estão no `write_scope`. **Não rode em paralelo com o R2-SEC-06**: os dois editam `notifications/views/notifications/create.php`.

1. **`usersSchools` guarda registros do ActiveRecord na sessão** (`UserIdentity::authenticate`, estado `usersSchools`). Há **dois formatos**: para os papéis `admin`, `nutritionist`, `reader`, `guardian` e `superuser` são registros `SchoolIdentification` (`inep_id`, `name`); para os demais são registros `UsersSchool` (`school_fk` e a relação `schoolFk->name`). Quem lê: `SiteController` ≈L205–217 (já distingue os dois), `foods/views/foodrequest/_form.php`, `notifications/views/notifications/create.php`, e os **layouts** `themes/default/views/layouts/fullmenu.php` (L19 e L40, este usa `school_fk` e `schoolFk->name`), `menus/_admin_menu.php` (L31) e `menus/_superuser_menu.php` (L5). Os objetos serializados na sessão ficam desatualizados e carregam mais do que o código usa (basta o INEP e o nome).
2. **O filtro de escola do gerente no almoxarifado é só pré-preenchimento.** `inventory/controllers/MovementController::actionCreateExit` (≈L104–115) preenche `school_inep_fk` com a escola da sessão para quem tem o papel `manager`, mas logo depois faz `$model->attributes = $_POST['InventoryMovement']`, o que deixa o gerente postar outra escola. As listagens (`InventoryStock::search`, `InventoryMovement::search`, `MovementController::actionIndex`) já filtram no servidor desde o R2-SEC-01.
3. **`LoginInfo::fromRecord(Users)`** (`app/src/Shared/Auth/LoginInfo.php`) coloca o ActiveRecord no pacote `Shared/Auth`. O R2-SEC-01 pedia essa fábrica; avaliar mover para `Infrastructure` ou para o `UserIdentity`.

## Decisões prévias (humanas, antes de codar)
- **Item 2:** confirmar com o almoxarifado que o gerente nunca grava saída em outra escola, e o que acontece com o administrador (que não tem o papel `manager` e hoje escolhe a escola). É regra de negócio: o agente não decide sozinho.
  - **Decidido em 2026-12-01 (pelo responsável pelo plano, na execução do card):** só o gerente fica preso à escola da sessão; administrador e demais perfis continuam escolhendo a escola. **Confirmado em 2026-12-01 pelo responsável pelo plano:** o administrador gerencia o central e o gerente fica preso à escola dele (as decisões completas estão no R2-SEC-07).

## Objetivo
Sessão sem objetos do ActiveRecord, gerente preso à própria escola no servidor e `Shared/Auth` sem dependência do `Users`.

## Passos
1. Item 1: guardar na sessão uma lista de `SchoolRef` (`inep`, `name`) no lugar dos registros dos dois formatos, com fábrica e teste de serialização; atualizar todas as leituras listadas acima, inclusive os layouts (`write_scope`). Sessões antigas com os registros devem ser recusadas ou ignoradas (como foi feito com `loginInfos`).
2. Item 2: ignorar a escola postada para quem tem `manager` em `actionCreateExit`, com teste de integração (papel `manager`, escola postada diferente da sessão) e nota no `CHANGELOG.md`.
3. Item 3: mover `fromRecord` para fora de `Shared/Auth`, mantendo o teste.

## Fora de escopo
- Negar por padrão e CSRF (R2-SEC-02, R2-SEC-03).
- Reescrever o inventory além do item 2.

## Critérios de aceite
- [x] A sessão serializada não contém objetos do ActiveRecord em `usersSchools`.
- [x] O gerente não grava saída em outra escola. A regra tem teste (`SchoolScopeTest`); a ligação na action foi provada por curl, antes e depois, porque o app de teste é de console e não há teste PHPUnit da action (parcial, ver Handoff).
- [x] `Shared/Auth` não importa `Users`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Shared
composer test:integration -- --filter Shared
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff

### Feito
1. **Item 1.** A sessão guarda `list<SchoolRef>` (`inep`, `name`, `readonly`) no lugar dos registros `SchoolIdentification` e `UsersSchool`. `SchoolRefFactory` (Infrastructure) monta a lista nos dois formatos; `WebUser::schoolRefs()` e `schoolOptions()` entregam a lista e as opções (INEP => nome) para `SiteController::actionChangeSchool`, `fullmenu.php` (os dois seletores), os dois menus, `foods/_form.php` e `notifications/create.php`. Sessão no formato antigo: `WebUser::hasLegacySchools()` a detecta e o `endForeignSession()` (já chamado no `Controller::init`) a encerra; o usuário cai no login, sem erro.
2. **Item 2.** `SchoolScope::resolve()` (regra pura, testada) é usada no `MovementController::actionCreateExit`: com `manager`, a escola postada é ignorada e vale a da sessão. Administrador e demais perfis ficam como estavam.
3. **Item 3.** `LoginInfo::fromRecord` virou `Infrastructure\Yii\LoginInfoFactory::fromRecord`; `LoginInfo` e `SchoolRef` não importam mais o `Users`. Há um teste que confere isso lendo o código-fonte.
4. Stub do PHPStan: `user` passou a ser tipado como `WebUser` (tem `schoolRefs()`), com as duas classes novas declaradas vazias no stub (padrão do arquivo).

### Decisões
- Item 2 (regra de negócio): só o gerente fica preso, decisão de 2026-12-01. Administrador **não** é validado contra a própria lista de escolas.
- A sessão antiga é **encerrada**, e não ignorada: ignorar deixaria o seletor de escola vazio para quem estava logado. Custo: quem estiver logado no deploy entra de novo uma vez (já está no CHANGELOG, como no R2-SEC-01).
- `getRelated('schoolFk')` na fábrica, e não `$link->schoolFk`: o PHPDoc do model diz que a escola nunca é nula, mas o vínculo pode apontar para uma escola removida (o nome fica vazio).
- Ampliei o `write_scope` do card (`app/src/Shared/Auth/**`, `app/src/Shared/Infrastructure/Yii/**` e `phpstan/stubs/yii.stub`) porque as classes novas e o stub não estavam listados.

### Gates
| Comando | Resultado |
|---|---|
| `phpunit --testsuite Unit` | 262 testes, ok (8 novos: 3 de `SchoolRef` e 5 de `SchoolScope`); 4 incompletos, já existiam |
| `phpunit --testsuite Integration` (MySQL novo com `tests/_data/schema.sql`) | 151 testes, ok (10 novos em `WebUserTest` e `SessionFactoriesTest`); 10 incompletos, já existiam |
| `php-cs-fixer` (`.php-cs-fixer.src.php`, dry-run) | limpo |
| `parallel-lint` nos arquivos tocados | sem erro de sintaxe |
| PHPStan src (nível máximo, sem baseline) | sem erro |
| PHPStan legacy | sem erro |
| curl, stack efêmera, **sessão** (superuser e gerente) | arquivo de sessão com `Tag\Shared\Auth\SchoolRef`; 0 ocorrências de `SchoolIdentification`, `UsersSchool`, `CActiveRecord` ou hash de senha. Na base, a sessão tinha os dois nomes de classe |
| curl, **telas** (superuser, admin, gerente, nutricionista) | `site/index`, `foods/foodrequest/create` e `notifications/create` em 200; seletor de escola com 17 opções para superuser e admin (as 2 escolas do teste) e 16 para o gerente (só a dele); menu "Escola" aponta para `update` com 1 escola e para `index` com várias |
| curl, **troca de escola** | gerente: escola dele 200, escola alheia 403; admin: escola qualquer da lista 200 |
| curl, **saída do gerente** com escola alheia postada (2 escolas, estoque 100 em cada) | base: saída gravada na escola alheia e estoque dela baixou para 95. Depois: gravada na escola da sessão (estoque 95) e a alheia ficou em 100. Administrador escolhendo a escola: continua valendo |
| curl, **sessão no formato antigo** (registro `SchoolIdentification` injetado na sessão) | `site/index` responde 302 para o login, sem erro do PHP |
| Playwright smoke + visual (superuser), modo log | 57 passaram, 1 pulado, 0 diferença visual |
| `check-task-scope` | não rodei localmente (o worktree não tem `vendor`); conferi à mão que todos os arquivos estão no `write_scope`; o CI roda |

### Limites da verificação
- **Item 2 sem teste de integração da action.** O PHPUnit cobre a regra (`SchoolScopeTest`), mas não a action: o app de teste é de console e o `MovementController` é web. A ligação da regra na action foi provada por curl (tabela acima), antes e depois.
- Navegador (Playwright) só como superuser; o gerente, o admin e o nutricionista foram exercitados por curl logado, não por navegador.
- O `check-task-scope` local não rodou.

### Achados do Guardião (APROVADO COM RESSALVAS, sem bloqueante)
- Corrigidos neste PR: contagem de testes novos (8 de Unit); teste do pacote `Auth` agora varre todos os arquivos e pega alias, `new Users` e `Users::`; CHANGELOG cita a tela de notificações e todos os perfis vinculados a escolas.
- Aceitos e registrados: sem teste PHPUnit da action (item 2); `'0'` e array postados por quem não é gerente deixam de virar `null` (antes `empty()` os convertia; sem risco de segurança); os testes de "sem ActiveRecord na serialização" são quase tautológicos (o efeito real foi provado pela sessão no curl); nenhum teste chama o `UserIdentity::authenticate` (o login foi provado por curl); os 2 controllers do enrollmentonline não chamam `parent::init()`, então sessão antiga não é encerrada ali (só no dia do deploy, sem erro).
- **Fora do escopo, virou o card R2-SEC-07 (rascunho):** (a) o `createEntry` tem o mesmo furo do item 2 (gerente dá entrada em qualquer escola, inclusive no estoque central); (b) `createExit` faz atribuição em massa e deixa postar `type`, `user_id` e `quantity` (quantidade negativa sobe o estoque); (c) gerente sem escola na sessão cai no estoque central. O fundo é que o Almoxarifado Central é `school_inep_fk NULL` e não uma entidade: pede análise e mudança de modelo de dados (decisão do responsável em 2026-12-01).
- **Cards futuros a atualizar antes de executar:** R3-API-02 (`authenticateFromClaims(..., array $usersSchools)`) e R4-API-01 (`usersSchools`) descrevem registros do ActiveRecord; o estado agora é `list<SchoolRef>`, e gravar outro formato faz o `hasLegacySchools()` derrubar a sessão.

### Pendências e issues sugeridas
- ~~Confirmar a regra do item 2 (gerente preso à escola; administrador livre)~~: **confirmada** pelo responsável pelo plano em 2026-12-01 (ver R2-SEC-07 para o que muda no administrador).
- Gerente **sem escola na sessão** (`user->school` nulo): a escola resolvida é nula, ou seja, o estoque central, o mesmo que ele já conseguia postando a escola vazia. Não bloqueei: a decisão depende de como o central será modelado e ficou no **R2-SEC-07**.
- Gerente que também tem outro papel (ex.: administrador): `checkAccess('manager')` é verdadeiro, então fica preso. É o mesmo critério que as listagens já usam desde o R2-SEC-01.
- O administrador pode postar qualquer escola ativa, não só as da própria lista: é o comportamento de hoje e a segunda opção da decisão (validar o administrador) ficou de fora.
- `phpstan/stubs/yii.stub`: o stub agora tipa o `user` como `WebUser`; se a ilha schoolreport (que usa o `CWebUser`) passar a ser analisada pelo PHPStan src, isso precisa ser revisto.

### Riscos
Baixo a médio. O que o usuário percebe: quem estiver logado no deploy entra de novo uma vez; o gerente deixa de conseguir gravar saída em outra escola (mesmo montando o pedido à mão). Rollback: reverter o PR. As sessões abertas com a versão nova guardam `SchoolRef`, que o código antigo não entende (os seletores de escola ficariam vazios), então o rollback também pede uma nova rodada de logins.
