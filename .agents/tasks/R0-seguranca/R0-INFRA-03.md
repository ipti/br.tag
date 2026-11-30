---
id: R0-INFRA-03
title: "Ligar o exception handler do Yii em produção sem vazar stack e com 403/404 corretos"
release: R0
module: plataforma
type: seguranca
skill: .agents/playbooks/bugfix.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: []
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achado 9) e seção 6 (B0, item 0.3)"
write_scope:
  - config.php
  - app/config/main.php
  - themes/default/views/site/error.php
  - app/modules/lunch/views/default/error.php
  - app/modules/schoolreport/views/default/error.php
  - app/controllers/SiteController.php
read_only:
  - vendor/yiisoft/yii/framework/base/CErrorHandler.php
  - vendor/yiisoft/yii/framework/base/CApplication.php
  - vendor/websupport/yii-sentry/src/**
  - themes/default/views/layouts/login.php
forbidden:
  - composer.json
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "Matriz de curl da seção Como verificar: 404 e 403 com o status certo, sem file/line/trace no corpo, em YII_DEBUG=0"
  - "Erro de teste em homologação chega ao Sentry uma única vez; 404 e 403 não geram evento"
---

# R0-INFRA-03: Ligar o exception handler do Yii em produção sem vazar stack e com 403/404 corretos

## Contexto
> **Premissa revista na execução (2026-11-30):** o exception handler do Yii já está ligado em produção e o 500 em branco não acontecia; o problema real era o vazamento técnico nas páginas de erro. O texto abaixo é o original e fica **desatualizado** nos itens do handler (veja o Handoff e o plano, seção 2, achado 9).

**Card do coordenador.** Mexe em `config.php` e em `app/config/main.php` (arquivo com dono). O `SiteController.php` também é tocado pelo R0-SQL-01, em trechos diferentes: quem entrar depois faz rebase.

**O problema** (achado 9): `config.php` (≈L27–38), com `YII_DEBUG` falso, define `YII_ENABLE_ERROR_HANDLER` e `YII_ENABLE_EXCEPTION_HANDLER` como `false`. Sem o handler do Yii (`CApplication::initSystemHandlers`, ≈L968–974), todo `CHttpException` (400, 403, 404) é exceção não tratada: o PHP devolve 500 em branco (`display_errors=0`, `error_reporting(0)`, ≈L29–35). Os cards de segurança do R0 usam 403 e 400, que hoje aparecem como 500 em produção.

**Armadilhas encontradas ao ler o código** (confirmar cada uma):
1. **O view de erro imprime tudo.** `themes/default/views/site/error.php` (≈L49) faz `foreach ($error as $key => $err)` e mostra `file`, `line`, `trace` e `traces`. O `CErrorHandler::handleException` (`vendor/yiisoft/yii/framework/base/CErrorHandler.php` ≈L201–210) monta essas chaves sempre. Com o handler ligado em produção, **a stack vazaria para o usuário**, ao contrário do que o plano supõe. Os views `app/modules/lunch/views/default/error.php` (≈L35) e `app/modules/schoolreport/views/default/error.php` (≈L37) fazem `json_encode($error)`, com o mesmo vazamento. `SiteController::actionError` (≈L55–64) devolve `$error['message']` em AJAX, e a mensagem de uma `CDbException` traz o SQL.
2. **`YII_DEBUG=false` liga o debug.** `config.php` ≈L4 faz `(bool) getenv('YII_DEBUG')`, e `(bool) "false"` é `true` (testado: `YII_DEBUG=false` resulta em debug ligado; `0`, vazio e ausente resultam em desligado). Verifique o valor real da variável em cada ambiente antes de corrigir.
3. **O handler de erros do PHP deve continuar desligado.** O `initSystemHandlers` registra `set_error_handler(..., error_reporting())`, e `handleError` encerra a requisição a cada aviso. O legado tem muitos avisos. Ligue só o handler de **exceções**.
4. **Visitante.** O erro é renderizado pelo `SiteController` com o layout padrão `fullmenu`, que redireciona visitante para o login (`themes/default/views/layouts/fullmenu.php` ≈L5–7). Um 404 para visitante viraria 302.
5. **Sentry.** `CApplication::handleException` (≈L724–740) registra **toda** exceção, inclusive `CHttpException`, em nível `error` com categoria `exception.<Classe>[.<status>]`. A rota do Sentry (`main.php` ≈L27–31, `levels error,warning`, `enabled => !YII_DEBUG`) sem filtro de categoria enviaria cada 403 e 404. A rota de arquivo (≈L13–16) só aceita `application,system.*`, então as exceções deixariam de aparecer no log local. O SDK do Sentry também instala handlers próprios (`Client::init`, `installPhpErrorReporting`): **confirmar** se um erro gera um ou dois eventos.
6. `errorHandler` (`main.php` ≈L226–228) só define `errorAction => 'site/error'`. Os módulos `lunch` e `schoolreport` trocam essa action por `lunch/default/error` e `schoolreport/default/error`.

Pelo `renderException` (≈L347–359), `CHttpException` ou `YII_DEBUG` falso usam `errorAction`; só com debug ligado e exceção comum aparece a tela verbosa do Yii.

## Objetivo
Em produção, erros viram uma página de erro com o status HTTP correto e sem detalhes técnicos, e o Sentry continua recebendo os erros reais sem ruído de 403 e 404.

## Passos
1. **Levantamento:** registre no Handoff o valor de `YII_DEBUG` de homologação e de produção. Se algum for a string `false`, avise antes de seguir: a correção do item 2 desliga o debug onde ele estava ligado sem querer.
2. **`config.php`:** trate `YII_DEBUG` com `filter_var(getenv('YII_DEBUG'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false` (sem o `(bool)`). No ramo de produção, deixe `YII_ENABLE_EXCEPTION_HANDLER` ligado por padrão e permita desligar por `YII_ENABLE_EXCEPTION_HANDLER=0` no ambiente (volta atrás sem novo deploy). Mantenha `YII_ENABLE_ERROR_HANDLER` falso.
3. **Views de erro** (os três): fora de debug, mostre só o código, uma mensagem fixa por status (por exemplo 403 "Você não tem permissão", 404 "Página não encontrada", demais "Erro inesperado") e o link de suporte que já existe. Mostre a `message` apenas quando `$error['type'] === 'CHttpException'`. O bloco técnico (`file`, `line`, `trace`) só aparece com `YII_DEBUG` verdadeiro. Em `SiteController::actionError`, aplique a mesma regra à resposta AJAX.
4. **Visitante:** em `actionError`, use `$this->layout = 'login'` quando `Yii::app()->user->isGuest` (confirmar que o layout `login` renderiza sem sessão, como já faz em `actionLogin`).
5. **Sentry e log** (`main.php`): na rota do Sentry, acrescente `'except' => ['exception.CHttpException.4*']` para não enviar 4xx. Na rota de arquivo, acrescente `exception.*` em `categories`, para os 4xx e 500 ficarem no log local.
6. **Eventos duplicados:** em homologação, dispare um erro de teste (uma exceção lançada numa action temporária, sem commitar) e confirme **um** evento no Sentry. Se vierem dois, ajuste a rota ou a inicialização do SDK e registre a decisão.
7. Rode a matriz da seção Como verificar com `YII_DEBUG=0` e `YII_DEBUG=1`, para usuário logado e para visitante.

## Fora de escopo
- Ligar o handler de erros do PHP (aviso e notice) ou limpar avisos do legado.
- Redesenhar as páginas de erro ou as das ilhas (F5 do plano).
- Trocar o Sentry ou mudar amostragem e `release`.
- Corrigir os controllers que lançam `CHttpException`.

## Critérios de aceite
- [ ] Com `YII_DEBUG=0`, rota inexistente responde **404** e uma action que lança 403 responde **403**, ambos com a página de erro do TAG.
- [ ] Nenhum corpo de erro em `YII_DEBUG=0` contém caminho de arquivo, número de linha, `Stack trace` ou texto de SQL.
- [ ] Exceção comum (500) responde 500 com mensagem fixa e é registrada.
- [ ] Visitante em rota inexistente vê a página de erro com o status certo (não um 302 para o login).
- [ ] `YII_DEBUG=false` (texto) passa a significar debug desligado.
- [ ] O Sentry recebe o erro de teste uma vez e não recebe 403 nem 404; os 4xx aparecem no log local.
- [ ] O valor de `YII_DEBUG` de cada ambiente consta no Handoff.

## Como verificar
```bash
H=http://localhost    # com YII_DEBUG=0 no ambiente; repita com YII_DEBUG=1
curl -i "$H/?r=site/rotaInexistente"                          # visitante: esperado 404, sem file/line/trace
curl -i -b "PHPSESSID=<sessão>" "$H/?r=site/rotaInexistente"  # logado: esperado 404
curl -i -b "PHPSESSID=<sessão de professor>" "$H/?r=systemadmin/default/index"   # esperado 403 (após o R0-SYSADMIN-01)
curl -s -b "PHPSESSID=<sessão>" "$H/?r=site/rotaInexistente" | grep -ciE "stack trace|\.php|trace:|line:"   # esperado 0
curl -i -H "X-Requested-With: XMLHttpRequest" -b "PHPSESSID=<sessão>" "$H/?r=site/rotaInexistente"            # corpo curto, sem SQL

YII_DEBUG=false php -r '$d = filter_var(getenv("YII_DEBUG"), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false; var_dump($d);'   # esperado: bool(false)
composer lint && composer analyse
```
Para o Sentry, use homologação: crie uma action temporária que lança `Exception('teste sentry')`, chame uma vez e confira no painel; chame também uma rota 404 e confirme que não gera evento. Não faça commit da action. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
- **⚠️ Premissa do card revista na execução** (o Contexto e os passos 2 e 5 abaixo estão desatualizados; o plano, seção 2 achado 9 e B0 0.3, também):
  - O `index.php` carrega o `yii.php` **antes** do `config.php`, e o `YiiBase.php` (≈L20, L30, L34) já define `YII_DEBUG=false` e `YII_ENABLE_EXCEPTION_HANDLER` e `YII_ENABLE_ERROR_HANDLER` como `true`. Os `defined(...) or define(...)` de `YII_*` no `config.php` são **inertes** na aplicação web.
  - Consequência 1: o exception handler **já está ligado** em produção, e o 500 em branco para `CHttpException` **não acontece**. Medido com `YII_DEBUG=0` no container: 404, 403, 400 e 500 já saíam com o status certo e com a página de erro do TAG.
  - Consequência 2: o problema real era o **vazamento**. Com `YII_DEBUG=0`, as páginas de erro imprimiam `file`, `line`, `trace` e o SQL de uma `CDbException`, e o AJAX devolvia o SQL.
  - Consequência 3: a constante `YII_DEBUG` na web é **sempre falsa**, mesmo com a variável de ambiente em `1` (o docker-compose de desenvolvimento a define). Por isso o passo 2 (`YII_ENABLE_EXCEPTION_HANDLER=0` por ambiente) **não foi feito**: seria código morto.
  - Os PRs já mesclados dos cards SQL citam "em produção o 400 vira 500 em branco até o R0-INFRA-03". Isso não procede; o risco real que eles herdam é o vazamento, que este card fecha.
- **Feito:**
  - `SiteController::safeErrorView()` (nova, estática, usada pelo site e pelos módulos `lunch` e `schoolreport`): devolve código, título fixo por status (400, 403, 404 e "Erro inesperado"), o detalhe **só** para `CHttpException` com código abaixo de 500 e o bloco técnico só quando `TAG_DEBUG` está ligado.
  - `actionError`: no AJAX devolve só o detalhe seguro ou o título (a mensagem completa só com `TAG_DEBUG`); visitante passa a usar o layout `login`, e assim recebe 404/403 em vez de 302 para o login.
  - As três views de erro deixam de despejar o array do erro e passam tudo por `CHtml::encode` (antes o texto ia cru para o HTML). A view do tema registra os 5 CSS do login para o visitante, porque o layout `login` não carrega nenhum.
  - `config.php`: `YII_DEBUG` lido com `filter_var` direto (`(bool) "false"` era `true`) e nova constante `TAG_DEBUG`, que reflete a variável de ambiente e é a que as páginas de erro usam.
  - `main.php`: a rota do Sentry ganhou `except: exception.CHttpException.4*` e a rota de arquivo passou a registrar `exception.*`.
- **Decisões:**
  - **Não mexi** nas constantes `YII_*` do `config.php` nem no `index.php` (fora do `write_scope`). Mexi apenas no que tem efeito real.
  - **Não mexi** no ramo `if (YII_DEBUG)` do `config.php` (`display_errors`, `error_reporting`) nem no `enabled => !YII_DEBUG` do Sentry: como a constante é sempre falsa, trocar para `TAG_DEBUG` mudaria o comportamento do desenvolvimento (Sentry deixaria de enviar no docker-compose, e o PHP mostraria erros). Isso é decisão do coordenador.
  - O detalhe fica restrito a código `< 500` porque quatro controllers lançam `new CHttpException(500, $e->getMessage())` (`courseplan/CourseplanController.php` ≈L445, `courseplan/DefaultController.php` ≈L295, `foods/FoodmenuController.php` ≈L269, `grades/DefaultController.php` ≈L656), e a mensagem de uma `CDbException` traz o SQL. Achado do guardião.
  - O `YII_DEBUG` de cada ambiente **não foi levantado** (passo 1): só se conhece o `docker-compose.yml` de desenvolvimento (`YII_DEBUG=1`).
- **Gates:**

| Comando | Resultado |
|---|---|
| `php -l` nos 6 arquivos | Aprovado |
| `php-cs-fixer` nos arquivos de `app/` | Sem violação nova: `main.php` e a view do `lunch` já tinham as mesmas violações na base, em linhas que não toquei; `SiteController` e a view do `schoolreport` limpos |
| `phpstan analyse --memory-limit=512M` | Aprovado, `No errors` |
| `safeErrorView` isolada, com `TAG_DEBUG` desligado e ligado (6 casos cada) | Aprovado, inclusive `CHttpException` 500 com SQL |
| `filter_var` de `YII_DEBUG` como texto | `'false'`, `'0'`, `''`, `'off'` e ausente dão `false`; `'1'` e `'true'` dão `true` |
| Filtro do Sentry e do log no `CLogger` do Yii | 4xx excluídos do Sentry; exceções agora entram no log em arquivo |
| Log da aplicação após a matriz | Registra `exception.CHttpException.404/403/400`, `CDbException` e `CException` (antes não apareciam) |
| Matriz HTTP com `YII_DEBUG=0` e `YII_DEBUG=1` (tabela abaixo) | Aprovada |
| Erro de teste chegando **uma vez** ao Sentry, sem evento para 404 e 403 | **Não verificado**: sem homologação nem painel do Sentry |
| `403` de `systemadmin/default/index` para professor | **Não verificado**: depende do R0-SYSADMIN-01 |
| Página do visitante no navegador | **Não verificado** (só o HTML: título, texto e 5 folhas de CSS) |
| `composer lint` global | **Não rodado**: já falha no repositório todo; rodei nos arquivos do card |

- **Evidência antes e depois** (`YII_DEBUG=0`, login `teste_instructor`; "vaza" = corpo com `file`, `line`, `trace`, `.php` ou SQL):

| Caso | Antes | Depois |
|---|---|---|
| 404 rota inexistente, visitante | **302** para o login | **404** |
| 404 rota inexistente, logado | 404, vaza | 404, sem vazar |
| 403 `changeYear`, visitante | **302** | **403** |
| 403 `changeSchool` com escola alheia, logado | 403, vaza | 403, sem vazar |
| 400 id inválido, logado | 400, vaza | 400, sem vazar |
| 500 exceção comum (view ausente) | 500, vaza (**217 KB**) | 500, sem vazar (15 KB) |
| 500 com SQL na mensagem | 500, vaza | 500, sem vazar |
| 404 via AJAX | 404, sem vazar | 404, sem vazar |
| 500 com SQL via AJAX | 500, **devolve o SQL** | 500, "Erro inesperado." |

  Com `YII_DEBUG=1` o bloco técnico aparece só nas páginas HTML, e os status continuam certos.
- **Pendências e issues sugeridas** (nada disso foi alterado):
  - **`lunch/DefaultController::actionError` (≈L15) e `schoolreport/DefaultController::actionError` (≈L25)** ainda fazem `echo $error['message']` no AJAX, então o SQL continua vazando nesses dois módulos. Os controllers estão fora do `write_scope`: ampliar o escopo ou abrir card.
  - Quatro controllers lançam `CHttpException(500, $e->getMessage())` (lista acima): a causa do SQL na mensagem fica; este card só impede que ela chegue à tela.
  - Decidir se `enabled => !YII_DEBUG` do Sentry, o ramo `if (YII_DEBUG)` e o `forceCopy` (macete) passam a usar `TAG_DEBUG`, ou se o `index.php` passa a carregar o `config.php` antes do `yii.php`. Isso muda o comportamento de desenvolvimento e é do coordenador (R1-BASE).
  - O Sentry está **sempre habilitado**, inclusive no docker-compose de desenvolvimento, porque `YII_DEBUG` é sempre falso.
  - `app/runtime/` (onde ficam os logs, agora com mais conteúdo) precisa de bloqueio no nginx: R0-INFRA-02.
  - Atualizar o plano (seção 2, achado 9, e B0 0.3) e este card com a premissa revista; é decisão humana.
  - Validar em homologação o evento único no Sentry (passo 6) e levantar o `YII_DEBUG` de cada ambiente (passo 1).
- **Riscos:**
  - Toda página de erro muda de aparência e de texto: quem dependia do bloco técnico para suporte passa a ver só o código; o detalhe fica no log em arquivo (que agora registra as exceções).
  - O log em arquivo cresce, porque passa a registrar também os 4xx.
  - O visitante agora vê a página de erro e não vai direto ao login: uma rota que antes redirecionava (302) responde 404 ou 403.
  - Eventos duplicados no Sentry não foram avaliados (o `Client::init` do SDK instala handlers próprios).
- **Revisão do Guardião:** `tag-plan-guardian` (subagente independente): **aprovado com ressalvas**. Confirmou a premissa revista (`index.php` ≈L33–35 e `YiiBase.php`) e a sintaxe do `except` e do `exception.*` em `CLogger::filterAllCategories`. As ressalvas viraram a restrição a `code < 500` (feita) e as pendências acima.
- **Revisão humana obrigatória antes do merge** (card de segurança, `risk: alto`), incluindo a aprovação da reescrita da premissa do card e do plano.
