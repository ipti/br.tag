---
id: R1-FRONT-06
title: "Fixar o layout do portal schoolreport e de resultsmanagement e, depois, trocar o padrão para fullmenu e remover o Blueprint"
release: R1
module: plataforma
type: css
skill: tag-ui-refactor
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-FRONT-03]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F0) e seção 8.5; resto do R1-FRONT-03"
write_scope:
  - app/modules/schoolreport/controllers/DefaultController.php
  - app/modules/resultsmanagement/controllers/DefaultController.php
  - app/modules/schoolreport/SchoolreportModule.php
  - app/modules/resultsmanagement/ResultsmanagementModule.php
  - app/components/Controller.php
  - css/screen.css
  - css/ie.css
  - css/print.css
  - css/main.css
  - css/bg.gif
  - themes/default/views/layouts/main.php
  - themes/default/views/layouts/column1.php
  - tests/e2e/**
read_only:
  - themes/default/views/layouts/fullmenu.php
  - app/modules/schoolreport/controllers/FormsController.php
  - app/modules/schoolreport/controllers/ReportsController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/fullmenu.php
acceptance:
  - "git grep -nE \"layouts[./]+(main|column1)\\b\" -- app themes   (só docblocks do Gii e app/gii)"
  - "ls css themes/default/views/layouts   (sem screen/ie/print/main.css, bg.gif, main.php e column1.php)"
  - "As telas schoolreport/default/{select,grades,frequency,index} e resultsmanagement/default/index renderizam como decidido, com o usuário certo"
  - "Playwright (smoke e visual) sem diferença nova"
---

# R1-FRONT-06: Fixar o layout do portal schoolreport e de resultsmanagement e, depois, trocar o padrão para fullmenu e remover o Blueprint

## Contexto
**Card do coordenador, com revisão humana obrigatória.** Ele é o resto do `R1-FRONT-03`, que foi reduzido (só `column2` e a propriedade nos 8 controllers) porque a auditoria achou dois controllers que **dependem do padrão** `Controller::$layout`:

| Controller | Telas | O que acontece hoje |
|---|---|---|
| `schoolreport/DefaultController` | `select`, `grades`, `frequency`, `index` (só `login` e `error` põem o layout `login`) | Estende `Controller` e não declara `$layout`. O `SchoolreportModule` tem `$this->layout = 'schoolreport'` e `layoutPath`, mas não faz `$controller->layout = ...`. No Yii 1.1 o `$layout` do controller (não nulo) vence o do módulo, então o efetivo é `//layouts/column1` → `main` |
| `resultsmanagement/DefaultController` | `index` | Idem: o `ResultsManagementModule` só define `$this->layout = '...resultsmanagement'`; o efetivo é `column1` → `main` |

Trocar o padrão para `fullmenu` os quebraria: o `fullmenu.php` usa `Yii::app()->user->school` e `TagUtils::checkAccess` e redireciona visitante ao login (≈L5–7). O portal `schoolreport` usa um `CWebUser` próprio (prefixo `_schoolreport`, `SchoolreportModule.php` ≈L24–33), para responsável e aluno; o `resultsmanagement/default/index` não tem filtro de acesso. A pasta `css/` da raiz (Blueprint) e os layouts `main` e `column1` só existem por causa desses dois (e do padrão). `schoolreport/default/*` não está no E2E; `resultsmanagement-index` está como `knownIssue` (HTTP 500, ver `R1-QA-01`), sem cobertura visual.

O restante do contexto (nomes iguais de CSS, `css/form.css` que fica, `themes/default/css/print.css` e `sass/css/main.css` que ficam) está no `R1-FRONT-03`.

## Objetivo
Cada uma das duas telas passa a ter o layout **escolhido por uma pessoa** declarado de forma explícita; só então o padrão de `Controller::$layout` vira `//layouts/fullmenu` e o Blueprint e os layouts `main` e `column1` saem, sem mudar o comportamento.

## Passos
1. **Decisão humana (bloqueia o resto):** qual layout cada tela deve usar de fato (o do módulo, `fullmenu` ou outro) e se o visitante de `resultsmanagement/default/index` deve ir ao login.
2. Fixar o layout nos dois controllers (ou, melhor, no `beforeControllerAction` dos dois módulos, com `$controller->layout = $this->layout`, como os demais módulos fazem).
3. Ajustar o E2E: o portal `schoolreport` precisa de um usuário próprio (sessão `_schoolreport`) e de dados na seed; incluir `schoolreport/default/select` e as telas do `resultsmanagement` (hoje `knownIssue`).
4. Trocar `Controller::$layout` para `//layouts/fullmenu` e corrigir o docblock.
5. `git grep` com caminho completo e apagar `css/screen.css`, `css/ie.css`, `css/print.css`, `css/main.css`, `css/bg.gif` (só o `css/main.css` o usava) e os layouts `main.php` e `column1.php`. **Não** apagar `css/form.css`, `themes/default/css/print.css` nem `sass/css/main.css`.
6. Rodar o Playwright (smoke e visual) e abrir as telas dos dois controllers no navegador, com o usuário certo.

## Fora de escopo
- Os demais `css/*.css` (`form`, `admin`, `grades`, `lunch`, `reports`, `sagres`, `sedsp`).
- Alterar `fullmenu.php` ou outro layout, e os docblocks do Gii.

## Critérios de aceite
- [x] Layout dos dois controllers declarado (decisão do coordenador; o portal dos pais usa o layout do módulo porque o `fullmenu` quebra: ver Handoff).
- [x] `Controller::$layout` é `//layouts/fullmenu`; os arquivos do Blueprint e os layouts `main` e `column1` não existem mais.
- [ ] O smoke e o visual não têm diferença nova e o console não mostra 404 de CSS.

## Como verificar
```bash
git grep -nE "layouts[./]+(main|column1)\b" -- app themes
git grep -nE "css/(screen|ie|print|main)\.css" -- app themes
ls css themes/default/views/layouts
# Playwright: ver tests/e2e/README.md
```

## Handoff
- **Decisões do coordenador (2026-11-30):**
  - `resultsmanagement/default/index` usa o **`fullmenu`**.
  - Relatórios (`schoolreport/FormsController` e `ReportsController`) **mantêm** o layout próprio de página limpa (`reports` e `reportsclean`); não foram tocados.
  - A tela que os pais acessam (`schoolreport/DefaultController`) "pode usar o `fullmenu`": **testei antes** (ver abaixo) e ele **quebra** (HTTP 500); por isso ela usa o layout do próprio módulo.
- **Teste dos três layouts no portal dos pais** (stack descartável, login por CPF do responsável da seed e senha "MTS", rotas `select`, `grades` e `frequency`):

  | Layout | Resultado |
  |---|---|
  | Antes (`column1` → `main`) | HTTP 200, mas com o layout de demonstração do Yii (cabeçalho "TAG Home About Contact", rodapé "Copyright © 2026 by My Company. Powered by Yii Framework") |
  | `fullmenu` | **HTTP 500** nas três telas: `CException: A propriedade "CWebUser.loginInfos" não está definida`. O `fullmenu` lê o `loginInfos` e as permissões do usuário interno do TAG, que o portal (sessão `_schoolreport`) não tem |
  | Layout do módulo (`schoolreport.php`, o que `SchoolreportModule::$layout` sempre quis) | HTTP 200: cabeçalho "Boletim Escolar", "Voltar", "Sair", nome do responsável e os cartões dos alunos |

- **Feito:**
  - `schoolreport/DefaultController`: `public $layout = null`, para o Yii usar o layout do módulo (`schoolreport`). `login` e `error` continuam trocando para `login` nas próprias actions. Antes a propriedade herdava `column1` (não nulo), que vence o layout do módulo no Yii 1.1.
  - `resultsmanagement/DefaultController`: `public $layout = 'webroot.themes.default.views.layouts.fullmenu'`.
  - `Controller::$layout` passou a `//layouts/fullmenu` (docblock corrigido).
  - Apagados `css/screen.css`, `css/ie.css`, `css/print.css`, `css/main.css`, `css/bg.gif` (só o `css/main.css` o usava) e os layouts `main.php` e `column1.php`. Ficaram `css/form.css`, `themes/default/css/print.css` e `sass/css/main.css`.
  - E2E: 3 páginas novas do portal dos pais (`portal-select`, `portal-grades`, `portal-frequency`, em `tests/e2e/specs/schoolreport-portal.spec.ts`), com login próprio (`prepare`) e um responsável fictício na seed (`ids.json`: `guardianCpf`, `guardianPassword`; CPF de exemplo e senha são as iniciais "MTS", nenhum dado real). 3 snapshots-base novos.
- **Visão do usuário (mudança visível, intencional):** as telas dos pais deixam de usar o layout de demonstração do Yii e passam a usar o layout "Boletim Escolar" do módulo.
- **Gates** (stack descartável: mysql 8.0 + app com nginx e php-fpm da imagem do projeto + Playwright na imagem oficial; sempre local):

  | Comando | Resultado |
  |---|---|
  | `php -l` e `php-cs-fixer --dry-run --diff` nos 3 PHP | sem erro e sem diferenças |
  | `phpstan analyse` | `[OK] No errors` |
  | `git grep` por `layouts/(main\|column1\|column2)` e `beginContent(` (fora de docblocks do Gii e `app/gii`) | nenhum uso |
  | `git grep` por `css/(screen\|ie\|print\|main).css` (fora dos outros diretórios) | só `themes/default/css/print.css` (usado por `fullmenu`, `reports` e `reportsclean`) e `sass/css/main.css` |
  | Smoke, portal (3 páginas) e `resultsmanagement-index` | portal: passa (com a entrada do allowlist abaixo); `resultsmanagement-index`: falha esperada (`knownIssue`) |
  | Visual, portal, 3 execuções seguidas | a primeira teve dois timeouts de 60 s (carga fria da stack local) e as duas seguintes passaram com diferença zero |
  | Visual e smoke dos outros 25 pares | **o `e2e.yml` do PR é quem decide**: a stack local no Windows teve erros de I/O no bind mount (arquivos estáticos respondendo 500 e `EIO` ao apagar `test-results`), e os resultados locais daquelas páginas **não são confiáveis** |

- **Allowlist (novo):** `portal-jquery-cdn` (`$ is not defined`), só para as três páginas do portal. O layout do módulo carrega o jQuery de `ajax.googleapis.com` e o Semantic UI de `cdnjs.cloudflare.com`, hosts que o teste bloqueia. Removida pelo novo card **`R1-FRONT-07`** (`rascunho`).
- **Os 3 snapshots do portal são "sem CDN":** como o teste bloqueia os hosts externos, as imagens foram gravadas **sem o CSS do Semantic UI** (links azuis sublinhados, texto corrido; só o cabeçalho escuro, que vem do `layout.css` local, aparece estilizado). São baselines da estrutura e do layout do módulo ("Boletim Escolar", "Voltar", "Sair"), não do visual completo. A revisão humana deve aprová-los sabendo disso; o `R1-FRONT-07` os regrava.
- **`resultsmanagement/default/index`: HTTP 500 persiste (agora com o `fullmenu`).**
  - Sem login: a action lê `Yii::app()->user->hardfoot` (estado que só existe depois do login) e o `CWebUser` lança `CException: A propriedade "CWebUser.hardfoot" não está definida`. A action não tem filtro de acesso.
  - Autenticado como `teste_superuser`: continua 500, com a resposta cortada logo depois do título "Município" e antes do `sideInfoWidget`; **nenhum erro de PHP chegou ao log** (conferi com `log_errors` ligado no php-fpm). Causa ainda desconhecida; segue como `knownIssue` no E2E e no `R1-QA-01`.
- **Pendências e cards sugeridos:**
  - **`R1-FRONT-07`** (criado, `rascunho`): servir jQuery e Semantic UI do portal localmente, tirar a entrada do allowlist e regravar os snapshots.
  - O `R1-QA-01` foi editado só para registrar o achado do `resultsmanagement` (fora do `write_scope` deste card).
  - Issue sugerida, fora deste card: `schoolreport/components/UserIdentity.php` (≈L31-40) lê `$students[0]` antes de checar `count($students) === 0`; um CPF inexistente gera erro em vez de "usuário inválido".
  - Decisão ainda aberta sobre o `resultsmanagement/default/index`: a action não tem filtro de acesso; com o `fullmenu` o visitante seria redirecionado ao login se a action chegasse a renderizar.
  - `R1-QA-01`: o 500 do `resultsmanagement` (causa do caso sem login já conhecida; a do caso autenticado, não). Sugestão de correção do caso sem login: `Yii::app()->user->getState('hardfoot', false)` e proteger a action com `accessControl`.
  - Os cards `R1-FRONT-04` e `R1-FRONT-05` citam o Blueprint como do R1-FRONT-03: atualizar.
  - `R6-PROFESSIONAL` (≈L53) cita o padrão `column2`.
- **Riscos:**
  - O padrão de `Controller::$layout` mudou: um controller novo sem layout próprio usa o `fullmenu`, que **redireciona visitante ao login** (certo para telas internas; rotas públicas precisam de layout próprio).
  - Aparência das telas dos pais muda (do layout de demonstração para o do módulo).
  - Se um controller futuro ficar com `$layout = null` fora de um módulo com layout, o Yii não acha `main.php` (apagado) e renderiza sem layout, em silêncio; hoje nenhum cai nisso (auditoria do Guardião).
  - Rollback: reverter o commit (voltam os arquivos apagados e os layouts anteriores).
