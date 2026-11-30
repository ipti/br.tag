---
id: R1-BASE-03
title: "Atualizar o yiisoft/yii de 1.1.31 para 1.1.32 (suporte a PHP 8.4)"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-BASE-02]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, bloco Yii e PHP) e seção 9"
write_scope:
  - composer.json
  - composer.lock
read_only:
  - vendor/yiisoft/yii/CHANGELOG
  - config.php
  - app/config/main.php
  - themes/default/views/layouts/**
forbidden:
  - app/**
  - themes/**
  - .github/**
  - Dockerfile
acceptance:
  - "docker exec tag-app composer update yiisoft/yii"
  - "docker exec tag-app php -r 'require \"vendor/yiisoft/yii/framework/yii.php\"; echo Yii::getVersion();'   (esperado: 1.1.32)"
  - "composer lint"
  - "composer analyse"
  - "Smoke das telas da seção Como verificar, sem diferença de comportamento"
---

# R1-BASE-03: Atualizar o yiisoft/yii de 1.1.31 para 1.1.32 (suporte a PHP 8.4)

## Contexto
**Card do coordenador:** só `composer.json` e `composer.lock`, num PR **isolado**, depois do R1-BASE-02 (que já deixou o lock estável).

Fatos:
- `composer.json` fixa `"yiisoft/yii": "1.1.31"` (≈L5). O `composer.lock` tem `yiisoft/yii 1.1.31`.
- O `vendor/yiisoft/yii/CHANGELOG` local termina na **1.1.31 (10/04/2025)**, que já traz a correção da CVE-2025-32027. As notas da 1.1.32 não estão no repositório: **confirmar:** ler o CHANGELOG da 1.1.32 (GitHub `yiisoft/yii` ou Packagist) e anotar no Handoff os itens que tocam em `CHtml`, `CActiveForm`, `CClientScript` (jQuery e `bbq`), `CDbCommand`, `CUploadedFile`, `CWebUser`, sessão e `CDbCache`.
- O plano (seção 9) registra que a 1.1.32 (dezembro de 2025) dá suporte ao PHP 8.4 e que o suporte de segurança do PHP 8.3 acaba em 31/12/2027. A subida para o PHP 8.4 **não** é feita aqui.
- `config.php` define `YII_VERSION` com `Yii::getVersion()`; o `index.php` carrega o framework de `vendor/yiisoft/yii/framework/yii.php`.
- `app/config/main.php` usa `assetManager.forceCopy = YII_DEBUG`. Os scripts core do Yii (jquery.yiigridview, bbq etc.) são publicados em `/assets`, então um framework novo exige limpar essa pasta (`composer clear-assets`).

## Objetivo
O framework fica na 1.1.32 e as telas continuam se comportando como antes.

## Passos
1. Leia o CHANGELOG da 1.1.32 e anote os itens relevantes (ver Contexto).
2. Em `composer.json`, troque para `"yiisoft/yii": "1.1.32"`.
3. Rode `docker exec tag-app composer update yiisoft/yii` e confirme que o `git diff composer.lock` só mexe no `yiisoft/yii` (e no `content-hash`). Se o Composer puxar outros pacotes, registre e justifique.
4. Rode `composer clear-assets` e recarregue as telas (os assets core são republicados).
5. Rode `composer lint` e `composer analyse`.
6. Faça o smoke da seção Como verificar. Qualquer diferença visual ou de comportamento bloqueia o PR: registre no Handoff e **não** contorne no código de aplicação neste card.

## Fora de escopo
- Subir para o PHP 8.4 ou alterar `config.platform.php`.
- Corrigir deprecations novos que apareçam no log: só registrar.
- Qualquer mudança em `app/`, `themes/` ou `index.php`.

## Critérios de aceite
- [x] `composer.json` e `composer.lock` apontam para `yiisoft/yii 1.1.32` e nenhum outro pacote mudou sem justificativa.
- [x] `Yii::getVersion()` retorna `1.1.32` dentro do container.
- [x] **O comportamento não muda:** nenhuma tela do smoke apresenta erro novo (48 rotas comparadas, 0 divergências). **Parcial:** estilo e console de JavaScript não foram olhados no navegador (ver Handoff).
- [x] Os itens do CHANGELOG da 1.1.32 que tocam o TAG estão listados no Handoff.

## Como verificar
```bash
docker exec tag-app composer update yiisoft/yii
docker exec tag-app php -r 'require "vendor/yiisoft/yii/framework/yii.php"; echo Yii::getVersion(), "\n";'   # esperado: 1.1.32
composer clear-assets
composer lint && composer analyse
```
Smoke no navegador (seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes). Abrir, salvar quando houver formulário, e olhar o console do navegador:
- login e logout, home com os gráficos;
- lista e formulário de aluno (`CActiveForm`, validação e gravação);
- lista com paginação (`CGridView`/`CListView`) e filtro;
- upload de arquivo (foto do aluno ou logo da escola, `CUploadedFile`);
- lançamento de notas (`grades`) e diário de classe (`classdiary`);
- um relatório com layout `reports` e um com `reportsclean`;
- troca de escola e de ano (`site/changeSchool`, `site/changeYear`).

## Handoff
- **Feito:** `composer.json` (`"yiisoft/yii": "1.1.32"`) e `composer.lock`. O diff do lock tem 12 linhas: **só o `yiisoft/yii` mudou** (`1.1.31` → `1.1.32`, release de 2025-12-23) e o `content-hash`. Nenhum outro pacote foi tocado (`composer update yiisoft/yii`, com o `platform.php 8.3.13`).
- **O que a 1.1.32 muda de fato** (CHANGELOG lido no pacote instalado e diff arquivo a arquivo entre as duas versões: **10 arquivos mudam e 1 é novo; nenhum JS, CSS ou template do framework mudou**):

| Item do CHANGELOG | Arquivo | Toca o TAG? |
|---|---|---|
| Enh #4587: socket em `CRedisCache` | `caching/CRedisCache.php` | Não (o TAG não usa Redis: `git grep CRedisCache` só acha o próprio framework) |
| Bug #4578: PHP 8.4, `session_set_save_handler()` | `web/CHttpSession.php` + novo `web/CHttpSessionHandler.php` | **Só com armazenamento de sessão customizado** (`useCustomStorage`). O TAG não define o componente `session`, então usa sessão em arquivo do PHP e esse caminho **não é executado**. Sessão normal segue funcionando: login e dezenas de requisições seguidas com o mesmo cookie nas duas versões |
| Bug #4573: deprecation em `CArrayDataProvider` | `web/CArrayDataProvider.php` | Sim: `macete/lessonsrecord/day` e `tools/default/viewLogs`. Teste direto com chave de ordenação ausente: **mesma ordem (`2,3,4,1`) nas duas versões** |
| Bug #4591: deprecation em `CCaptchaAction` | `web/widgets/captcha/CCaptchaAction.php` + `validators/CCaptchaValidator.php` | Sim: `site/captcha` e `ContactForm` (regra `captcha`). `site/captcha&refresh=1` e `site/contact` com status e tamanho iguais |
| (versão) | `YiiBase.php`, `yiilite.php`, `UPGRADE`, `README`, `CHANGELOG` | Não |

  Nada mudou em `CHtml`, `CActiveForm`, `CClientScript` (jQuery e bbq), `CDbCommand`, `CUploadedFile`, `CWebUser` nem `CDbCache`. Os itens do CHANGELOG da 1.1.31 (CVE-2025-32027, bbq) já estavam no lock anterior.
- **Gates (container da imagem do projeto, `vendor` do lock novo):**

| Verificação | Resultado |
|---|---|
| `Yii::getVersion()` | `1.1.32` |
| `phpstan analyse` (config do repo) | **[OK] No errors** |
| `php-cs-fixer fix --dry-run` (repo inteiro) | **201 violações, igual à base** (nenhum arquivo PHP do TAG mudou) |
| Comparação de telas: duas instâncias do mesmo código, uma com o Yii 1.1.31 montado por cima do `vendor` e outra com o 1.1.32; logado como `teste_admin` e como `teste_superuser`, `YII_DEBUG=0` | **48 rotas, 0 divergências de status ou erro.** Diferença de 1 a 4 bytes em 4 telas (conteúdo dinâmico) e conteúdo diferente com o mesmo tamanho em `site/captcha` e `site/contact` (código aleatório do captcha), sem erro. Telas: home, login, erro, sedsp, sagres, foods (4), systemadmin (5), school, student, instructor, classroom, wizard, timesheet, calendar, lunch, schoolreport, notifications, courseplan, classdiary, dashboard, quiz, enrollmentonline, professional, stages, curricularcomponents, tools, captcha, contact, logout e os formulários de criação (`student`, `school`, `classroom`) |
| **Cobre o que o R1-BASE-04 deixou sem verificar** (telas autenticadas de `student`, `grades`, `schoolreport` e `sedsp`) | `student`, `sedsp` e `schoolreport/forms/index` abrem como esperado e iguais nas duas versões. Em `grades` e nos relatórios, **a primeira rodada usou rotas que eu tinha chutado e que não existem** (`grades/grades/index`, `reports/default/index`, `gradestructure/default/index`: 404/500 nas duas versões, sem relação com o Yii); a segunda rodada, com as rotas reais, está na linha seguinte |
| **Notas e relatórios com as rotas reais** (`GradesRoutes.php` e `*Routes.php`; ids válidos do tenant de desenvolvimento; `teste_admin` e `teste_superuser`) | **29 rotas, 0 divergências** de status, erro ou CSS/JS referenciados. Notas: `grades/default/{grades,gradesRelease,reportCard,classClosureList}`, `grades/concept/{index,create}`, `grades/structure/{index,create}`, `grades/entry/*`. Relatórios (200 e do mesmo tamanho nas duas versões): `school/school/reports` e `reportsMonthlyTransaction`, `schoolreport/forms/*` (ficha de matrícula com 2,4 MB, declaração de matrícula, certificado de conclusão, ficha individual, boletim, IMC, termo de suspensão e outros), `aeerecord/reports/aeeRecordReport`, `foods/reports/shoppingListReport`. Em 4 telas de notas o corpo difere em 2 bytes: é só o hash do diretório de assets, que inclui a versão do framework (`11651b1` × `981f000b`); os arquivos e a ordem dos CSS/JS são os mesmos |

- **Decisões:**
  - `composer clear-assets` não foi necessário no teste: as instâncias usaram `/assets` próprio e os arquivos publicados do framework não mudaram (nenhum JS/CSS do Yii difere entre as versões). **No deploy, rodar `composer clear-assets` continua sendo prudente.**
  - Os deprecations novos que apareçam no log não foram corrigidos (fora de escopo); nenhum foi observado nas telas comparadas.
- **Não verificado:**
  - Navegador: estilo e console de JavaScript (o card pede), **gravação** de formulário (`CActiveForm` com POST), upload de arquivo (`CUploadedFile`), `CGridView` com paginação e filtro, **gravação** de notas e do diário, **impressão** dos relatórios no navegador (layouts `reports` e `reportsclean`; só o HTML foi comparado), troca de escola e de ano. Só GET foi comparado. O risco é baixo porque nenhum desses componentes mudou no framework, mas o card pede o smoke no navegador e ele depende de credenciais e aprovação.
  - Achados que já existiam e **não são desta mudança** (iguais nas duas versões): `tools/default/viewLogs` e três relatórios (`schoolreport/forms/ataSchoolPerformance`, `foods/reports/foodMenuReport` e `inventory/quotation/report`) respondem 500 com os dados de teste. Não investiguei a causa.
- **Pendências:** nenhuma deste card. O suporte ao PHP 8.4 que a 1.1.32 traz **não** foi ativado (fica para quando o `platform.php` subir).
- **Riscos:** baixo. Diff mínimo de dependência, framework com 10 arquivos alterados e nenhum caminho executado pelo TAG de forma diferente além de captcha e `CArrayDataProvider`, ambos comparados. Rollback: reverter o commit.
