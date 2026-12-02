---
name: tag-css-cleanup
description: >-
  Limpa o CSS de um módulo do TAG: leva o CSS solto e os blocos style inline para a parcial sass/scss/pages/_<módulo>.scss
  escopada pela classe do body, troca Bootstrap 2 por classes do design system, usa os tokens e valida com a catraca,
  o PurgeCSS em modo relatório e a suíte visual. Use nos itens CSS dos épicos R4 a R7. Complementa a tag-ui-refactor
  (que troca as classes de uma view); esta cobre o escopo por módulo, a catraca e a verificação visual.
---

# TAG CSS Cleanup (`tag-css-cleanup`)

Guia neutro de provedor para deixar o CSS de **um módulo** no critério de "módulo pronto" (README das tasks, item CSS): o CSS dele em `sass/scss/pages/_<módulo>.scss`, sem `<style>` nas views e com o uso de Bootstrap 2 zerado ou em queda na catraca. Plano, seção 7, F5.

> **Versão 1.** As 36 parciais `pages/_<módulo>.scss` já existem, mas **ainda estão só com o cabeçalho** (nenhum CSS de módulo foi migrado). Esta skill é a primeira a preenchê-las. Para trocar as classes de uma view use a `tag-ui-refactor`; esta a complementa. O que o plano prevê e ainda não existe está marcado como **PLANEJADO**.

## 1. Quando usar
- O card é `type: css` ou o item CSS de um épico de módulo (R4 a R7).
- Para um ajuste pontual numa view, a `tag-ui-refactor` basta. Use esta quando há CSS **do módulo** para mover (arquivos `layout.css`/`*.css` soltos, `<style>` nas views), ou a catraca do módulo precisa cair.
- **Fora de escopo:** remover o CSS de vendor de um layout (Bootstrap 2, AdminKIT, glyphicons): é o R8-CSS-01, e só depois que a catraca zerar. Reescrever as ilhas (`resultsmanagement`, `schoolreport` em Semantic UI): decisão do R7.

## 2. Entradas
1. O card (`write_scope`, `forbidden`, `acceptance`) e `plan_ref`.
2. As views e o CSS do módulo (`app/modules/<módulo>/views/**`, `resources/**`, e o CSS solto em `sass/css/`, `css/`, `themes/default/css/` que o módulo carrega).
3. A baseline da catraca: `metrics/baseline/<módulo>.json`.
4. `.agents/rules/design-system-usage.md` e a `tag-ui-refactor` (mapeamento de classes já verificado).

## 3. O design system hoje
- **Fonte única:** `sass/scss/`. O build é o do Vite (`frontend/styles/main.scss` só faz `@use '../../sass/scss/main'`): `composer run sass:build` (= `front:build`, saída em `build/`, fora do git); `sass:watch` (= `front:dev`) para recarga ao vivo (a cascata pode diferir da produção). **Nunca edite CSS gerado** e não o commite. Doc: `docs/sass_commands.md`.
- **Módulos Sass:** só `@use`/`@forward`; `@import` é proibido (exceto o `@import url()` das fontes em `_base.scss`). Parcial novo: crie e acrescente o `@use` em `main.scss`, **antes de `helpers`** (a ordem dos `@use` é a da cascata). Parcial que usa token ou mixin começa com `@use '<caminho>/abstracts' as *;`. Token/mixin novo vai em `_tokens.scss`/`_functions.scss` (o `abstracts/_index.scss` os reexporta). **`@extend` não cruza módulos**: estenda só um seletor do mesmo arquivo ou de um módulo que o arquivo carrega com `@use`; senão escreva o seletor por extenso. Não silencie depreciação no `vite.config.js`: corrija o código.
- **Escopo por página:** todo `<body>` leva `tag-m-<módulo> tag-p-<módulo>-<controller>-<ação>` (`TFrontend::bodyClass()` → `BodyClass::forRoute`, minúsculas, módulo ausente = `app`). O CSS de um módulo mora em `sass/scss/pages/_<módulo>.scss`, **inteiro dentro de `.tag-m-<módulo> { ... }`** (ou `.tag-p-...` para uma tela). O `pages/_index.scss` tem um `@forward` por módulo, em ordem alfabética; módulo novo precisa da parcial e da linha (os testes `PagesIndexTest` e `DesignTokensParityTest` conferem).
- **Tokens:** os valores vêm de `_tokens.scss`. Os 134 `--t-*` (CSS custom properties, `_custom-properties.scss`, no `:root`) existem para quem precisa de variável em runtime; os componentes ainda usam as variáveis Sass **(usar as `var(--t-*)` nos componentes é PLANEJADO)**. Não escreva cor, espaçamento ou tamanho avulso: ache o token.
- **Classes TAG verificadas** (`.agents/rules/design-system-usage.md`): `t-button-primary`, `t-button-secondary`, `tag-table-primary`, `tag-table-secondary`, `t-cards`, `t-badge-info|success|warning|critical`. **Não invente mapeamento**: pesquise o uso existente (`git grep`) antes de escolher a classe (por exemplo, `form-control` **não** vira `t-field-default` por suposição). Não há tabela completa Bootstrap 2 → TAG; cada troca é verificada na hora.

