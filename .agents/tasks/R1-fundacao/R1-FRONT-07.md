---
id: R1-FRONT-07
title: "Tirar o Semantic UI e os CDNs do portal dos pais (schoolreport) e usar o design system TAG"
release: R1
module: schoolreport
type: frontend
skill: tag-ui-refactor
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: concluido
depends_on: [R1-FRONT-06]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F0/F1) e seção 8.5"
write_scope:
  - app/modules/schoolreport/views/layouts/schoolreport.php
  - app/modules/schoolreport/views/layouts/login.php
  - app/modules/schoolreport/views/default/**
  - app/modules/schoolreport/resources/common/css/**
  - app/modules/schoolreport/resources/common/js/**
  - tests/e2e/support/noise-allowlist.ts
  - tests/e2e/specs/schoolreport-portal.spec.ts
  - tests/e2e/specs/__snapshots__/portal-*.png
read_only:
  - app/modules/schoolreport/SchoolreportModule.php
  - app/modules/schoolreport/controllers/DefaultController.php
  - sass/scss/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/fullmenu.php
  - sass/css/main.css
acceptance:
  - "git grep -n -E \"cdnjs|googleapis|maxcdn|semantic|class=\\\"ui \" -- app/modules/schoolreport/views/layouts app/modules/schoolreport/views/default app/modules/schoolreport/resources/common   (nenhum resultado)"
  - "Playwright: as 4 páginas portal-* passam no smoke sem entrada no allowlist, e os 4 snapshots-base são regravados (decisão humana)"
---

# R1-FRONT-07: Tirar o Semantic UI e os CDNs do portal dos pais e usar o design system TAG

## Contexto
O portal dos pais (`schoolreport/default/*`, login por CPF do responsável) usa o layout do módulo desde o R1-FRONT-06. Esse layout e o de login carregavam de hosts externos o CSS e o JS do Semantic UI 2.1.4 (`cdnjs.cloudflare.com` e `oss.maxcdn.com`) e o jQuery 1.11.3 (`ajax.googleapis.com`). Sem internet, ou se um CDN caísse, as telas dos pais ficavam sem estilo e sem JavaScript, e a suíte E2E precisava de uma entrada de allowlist (`portal-jquery-cdn`) e gravava snapshots sem CSS.

**Decisão do coordenador (2026-11-30):** em vez de servir o Semantic UI localmente, **removê-lo**, e reescrever as telas com o **design system TAG** (`sass/css/main.css`).

## Objetivo
Nenhuma dependência de CDN nem de Semantic UI no portal dos pais; as telas usam as classes do design system TAG.

## Passos (feitos)
1. Reescrever os dois layouts (`schoolreport.php` e `login.php`) com o `sass/css/main.css` e um `layout.css` do módulo só com o esqueleto (cabeçalho, container, card central).
2. Reescrever as views `login`, `select`, `grades`, `frequency` e `error` com as classes do design system.
3. Trocar o JS do módulo: o `layout.js` (que só inicializava o acordeão e o dropdown do Semantic) foi apagado e o `grades.js` virou JS puro (sem jQuery).
4. Tirar a entrada `portal-jquery-cdn` do allowlist e regravar os snapshots do portal; incluir o login do portal na suíte.

## Fora de escopo
- Mudar regras de negócio do boletim (cálculo de notas e frequência) e a falha de `UserIdentity` com CPF inexistente (`$students[0]` lido antes de checar a contagem).
- Aprofundar a seed com disciplinas, notas e faltas para o portal ter conteúdo nas tabelas.

## Critérios de aceite
- [x] Nenhuma referência a CDN, Semantic UI ou classe `ui ...` no layout, nas views e nos recursos do portal.
- [x] As 4 páginas do portal passam no smoke sem a entrada do allowlist.
- [x] Snapshots-base regravados e revisados por uma pessoa (a aparência das telas mudou; PR #1261 mesclado pelo coordenador em 2026-11-30).

## Como verificar
```bash
git grep -n -E "cdnjs|googleapis|maxcdn|semantic|class=\"ui " -- app/modules/schoolreport/views/layouts app/modules/schoolreport/views/default app/modules/schoolreport/resources/common
# Playwright: ver tests/e2e/README.md
```

## Handoff
- **Decisões:** remover o Semantic UI (e com ele o jQuery) e usar o design system TAG, por decisão do coordenador. O acordeão virou `<details>` e o dropdown virou duas abas de navegação; nenhum precisa de JavaScript.
- **Feito:**
  - `layouts/schoolreport.php` e `layouts/login.php`: carregam `sass/css/main.css` (design system) e `layout.css`/`login.css` do módulo, sem scripts. Cabeçalho "Boletim Escolar" com "Voltar" e "Sair"; faixa de navegação com responsável › aluno › abas Frequência/Notas e o botão Imprimir.
  - `views/default`: `login` (campos e botão do design system), `select` (um `<details>` por ano, o corrente aberto; um card `t-cards` por aluno com badge de situação e botões), `grades` e `frequency` (`tag-table tag-table-primary`; a frequência usa `t-badge-success/info/warning/critical` pelos mesmos limiares de 90, 75 e 50%) e `error`.
  - `resources/common/js/grades.js`: JS puro com `fetch`, mesma lógica de arredondamento e de média; o texto entra por `textContent`. `layout.js` apagado.
  - `resources/common/css/layout.css` e `login.css`: só o esqueleto da página; botões, tabelas, cards e badges vêm do design system.
  - E2E: entrada `portal-jquery-cdn` removida do allowlist; nova página `portal-login`; 4 snapshots-base regravados.
- **Mapeamento Semantic UI → design system:**

  | Antes (Semantic UI) | Agora |
  |---|---|
  | `ui styled fluid accordion` | `<details>` e `<summary>` |
  | `ui cards` / `card` | `t-cards` / `t-cards-content` / `t-cards-title` / `t-cards-text` |
  | `ui label` colorido (nota e frequência) | `t-badge-critical`, `t-badge-info`, `t-badge-success`, `t-badge-warning` |
  | `ui compact selectable table` | `tag-table tag-table-primary` |
  | `ui button` / `ui inverted tag-blue button` | `t-button-primary` / `t-button-secondary` |
  | `ui breadcrumb` com `dropdown` | nav com `.portal-breadcrumb` e `.portal-tabs` (`layout.css`) |
  | `ui raised segments` (login e erro) | `.portal-card` (`layout.css`) |
- **Melhorias de segurança:** as views passaram a escapar o nome do aluno, o da turma e o da disciplina com `CHtml::encode` (antes entravam sem escape), e o `grades.js` monta as linhas por DOM com `textContent`.
- **Mudanças de comportamento que NÃO são paridade (declaradas para a revisão humana):**
  - O zoom no celular passa a ser permitido (o layout antigo travava o viewport); os comentários condicionais e a meta tag do IE foram removidos.
  - Nome do responsável e do aluno: `mb_strtolower` + `CHtml::encode` + maiúscula nas iniciais por CSS (antes entravam sem escape).
  - Cores de situação mudam: "Cursando" é `t-badge-info` e "Concluído" é `t-badge-success`; as notas usam `t-badge-critical` (abaixo de 5) ou `t-badge-info`, e as cores da frequência vêm dos badges do design system.
  - O login mostra a mensagem de erro só quando `$model->hasErrors()`.
  - O `grades.js` ganhou `.catch` vazio: sessão expirada ou falha de rede deixa a tabela como veio do servidor (o `$.getJSON` antigo também falhava em silêncio).
  - A média `NaN` (aluno sem notas) agora aparece com badge azul (`NaN Reprovado`), em vez do label antigo.
- **Paridade de comportamento mantida de propósito:** a média final de um aluno sem notas continua mostrando `NaN Reprovado`, como antes (bug de regra de negócio fora de escopo).
- **Gates** (stack descartável: mysql 8.0 + app com nginx e php-fpm da imagem do projeto + Playwright na imagem oficial):

  | Comando | Resultado |
  |---|---|
  | `php -l` e `php-cs-fixer --dry-run` nos 7 PHP alterados | sem erro; o fixer pediu um ajuste de formatação em `select.php`, aplicado |
  | `git grep` por CDN, `semantic` e `class="ui ` no portal | nenhum resultado |
  | Smoke das 4 páginas do portal, sem allowlist | passam |
  | Visual das 4 páginas, 2 execuções seguidas depois de regravar | passam, diferença zero |
  | Capturas de tela (login, select, grades, frequency) | conferidas por mim: cabeçalho, abas, tabela e card renderizam com o design system |
  | **Não verificado:** os outros 28 pares do E2E, o console sem 404 nas telas dos pais e a página de erro | decide o `e2e.yml` do PR; a página `error` não tem snapshot |
  | **Não verificado:** impressão (`window.print`) e telas pequenas | só ajustei o CSS de impressão para esconder o cabeçalho e as abas; sem teste em dispositivo |

- **Pendências e cards sugeridos:**
  - **Revisão visual humana dos 4 snapshots**: o portal mudou de aparência. As tabelas de notas e de frequência aparecem **vazias** nos snapshots, porque a seed não tem disciplinas nem notas; a seed precisa de dados para o visual cobrir o conteúdo.
  - Cobrir a página de erro do portal e o login com senha errada.
  - A média `NaN` para aluno sem notas.
  - `UserIdentity` do portal (CPF inexistente).
- **Riscos:** a aparência das telas dos pais muda; o `sass/css/main.css` (design system) passa a ser carregado no portal e faz um pedido de fonte ao Google Fonts, como nas demais telas do TAG. **Isso não zera os hosts externos:** o `main.css` tem um `@import` bloqueante da fonte Inter; se o Google Fonts estiver fora do ar, a fonte cai para a sans-serif do sistema (o `layout.css` declara `Inter, Arial, sans-serif`) e o carregamento do CSS pode atrasar. Tirar o `@import` do design system é outro card (o `main.css` é proibido neste). Rollback: reverter o commit.
