# CSS sem uso no design system: PurgeCSS em modo relatório

Card R3-CSS-03. O plano manda detectar CSS sem uso **só em modo relatório** e remover apenas o que a leitura do código confirmar: as classes do TAG são montadas de muitas formas, e o PurgeCSS, que lê texto, erra para os dois lados. Este documento descreve o método, a safelist e o que foi decidido para cada seletor. Cobre o design system (`sass/scss/**`). O AdminKIT (`themes/default/css/template.css`), o Bootstrap 2 e o CSS de vendor ficam de fora.

## Como rodar

```bash
npm run css:report        # gera build/css-report/rejected.json e rejected.md (build/ não é versionado)
npm run css:report:test   # sanidade do extrator e reprodutibilidade (alguns segundos)
```

O relatório não altera nenhum CSS e não é gate do CI: é uma consulta sob demanda. Rodando duas vezes no mesmo commit, o resultado é idêntico (o JSON é ordenado e não tem data).

## Método

`scripts/css-report/run.mjs`:

1. Compila `sass/scss/main.scss` em memória (`expanded`, com source map). É o mesmo CSS que o Vite empacota.
2. Roda o PurgeCSS (`rejected: true`; `keyframes`, `fontFace` e `variables` desligados) só para obter a lista de seletores rejeitados. O CSS purgado não é gravado.
3. Mapeia cada seletor rejeitado de volta ao parcial e à linha pelo source map.
4. Separa, em cada seletor, **as classes que faltam no código**. O PurgeCSS rejeita o seletor inteiro quando uma só classe falta (`.t-accordeon-tertiary .ui-accordion-header` sai por causa de `t-accordeon-tertiary`), então só as classes ausentes entram na evidência.
5. Classifica, com evidência:

| Classificação | Critério |
|---|---|
| `uso dinâmico provável` | alguma classe ausente começa com um prefixo montado por concatenação (um token inteiro terminado em `-` ou `_` no código, como `'t-badge-' + tipo`) |
| `dúvida` | a classe ausente aparece em algum arquivo de texto do repositório fora do SCSS e fora da lista de conteúdo (a busca é feita em Node, sem chamar o `git`), ou o seletor foi rejeitado por tag, id, atributo ou pseudo-elemento |
| `sem uso confirmado` | nem o nome nem um prefixo de concatenação aparecem em lugar algum fora do SCSS e da documentação |

A classificação é uma **sugestão**. Antes de remover, cada candidato passou por `git grep` do nome inteiro e dos fragmentos (prefixos e sufixos, como `t-drawer-`, `-toggle`, `--active`) em todo o repositório fora de `sass/scss`, `docs` e documentos `.md`.

## Conteúdo lido e extrator

A lista de arquivos está em `scripts/css-report/purgecss.config.cjs` (`content`): views PHP (`app/**/views`, `themes/default/views`, incluindo `layouts/` e os arquivos de menu), widgets e `TMenu.php`, `js/**`, `app/modules/*/resources/**`, `common.js`, `util.js` e `frontend/**`. Ficam de fora `node_modules`, `vendor`, `app/gii`, `app/extensions`, `lib/` e `*.min.js`.

O extrator é **amplo de propósito**, para preferir marcar como "usada" a marcar como "sem uso". De cada token `[A-Za-z0-9_\-:./%]+` ele devolve o token inteiro e todas as subsequências contíguas dos pedaços separados por `-`, `_`, `__`, `--`, `:`, `.`, `/` e `%`. Assim, uma classe montada por concatenação, que aparece no código só em pedaços, ainda conta como citada.

## Safelist e motivos

Classes que só existem em tempo de execução. Cada item está comentado no arquivo de configuração.

