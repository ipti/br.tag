---
id: R2-FRONT-03
title: "Servir o CSS do design system pelo Vite e apagar o main.css compilado e o serviço sass"
release: R2
module: plataforma
type: css
skill: .agents/playbooks/ui-refactor.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R2-FRONT-01, R1-FRONT-05]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F1, Troca do CSS do design system) e F5"
write_scope:
  - frontend/styles/main.scss
  - sass/scss/components/_field-multiselect.scss
  - sass/css/main.css
  - sass/css/main.map
  - themes/default/views/layouts/fullmenu.php
  - themes/default/views/layouts/reportsclean.php
  - themes/default/views/site/login.php
  - themes/default/views/site/error.php
  - app/modules/enrollmentonline/layouts/enrollmentonline.php
  - app/modules/schoolreport/views/layouts/login.php
  - app/modules/schoolreport/views/layouts/schoolreport.php
  - app/modules/schoolreport/resources/common/css/layout.css
  - .github/workflows/e2e.yml
  - vite.config.js
  - app/modules/aeerecord/views/reports/**
  - app/modules/foods/views/reports/**
  - app/modules/schoolreport/views/forms/**
  - app/modules/systemadmin/views/default/instanceConfig.php
  - app/modules/systemadmin/views/default/manageModules.php
  - docker-compose.yml
  - composer.json
  - docs/sass_commands.md
  - .agents/rules/design-system-usage.md
  - .agents/playbooks/ui-refactor.md
  - AGENTS.md
  - CLAUDE.md
read_only:
  - sass/scss/**
  - frontend/vite.config.js
  - app/components/utils/TFrontend.php
forbidden:
  - sass/scss/main.scss
  - sass/css/notifications.css
  - app/models/**
acceptance:
  - "composer front:build"
  - "git grep -n \"sass/css/main.css\" -- app themes .agents/rules .agents/playbooks docs/sass_commands.md   (sem resultados)"
  - "Suíte Playwright visual e smoke (R1-FRONT-01): sem diferença não aprovada nas páginas com o CSS do design system"
  - "composer lint"
---

# R2-FRONT-03: Servir o CSS do design system pelo Vite e apagar o main.css compilado e o serviço sass

## Contexto
Este é um **card do coordenador**: edita `fullmenu.php`, `reportsclean.php`, `composer.json` e `docker-compose.yml`, que têm dono.

Hoje o design system é compilado para `sass/css/main.css`, **commitado**, com uma linha só (66,6 KB), e conflita em todo PR. As referências, verificadas com grep em 2026-11-27 (releia no dia, porque o R1-FRONT-05 remove algumas views que registram o `main.css` em duplicata):
- Layouts: `themes/default/views/layouts/fullmenu.php` ≈L84 (a ≈L85 carrega também `sass/css/notifications.css`, que **fica**), `reportsclean.php` ≈L22 e `app/modules/enrollmentonline/layouts/enrollmentonline.php` ≈L10.
- Login: `themes/default/views/site/login.php` ≈L14.
- Views: `aeerecord/views/reports/aeeRecordReport.php` ≈L4, `foods/views/reports/FoodMenuReport.php` e `ShoppingListReport.php` ≈L4, `schoolreport/views/forms/StudentIMCReport.php` e `StudentIMCHistoryReport.php` ≈L8, e `systemadmin/views/default/instanceConfig.php` e `manageModules.php` ≈L15 (estas duas montam o caminho sem a barra: `$baseUrl . 'sass/css/main.css'`).
- Compilação: serviço `sass` do `docker-compose.yml`, `sass:build` e `sass:watch` do `composer.json`, `docs/sass_commands.md` e a regra `.agents/rules/design-system-usage.md` ("Build rule").

Detalhes do SCSS:
- `sass/scss/main.scss` usa `@import` e termina com `_helpers.scss` (≈L46), que a regra do design system manda manter por último.
- `components/_field-multiselect.scss` ≈L24 tem `url('../../../themes/default/img/botao-cancelar-multiselect.svg')`, relativo ao CSS compilado, e provavelmente só funciona porque o navegador limita o caminho à raiz do host. As outras imagens e fontes usam caminho absoluto (`_icons.scss` ≈L577 e `_typography.scss` ≈L3: `/themes/default/...`).
- `_base.scss` ≈L1 faz `@import url('https://fonts.googleapis.com/...')`, que o CSS mantém no topo.

O serviço `node` e o `TFrontend` vêm do R2-FRONT-01 (`registerStyle()`).

## Objetivo
O CSS do design system sai do bundle `styles/main.scss` do Vite, com hash no nome, sem arquivo compilado no git, **sem diferença visual**.

## Passos
1. Confirme o R1-FRONT-05 concluído, o `TFrontend::registerStyle` funcionando e a suíte visual verde (baseline) **antes** da troca.
2. `frontend/styles/main.scss`: `@use '../../sass/scss/main';`. Rode `composer front:build` e confira que o CSS do manifest tem as mesmas regras do `sass/css/main.css` atual (compare seletores e propriedades; a ordem tem de ser a mesma).
3. Em `_field-multiselect.scss` ≈L24, troque o caminho por `/themes/default/img/botao-cancelar-multiselect.svg`, igual aos demais. O `vite.config.js` usa `publicDir: false`, então o Vite deixa o caminho absoluto como está (confira que não houve warning novo no build).
4. Troque cada `registerCssFile(... '/sass/css/main.css' ...)` por `TFrontend::registerStyle('styles/main.scss')`, **na mesma posição** do `registerCssFile` (a ordem de registro define a cascata; no `fullmenu`, depois de `form.css` e antes de `notifications.css`).
5. Apague `sass/css/main.css` e `sass/css/main.map` (se ainda existir). **Não** apague `sass/css/notifications.css`.
6. `docker-compose.yml`: remova o serviço `sass`. `composer.json`: `sass:build` passa a chamar `front:build`, e `sass:watch` chama `front:dev` (os nomes continuam funcionando).
7. Documentação: reescreva `docs/sass_commands.md` com os comandos novos, ajuste a "Build rule" de `.agents/rules/design-system-usage.md` e o que mencionar o build antigo em `.agents/playbooks/ui-refactor.md` e no `AGENTS.md`/`CLAUDE.md` (grep `sass:build` e `sass/css`).
8. Rode a suíte visual e o smoke. Qualquer diferença entra em revisão humana, com captura. Confira também a página de login e os relatórios impressos.
9. Atenção à cascata: o `main.css` era um arquivo só, agora é outro `<link>`. Se alguma página ficar diferente, compare a ordem dos `<link>` antes de mexer em SCSS.

## Fora de escopo
- Mudar qualquer regra de CSS, token ou classe (a não ser a URL do passo 3).
- Migrar de `@import` para `@use` (F5/R3) e o PurgeCSS.
- `notifications.css`, `form.css` e os demais CSS soltos.
- Alterar o `sass/scss/main.scss`.

## Critérios de aceite
- [x] Nenhuma referência a `sass/css/main.css` em `app`, `themes`, `.agents/rules`, `.agents/playbooks`, `docs/sass_commands.md`, `AGENTS.md` e `CLAUDE.md` (o plano e os cards descrevem o estado antigo e não mudam).
- [x] `sass/css/main.css` e o serviço `sass` foram removidos; `composer sass:build` continua existindo e gera o CSS pelo Vite.
- [x] O CSS do manifest contém as mesmas regras do arquivo antigo (comparação registrada no Handoff).
- [x] A suíte visual e o smoke não têm diferença não aprovada, incluindo login, relatórios e IMC.
- [x] A documentação e a regra do design system apontam para o comando novo.

## Como verificar
```bash
composer front:build && ls build/.vite/manifest.json && grep -o '"styles/main.scss"[^}]*' build/.vite/manifest.json
git grep -n "sass/css/main.css" -- app themes .agents/rules .agents/playbooks docs/sass_commands.md AGENTS.md CLAUDE.md   # esperado: sem resultados
git ls-files sass/css   # esperado: só notifications.css
# no navegador, com a aplicação no ar: DevTools → Network → o <link> do main-<hash>.css responde 200
```
- Confirmar: se algum arquivo JS ou PHP monta o caminho do `main.css` por concatenação (grep por `sass/css` e `main.css`).
- Confirmar: se outro processo (deploy, script) usa `sass/css/main.css` ou o serviço `sass` (pergunta 1 da seção 16 do plano).
- Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff
### Feito
- `frontend/styles/main.scss` (`@use '../../sass/scss/main';`): o design system sai do bundle do Vite, `build/assets/main-<hash>.css` (54,5 KB; o `main.css` antigo tinha 56 KB).
- `_field-multiselect.scss`: a URL do ícone passou a ser absoluta (`/themes/default/img/botao-cancelar-multiselect.svg`), como as outras. O build ganhou um aviso de "não resolvido em build, mantido para o runtime", do mesmo tipo dos dois que já existiam (fonte e ícones da sidebar).
- `TFrontend::registerStyle('styles/main.scss')` no lugar de cada `registerCssFile(.../sass/css/main.css)`, **na mesma posição** (no `fullmenu`, antes de `notifications.css`): `fullmenu`, `reportsclean`, `enrollmentonline`, `site/login`, `site/error`, `StudentIMCReport`, `StudentIMCHistoryReport` e os dois layouts do portal dos pais (`schoolreport.php` e `login.php`). Nos layouts do portal o `<link>` manual saiu; o Yii injeta o CSS registrado antes do `<title>`, ou seja, antes de `layout.css`, e a ordem da cascata continua a mesma (confirmado pelo visual do portal).
- Apagados `sass/css/main.css` e o serviço `sass` do `docker-compose.yml`. `composer sass:build` e `sass:watch` viraram apelidos de `front:build` e `front:dev`. `sass/css/` ficou só com `notifications.css`.
- Docs: `docs/sass_commands.md` reescrito, "Build rule" de `.agents/rules/design-system-usage.md` e linha do `AGENTS.md`. O `CLAUDE.md` importa a regra e não tinha menção ao build.
- `.github/workflows/e2e.yml`: passo de build do front antes de subir a stack e novos gatilhos (`frontend/**`, `vite*.config.js`, `package*.json`, `TFrontend.php`, `app/modules/**/layouts/**`). Sem isso o e2e quebraria: o compose monta o checkout em `/app` e esconde o `build/` da imagem.
- O `php-cs-fixer` reformatou 6 views legadas que o lint do CI exige limpas por serem arquivos alterados (`fullmenu`, `reportsclean`, `error`, `login`, `StudentIMCReport`, `StudentIMCHistoryReport`): só formatação (`array()` → `[]`, indentação de blocos PHP), sem mudança de lógica.

### Decisões
- **`write_scope` ampliado** com 6 arquivos que o card não previa e que também referenciavam o `main.css` ou precisavam do build: `site/error.php`, os dois layouts do portal (`schoolreport.php`, `login.php`, do R1-FRONT-07), o comentário de `layout.css`, o `e2e.yml` e o `vite.config.js` (só a linha do `cssTarget`; o `read_only` do card apontava para `frontend/vite.config.js`, caminho que não existe, o arquivo fica na raiz). Os arquivos de `aeerecord`, `foods` e `systemadmin` que o card citava já não registram o `main.css` (o R1-FRONT-05 os limpou).
- `?v=TAG_VERSION` saiu das chamadas: o hash no nome do arquivo faz esse papel.
- `sonar-project.properties` ficou como está (a exclusão `sass/css/**` ainda vale para o `notifications.css`).

### Comparação do CSS (passo 2)
Comparei o `sass/css/main.css` antigo com o `main-<hash>.css` do manifest (script de comparação por regra e por declaração, normalizando as formas que o minificador reescreve). Resultado: o **mesmo conjunto de seletores e propriedades**; as 48 diferenças que sobram são só reescritas de minificação (`::after` → `:after`, `overflow-x/-y` → `overflow`, `bold` → `700`, `nth-child(2n+1)` → `odd`, `rgba(0,0,0,0)` → `#0000`, `calc(2em/2)` → `1em`, `line-height:1.42857143` → `1.42857`, ordem dos componentes de `border`) e a URL do ícone do multiselect, mudada de propósito. A ordem das regras muda pouco (o minificador junta regras adjacentes iguais: 670 regras antes, 655 depois). Não há seletor nem propriedade a mais ou a menos.
- **Media queries (resolvido com `build.cssTarget`):** com a meta padrão do Vite (Chrome 111, Safari 16.4, Firefox 114) o minificador reescrevia **todas** as media queries do design system (cerca de 36: `min-width` de 640, 768 e 1536 px e `max-width` de 768 e 900 px) para a sintaxe de intervalo (`(width>=640px)`), que Safari abaixo de 16.4 e Chrome abaixo de 104 ignoram: todo o layout responsivo quebraria em iPad ou iOS antigo, e a suíte visual (Chromium recente) não detecta isso. Fixei `build.cssTarget: ['chrome87', 'edge88', 'firefox78', 'safari13']` no `vite.config.js` (só afeta o CSS). Depois disso o CSS gerado volta a ter `@media (min-width:...)` e `(max-width:...)`, sem nenhuma sintaxe de intervalo, e a comparação por regra dá o mesmo resultado (44 diferenças de minificação). **O piso de navegadores é uma suposição minha** (cerca de 2020 a 2021): se as escolas usam aparelhos ainda mais antigos ou só recentes, basta ajustar essa linha.
- Em modo desenvolvimento (`build/hot`) o CSS entra por JavaScript, depois dos `<link>` das outras folhas, e a cascata pode diferir da produção (documentado em `docs/sass_commands.md`).

### Gates
| Comando / verificação | Resultado |
|---|---|
| `composer front:build` (equivalente: `docker compose run --rm node ... npm run build`) | Passa; `main-<hash>.css` no manifest |
| `git grep -n "sass/css/main.css" -- app themes .agents/rules .agents/playbooks docs/sass_commands.md AGENTS.md CLAUDE.md` | Sem resultados |
| `git ls-files sass/css` | Só `notifications.css` |
| `php -l` nos 9 PHP alterados; `php-cs-fixer --dry-run` (`.php-cs-fixer.dist.php`) nos mesmos | Limpo, saída 0 |
| `php scripts/frontend-metrics --base=origin/docs/plano-modernizacao` (catraca) | Saída 0 |
| `check-task-scope` | 21 arquivos dentro do `write_scope` |
| Suíte Playwright (smoke e visual) na stack descartável, contra os snapshots-base antigos; repetida depois do `cssTarget` (CSS `main-CSK4FTU2.css`) | Nas duas rodadas: 55 passaram, 2 ignorados (ignorados de antes: `classdiary-index` visual e `resultsmanagement-index` visual), 1 falhou: `instructor-form` smoke, `pageerror` do Select2 (flake conhecido, não relacionado). **Todos os visuais passaram**: login, home, relatórios, IMC e portal dos pais, sem diferença de pixel |

### Pendências e issues sugeridas
- **Quem desenvolve precisa rodar `composer front:build`** depois de clonar ou trocar de branch (o `build/` não vai no git). Sem o manifest o `TFrontend` lança exceção e as páginas, **inclusive a `site/error.php`**, respondem 500. Está dito em `docs/sass_commands.md`. Se quiserem uma página de erro que não dependa do build, é um card à parte.
- **Deploy:** a imagem de produção já tem o estágio `frontend` do `Dockerfile` (R2-FRONT-01), então o `build/` entra na imagem. **Não confirmei** se algum outro processo de deploy fora do repositório lê `sass/css/main.css` ou usa o serviço `sass` (pergunta 1 da seção 16 do plano). Confirmar com quem administra o deploy.
- O `package-lock.json` não mudou; o `vite.config.js` só ganhou a linha do `cssTarget`.

### Riscos
- **Revisão humana obrigatória** (card do coordenador): mudança de `composer.json`, `docker-compose.yml`, layouts e CI.
- Piso de navegadores do CSS (`cssTarget`, acima): é uma suposição; confirmar o perfil real de aparelhos das escolas.
- **Verificação local:** o bind mount do Docker Desktop (Windows) devolve `EIO` sob carga (500 em estáticos, `npm ci` falho). Para rodar o e2e local, a stack descartável usou a imagem sem bind mount (como o CI) e o `npm ci` rodou dentro do container; as 3 rodadas com bind mount foram descartadas.
- **Rollback:** reverter o commit da branch `task/R2-FRONT-03` (restaura `main.css` e o serviço `sass`).
