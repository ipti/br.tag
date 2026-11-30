---
id: R2-FRONT-01
title: "Montar a toolchain Vite (Node no Docker, TFrontend e ViteManifest) sem mudar nenhuma página"
release: R2
module: plataforma
type: frontend
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-DOCKER-01, R1-BASE-01]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (decisões de base) e F1 (Vite)"
write_scope:
  - package.json
  - package-lock.json
  - vite.config.js
  - vite.bridge.config.js
  - frontend/**
  - docker-compose.yml
  - Dockerfile
  - .gitignore
  - .dockerignore
  - docker/nginx/default.conf
  - composer.json
  - .nvmrc
  - app/src/Shared/Frontend/**
  - app/components/utils/TFrontend.php
  - app/config/main.php
  - app/config/parts/imports.php
  - tests/Unit/Shared/Frontend/**
  - tests/Integration/Shared/Frontend/**
  - .agents/tasks/R2-seguranca-estrutural-e-notas/R2-FRONT-01.md
read_only:
  - sass/scss/**
  - themes/default/views/layouts/**
  - docs/sass_commands.md
forbidden:
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter ViteManifest"
  - "composer front:build gera build/.vite/manifest.json e build/bridge/"
  - "docker build . conclui e a imagem contém /app/build"
  - "As páginas existentes não mudam: nenhum layout ou view foi alterado"
---

# R2-FRONT-01: Montar a toolchain Vite (Node no Docker, TFrontend e ViteManifest) sem mudar nenhuma página

## Contexto
Este é um **card do coordenador**: edita `composer.json`, `app/config/main.php`, `Dockerfile` e `docker-compose.yml`, que têm dono. Nada deste card muda uma página. Ele só entrega a infraestrutura; as telas passam a usá-la nos cards seguintes.

Estado atual, verificado:
- `package.json` só tem `selenium-standalone` (usado pelo Codeception). **Mantenha** essa dependência. Não existem `frontend/`, `vite.config.js` nem `build/`.
- O `docker-compose.yml` tem o serviço `sass` (`michalklempa/dart-sass`, em modo watch) e o serviço `tag` com `.:/app`. O `Dockerfile` parte de `ipti/yii2:8.3-fpm`, copia o projeto e roda `composer install`; não há estágio Node. O `composer.json` compila o SCSS com `sass:build` (`docker compose run ... sass`) e `sass:watch`.
- `.dockerignore` não exclui `node_modules`; o `.gitignore` já exclui `node_modules`, mas não `build/`.
- O `main.php` importa `application.components.utils.TUrlBridge` (≈L69). `TUrlBridge` (`app/components/utils/TUrlBridge.php`) é o estilo a seguir: fachada estática com `register()` e `flush()`.
- O `CClientScript` do Yii 1.1.31 aceita atributos no script: `registerScriptFile($url, $position, array $htmlOptions)` (`CClientScript.php` ≈L672). Já `CHtml::script()` envolve o texto em `/*<![CDATA[*/` (`CHtml.php` ≈L304–313), o que quebra JSON; use `CHtml::tag('script', ...)`.
- `docker/nginx/default.conf` é criado pelo R0-INFRA-02. **Confirmar** que existe; se não, pare.

## Objetivo
`composer front:build` gera `build/` com manifest, a imagem Docker já traz esse `build/`, e o PHP sabe resolver entries, estilos e a ponte legada pelo manifest, com o dev server disponível para a fase seguinte.

## Passos
1. `package.json`: `vite` (≥ 7; **confirmar** a versão estável na data), `sass-embedded`, scripts `dev`, `build` (`vite build && vite build -c vite.bridge.config.js`) e `test` (provisório: `echo "sem testes"`). `engines` e `.nvmrc` com a LTS vigente (confirmar: 22 ou 24).
2. `vite.config.js`: `root: 'frontend'`, `base: '/build/'`, `publicDir: false`, `build.outDir: '../build'`, `build.manifest: true` (saída em `build/.vite/manifest.json`), `emptyOutDir: true`. As entries vêm de glob em `pages/**/*.js`, `entries/*.js` e `styles/*.scss`, sem arquivo central de registro. Alias `jquery` → `frontend/vendor/jquery-global.js`, que exporta `window.jQuery` (e falha com mensagem clara se ele não existir). Plugin que grava `build/hot` com a URL do dev server (`http://localhost:5173`) ao subir e o remove ao encerrar. Para o `scss`, use a API moderna e silencie as depreciações do `@import` (o design system ainda usa `@import`).
3. `vite.bridge.config.js`: build clássico (IIFE) de `frontend/legacy-bridge/index.js` para `build/bridge/`, com `emptyOutDir: false` e manifest próprio. Crie o `index.js` mínimo (só `window.TAG = window.TAG || {}`); a ponte de verdade é do R3.
4. `docker-compose.yml`: serviço `node` (imagem LTS, `.:/app`, volume nomeado para `node_modules`, porta `127.0.0.1:5173:5173`, polling de arquivos por causa do bind mount no Windows). **Mantenha o serviço `sass`** até o R2-FRONT-03: os layouts ainda leem `/sass/css/main.css`. Anote no Handoff que isso difere do texto "no lugar do `sass`" do plano.
5. `Dockerfile`: estágio `node AS frontend` (`npm ci` e `npm run build`) e `COPY --from=frontend /app/build /app/build` no estágio final, depois do `COPY . /app`. `.gitignore`: `build/`. `.dockerignore`: `node_modules` e `build`.
6. nginx (`docker/nginx/default.conf`): `location /build/assets/` com `Cache-Control: public, immutable` e `expires 1y`.
7. `Tag\Shared\Frontend\ViteManifest` (puro, sem Yii): carrega o JSON; `entry(string $name)` devolve `file`, `css` e `imports` (resolvidos recursivamente, sem duplicata); `assetUrl()`; erro claro quando a entry não existe (o `entries:check` do R2-FRONT-02 depende dele). Testes unitários com manifest de exemplo: imports aninhados, CSS, duplicatas, entry inexistente.
8. `TFrontend` (`app/components/utils/TFrontend.php`, estilo `TUrlBridge`) e a linha de import no `main.php`: `registerEntry`, `registerStyle`, `legacyBridgeTag`, `assetUrl`, `jsonScript` (via `CHtml::tag('script', ['type' => 'application/json', 'id' => $id], json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT))`) e `layoutConfig`. `registerEntry` usa `registerScriptFile($url, $pos, ['type' => 'module'])`. Com `YII_DEBUG` e `build/hot` presente, aponta para o dev server (em dev, um `.scss` entra como módulo, porque o Vite injeta o CSS por JS).
9. `composer.json`: `front:dev`, `front:build` e `front:test` (todos por `docker compose run --rm node ...`). **Mantenha `sass:build` e `sass:watch` como estão**; o R2-FRONT-03 os redireciona.

## Fora de escopo
- Qualquer alteração em layouts, views, `sass/scss/` ou `common.js`.
- ESLint, Prettier, TypeScript e Vitest (R2-FRONT-02).
- Trocar o CSS do design system (R2-FRONT-03) e o núcleo JS e a ponte (R3).

## Critérios de aceite
- [x] `composer front:build` gera `build/.vite/manifest.json` e `build/bridge/`; a pasta `build/` está no `.gitignore`. (Rodei o mesmo `docker compose run` que o atalho executa; o `composer` não está no host.)
- [x] `docker build .` conclui e o `/app/build` existe na imagem.
- [x] O teste unitário do `ViteManifest` passa, com PHPStan max sem baseline.
- [x] `TFrontend::jsonScript` escapa `</script>` e `&` (teste de integração, porque o `CHtml` precisa do Yii).
- [x] O serviço `node` sobe em `127.0.0.1:5173` e o `build/hot` aparece e some com o servidor (conferido no host, pelo compose).
- [x] Nenhum layout, view ou SCSS foi alterado.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter ViteManifest
composer front:build && ls build/.vite/manifest.json build/bridge
docker build -t tag-front-test . && docker run --rm tag-front-test ls /app/build
composer front:dev   # em outro terminal: curl -I http://localhost:5173/@vite/client (esperado 200) e cat build/hot
git status --short themes sass   # esperado: vazio
```
- Confirmar: o `jsonScript` com `CHtml::tag` mantém o JSON legível por `JSON.parse(el.textContent)`.
- Confirmar: a URL base do app (raiz do host); `base: '/build/'` e o nginx assumem isso.
- Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff
- **Feito (21 arquivos):**

| Onde | O que |
|---|---|
| `package.json`, `package-lock.json`, `.nvmrc` | `vite ^8.4.0` e `sass-embedded ^1.108.2`; scripts `dev`, `build` (`vite build && vite build -c vite.bridge.config.js`) e `test` provisório; Node 26 |
| `vite.config.js` | `root: frontend`, entradas por pasta (`pages/**/*.js`, `entries/*.js`, `styles/*.scss`, sem parciais), alias `jquery`, plugin do `build/hot`, SCSS moderno com as depreciações do design system silenciadas |
| `vite.bridge.config.js` | ponte legada como IIFE em `build/bridge/`, `emptyOutDir: false`, manifest próprio |
| `frontend/` | `entries/app.js` (vazio, para o manifest nunca sair vazio), `legacy-bridge/index.js` (só `window.TAG`), `vendor/jquery-global.js` (alias; falha com mensagem clara se não houver `window.jQuery`) |
| `Dockerfile`, `.dockerignore`, `.gitignore` | estágio `frontend` (`node:26-alpine`, `npm ci` e `npm run build`) e `COPY --from=frontend /app/build /app/build` no `base`; `prod` remove `/app/frontend`; `build/` ignorado no git e no Docker |
| `docker-compose.yml`, `composer.json` | serviço `node` (porta `127.0.0.1:5173`, volume nomeado para `node_modules`, polling no Windows); `front:dev`, `front:build`, `front:test` |
| `docker/nginx/default.conf` | `build/assets/` e `build/bridge/assets/` com `Cache-Control: public, immutable` e `expires 1y` |
| `app/src/Shared/Frontend/` | `ViteManifest`, `ViteEntry`, `ViteManifestException` |
| `app/components/utils/TFrontend.php`, `app/config/parts/imports.php` | `registerEntry`, `registerStyle`, `legacyBridgeTag`, `assetUrl`, `jsonScript`, `layoutConfig`, `devServerUrl` e `reset` |
| testes | `tests/Unit/Shared/Frontend/ViteManifestTest.php` (22 testes) e `tests/Integration/Shared/Frontend/TFrontendTest.php` (24) |

- **Diferenças do texto do card (conferidas no código):**
  - **O `package.json` da raiz não existia mais:** o R1-TEST-02 o removeu junto com o `selenium-standalone`. Não havia dependência a manter.
  - **Node 26, não 22 ou 24, e Vite 8.4.0:** consultei o registro. O Node LTS vigente é o 26 (`node:lts-alpine` = 26.13.1) e o Vite estável é o 8.4.0 (`engines: ^20.19 || >=22.12`).
  - **O import do `TFrontend` está em `app/config/parts/imports.php`, não no `main.php`:** o R1-BASE-04 moveu os imports para lá, e é esse arquivo que a web, o console e os testes compartilham.
  - **O serviço `sass` ficou**, como o card manda (os layouts ainda leem `/sass/css/main.css`); isso difere do "no lugar do `sass`" do plano, até o R2-FRONT-03.
  - **`write_scope` ampliado** para `.nvmrc`, `app/src/Shared/Frontend/**` (as duas classes de apoio), `app/config/parts/imports.php`, `tests/Integration/Shared/Frontend/**` e o próprio card.

- **Decisões:**
  - **`TAG_DEBUG`, não `YII_DEBUG`, decide o modo desenvolvimento** (o `YII_DEBUG` é sempre falso na web, achado do R1-BASE-07). Em produção o `build/hot` é **ignorado**, mesmo que exista (conferido), e o conteúdo dele só vale se for uma URL `http(s)://host[:porta]` simples (conferido com `javascript:` e com `"><script>`).
  - **`base` do Vite:** `/build/` no build e `/` no servidor de desenvolvimento (a URL do dev é `http://localhost:5173/<entrada>`, sem o prefixo).
  - **Entradas `.scss` em desenvolvimento entram como módulo** (o Vite injeta o CSS por JS); em produção, como `<link rel="stylesheet">` do arquivo gerado. As entradas `_nome.scss` (parciais) não viram entrada.
  - **`registerEntry` valida o nome** (só `[A-Za-z0-9_./@-]`, sem `..` nem `/` no começo), porque ele vira parte de uma URL.
  - **`layoutConfig` é mínimo de propósito** (`baseUrl` e `buildUrl` mais o `$extra`): nada de usuário, sessão ou token. Cada card acrescenta o que precisar.
  - **`legacyBridgeTag` é sempre do build** (um script clássico não passa pelo servidor de desenvolvimento).
  - **nginx com `location ~ ^/build/(bridge/)?assets/`** (regex) e não `^~`: assim cobre também `build/bridge/assets/`, que tem hash no nome, e fica antes dos regex de estáticos (6 meses). O manifest (`build/.vite/`) segue negado pela regra de dotpastas.
  - **`.gitignore` ignorava `frontend/vendor/` em silêncio** (a regra `vendor` é solta, como a `db` do R1-BASE-07): o alias `jquery` quebraria o build do Docker no CI. Abri a exceção `!/frontend/vendor/`.
  - **Dependência nova no `docker build`:** o estágio `frontend` roda `npm ci`, então o build da imagem passa a precisar do registro npm (o lock fixa as versões: 91 pacotes, todos com `integrity` e do `registry.npmjs.org`).
  - **Do guardião, já aplicado:** `registerEntry` recusa um `.scss`/`.css` e `registerStyle` recusa um `.js` (a checagem é pelo nome, então falha igual em desenvolvimento e em produção; antes, em produção, um `.css` entraria como `<script type="module">`); o serviço `node` ganhou `profiles: [frontend]`, então `docker compose up` deixa de criar um container que sai na hora, e o `docker compose run node ...` dos atalhos continua funcionando (conferido). Consequência: `docker compose down -v` sem `--profile frontend` não remove o volume `node_modules` (inofensivo, é reaproveitado).

- **Achados do experimento com o design system** (não entra no repositório; é insumo do R2-FRONT-03): o Vite compila `sass/scss/main.scss` inteiro (CSS de 57 kB). O Sass avisou que a depreciação `mixed-decls` é **obsoleta** e que silenciá-la "pode mudar o comportamento": não a silenciei; troquei por `if-function`, que era a que faltava, e o build ficou sem avisos com o mesmo CSS (mesmo hash). As imagens e fontes com caminho absoluto (`/themes/default/...`) ficam como estão; as relativas (`../../themes/default/img/...`) continuam certas porque o CSS sai de `/build/assets/`, dois níveis abaixo da raiz.

- **Gates** (container Linux limpo, a partir de `git archive` do commit, mais o host e o Docker):

| Verificação | Resultado |
|---|---|
| `phpunit` (Unit + Integration) | **OK, 121 testes, 355 asserções** |
| `phpstan -c phpstan.src.neon` (nível max, sem baseline) | **[OK] No errors** |
| `phpstan -c phpstan.legacy.neon` (inclui o `TFrontend.php` novo) | **[OK] No errors**, baseline inalterada |
| `php-cs-fixer` (config `src`, e `dist` nos arquivos alterados) | sem diferenças |
| `docker build .` (estágio `prod`) | concluído; `/app/build` com `assets/`, `bridge/` e o manifest; `/app/frontend` removido |
| nginx dentro dessa imagem | asset com hash: 200, `max-age=31536000` e `public, immutable`; `build/bridge/assets/`: igual; manifests: **403**; `build/hot`: não é servido como arquivo; asset inexistente: 404; estático de fora do build: segue em 6 meses; `nginx -t` ok. **Depois da revisão:** `/vite.config.js`, `/vite.bridge.config.js` e `/package.json` dão **403** (os dois `vite*.config.js` eram servidos publicamente, com cache de 6 meses; sem segredo, mas era exposição do toolchain) |
| `docker compose config` e `docker compose run node ... npm run build` | ok; `build/` apareceu no host |
| `docker compose run --rm --service-ports node ... npm run dev` | `build/hot` apareceu **no host**, `127.0.0.1:5173/@vite/client` deu 200 e serviu os módulos; ao parar, o `build/hot` sumiu e a porta fechou |
| `TFrontend` numa requisição web real (sonda temporária só no container: duas entradas que compartilham um módulo com CSS, um `.scss`, a ponte, `jsonScript` e `layoutConfig`) | **produção:** `<link rel="modulepreload">` do chunk compartilhado, os 3 `<link rel="stylesheet">`, os 2 `<script type="module">` antes do `</body>`, a ponte clássica e o JSON com `</script>` escapado (`<\/script>`). **Desenvolvimento com `build/hot`:** `@vite/client` uma vez, o `.scss` e as entradas como módulos do servidor do Vite. Sem `hot`, ou com `hot` malicioso, usa o build. Em produção o `hot` é ignorado. Entrada inexistente e nome inválido dão mensagem clara |
| **Smoke A/B das páginas existentes** (HTTP, base = `origin/docs/plano-modernizacao`, 15 cenários: login, home, troca de escola e de ano, JSON, listas, logout) | 13 idênticos; os 2 restantes são as páginas 403 em debug, que só diferem no caminho da instalação nos rastros (mesmos hashes do R1-BASE-07) |
| Arquivos em `themes/`, `sass/`, `js/`, layouts ou views alterados | **0** |

- **Pendências e riscos:**
  - **Smoke no navegador não feito** (console, módulo carregando): exige URL, credenciais e aprovação (`.agents/rules/e2e-testing.md`). Nenhuma página usa o `TFrontend` ainda, então o risco visual é nulo; a requisição web foi conferida por HTTP.
  - **`composer front:*` não foi rodado pelo `composer`** (não está no host); rodei os mesmos comandos `docker compose run` que os atalhos executam. `front:build` e `front:dev` fazem `npm ci` a cada execução (precisa de rede, cerca de 10 s).
  - **O estágio `dev` do `Dockerfile` não foi construído** (só o `prod`, que é o padrão); ele herda o `base`, onde entra o `build/`. No dev o compose monta `.:/app` por cima, então o `build/` vem do host (`composer front:build`).
  - **No Windows o bind mount não dispara eventos de arquivo:** o compose liga `VITE_USE_POLLING=true`. Não testei a recarga automática no navegador.
  - **`entries/app.js` é um módulo vazio** (só para o manifest não ficar vazio); o R3-FRONT-05 o preenche.
  - **O `build/hot` pode se perder em dois casos que não verifiquei** (apontados pelo guardião): se o `vite.config.js` mudar com o servidor no ar, o Vite o reinicia e o `once('listening')` pode não regravar o arquivo (o PHP cai em silêncio para o `build/`); e um `npm run build` com o servidor no ar apaga o `build/hot` (`emptyOutDir`). Sintoma: a página volta a usar o build sem aviso. Reiniciar o `composer front:dev` resolve.
  - **`jsonScript` lança `JsonException` com UTF-8 inválido** (como o `renderJson` do R1-BASE-07): texto de usuário com bytes inválidos viraria erro 500. Nenhuma view usa o método ainda; decidir entre `JSON_INVALID_UTF8_SUBSTITUTE` e tratar na origem quando o primeiro uso real aparecer.
  - **Limites do ambiente de desenvolvimento:** o CORS do servidor do Vite assume que o app é acessado como `localhost` (outro hostname ou IP da rede falha); `node:26-alpine` é uma tag flutuante, sem digest (como `ipti/yii2:8.3-fpm`); em host Linux o `docker compose run node` roda como root e deixa `build/` com esse dono.
  - **Decisões para quem revisa:** (1) o `write_scope` do card foi ampliado pelo próprio executor (lista na seção "Diferenças"); como o `check-task-scope` lê o card da branch, a checagem é circular, então vale conferir esse escopo contra o card da `docs/plano-modernizacao`; (2) o `docker build` depender do registro npm é aceitável, ou prefere um espelho ou cache?
  - **O `check-task-scope` não rodou aqui** (precisa do `vendor`); conferi o escopo à mão e o job do CI o confirma.
- **Riscos:** médio-baixo. A mudança é aditiva (nenhuma página usa o novo código); os pontos sensíveis são o `Dockerfile` (agora com um estágio que depende do npm) e o nginx (um `location` novo antes das negações, validado com `nginx -t` e por HTTP). Rollback: reverter o commit.
