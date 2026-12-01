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
  - app/modules/resultsmanagement/controllers/ManagementschoolController.php
  - app/modules/resultsmanagement/components/views/sideInfo.php
  - phpstan/baseline/components.neon
  - app/modules/grades/views/default/batchclose.php
  - app/modules/courseplan/resources/_initialization.js
  - tests/Unit/Shared/**
  - tests/Integration/Shared/**
  - tests/_data/access-baseline.json
  - tests/e2e/specs/islands.spec.ts
  - tests/e2e/specs/__snapshots__/resultsmanagement-index.png
  - docs/arquitetura/plano-modernizacao.md
  - docs/arquitetura/csrf-inventario.md
  - .agents/tasks/R2-seguranca-estrutural-e-notas/R2-SEC-05.md
  - .agents/tasks/R2-seguranca-estrutural-e-notas/R2-SEC-06.md
  - .agents/tasks/README.md
  - CHANGELOG.md
read_only:
  - app/modules/resultsmanagement/views/**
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
| 3 | `TagUtils::generateCacheKey()` usava `user->id` (username) com `getRoles()` | **Removido.** Não tem nenhum chamador (grep no repositório inteiro). Consertar mudaria chaves de cache que ninguém usa. A entrada da baseline do PHPStan legacy para esse `getRoles()` saiu junto (`phpstan/baseline/components.neon`) |
| 4 | `FoodrequestController::actionUpdateReceivedFoods` fazia `setState('loginInfos', null)` num endpoint sem sessão | **Removida a linha**: era um no-op (`setState` com o valor padrão só apaga a chave, que não existe) |
| 5 | Regra "sessão de outro tenant faz logout" no `Controller::init` sem teste | **Feito.** Virou `WebUser::endForeignSession()` (4 testes); o `init()` ficou com uma chamada |
| 6 | `fetch` POST do `batchclose.php` não levava o token CSRF (o prefilter do jQuery não cobre `fetch`); o `XMLHttpRequest` POST do plano de curso idem (mas o `FormData` dele já carrega o campo do `CActiveForm`) | **Feito.** Ambos mandam `X-CSRF-Token` lendo o `<meta>`; no plano de curso o header é redundante e inofensivo |
| 7 | `ManagementschoolController` (resultsmanagement, depreciado) estendia `CController` e escapava da AccessPolicy | **Feito.** Estende `Controller` com `$layout = null` (mantém o layout do módulo); saiu de `controllersOutsideBase` da baseline |
| 7b | As telas do `ManagementschoolController` (e a página Resultados do `DefaultController`, que usa o mesmo painel lateral) respondiam 500 | **Feito** (pedido durante a revisão). Três causas: erro de sintaxe do PHP 8 no `sideInfo.php`, consultas de notas em colunas que não existem mais, e duas divisões por zero (ver Decisões) |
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
- [x] O `fetch` do `batchclose` (verificado no navegador) e o XHR do plano de curso mandam o header.
- [x] Nenhum controller fora do `Controller` na baseline (`controllersOutsideBase` vazio).
- [x] As 10 ações do `ManagementschoolController` respondem 200 (antes: 500), com dados de exemplo e sem dados.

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
- **`ManagementschoolController` estende o `Controller`:** o `Controller` define `$layout = '//layouts/fullmenu'`, que passaria por cima do layout do módulo; por isso `$layout = null` (a lista de CSS e o layout são os mesmos antes e depois, medido no navegador). Mudança para quem usa a ilha logado: passa a ter o timeout por inatividade e o Sentry do `Controller` (como o `DefaultController` do mesmo módulo já tem). Visitante com AJAX recebe 401 JSON **antes e depois** (medido por curl nas duas versões; o Guardião supôs que antes recebia os dados, mas o 401 já vinha de outro ponto), então não há exposição fechada aqui.
- **O 500 das telas, resolvido a pedido (ilha depreciada, alteração livre):**
  1. `components/views/sideInfo.php` (o painel lateral que o layout renderiza **depois** do conteúdo) tinha ternários aninhados sem parênteses, que são erro de sintaxe no PHP 8: a página saía cortada com status 500, sem nada no log da aplicação (é o arquivo que o `ci:lint` excluía). Viraram `if/elseif`, que era a intenção (no PHP 7 o ternário aninhado era avaliado da esquerda para a direita e dava um resultado diferente do pretendido).
  2. As consultas de notas liam `grade.grade1..4`, `recovery_grade1..4` e `recovery_final_grade`, colunas que a tabela `grade` não tem mais (as notas por bimestre ficam em `grade_results`: `grade_1..4`, `rec_partial_1..4`, `rec_final`). Portei os nomes (`grade_N`, `rec_partial_N`, `rec_final`) e a tabela nas 7 consultas. **A equivalência semântica `recovery_gradeN` para `rec_partial_N` é uma suposição**: conferi com dados de exemplo (nota 4 com recuperação 6 conta como aprovada, 100%), mas ninguém do negócio validou. A ilha é depreciada (R7-RESULTSMANAGEMENT).
  3. Duas divisões por zero (erro no PHP 8): `actionLoadDataForEvolution` quando não há notas no bimestre, e os percentuais do `sideInfo.php` quando nenhuma escola tem estrutura cadastrada. Ficam em 0.
- **Gates da CI desta rodada:** o Guardião reprovou a primeira versão por dois checks vermelhos: (a) a baseline do PHPStan legacy tinha uma entrada para o `getRoles()` do `generateCacheKey` removido (`reportUnmatchedIgnoredErrors`), removida; (b) o Semgrep marcou `createCommand($sql)` em `actionLoadPerformanceChartData` (falso positivo: os filtros vêm de `buildInCondition()`, só placeholders), com `// nosemgrep: tag-php-sql-injection-command-or-query` e a justificativa na linha de cima (o repositório não tinha precedente de `nosemgrep`; a alternativa é ajustar a regra em `.semgrep/`, arquivo do coordenador).
- **`FoodrequestController`:** a linha removida só era no-op para chamador sem sessão; para um usuário logado que chamasse o endpoint ela apagava o `loginInfos` dele. Remover é benéfico, e o golden master de foods não depende dela. (`tests/Integration/Foods/GoldenMaster/README.md` e `FoodsKnownBugsTest.php` ainda citam "L260"; estão fora do escopo.)
- **`composer.json`:** o `ci:lint` ainda exclui `sideInfo.php` do `parallel-lint`. O arquivo agora passa; a exclusão pode sair (arquivo do coordenador, fora do `write_scope`).

### Gates
| Comando | Resultado |
|---|---|
| `composer test:unit` | 241 testes, ok (2 incompletos que já existiam). Novos: 14 de `RequestMethodTest` |
| `composer test:integration` | 138 testes, ok (10 incompletos que já existiam). Novos: 4 de `endForeignSession`, 2 de `UserIdentityTest` |
| Mutações | sem a guarda do `UserIdentity`: aviso do PHP na linha 18 (reprova com `failOnWarning`); `endForeignSession` sem encerrar: 2 falhas; `RequestMethod` sem o `D`: 1 falha |
| `composer lint` | `app/src` ok; `php -l` ok nos arquivos tocados (inclusive o `sideInfo.php`) |
| `composer analyse` | src: sem erros. legacy: sem o aviso de entrada não casada da baseline (os 4 erros que sobram no meu container são do `sedsp/usecases/tests`, com caminhos do Windows, e não aparecem no CI) |
| curl, stack efêmera, antes e depois | POST de visitante com `_method` contendo quebra de linha: **antes** o log ganhou a linha `FAKE [ERROR] [SECURITY.ACCESS] LINHA FORJADA` e `method=GET`; **depois** 0 linhas forjadas e `method=POST`. Login de usuário inexistente: "Usuário ou senha incorretos" nos dois |
| Navegador, `batchclose` | com o código novo o `fetch` POST envia `X-CSRF-Token` igual ao do `<meta>`; com o código da base, o header não vai (`null`) |
| resultsmanagement, antes e depois (curl logado e navegador) | **antes:** as 3 telas e 4 das 7 ações JSON davam 500 (`Unknown column 'g.grade1'`, ParseError do `sideInfo.php` e divisão por zero). **depois:** as 10 ações dão 200. Com 2 linhas de exemplo em `grade_results`, `loadPerformanceChartData` devolve as notas por bimestre, `loadDataForProficiency` conta por faixa e `loadDataForEvolution` dá `{g1:50.0, g2:100.0, g3:50.0, g4:0.0}` |
| Playwright smoke + visual (superuser), modo log | 57 passaram, 1 pulado, 0 diferença visual. A página `resultsmanagement-index` estava registrada como defeito conhecido (500 cortado antes do `sideInfoWidget`, R1-QA-01) e o teste passou a falhar com "Expected to fail, but passed": tirei o `knownIssue` de `islands.spec.ts` e gerei o snapshot visual na imagem do Playwright (estável em duas execuções) |

### Pendências
- O `XMLHttpRequest` do plano de curso (`courseplan/resources/_initialization.js`) leva o header pelo mesmo padrão, mas não foi exercitado no navegador (o envio depende da validação do formulário): conferido só por leitura e `node --check`. O `FormData` dele já leva o campo do `CActiveForm`.
- O snapshot visual novo (`resultsmanagement-index.png`) foi gerado na imagem `mcr.microsoft.com/playwright:v1.65.1-noble` contra a stack semeada, a mesma do CI.
- A equivalência `recovery_gradeN` para `rec_partial_N` nas consultas do resultsmanagement é uma suposição (ver Decisões).
- O `ci:lint` do `composer.json` ainda exclui o `sideInfo.php` (coordenador).
- R2-SEC-05 e R2-SEC-06 (rascunhos).

### Riscos
- Baixo para tudo, exceto o resultsmanagement: as telas passam de 500 para funcionando, com a suposição das colunas de recuperação acima. O log de acesso de visitante passa a mostrar o método real.