| Item | Motivo |
|---|---|
| `select2-`, `dataTables`, `dt-`, `dtr-`, `paginate_`, `ui-`, `fc-`, `datepicker`, `ql-` | Plugins (select2, DataTables 1.x e 2, jQuery UI, FullCalendar, datepicker, Quill). O JS do plugin cria o HTML e as classes; elas nunca estão no nosso código. |
| `^t-.*(--\|__)` | Modificadores e elementos BEM do design system, muitas vezes montados por concatenação. |
| `^t-(badge\|button\|icon)-` | Famílias montadas por concatenação (`'t-badge-' + tipo`, `'t-button-' + variante`, `'t-icon-' + nome`, este vindo dos arquivos de menu em `themes/default/views/layouts/menus/`). |
| `^tag-(m\|p)-` | Classes de contexto do `<body>` (R3-CSS-01, `BodyClass::forRoute`), que só existem em tempo de execução. |
| `modal`, `fade`, `in`, `active`, `open`, `collapse`, `show`, `hidden`, `disabled`, `error` | Estados que o JS do Bootstrap 2 e dos componentes liga e desliga. |

## Resultado

Primeira passada: **37 seletores rejeitados** em 12 parciais (na tabela, a linha é a do parcial `.scss`). Removidos **26**, mantidos **11**. Depois das remoções e de o `paginate_` entrar na safelist, `npm run css:report` lista **10** seletores em 2 parciais (`_grid.scss` e `_helpers.scss`), todos mantidos pelas razões abaixo.

CSS compilado do Vite, antes e depois das remoções: 61 946 para **59 975 bytes** (−1 971, −3,2%); com gzip, 11 278 para 11 070. O diff das regras compiladas confirma que só saíram as regras abaixo e que as demais perderam apenas o seletor removido das listas (por exemplo, `.t-accordeon .ui-accordion-header, …-tertiary, …` ficou sem o `tertiary`).

### Tabela por parcial

Ocorrências: resultado do `git grep` do nome inteiro fora do SCSS e da documentação (**0** em todos os removidos). Linha é a do parcial.

| Parcial | Linha | Seletor | Classe ausente | Classificação | Ação |
|---|---:|---|---|---|---|
| `_accordeon.scss` | 4–123 (13 regras) | `.t-accordeon-tertiary …` (cabeçalho, conteúdo, `:hover`, `--active`) | `t-accordeon-tertiary` | sem uso confirmado (0) | **removida a variante inteira**, com o `@extend` dela. `primary`, `secondary` e `quaternary` têm uso e ficam. |
| `_accordeon.scss` | 104 | `.t-accordeon-secondary .t-accordeon-container-table` | `t-accordeon-container-table` | sem uso confirmado (0) | **removida** |
| `_button.scss` | 221, 227 | `.t-button-icon.secondary--active` | `secondary--active` | sem uso confirmado (0; `secondary--` e `--active` também 0) | **removido** o `&--active` das duas listas; o `:hover` ficou |
| `_drawer.scss` | 24, 39 | `.t-drawer-toggle`, `.t-drawer-toggle div` | `t-drawer-toggle` | sem uso confirmado (0) | **removida**. `t-drawer`, `t-drawer-header` e `t-drawer--mobile-hidden`, do `fullmenu`, ficam. |
| `_icons.scss` | 506 | `.t-class-diary::before` | `t-class-diary` | sem uso confirmado (0; `class-diary` 0) | **removido** (os menus usam `t-icon-*`) |
| `_modal.scss` | 76, 79 | `.t-modal-container.height--is-four-fifths` e `--is-three-fifths` | `height--is-four-fifths`, `height--is-three-fifths` | sem uso confirmado (0; `height--` 0) | **removidas** |
| `_tag.scss` | 2, 24 | `.t-tag-success` | `t-tag-success` | sem uso confirmado (0) | **removida**. Os usos de `t-tag-*` no código são literais (`primary`, `secundary`, `brand`, `warning`). |
| `components/_field-radio.scss` | 51, 68 | `.t-field-radio-group`, `.t-field-radio-group .t-field-radio` | `t-field-radio-group` | sem uso confirmado (0) | **removida**. `.t-field-radio` e seus elementos, usados em `systemadmin` e em `frontend/ui/form-errors.js`, ficam. |
| `components/_field-section.scss` | 5 | `.t-field-selection` | `t-field-selection` | sem uso confirmado (0) | **removida** |
| `components/_macete.scss` | 50 | `.js-macete-material-row + .js-macete-material-row` | `js-macete-material-row` | sem uso confirmado (0; `material-row` 0) | **removida** (nenhuma view ou JS do macete traz o gancho) |
| `_grid.scss` | 82 | `.column.clearleft--on-tablet` | `clearleft--on-tablet` | sem uso confirmado (0) | **mantida** (mantida por política, abaixo) |
| `_helpers.scss` | 5 | `.align-items--start`, `.align-items--stretch` | idem | sem uso confirmado (0) | **mantidas** (mantida por política) |
| `_helpers.scss` | 22 | `.justify-content--space-around` | idem | uso dinâmico provável (falso positivo, abaixo) | **mantida** |
| `_helpers.scss` | 32 | `.align-self--baseline`, `--center`, `--start` | idem | sem uso confirmado (0) | **mantidas** (mantida por política) |
| `_helpers.scss` | 69 | `.flex-direction--column-reverse`, `--row-reverse` | idem | sem uso confirmado (0) | **mantidas** (mantida por política) |
| `_helpers.scss` | 159 | `.border-none` | `border-none` | dúvida | **mantida** |
| `_table.scss` | 153 | `.grid-view .paginate_button` | `paginate_button` | dúvida: classe gerada pelo DataTables | **mantida**; agora na safelist |

