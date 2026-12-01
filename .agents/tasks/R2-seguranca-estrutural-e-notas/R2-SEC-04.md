---
id: R2-SEC-04
title: "Reduzir as dívidas pequenas deixadas pelo R2-SEC-01, R2-SEC-02 e R2-SEC-03"
release: R2
module: plataforma
type: seguranca
skill: tag-secure-controller
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R2-SEC-01, R2-SEC-02, R2-SEC-03]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3, 5 e 6) e seção 6 (B2)"
write_scope:
  - app/src/Shared/Infrastructure/Yii/RequestMethod.php
  - app/src/Shared/Infrastructure/Yii/TagHttpRequest.php
  - app/src/Shared/Infrastructure/Yii/WebUser.php
  - app/components/UserIdentity.php
  - app/components/Controller.php
  - app/components/utils/TagUtils.php
  - app/modules/foods/controllers/FoodrequestController.php
  - app/modules/inventory/controllers/MovementController.php
  - app/modules/resultsmanagement/controllers/ManagementschoolController.php
  - app/modules/grades/views/default/batchclose.php
  - app/modules/courseplan/resources/_initialization.js
  - tests/Unit/Shared/**
  - tests/Integration/Shared/**
  - tests/_data/access-baseline.json
  - docs/arquitetura/plano-modernizacao.md
  - docs/arquitetura/csrf-inventario.md
  - .agents/tasks/R2-seguranca-estrutural-e-notas/R2-SEC-05.md
  - .agents/tasks/R2-seguranca-estrutural-e-notas/R2-SEC-06.md
  - .agents/tasks/README.md
read_only:
  - app/controllers/SiteController.php
  - app/models/Users.php
  - app/modules/foods/views/foodrequest/_form.php
  - app/modules/notifications/views/notifications/create.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter Shared"
  - "composer test:integration -- --filter Shared"
---

# R2-SEC-04: Reduzir as dívidas pequenas deixadas pelo R2-SEC-01, R2-SEC-02 e R2-SEC-03

## Contexto
Os cards R2-SEC-01 (sessão por tenant), R2-SEC-02 (AccessPolicy) e R2-SEC-03 (CSRF em modo log) deixaram de fora, de propósito, uma lista de dívidas pequenas e de achados das revisões do Guardião. Este card junta o que dava para resolver sem decisão de produto e separa o resto em dois cards novos (R2-SEC-05 e R2-SEC-06).

## Objetivo
Fechar as dívidas pequenas, cada uma com teste, sem mudar regra de negócio.

## O que foi feito e o que ficou

| # | Dívida | Situação |
|---|---|---|
| 1 | `Controller.php` (R2-SEC-02) logava `getRequestType()`, que devolve o `_method` do **corpo** (controlado por quem chama): um POST anônimo forjava linhas no log `security.access`, e `_method[]=x` dava `TypeError` | **Feito.** `RequestMethod::fromServer()` (só `REQUEST_METHOD`, só letras, até 10) usado no `Controller` e no `TagHttpRequest` |
| 2 | `UserIdentity::authenticate()` lia `$record->password` antes de testar `$record === null` (aviso do PHP no login de usuário que não existe) | **Feito.** Guarda no início; o login continua respondendo "Usuário ou senha incorretos". Não é visível ao usuário |
| 3 | `TagUtils::generateCacheKey()` usava `user->id` (username) com `getRoles()` | **Removido.** Não tem nenhum chamador (grep no repositório inteiro). Consertar mudaria chaves de cache que ninguém usa |
| 4 | `FoodrequestController::actionUpdateReceivedFoods` fazia `setState('loginInfos', null)` num endpoint sem sessão | **Removida a linha**: era um no-op (`setState` com o valor padrão só apaga a chave, que não existe) |
| 5 | Regra "sessão de outro tenant faz logout" no `Controller::init` sem teste | **Feito.** Virou `WebUser::endForeignSession()` (4 testes); o `init()` ficou com uma chamada |
| 6 | `fetch` POST do `batchclose.php` e `XMLHttpRequest` POST do plano de curso não levavam o token CSRF (o prefilter do jQuery não os cobre) | **Feito.** Ambos mandam `X-CSRF-Token` lendo o `<meta>` |
| 7 | `ManagementschoolController` (resultsmanagement, depreciado) estendia `CController` e escapava da AccessPolicy | **Feito.** Estende `Controller` com `$layout = null` (mantém o layout do módulo); saiu de `controllersOutsideBase` da baseline |
| 8 | Plano L208 dizia `$.ajaxSetup` | **Feito.** Agora diz `$.ajaxPrefilter` e por quê |
| 9 | `usersSchools` guarda registros do ActiveRecord na sessão | **Não feito** (R2-SEC-05) |
| 10 | Filtro de escola do gerente no almoxarifado é só pré-preenchimento | **Não feito**: é regra de negócio, pede confirmação (R2-SEC-05) |
| 11 | `LoginInfo::fromRecord(Users)` põe o ActiveRecord em `Shared/Auth` | **Não feito** (R2-SEC-05) |
| 12 | 44 `<form method="post">` isolados sem token CSRF | **Não feito** (R2-SEC-06) |

## Passos
1. Para cada dívida da tabela que não pede decisão de produto: corrigir, com teste que reprova sem a correção (conferido por mutação).
2. Conferir o comportamento antes e depois numa stack efêmera semeada (curl e navegador) e rodar o smoke e o visual do Playwright logado.
3. O que ficou de fora vira card (R2-SEC-05 e R2-SEC-06), com o contexto e as decisões prévias.

## Fora de escopo
- Ligar o `enforce` do CSRF ou da AccessPolicy (R3).
- As decisões humanas já registradas nos Handoffs do R2-SEC-01, 02 e 03 (br-nham, sessões antigas em disco, gerente com mais de um papel, TLS, cache de HTML, Sentry).

## Critérios de aceite
- [x] O método do log e da validação vem do `REQUEST_METHOD`, com teste (`RequestMethodTest`).
- [x] Login de usuário inexistente não gera aviso do PHP, com teste (`UserIdentityTest`).
- [x] A regra de tenant divergente está num método testado do `WebUser`.
- [x] Os dois pontos de JS do inventário mandam o header (o do `fetch` verificado no navegador).
- [x] Nenhum controller fora do `Controller` na baseline (`controllersOutsideBase` vazio).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Shared
composer test:integration -- --filter Shared
```

## Handoff

### Feito
Itens 1 a 8 da tabela. Arquivos novos: `RequestMethod.php`, `RequestMethodTest.php`, `UserIdentityTest.php` e os cards R2-SEC-05 e R2-SEC-06.

### Decisões
- **`RequestMethod` em vez de duas cópias:** o `TagHttpRequest` (R2-SEC-03) já tinha a correção; o `Controller.php` ganhou a mesma, pela mesma classe, com o modificador `D` no padrão (um `$` sem ele aceita uma quebra de linha no fim).
- **`generateCacheKey` removido e não consertado:** sem chamadores, consertar não muda nada para ninguém. O R2-SEC-01 pedia só para registrar.
- **`UserIdentity`:** a descrição original ("dá erro") era exagerada. Em PHP 8.3 a leitura de `$record->password` com `$record` nulo é um **aviso**, não um erro: o login já respondia "Usuário ou senha incorretos" (verificado no navegador, antes e depois). O teste prova o aviso: sem a guarda, o PHPUnit reporta o aviso na linha da leitura (`failOnWarning` reprova o CI). O ganho é tirar ruído dos logs e do Sentry (um aviso por tentativa de login com usuário inexistente).
- **`ManagementschoolController`:** o `Controller` define `$layout = '//layouts/fullmenu'`, que passaria por cima do layout do módulo; por isso `$layout = null`. As duas telas do controller já respondem 500 neste ambiente semeado, antes e depois (erro que já existia na ilha depreciada); a lista de CSS e o layout são os mesmos nos dois lados.

### Gates
| Comando | Resultado |
|---|---|
| `composer test:unit` | 241 testes, ok (2 incompletos que já existiam). Novos: 14 de `RequestMethodTest` |
| `composer test:integration` | 138 testes, ok (10 incompletos que já existiam). Novos: 4 de `endForeignSession`, 2 de `UserIdentityTest` |
| Mutações | sem a guarda do `UserIdentity`: aviso do PHP na linha 18 (reprova com `failOnWarning`); `endForeignSession` sem encerrar: 2 falhas; `RequestMethod` sem o `D`: 1 falha |
| `composer lint` | `app/src` ok |
| `composer analyse` | src: sem erros. legacy conferido pelo CI |
| curl, stack efêmera, antes e depois | POST de visitante com `_method` contendo quebra de linha: **antes** o log ganhou a linha `FAKE [ERROR] [SECURITY.ACCESS] LINHA FORJADA` e `method=GET`; **depois** 0 linhas forjadas e `method=POST`. Login de usuário inexistente: "Usuário ou senha incorretos" nos dois |
| Navegador, `batchclose` | com o código novo o `fetch` POST envia `X-CSRF-Token` igual ao do `<meta>`; com o código da base, o header não vai (`null`) |
| Playwright smoke + visual (superuser), modo log | 56 passaram, 2 pulados, 0 diferença visual |

### Pendências
- O `XMLHttpRequest` do plano de curso (`courseplan/resources/_initialization.js`) leva o header pelo mesmo padrão, mas não foi exercitado no navegador (o envio depende da validação do formulário): conferido só por leitura e `node --check`.
- R2-SEC-05 e R2-SEC-06 (rascunhos).

### Riscos
- Baixo. Nenhuma mudança visível para o usuário; o log de acesso de visitante passa a mostrar o método real.
