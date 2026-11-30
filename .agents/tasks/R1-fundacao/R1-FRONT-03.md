---
id: R1-FRONT-03
title: "Remover o CSS Blueprint e os layouts main, column1 e column2, e trocar o layout padrão para fullmenu"
release: R1
module: plataforma
type: css
skill: .agents/playbooks/ui-refactor.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: bloqueado
depends_on: [R1-FRONT-01]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F0, bloco Limpeza: CSS Blueprint)"
write_scope:
  - css/screen.css
  - css/ie.css
  - css/print.css
  - css/main.css
  - css/bg.gif
  - themes/default/views/layouts/main.php
  - themes/default/views/layouts/column1.php
  - themes/default/views/layouts/column2.php
  - app/components/Controller.php
  - app/modules/abilities/controllers/CourseclassabilitiesController.php
  - app/modules/aeerecord/controllers/DefaultController.php
  - app/modules/enrollmentonline/controllers/EnrollmentonlinepreenrollmenteventonlineController.php
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/foods/controllers/FoodinventoryController.php
  - app/modules/foods/controllers/FoodnoticeController.php
  - app/modules/professional/controllers/DefaultController.php
  - app/modules/student/controllers/StudentimcController.php
read_only:
  - app/modules/*/*Module.php
  - app/controllers/**
  - themes/default/views/layouts/fullmenu.php
  - css/form.css
  - app/gii/**
forbidden:
  - css/form.css
  - css/admin.css
  - css/grades.css
  - css/lunch.css
  - css/reports.css
  - css/sagres.css
  - css/sedsp.css
  - sass/**
  - composer.json
  - .github/**
acceptance:
  - "git grep -nE \"layouts[./](main|column1|column2)\\b\" -- app themes   (só sobram os templates de app/gii)"
  - "git grep -nE \"css/(screen|ie|print|main)\\.css\" -- app themes   (só devem sobrar themes/default/css/print.css e sass/css/main.css, que são outros arquivos)"
  - "cd tests/e2e && npx playwright test   (smoke e visual do R1-FRONT-01 sem diferença nova, contra a stack local, com URL, credenciais e aprovação pedidas ao usuário)"
  - "composer lint"
  - "composer analyse"
---

# R1-FRONT-03: Remover o CSS Blueprint e os layouts main, column1 e column2, e trocar o layout padrão para fullmenu

## Contexto
**Card do coordenador e com revisão humana obrigatória** (remove arquivos, mexe em layouts e em `app/components/Controller.php`). Só começa depois do Playwright do R1-FRONT-01, que é a rede visual.

Fatos conferidos:
- **Os arquivos do Blueprint** (raiz `css/`): `screen.css` (10,5 KB), `ie.css`, `print.css` e `main.css` (2,5 KB). Só o layout `themes/default/views/layouts/main.php` os carrega (≈L9–15), mais `form.css` (que **não** sai: o `fullmenu.php` ainda o registra, ≈L83).
- **Cuidado com nomes iguais:** `css/main.css` (Blueprint) **não** é o `sass/css/main.css` (design system, usado em quase todas as telas), e `css/print.css` não é o `themes/default/css/print.css` (usado em `fullmenu.php` ≈L65 e em `reports.php`). Ao procurar referências, use o caminho completo, não só o nome.
- **Os layouts:** `column1.php` e `column2.php` fazem `beginContent('//layouts/main')`; `column2.php` usa `CPortlet` e `CMenu` do `zii`. `main.php` é o modelo cru do Yii (cabeçalho "My Company").
- **Padrão atual:** `app/components/Controller.php` (≈L16–19) tem `public $layout = '//layouts/column1';`, com docblock que cita `column1`.
- **Quem troca de layout:** quase todo módulo faz `$controller->layout = 'webroot.themes.default.views.layouts.fullmenu'` em `Module::beforeControllerAction` (34 arquivos `*Module.php`; `resultsmanagement` usa o layout `resultsmanagement`; `schoolreport` usa `schoolreport` via `layoutPath`). Os controllers raiz declaram `fullmenu` (`Site`, `Administrator`, `Censo`) e `Site` usa `login` no login.
- **Exceção importante:** `app/modules/gradestructure/` tem só `controllers/` e `views/`, **sem classe `*Module.php`**, embora esteja em `main.php` (≈L121). Ele não tem o override de layout: confirmar se o módulo é alcançável e qual layout seus controllers usam de fato.
- **Referências diretas a `column2`:** oito controllers declaram `public $layout = '//layouts/column2'`: `abilities/CourseclassabilitiesController`, `aeerecord/DefaultController`, `enrollmentonline/EnrollmentonlinepreenrollmenteventonlineController` e `...studentidentificationController`, `foods/FoodinventoryController` e `FoodnoticeController`, `professional/DefaultController` e `student/StudentimcController`. Hoje o override do módulo vence, mas o texto fica pendurado. Vários outros controllers só têm o **comentário** do Gii citando `column2`.
- **O `fullmenu.php` redireciona visitante para o login** (≈L5–7). Um controller que caia no layout padrão sem override e seja aberto sem login hoje mostraria o layout Blueprint e passaria a ser redirecionado.

## Objetivo
Sem o CSS Blueprint e sem os layouts `main`, `column1` e `column2`; o padrão de `Controller::$layout` passa a ser `//layouts/fullmenu`, e o sistema se comporta como antes.

## Passos
1. **Auditoria do layout efetivo.** Para cada um dos controllers (raiz e de módulos), determine o layout que ele usa de fato: layout definido na action, depois `beforeControllerAction` do módulo, depois `$layout` do controller, depois o padrão. Use `codegraph explore "beforeControllerAction layout"` e o grep de `layout`. Monte uma tabela no Handoff e destaque qualquer controller cujo layout efetivo seja `main`, `column1` ou `column2`, e o caso do `gradestructure`.
2. Se a auditoria achar algum controller que **depende** do padrão (por exemplo um acessível a visitante), **pare**: não mude o padrão; registre no Handoff e proponha um card (a troca para `fullmenu` redirecionaria o visitante).
3. Nos oito controllers, troque `public $layout = '//layouts/column2';` pelo layout que o módulo já aplica na prática (ou remova a propriedade, se o override do módulo já garante o layout) e ajuste o docblock. Os comentários do Gii em outros controllers ficam como estão (registre).
4. `Controller.php`: `public $layout = '//layouts/fullmenu';` e docblock corrigido.
5. Faça um `grep` com caminho completo e inclua `$.getScript` e caminhos concatenados antes de apagar `css/screen.css`, `css/ie.css`, `css/print.css`, `css/main.css`. Confirme também `css/bg.gif` (usado só pelo `css/main.css`? **confirmar**) antes de removê-lo.
6. Apague `main.php`, `column1.php` e `column2.php` de `themes/default/views/layouts/`.
7. Rode o Playwright do R1-FRONT-01 (smoke e visual) e compare; qualquer diferença é bloqueante. Registre os resultados.

## Fora de escopo
- Remover os demais `css/*.css` (`form`, `admin`, `grades`, `lunch`, `reports`, `sagres`, `sedsp`): em uso ou fora deste card.
- Alterar `fullmenu.php` ou outro layout, os `*Module.php` e os comentários do Gii.
- Criar `Module` para o `gradestructure` (só registrar) e os templates de `app/gii/**`, que citam `column1`/`column2` mas são geradores.

## Critérios de aceite
- [ ] `css/screen.css`, `css/ie.css`, `css/print.css`, `css/main.css` e os layouts `main`, `column1` e `column2` não existem mais.
- [ ] `Controller::$layout` é `//layouts/fullmenu`, e os oito controllers não citam mais `column2`.
- [ ] A tabela de layout efetivo está no Handoff e nenhum controller dependia do padrão (ou a exceção foi tratada por decisão humana).
- [ ] `css/form.css`, `themes/default/css/print.css` e `sass/css/main.css` continuam em uso.
- [ ] **O sistema não muda:** o smoke e o visual do Playwright não têm diferença nova, e o console não mostra 404 de CSS.

## Como verificar
```bash
git grep -nE "layouts[./](main|column1|column2)\b" -- app themes      # esperado: só app/gii
git grep -nE "css/(screen|ie|print|main)\.css" -- app themes          # esperado: só sass/css/main.css e themes/default/css/print.css (outros arquivos); nenhuma referência a css/screen.css, css/ie.css ou aos css/print.css e css/main.css da raiz
git grep -n "layout = '//layouts" -- app/components app/modules
ls css themes/default/views/layouts
composer lint && composer analyse
# Playwright (peça URL, credenciais e aprovação, conforme .agents/rules/e2e-testing.md)
cd tests/e2e && TAG_BASE_URL=http://localhost TAG_TEST_USER=<usuário> TAG_TEST_PASSWORD=<senha> npx playwright test
```

## Handoff
**Status: bloqueado, por decisão humana (passo 2 do card).** Nada foi apagado nem alterado: a implementação foi feita, o Guardião a reprovou e ela foi **revertida** (commits de reversão na branch `task/R1-FRONT-03`, nunca enviada ao remoto). O que ficou é este registro.

- **O que a auditoria achou (e a primeira versão errou):** dois controllers **dependem do padrão** `Controller::$layout` (`//layouts/column1`, que embrulha o `main`):
  - `schoolreport/DefaultController` (`select`, `grades`, `frequency`, `index`; só `login` e `error` põem o layout `login`, linhas 22 e 80). O `SchoolreportModule` define `$this->layout = 'schoolreport'` e `layoutPath`, mas **não** faz `$controller->layout = ...`.
  - `resultsmanagement/DefaultController` (`actionIndex`). O `ResultsManagementModule` define só `$this->layout = '...resultsmanagement'`, sem aplicá-lo ao controller.
  - Ambos estendem `Controller` e não declaram `$layout`. No Yii 1.1 (`CController::getLayoutFile`) o `$layout` do controller, quando não é `null`, vence o do `CWebModule`; como o padrão era `//layouts/column1` (não nulo), o layout efetivo hoje é `column1` → `main` (Blueprint, cabeçalho "My Company"). O `Module::$layout` desses dois módulos **não chega a valer** para esses controllers.
  - Eu tinha classificado os módulos pelo `Module::$layout` e concluído que "nenhum controller dependia do padrão". Estava errado: a tabela não distinguia "o Module aplica `$controller->layout`" de "o Module só tem `Module::$layout`".
- **Por que trocar o padrão para `fullmenu` seria um problema:** o `fullmenu.php` usa `Yii::app()->user->school` e `TagUtils::checkAccess` e **redireciona visitante ao login** (≈L5–7). O portal `schoolreport` usa um `CWebUser` próprio (prefixo `_schoolreport`, `SchoolreportModule.php` ≈L24–33) para responsável e aluno, e `resultsmanagement/default/index` não tem filtro de acesso. As duas telas passariam a quebrar (500) ou a redirecionar, e **nenhuma está coberta** pelo E2E (`resultsmanagement-index` é `knownIssue` e `schoolreport/default/*` não está nas 25 páginas).
- **O que está confirmado como seguro (para um card reduzido):**
  - Os 8 controllers com `public $layout = '//layouts/column2'` (`abilities/CourseclassabilitiesController`, `aeerecord/DefaultController`, `enrollmentonline/...preenrollmenteventonline` e `...studentidentification`, `foods/FoodinventoryController` e `FoodnoticeController`, `professional/DefaultController`, `student/StudentimcController`) estão cobertos por `$controller->layout = ...fullmenu` no `beforeControllerAction` do módulo; remover a propriedade e o `column2.php` não muda o comportamento.
  - Os módulos `inventory`, `notifications` e `student` aplicam `$this->layout` (com `public $layout = '...fullmenu'` no Module); os demais 28 módulos com controllers aplicam `fullmenu` direto; `Site`, `Administrator` e `Censo` declaram `fullmenu`; `gradestructure` não existe no repositório (só aparece em `app/config/main.php`).
  - `css/bg.gif` só é usado pelo `css/main.css` (o `themes/default/plugins/gridview/bg.gif` é outro arquivo). `themes/default/css/print.css`, `sass/css/main.css` e `css/form.css` continuam em uso e **não** podem sair.
  - Gates que passaram na versão revertida (informativo): `php -l`, `php-cs-fixer` nos 9 arquivos e `phpstan` (`[OK] No errors`).
- **Decisões humanas necessárias (escolher uma):**
  1. **Card prévio:** fixar o layout desses dois controllers (em `schoolreport/DefaultController` e `resultsmanagement/DefaultController`, ou no `beforeControllerAction` dos dois módulos, por exemplo `$controller->layout = $this->layout`), decidindo qual layout cada tela deve usar de fato. Depois, retomar este card sem alterar o resto. Exige validar as telas no navegador (portal `schoolreport` com usuário próprio).
  2. **Reduzir este card:** remover só `column2.php` e a propriedade dos 8 controllers, e **manter** `main.php`, `column1.php`, o Blueprint e o padrão `column1` até a opção 1.
  3. **Manter tudo como está** e só registrar a dívida.
- **Pendências e cards sugeridos:**
  - Card: "Fixar o layout do portal `schoolreport` e de `resultsmanagement/default/index`" (decisão da opção 1).
  - O card `R6-PROFESSIONAL` (≈L53) cita que o `$layout` padrão da classe é `column2`; ajustar quando o card for retomado.
  - Cobrir no E2E as páginas dos 8 controllers e `schoolreport/default/select` (com a seed e o usuário certo).
  - Os docblocks do Gii que citam `column2` e os templates `app/gii/**` ficam para um card de limpeza.
- **Gates:** nada a rodar além do que está acima; o Playwright não foi executado porque o PR não foi aberto.
- **Riscos:** nenhum no repositório agora (tudo revertido).
