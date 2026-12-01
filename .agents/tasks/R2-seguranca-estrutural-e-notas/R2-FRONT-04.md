---
id: R2-FRONT-04
title: "Carregar um único jQuery por página (1.12.4 com Migrate) e tirar o jQuery do CDN das ilhas"
release: R2
module: plataforma
type: frontend
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-FRONT-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F2, pacote do jQuery, ilhas e scriptMap)"
write_scope:
  - app/config/main.php
  - themes/default/js/vendor/**
  - themes/default/views/layouts/fullmenu.php
  - themes/default/views/layouts/reports.php
  - themes/default/views/layouts/resultsmanagement.php
  - app/modules/schoolreport/views/layouts/schoolreport.php
  - app/modules/schoolreport/views/layouts/login.php
  - app/modules/enrollmentonline/layouts/enrollmentonline.php
  - tests/e2e/jqmigrate/**
  - docs/arquitetura/jqmigrate-relatorio.md
  - .gitignore
  - themes/default/js/jquery.min.js
read_only:
  - vendor/yiisoft/yii/framework/web/js/**
  - themes/default/js/jquery/fullcalendar/**
forbidden:
  - composer.json
  - app/models/**
  - themes/default/js/common.js
  - themes/default/js/util.js
acceptance:
  - "composer lint"
  - "composer analyse"
  - "git grep -nE \"ajax.googleapis.com/ajax/libs/jquery|js/jquery.min.js\" -- themes app   (sem resultados)"
  - "Suíte Playwright (R1-FRONT-01), smoke e visual completos, sem diferença não aprovada e sem pageerror ou console.error"
  - "docs/arquitetura/jqmigrate-relatorio.md gerado com os avisos JQMIGRATE por página"
---

# R2-FRONT-04: Carregar um único jQuery por página (1.12.4 com Migrate) e tirar o jQuery do CDN das ilhas

## Contexto
Este é um **card do coordenador**: edita `app/config/main.php` e os layouts, que têm dono. É o card de maior risco visual do R2 no front, então a suíte do R1-FRONT-01 precisa estar verde antes.

Hoje cada página pode ter mais de um jQuery (verificado):
- `themes/default/views/layouts/fullmenu.php` ≈L101–102 carrega `js/jquery.min.js` (**1.8.2**, cabeçalho do arquivo) e o `jquery-ba-bbq.js` por tag crua no `<head>`.
- Páginas com `CGridView` ou `CJui*` chamam `registerCoreScript('jquery')`, e o Yii injeta o jQuery **1.12.4** (`vendor/yiisoft/yii/framework/web/js/packages.php` ≈L15–17 e `source/jquery.min.js`) **depois** da tag crua. Plugins carregados antes ficam presos à cópia 1.8.2.
- `layouts/reports.php` ≈L3–9: define `$cs->scriptMap` com chaves `jquery.js?v=...`, que nunca casam com nada (o mapa compara o nome do arquivo e o pacote do Yii é `jquery.min.js`), e depois registra o 1.8.2 por `registerScriptFile`.
- As ilhas usam o jQuery **1.11.3** do CDN do Google: `layouts/resultsmanagement.php` ≈L77 (com jQuery UI 1.11.4, Bootstrap 3 e select2 do CDN), `app/modules/schoolreport/views/layouts/schoolreport.php` ≈L103 e `login.php` ≈L29 (estes dois, com protocolo relativo).
- `app/modules/enrollmentonline/layouts/enrollmentonline.php` não carrega jQuery; ele só chega se algum widget o registrar. Os scripts do layout (≈L48–59) já dependem dele.
- `main.php` não tem o componente `clientScript`. O Yii permite redefinir o pacote com `clientScript.packages['jquery']`, e todos os pacotes que dependem dele passam a usar o novo.
- O `themes/default/js/jquery/fullcalendar/fullcalendar.min.js` (FullCalendar 1.5.4, ≈L309–310 do `fullmenu`) é o plugin mais sensível à troca 1.8.2 → 1.12.4.

## Objetivo
Toda página carrega um único jQuery 1.12.4 (com o Migrate 1.4.1 nas páginas do sistema), por `registerCoreScript('jquery')`, e as ilhas deixam de depender do CDN do jQuery.

## Passos
1. Rode a suíte atual e guarde o baseline. Rode os layouts com o console aberto e anote o que já dá erro hoje.
2. Coloque em `themes/default/js/vendor/` os arquivos `jquery-1.12.4.js` e `.min.js` (copie de `vendor/yiisoft/yii/framework/web/js/source/`) e `jquery-migrate-1.4.1.js` e `.min.js` (do pacote `jquery-migrate@1.4.1` do npm, com a licença). Versões exatas, nada de `latest`.
3. `main.php`: componente `clientScript` com `packages['jquery']` apontando para esses arquivos, em versão **não minificada com `YII_DEBUG`** (inclusive o Migrate, para os avisos legíveis). Prefira `baseUrl` literal (o app roda na raiz do host; confirmar) a `basePath`, que publica no `assetManager` com `forceCopy` em debug (≈L136).
4. `fullmenu.php` e `reports.php`: troque a tag crua por `$cs->registerCoreScript('jquery')` e registre o `jquery-ba-bbq.js` com `registerScriptFile(..., CClientScript::POS_HEAD)` depois. Confira que **nenhum** script inline do `<head>` usa `$` antes do ponto em que o Yii injeta o jQuery. Remova o `scriptMap` morto do `reports.php`.
5. Ilhas (`resultsmanagement.php`, `schoolreport.php` e `login.php` do schoolreport): troque o `<script>` do 1.11.3 do CDN pelo `jquery-1.12.4.min.js` local, **sem** Migrate. Os demais CDNs (UI, Bootstrap 3, select2, Semantic UI) ficam para o R3.
6. `enrollmentonline.php`: chame `registerCoreScript('jquery')` no topo, antes dos scripts do layout.
7. Se o grep mostrar que `themes/default/js/jquery.min.js` (1.8.2) não tem mais referência, apague o arquivo. Se alguma view ainda o referenciar, liste no Handoff.
8. **Relatório do JQMIGRATE:** um teste Playwright em `tests/e2e/jqmigrate/` percorre as páginas do smoke, coleta as mensagens `JQMIGRATE` do console (o Migrate usa `console.warn`) e `jQuery.migrateWarnings`, e gera `docs/arquitetura/jqmigrate-relatorio.md` (página, aviso, quantidade, arquivo de origem). Esse relatório precisa chegar a zero antes do jQuery 3 (F6).
9. Rode a suíte visual e o smoke **completos**. Atenção ao FullCalendar 1.5.4 (calendário e quadro de horários) e às páginas que até agora só enxergavam o 1.8.2. Qualquer diferença vai a revisão humana com captura.

## Fora de escopo
- jQuery UI e datepicker (R2-FRONT-05) e jQuery 3 (R8).
- Corrigir os usos depreciados que o Migrate apontar.
- Trocar os outros CDNs das ilhas e reescrevê-las.
- `common.js`, `util.js` e o carregamento deles.

## Critérios de aceite
- [ ] Cada layout carrega um único jQuery, e `jQuery.fn.jquery` é `1.12.4` em todas as páginas do smoke.
- [ ] Nenhum `<script>` de jQuery 1.8.2 ou 1.11.3 resta em `themes` e `app`.
- [ ] O `scriptMap` do `reports.php` foi removido.
- [ ] Smoke e suíte visual sem diferença não aprovada, sem `pageerror` ou `console.error` novos.
- [ ] O FullCalendar funciona (calendário e quadro de horários).
- [ ] O relatório JQMIGRATE foi gerado e está versionado.

## Como verificar
```bash
composer lint && composer analyse
git grep -nE "ajax.googleapis.com/ajax/libs/jquery|js/jquery.min.js" -- themes app   # esperado: sem resultados
npx playwright test tests/e2e   # com a aplicação no ar; peça URL e credenciais antes
```
No navegador: `jQuery.fn.jquery` no console de cada tipo de página (menu completo, relatório, login, enrollmentonline, resultsmanagement, schoolreport) e conferir que `window.jQuery === $`.

- Confirmar: a ordem em que o Yii injeta os scripts no `<head>` (`renderHead` vem antes de `</head>`), com a página aberta.
- Confirmar: se algum script de módulo no `<head>` usa `$` antes da injeção.
- Confirmar: com o produto, se a mudança 1.11.3 → 1.12.4 nas ilhas é aceita (elas não têm o Migrate).
- Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff
- **Feito (19 arquivos):**

| Onde | O que |
|---|---|
| `themes/default/js/vendor/` (6 arquivos novos) | `jquery-1.12.4.js` e `.min.js`, `jquery-migrate-1.4.1.js` e `.min.js` e as duas licenças. Vieram do `npm pack jquery@1.12.4 jquery-migrate@1.4.1` (versões exatas). O jQuery é o mesmo código do arquivo que o Yii traz (`vendor/yiisoft/yii/framework/web/js/source/`); só os comentários de cabeçalho trocam `http` por `https`. |
| `.gitignore` | exceção `!/themes/default/js/vendor/`. A regra solta `vendor` do `.gitignore` (e o `core.ignorecase` do Windows) ignorava a pasta em silêncio, o mesmo problema do `frontend/vendor/` e do `app/src/**/Db/`. Validado a partir de `git archive`. |
| `app/config/main.php` | componente `clientScript` com `packages['jquery']` apontando para `themes/default/js/vendor`: jQuery 1.12.4 **e o Migrate 1.4.1 no mesmo pacote**, em versão sem `.min` quando `TAG_DEBUG` (variável `YII_DEBUG`; o `YII_DEBUG` da web é sempre falso, por isso o `TAG_DEBUG`) e `.min` em produção. |
| `layouts/fullmenu.php` | sai a tag crua do jQuery 1.8.2 e a do `jquery-ba-bbq.js`; entram `registerCoreScript('jquery')` e o BBQ por `registerScriptFile(..., POS_HEAD)`. |
| `layouts/reports.php` | sai o `scriptMap` morto e a tag do 1.8.2; entram `registerCoreScript('jquery')` e o BBQ. |
| `layouts/resultsmanagement.php` | a ilha usa o `jquery-1.12.4.min.js` do tema (sem Migrate) no lugar do 1.11.3 do CDN do Google. |
| `enrollmentonline/layouts/enrollmentonline.php` | `registerCoreScript('jquery')` no topo (o layout não carregava jQuery nenhum). |
| `themes/default/js/jquery.min.js` (1.8.2) | **apagado**: sem nenhuma referência restante em `themes`, `app`, `css` e `js`. |
| `tests/e2e/jqmigrate/` | `jqmigrate.spec.ts` (29 páginas), `playwright.config.ts` próprio (o `npx playwright test` do CI não o roda), `report.mjs` (gera o Markdown) e `.gitignore` da pasta de saída. |
| `docs/arquitetura/jqmigrate-relatorio.md` | o relatório gerado. |

- **Diferenças do texto do card (conferidas no código e no navegador):**
  - **Os layouts do `schoolreport` não tinham jQuery para trocar:** `schoolreport.php` e `login.php` ficaram sem nenhum `<script>` no R1-FRONT-07 (o portal dos pais foi para o design system TAG). Não editei os dois (ainda estão no `write_scope`, sem uso). As páginas do portal carregam zero scripts.
  - **O Migrate fica dentro do pacote `jquery`, não num pacote à parte registrado pelo layout.** O layout só roda depois da view, então os scripts dos widgets (`bbq`, `yiigridview` do CGridView) já estariam registrados e o Migrate viria **depois** deles. Dentro do pacote, ele sempre vem logo após o jQuery. Uma análise do HTML de 19 páginas (base × novo) mostrou o problema na primeira tentativa (classroom-list e instructor-list) e confirmou a correção.
  - **A página de login também passa a ter o Migrate** (ela carrega o pacote do Yii). Em produção o `.min` não escreve nada no console.
  - **O grep do card agora dá vazio:** ele casava `resultsmanagement.php:79`, o **jQuery UI 1.11.4** (`ajax.googleapis.com/ajax/libs/jqueryui/`). Com a decisão do dono de que a ilha é depreciada e pode ser alterada à vontade, troquei só o host para o cdnjs (mesma versão 1.11.4, nenhuma mudança de comportamento) e acrescentei `integrity` e `crossorigin` (o Sonar, regra S5725, exige SRI no script novo; o hash sha512 confere com o da API do cdnjs). O jQuery UI único segue sendo do R2-FRONT-05.
  - **`write_scope` ampliado** (frontmatter): `.gitignore` (a exceção acima) e o `jquery.min.js` do 1.8.2, que saiu de `read_only` e entrou no escopo porque foi apagado.

- **Antes × depois (análise do HTML servido, base × novo, 19 páginas):** a base carregava **duas cópias do jQuery** (1.8.2 e 1.12.4) em classroom (lista e formulário), instructor (lista) e student-form, só a 1.8.2 nas demais, e o login usava o 1.12.4 do Yii; o `enrollmentonline` não tinha jQuery. No novo: **exatamente um** `vendor/jquery-1.12.4(.min).js` por página, com o Migrate logo depois, e a ordem de produção igual à de debug.

- **Gates:**

| Verificação | Resultado |
|---|---|
| `php-cs-fixer` (dist) nos 5 PHP alterados | sem diferença |
| PHPStan legado nos PHP alterados (`main.php`, layout do enrollmentonline) | 8 erros, **os mesmos da base** (constantes `TAG_VERSION`, `INSTANCE`, `DBCONFIG` e `IAuthManager::getRoles()`, que só aparecem quando o arquivo é analisado sozinho). Nenhum novo. Os layouts de `themes/**` ficam fora das duas configurações do PHPStan. |
| `tsc --noEmit` de `tests/e2e` | sem erro |
| `scripts/check-task-scope` (19 arquivos) e `scripts/frontend-metrics --base=origin/docs/plano-modernizacao` | os dois saem com 0 |
| Playwright `jqmigrate`, numa stack descartável (MySQL novo, seed do e2e, nginx + php-fpm com `YII_DEBUG=1`, imagem oficial `v1.65.1-noble`) | **29 de 29 passam**: `jQuery.fn.jquery` é `1.12.4` e `window.jQuery === $`, no máximo **um arquivo do jQuery baixado** por página, Migrate `1.4.1` em todas as páginas do sistema; a ilha sem Migrate |
| Suíte completa (smoke + visual) na mesma stack | **55 passam, 2 puladas** (os visuais dos dois `knownIssue`), **0 diferença visual** (inclui as páginas de calendário e de horários) e **1 falha de smoke: `instructor-form`**, abaixo |

- **A falha de smoke do `instructor-form` é um flake que já existe na base:** `pageerror: query function not defined for Select2 s2id_InstructorIdentification_edcenso_city_fk`. Apareceu na suíte completa local (e a base falhou igual, na mesma stack) e no primeiro `e2e.yml` deste PR; o mesmo teste, rodado sozinho, **passa**. A run do R1-FRONT-07 (20:37) falhou com o mesmo erro e passou no re-run sem mudança de código, e a base passou na run do R1-FRONT-05. Ou seja: intermitente, não determinístico. O erro vem do `select2` do formulário (`js/instructor/form/_initialization.js`), que este card não toca. A prova é o `e2e.yml` verde após o re-run; se voltar a falhar de forma estável, trato como regressão. Um card ou issue próprio para o flake fica a critério de quem revisa.

- **O relatório JQMIGRATE** (3 avisos distintos em 22 páginas, só na carga da página):
  - `jQuery.browser is deprecated`: `themes/default/js/jquery-ba-bbq.js:978` (22 páginas);
  - `jQuery.fn.size() is deprecated`: `themes/default/js/common.js:88` (22 páginas);
  - `jQuery.fn.load() is deprecated`: `js/instructor/form/_initialization.js:5` e o `_initialization.js` do formulário da escola (2 páginas).

  Os três são do R3 (`common.js`) e do R8; o BBQ pode sair quando nada usar `$.bbq`. O relatório não percorre cliques nem AJAX: há mais avisos que só aparecem em uso.

- **Decisões que pedem confirmação humana (card de risco alto):**
  - **1.11.3 → 1.12.4 na ilha `resultsmanagement`** (sem Migrate): a página responde HTTP 500 com a base semeada (R1-QA-01), então a mudança foi conferida no HTML e não no navegador. O dono confirmou que a ilha é depreciada e pode ser alterada sem mais cuidado.
  - **jQuery 1.8.2 → 1.12.4 nas páginas que só viam o 1.8.2** (a maioria). O smoke e o visual passam; o que o Migrate avisa em uso (cliques, formulários, AJAX) não foi percorrido.
  - **O FullCalendar 1.5.4 não é chamado em lugar nenhum:** `fullmenu.php:313` e `reports.php:83` só carregam o script e o CSS; nenhum arquivo do app chama `.fullCalendar(` (o módulo `calendar` e o `timesheet` não o usam). Ao carregar, ele só registra `$.fn.fullCalendar` no jQuery 1.12.4, e a carga está coberta pelo smoke, pelo visual e pelo `jqmigrate`. Remover o FullCalendar dos dois layouts é peso morto a tirar num card futuro, fora deste PR.
- **Pendências:** os workflows do GitHub (`ci.yml`, `e2e.yml`) só rodam no PR; o `composer lint`/`analyse` completo (todo o repositório) fica para o CI, aqui rodei o php-cs-fixer e o PHPStan nos arquivos alterados.
- **Fora de escopo (achado do guardião):** o template do Gii (`app/gii/iptimodule/templates/francisco-template/`) ainda traz um layout e um `jquery-1.11.3.min.js` próprios. Não é layout em uso (o Gii só liga com `TAG_DEBUG` e `GII_ENABLED`) e não aparece no grep do card.
