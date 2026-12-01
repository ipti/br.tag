---
id: R3-CSS-01
title: "CSS: classes no body por módulo e página, parciais sass/scss/pages e tokens como custom properties"
release: R3
module: plataforma
type: css
skill: tag-ui-refactor
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R2-FRONT-03]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5: classes no body, tokens e @use) e seção 8.4 (registros por módulo)"
write_scope:
  - app/src/Shared/Frontend/BodyClass.php
  - tests/Unit/Shared/Frontend/**
  - themes/default/views/layouts/fullmenu.php
  - themes/default/views/layouts/reports.php
  - themes/default/views/layouts/reportsclean.php
  - themes/default/views/layouts/login.php
  - themes/default/views/layouts/resultsmanagement.php
  - app/modules/enrollmentonline/layouts/enrollmentonline.php
  - app/modules/schoolreport/views/layouts/schoolreport.php
  - app/modules/schoolreport/views/layouts/login.php
  - sass/scss/pages/**
  - sass/scss/_custom-properties.scss
  - sass/scss/_tokens.scss
  - sass/scss/main.scss
  - tests/e2e/**
read_only:
  - sass/scss/components/**
  - app/components/utils/TFrontend.php
  - app/config/main.php
forbidden:
  - composer.json
  - app/config/main.php
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint && composer analyse"
  - "composer test:unit -- --filter BodyClass"
  - "composer front:build   (CSS compilado: diferença em relação ao anterior = só o bloco :root com --t-*; nada mais)"
  - "Suíte Playwright visual e smoke (R1-FRONT-01): sem diferença não aprovada"
  - "Teste de paridade: todo $token de _tokens.scss tem a custom property correspondente"
---

# R3-CSS-01: CSS: classes no body por módulo e página, parciais sass/scss/pages e tokens como custom properties

## Contexto
**Card do coordenador:** edita os layouts de `themes/default/views/layouts/` e `sass/scss/main.scss` (arquivos com dono). É o contrato que libera os cards de CSS por módulo: depois dele, cada módulo só edita o próprio `sass/scss/pages/_<módulo>.scss`, sem tocar em `main.scss` nem em layout.

O CSS do design system já é servido pelo Vite (R2-FRONT-03: `frontend/styles/main.scss` faz `@use` do `sass/scss/main`). Fatos verificados:
- Os layouts abrem `<body>` sem classe: `fullmenu.php` ≈L151, `reports.php` ≈L209, `reportsclean.php` ≈L25, `login.php` ≈L38, `main.php` ≈L21 (Blueprint legado, em remoção pela F0) e `resultsmanagement.php` ≈L38; o layout do enrollmentonline fica em `app/modules/enrollmentonline/layouts/enrollmentonline.php`.
- A rota vem do controller: `module->id` (nulo nos controllers raiz), `id` e `action->id` (o `TLog` já os usa, `TLog.php` ≈L7–L11). O `urlManager` não diferencia caixa (`caseSensitive => false`, `main.php` ≈L148); `controller->action` pode ser nulo em erro antes da resolução.
- Módulos web declarados em `main.php` (≈L88–L122): `wizard`, `school`, `lunch`, `resultsmanagement`, `schoolreport`, `calendar`, `timesheet`, `curricularmatrix`, `quiz`, `sagres`, `tag`, `professional`, `sedsp`, `classdiary`, `curricularcomponents`, `stages`, `foods`, `dashboard`, `courseplan`, `macete`, `aeerecord`, `grades`, `gradeconcept`, `abilities`, `enrollmentonline`, `gestaopresente`, `systemadmin`, `inventory`, `notifications`, `tools`, `student`, `instructor`, `farmer`, `gradestructure`, `classroom` (35), mais `gii`, que não entra. Os controllers raiz (Site, Administrator, Censo) formam o "módulo" `app`.
- `sass/scss/main.scss` (46 linhas) usa `@import` e termina em `_helpers.scss` (≈L46), que deve ficar por último. Não existe `sass/scss/pages/`.
- **`@import` repete a saída CSS a cada importação.** Doze parciais fazem `@import '_tokens.scss'` (`_button`, `_cards`, `_grid`, `_lists`, `_reports`, `_responsive`, `_tabs`, `_tag`, `components/_field-*`…). Qualquer regra emitida dentro de `_tokens.scss` sairia repetida em cada um. Por isso o bloco `:root` vai num parcial próprio, importado **uma vez**; ele passa a poder viver em `_tokens.scss` só depois do R3-CSS-02 (`@use`).
- `_tokens.scss`: `$borderWidthCard` é declarado duas vezes (≈L123 `1px` e ≈L126 `0.5px`); em Sass vale a última, **0.5px**, e é usada em `_accordeon`, `_drawer`, `_separator`, `_table`, `_topbar` e `components/_macete`. Os tokens `$ShadowSm`, `$Shadow`, `$Shadow-Md`, `-Lg`, `-Xl`, `-2xl` e `-Inner` (≈L164–L170) usam `rgb(0,0,0.05)`/`rgb(0, 0, 0.1)`: são três canais, e o terceiro (azul) vale quase 0, então a cor é **preta opaca**, não 5% ou 10% de preto. Nenhum parcial os usa hoje (grep), então corrigi-los não muda a página, mas passam a servir (o R3-FRONT-01 evita-os por isso).
- Suspeito, a confirmar antes de mexer: `$lineHeightText: 1.4px` (≈L138) parece pretender `1.4` sem unidade.

## Objetivo
Todo `<body>` carrega `tag-m-<módulo> tag-p-<módulo>-<controller>-<action>`, `main.scss` importa um índice de parciais por módulo (vazias) e os tokens existem também como `--t-*`, sem mudar nada visualmente.

## Passos
1. `Tag\Shared\Frontend\BodyClass` (puro, `strict_types`, sem Yii): `forRoute(?string $module, string $controller, ?string $action): string`. Minúsculas, `[^a-z0-9-]` vira `-`, módulo ausente vira `app`, ação nula omite a classe `tag-p-…`. Ex.: `tag-m-macete tag-p-macete-lessonsplan-create`; `tag-m-app tag-p-app-site-index`. Teste unitário com esses casos, caixa mista, ação nula e caracteres estranhos.
2. Layouts: `<body class="<?= CHtml::encode(\Tag\Shared\Frontend\BodyClass::forRoute(Yii::app()->controller?->module?->id, (string) Yii::app()->controller?->id, Yii::app()->controller?->action?->id)) ?>">` (com `Yii::app()->controller` em vez de `$this`, porque a baseline do PHPStan do enrollmentonline conta os usos de `$this`; ver o Handoff) em fullmenu, reports, reportsclean, login, resultsmanagement e enrollmentonline. Preserve qualquer atributo que o `<body>` já tenha. `main.php` e `column1/2` não entram (remoção pela F0; confirmar que ainda existem).
3. Crie `sass/scss/pages/_<módulo>.scss` para os 35 módulos e `_app.scss`, cada um só com o cabeçalho `// Escopo obrigatório: .tag-m-<módulo>; o card do módulo é o dono deste arquivo` e, se for usar variáveis, os dois `@import '../_tokens.scss'; @import '../_functions.scss';`. Crie `pages/_index.scss` com **uma linha por módulo**, em ordem alfabética (`@import 'abilities';` …). Cuidado com nomes iguais aos de parciais da raiz (`tag`, `reports`): o Sass resolve primeiro na própria pasta; confirme no CSS compilado.
4. `main.scss`: acrescente `@import 'pages/index';` depois dos componentes e **antes** de `_helpers.scss` (regra do design system). As parciais vazias não geram CSS.
5. Custom properties: crie `_custom-properties.scss` com um mapa `$tokens` (nome em kebab-case sem o prefixo → valor do token Sass) e um `@each` que emite `:root { --t-<nome>: #{$valor}; }`, importado **uma vez** em `main.scss`, logo depois de `_tokens.scss`. Nomes: `$colorsBaseProductNormal` → `--t-colors-base-product-normal`, `$Shadow-Md` → `--t-shadow-md`, `$FontSizeHeadingTitle1` → `--t-font-size-heading-title1`. Os valores com `calc()`, listas (`$borderRadiusLeft`, `$FontFamilyTextNormal`) e `$Shadow-None` precisam sair idênticos ao Sass.
6. `_tokens.scss`: remova a primeira declaração morta de `$borderWidthCard` (≈L123) e **mantenha `0.5px`**, o valor em vigor (qualquer outro valor é decisão de design, não deste card). Corrija as sombras com `rgb(0 0 0 / 5%)` etc., mantendo os deslocamentos. Se confirmar o `$lineHeightText`, registre como issue, não corrija aqui.
7. `tag-qa`: teste de paridade (script Node ou PHP) que lê `_tokens.scss`, lista cada `$nome:` e confere se há a `--t-…` correspondente no CSS compilado; confira que `:root{--t-` aparece **uma vez**; compare o CSS antes e depois (seletores e propriedades): a única diferença permitida é o bloco `:root`. Rode a suíte visual e o smoke.

## Fora de escopo
- Mover CSS solto (`grades`, `lunch`, `sagres`, `reports`, `admin.css`, `notifications.css`…) para as parciais (cards de CSS de cada módulo, F5) e `print-reports.css`.
- Trocar `@import` por `@use` (R3-CSS-02) e usar as custom properties nos componentes.
- Criar tokens novos (por exemplo fundo e borda de alerta crítico) ou mudar valores de design.

## Critérios de aceite
- [x] Os seis layouts emitem as classes (cinco verificados no navegador; o `resultsmanagement` só no código, ver Handoff); o teste unitário de `BodyClass` passa.
- [x] Existem 36 parciais em `sass/scss/pages/` e o `_index.scss` as importa, uma por linha.
- [x] O CSS compilado difere do anterior apenas pelo bloco `:root` com `--t-*` (uma ocorrência): sem o bloco, é idêntico byte a byte.
- [x] Cada `$token` de `_tokens.scss` tem sua `--t-*` (teste de paridade).
- [x] `$borderWidthCard` tem uma única declaração (`0.5px`) e as sombras usam alfa; nenhuma regra existente mudou.
- [x] O `@import url()` das fontes (`_base.scss` ≈L1) continua no topo do CSS compilado, antes do bloco `:root`.
- [x] Suíte visual e smoke sem diferença não aprovada.

## Como verificar
```bash
composer lint && composer analyse && composer test:unit -- --filter BodyClass
composer front:build
grep -o ":root{--t-" build/assets/*.css | wc -l     # 1 (nome do arquivo pelo manifest)
curl -s "http://localhost/?r=site/login" | grep -o '<body class="[^"]*"'    # tag-m-app tag-p-app-site-login
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano.

## Handoff
### Feito
- **`Tag\Shared\Frontend\BodyClass::forRoute(?string $module, string $controller, ?string $action)`** (`app/src/Shared/Frontend/BodyClass.php`): puro, `strict_types`, sem Yii. Minúsculas; cada caractere fora de `a-z0-9-` vira `-` (uma letra acentuada vira **um** hífen só, com `/u`; UTF-8 inválido é limpo antes com `mb_scrub`, para o `preg_replace` não devolver `null`); módulo ausente ou vazio vira `app`; ação nula omite a classe `tag-p-…`. Teste `BodyClassTest` (12 casos, incluindo caixa mista, ação nula, caracteres estranhos, acento, UTF-8 inválido e uma checagem de que nada perigoso chega ao atributo).
- **Seis layouts do tema e do enrollmentonline** (`fullmenu`, `reports`, `reportsclean`, `login`, `resultsmanagement`, `enrollmentonline`), **mais os dois do módulo `schoolreport`** (ver Pendências): `<body class="<?= CHtml::encode(\Tag\Shared\Frontend\BodyClass::forRoute(Yii::app()->controller?->module?->id, (string) Yii::app()->controller?->id, Yii::app()->controller?->action?->id)) ?>">`. `main.php` e `column1/2` já não existem em `themes/default/views/layouts/` (só os seis, mais `menus/` e `_session_timer.php`).
- **`sass/scss/pages/`**: 35 parciais de módulo (lista lida de `app/config/main.php`, sem `gii`) + `_app.scss` = **36**, cada um só com o cabeçalho `// Escopo obrigatório: .tag-m-<módulo>; o card do módulo é o dono deste arquivo` e a dica dos dois `@import` de tokens/funções; `_index.scss` com uma linha `@import` por módulo, em ordem alfabética. `main.scss` importa `pages/index` depois dos componentes e **antes** de `_helpers.scss`. Nenhum nome colide com parcial da raiz (`tag` resolve em `pages/`, primeiro na própria pasta; o CSS compilado não mudou).
- **`sass/scss/_custom-properties.scss`**: mapa `$tokens` (**134** tokens, nome em kebab-case → variável Sass) e `@each` que emite `:root { --t-<nome>: <valor> }` com `meta.inspect`, importado **uma vez** em `main.scss`, logo depois de `_tokens.scss`. Regra do nome (documentada no arquivo): hífen antes de maiúscula que segue minúscula ou dígito; sequências de maiúsculas ficam juntas (`$SizeXXXXSmall` → `--t-size-xxxxsmall`, `$colorsBaseProductNormal` → `--t-colors-base-product-normal`, `$Shadow-Md` → `--t-shadow-md`, `$FontSizeHeadingTitle1` → `--t-font-size-heading-title1`). O mapa foi gerado a partir de `_tokens.scss`; o teste de paridade cuida do resto.
- **`_tokens.scss`:** removida a primeira declaração morta de `$borderWidthCard` (1px); **fica 0.5px**, o valor em vigor. As sete sombras passaram a usar alfa (`rgb(0 0 0 / 5%)` etc., mesmos deslocamentos); nenhum parcial as usa, então a página não muda.
- **Testes** (`tests/Unit/Shared/Frontend/`): `DesignTokensParityTest` (todo `$token` tem `--t-*`; nenhuma propriedade órfã; o nome deriva do token; nomes não se repetem; `custom-properties` é importado exatamente uma vez e emite um único `:root`; `$borderWidthCard` com uma declaração `0.5px`; nenhuma sombra no formato antigo de três canais) e `PagesIndexTest` (o índice lista exatamente os parciais, em ordem; existe `app`; cada parcial declara o escopo `.tag-m-<módulo>`). Playwright: `tests/e2e/specs/body-class.spec.ts` (smoke; uma página de cada layout, 6 testes).

- **Sonar:** os cabeçalhos dos 36 parciais traziam duas linhas `//   @import '…'` que o Sonar lia como código comentado (`css:S125`, 72 apontamentos); reescritos em texto corrido, sem mudar nada no CSS.

### O que o teste visual pegou, e foi corrigido
- **Regressão real no layout `login`:** as views `site/login.php` e `site/_maintenance_mode.php` trazem **um segundo `<body class="login" style="...">`** dentro do conteúdo. O navegador mescla os atributos desse segundo `<body>` no `<body>` do layout, **só os que o layout ainda não tem**. Com o `class` do layout (`tag-m-app tag-p-…`), a classe `login` da view passou a ser ignorada e o `body.login` do `template.css` (o estilo da tela de login inteira) deixou de valer: a tela saiu sem estilo, e o screenshot `login` reprovou (20395 px). Correção: a classe `login` passou a morar no `<body>` do layout (`class="login tag-m-app tag-p-app-site-login"`), com comentário. Com isso a mescla fica igual à de antes. Não há outro `<body class=…>` nas views dos outros layouts (`git grep "<body"`: só as duas views de login e os layouts do próprio módulo `schoolreport`, que não entram neste card).
- **`Yii::app()->controller` em vez de `$this` nos layouts:** a baseline do PHPStan do `enrollmentonline` conta **1** ocorrência de `Variable $this might not be defined` (a de `$this->pageTitle`); o `$this->module/->id/->action` do `<body>` fez o PHPStan legacy acusar 4. Com `Yii::app()->controller` o resultado volta a zero e o trecho é igual nos seis.

### Verificação
- **CSS compilado** (`npm run build`, Vite 8; a imagem Docker gerou o mesmo arquivo, `main-HXWKmPk0.css`): antes `main-CSK4FTU2.css` (54 740 bytes), depois 59 289. **Removido o bloco `:root{--t-…}`, o novo é idêntico ao antigo byte a byte.** `:root{--t-` aparece **1 vez**, com **134** propriedades; o `@import url()` das fontes está na posição 0, antes do `:root`. Valores conferidos: `--t-colors-base-product-normal:#3f45ea`, `--t-border-width-card:.5px`, `--t-shadow-md:0 4px 6px -1px #0000001a, 0 2px 4px -2px #0000001a`, `--t-shadow-none:0 0 #0000`, `--t-font-family-text-normal:"Inter", sans-serif`, `--t-border-radius-left:3px 0 0 3px`, `--t-layout-2xs:calc(4px - .25rem)`, `--t-space-empty:0em`.
- **Navegador** (stack descartável, imagem dev, banco semeado, Playwright v1.65.1 na imagem oficial): `<body class>` conferido em login (`tag-m-app tag-p-app-site-login`), fullmenu raiz e de módulo (`tag-m-macete tag-p-macete-lessonsplan-index`), reports (`tag-m-schoolreport tag-p-schoolreport-reports-totalnumberofstudentsenrolled`), reportsclean (`tag-m-foods tag-p-foods-reports-shoppinglistreport`) e enrollmentonline (`tag-m-enrollmentonline tag-p-enrollmentonline-default-index`). **Suíte completa (smoke + visual) duas vezes: 74 passaram, 2 puladas (os `knownIssue`/sem visual de antes), nenhum snapshot mudou.**
- **Gates** (contêiner novo, PHP 8.3, árvore do working tree): `php -l` e `php-cs-fixer` (duas configs, nos arquivos tocados), `phpunit --testsuite Unit` 305 OK (4 incompletos, já existentes; os 44 do Frontend OK), PHPStan `src` e `legacy` sem erros; `npm run lint`, `typecheck`, `vitest` (13), `entries:check` e `build` ok; `frontend-metrics` sem regressão; `check-task-scope` e `--validate-cards`.

### Pendências e issues sugeridas
- **`resultsmanagement.php` recebeu o mesmo `<body class>` mas não foi exercitado no navegador:** a única tela do layout, `resultsmanagement/default/index`, ainda responde 500 (`knownIssue` em `islands.spec.ts`, achado do R1-FRONT-01). O trecho é o mesmo dos outros cinco; `php -l` passa. Confirme quando a tela voltar.
- **`$lineHeightText: 1.4px` (`_tokens.scss`):** o card pedia confirmar e registrar. Confirmado: parece pretender `1.4` sem unidade e **nenhum parcial usa o token** (`git grep lineHeightText` só acha a declaração), então hoje não tem efeito. Como virou `--t-line-height-text: 1.4px`, quem for usar a propriedade herda o valor suspeito. Não corrigi (decisão de design); vale um card pequeno antes de o R3-FRONT-01 adotar as propriedades.
- **Os dois layouts do módulo `schoolreport` (`schoolreport.php`, `login.php`; portal dos pais)** também recebem as classes de módulo e página, **preservando as que já tinham** (`portal` e `portal-login`). Achado do Codex (P2): sem isso, toda regra futura de `pages/_schoolreport.scss` sob `.tag-m-schoolreport` ficaria inerte nessas telas, que carregam o mesmo bundle. Os dois arquivos entraram no `write_scope`. O `body-class.spec.ts` confere a tela `schoolreport/default/login` (`portal portal-login tag-m-schoolreport tag-p-schoolreport-default-login`); as telas autenticadas do portal seguem cobertas pelos visuais de antes.
- **O módulo `class`/`password` e `gii`** não geram parcial (`class` e `password` são chaves da configuração do `gii`, não módulos).
- Quem criar módulo novo precisa de `pages/_<módulo>.scss` e da linha no `_index.scss`; o `PagesIndexTest` reprova se esquecer a linha, mas não sabe quais módulos existem em `main.php` (a lista de 35 vem de lá, uma vez).

### Riscos
- **Médio, pelo efeito do `<body class>` em páginas com estilos que dependem de classe/atributo de `body` ou de views com `<body>` próprio.** Verifiquei os dois casos conhecidos (`login` e `_maintenance_mode`, ambos sob o layout `login`) e os cinco layouts no navegador. **Rollback:** reverter o commit da branch `task/R3-CSS-01` (os parciais e o `:root` saem; as páginas voltam a abrir `<body>` sem classe).