## 4. Passo a passo
1. **Meça antes.** `composer front:metrics -- --module=<módulo>` e anote, por métrica e por arquivo: `bs2_span`, `bs2_row_fluid`, `bs2_control_group`, `bs2_widget`, `bs2_innerLR`, `bs2_btn` e `inline_style`.
2. **Rede de proteção visual.** Confirme que o smoke e o visual das páginas do módulo existem em `tests/e2e/specs/<módulo>.spec.ts` e passam **antes** de mexer (a suíte visual é o árbitro: `toHaveScreenshot`, "sem diferença não aprovada"). Não há página do módulo na suíte? Acrescente (`definePages`) num passo separado, com revisão do snapshot-base por uma pessoa. Rodar o navegador: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação).
3. **Mova o CSS solto para a parcial.** Cada regra de `layout.css`/`*.css` do módulo e de `<style>` das views vai para `pages/_<módulo>.scss`, escopada por `.tag-m-<módulo>`. **A ordem da cascata muda** (hoje o CSS da view entra antes do CSS do layout): compare o resultado, página a página, e use a suíte visual. Depois remova o `registerCssFile`/`<link>` e o arquivo CSS antigo (com grep por qualquer referência, e **aprovação humana** para apagar arquivo).
4. **Troque Bootstrap 2 e estilo inline pelas classes do design system** (view a view, seguindo a `tag-ui-refactor`): preserve o comportamento e os seletores que o JS usa (`js-tag-table`, ids, `data-*`); `style=` repetido ou além do trivial vai para a parcial (`style=` solto de uma linha pode ficar). Troca de classe que mexe em layout (grid `spanN`/`row-fluid`) merece captura visual antes e depois.
5. **Use o PurgeCSS só como relatório.** `npm run css:report` compila o `main.scss` em memória e grava `build/css-report/rejected.json` e `rejected.md` (fora do git), classificando `sem uso confirmado`, `uso dinâmico provável` e `dúvida`. A safelist cobre os prefixos de plugin (`select2-`, `dataTables`/`dt-`, `ui-`, `fc-`, `datepicker`, `ql-`), os modificadores `t-*` e os estados (`active`, `in`, `open`, `collapse`...). **Só remova uma regra** com `git grep` do nome **e** dos fragmentos montados por concatenação (PHP, JS, menus) sem nenhum uso fora do SCSS, em **um commit por parcial**, com a suíte visual a cada lote. Doc: `docs/frontend/purgecss-design-system.md`.
6. **Meça depois e baixe a catraca.** `composer front:metrics -- --module=<módulo>`; quando tudo estiver verde, `composer front:metrics:update -- --module=<módulo>` e commite `metrics/baseline/<módulo>.json` no mesmo PR. **O total só pode cair, arquivo novo nasce com zero e arquivo modificado não pode ganhar `bs2_*`.**
7. **Rode os gates** (seção 7) e preencha o Handoff.

## 5. Regras
- **Nunca** edite o CSS compilado, nem `sass/scss/main.scss` fora de um card que o autorize (arquivo com dono: o `@use` de uma parcial nova é do coordenador).
- Nenhum `<style>` novo e nenhum `style=` novo em view. Nenhum `!important` para vencer a cascata: ajuste o escopo.
- **Ilhas** (`resultsmanagement`, `schoolreport/default` em Semantic UI): só recebem o escopo pelo body e assets locais; não as reescreva aqui.
- Ícones: um conjunto só (Font Awesome 4.7 + `t-icon-*`); os glyphicons saem primeiro **(PLANEJADO, R8-CSS-01)**.
- Cores e tamanhos: tokens. Se faltar o token, **pare** e proponha (card de contrato), não invente um valor.

## 6. Comandos de verificação
```bash
composer run sass:build                # build do design system (Vite); 0 avisos do Sass
npm run css:report                     # relatório do PurgeCSS (não falha o CI; revise o que sua mudança deixou sem uso)
composer front:metrics -- --module=<módulo>
php scripts/check-task-scope --branch=<task/ID> --base=origin/docs/plano-modernizacao
cd tests/e2e && npx playwright test --project=visual    # só com URL, credenciais e aprovação (regra de E2E), na imagem oficial
git grep -nE "\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/<módulo>
```
Snapshot visual: **só muda por decisão de uma pessoa** (`npm run update-snapshots` em `tests/e2e`, na imagem oficial, com revisão do diff de imagens no PR). Duas execuções seguidas sem `--update-snapshots` devem dar diferença zero.

## 7. O que é proibido tocar
`composer.json`, `app/config/main.php`, os layouts, `sass/scss/main.scss`, os workflows do CI e `app/models/`; qualquer arquivo fora do `write_scope`; os snapshots visuais sem decisão humana.

## 8. Handoff e descrição do PR
No formato de `.agents/agents/tag-refactorer.md`. Liste: a catraca do módulo (antes → depois, por métrica e por arquivo), o CSS movido (de onde para onde) e o que mudou na ordem da cascata, as trocas de classe feitas (e o uso verificado que as justificou), o resultado da suíte visual (e qualquer diferença aprovada, por quem), o relatório do PurgeCSS (o que ficou como "dúvida"), os arquivos CSS apagados (com a aprovação) e o rollback (reverter o commit; a parcial volta a ficar só com o cabeçalho).

## 9. Referências no repositório
- `sass/scss/` (`main.scss`, `abstracts/`, `components/`, `pages/`), `frontend/styles/main.scss`, `docs/sass_commands.md`, `docs/frontend/purgecss-design-system.md`.
- `app/src/Shared/Frontend/BodyClass.php`, `TFrontend::bodyClass()`, `tests/e2e/specs/body-class.spec.ts`.
- `.agents/rules/design-system-usage.md`, `.agents/skills/tag-ui-refactor/SKILL.md`, `scripts/frontend-metrics`, `scripts/css-report/`.
- Cards: `R3-CSS-01` a `R3-CSS-03` (concluídos), `R8-CSS-01` (remoção do CSS de vendor), os épicos `R4-*` a `R7-*`.
- Plano: `docs/arquitetura/plano-modernizacao.md`, seção 7 (F5).