### Mantidos por política (decisão registrada na issue #1320)

O relatório continua listando 10 seletores sem uso. **Decisão: ficam**, como vocabulário de utilitários do design system. Tirar um valor de um `@each` estreita a API sem ganho real de tamanho, e os valores vizinhos estão em uso.

- **Utilitários gerados por lista** (`_helpers.scss`: `align-items`, `align-self`, `justify-content`, `flex-direction`) e o par `clearleft--on-tablet` / `clearleft--on-mobile` (`_grid.scss`).
- **`.border-none`**: o nome só aparece em outros CSS (`.filter-bar.border-none` em `template.css` e `table-thead-border-none`), nenhum uso em marcação. Fica com os utilitários; só vale rever junto com o `template.css`.
- **`.justify-content--space-around`**: o relatório marcou "dinâmico" porque existia o token `justify-content--` no código. Era um erro de digitação em `app/modules/student/views/studentimc/studentIndex.php` (issue #1319, corrigido para `justify-content--start`, que não muda o layout), não uma concatenação. Continua mantida pela política acima.

Para reabrir a decisão (remover um valor), rode `npm run css:report`, confira o nome e os fragmentos com `git grep` e rode a suíte Playwright visual.

Os demais com uso (por exemplo `.t-accordeon-quaternary`) foram conferidos e não são candidatos.

## Limites conhecidos

- **HTML guardado no banco** (textos de editor, descrições) não está em nenhum arquivo: uma classe usada só ali parece sem uso. Os removidos são classes de componentes (acordeão, drawer, tag, campos de formulário, modal), mas **não foi possível conferir o conteúdo do banco**; se algum tenant guardar HTML com uma delas, a regra some para ele. Em cards futuros que removam classes de editor, confira antes.
- **A safelist esconde candidatos.** `^t-.*(--|__)` e `^t-(badge|button|icon)-` mantêm qualquer modificador BEM e qualquer `t-badge-*`, `t-button-*` e `t-icon-*`, usados ou não (foi assim que `.t-tag-success`, de outra família, apareceu e `.t-button-success--active` não). Isso é de propósito, para não rejeitar classes montadas por concatenação, mas o relatório não serve para limpar essas famílias; elas exigem leitura do código.
- **Editor Quill e plugins**: classes geradas em tempo de execução dependem da safelist, que precisa crescer quando um plugin novo entrar.
- **Uso futuro**: um seletor sem uso hoje pode ser adotado por um card em andamento (por exemplo, módulos em migração). O card de cada módulo decide sobre o CSS dele.
- O extrator é por texto: não entende lógica. Classe montada por regra mais esperta do que prefixo mais sufixo escapa (por isso a decisão final é humana e a suíte visual roda a cada lote).

## Sanidade

`npm run css:report:test` confere que `t-button-primary`, `tag-table-primary`, `t-cards`, `t-badge-info`, `t-menu-group__link` e `active` **não** aparecem como rejeitadas, que uma classe inventada **aparece**, que duas execuções do relatório dão o mesmo resultado e que todo seletor rejeitado tem origem em um parcial.
