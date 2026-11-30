---
id: R2-FRONT-02
title: "Instalar ESLint, Prettier, checagem de tipos, Vitest e o workflow de CI do front"
release: R2
module: plataforma
type: frontend
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R2-FRONT-01]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F1, Qualidade e CI)"
write_scope:
  - package.json
  - package-lock.json
  - eslint.config.js
  - eslint-suppressions.json
  - .prettierrc.json
  - .prettierignore
  - tsconfig.json
  - vitest.config.js
  - frontend/types/**
  - frontend/test/**
  - scripts/entries-check.mjs
  - scripts/lib/entries-check.mjs
  - frontend/vendor/**
  - vite.config.js
  - .gitignore
  - .dockerignore
  - sonar-project.properties
  - .github/workflows/frontend.yml
  - .github/workflows/ci.yml
  - .agents/tasks/R2-seguranca-estrutural-e-notas/R2-FRONT-02.md
read_only:
  - .editorconfig
  - js/**
  - themes/default/js/**
  - app/modules/**/resources/**
  - scripts/frontend-metrics
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - js/**
  - themes/default/js/**
  - app/modules/**/resources/**
acceptance:
  - "npm run lint"
  - "npm run typecheck"
  - "npm test"
  - "npm run build"
  - "npm run entries:check"
  - "O workflow frontend.yml passa num PR de teste e falha quando se acrescenta um alert( ou um ?r= em frontend/"
---

# R2-FRONT-02: Instalar ESLint, Prettier, checagem de tipos, Vitest e o workflow de CI do front

## Contexto
Este é um **card do coordenador**: cria um workflow em `.github/workflows/` e mexe no `sonarcloud-analysis.yml`, que têm dono. Ele existe para que o código novo em `frontend/` nasça com os controles da seção F1 e para que o legado não piore.

Fatos verificados:
- O `.editorconfig` define `indent_size = 4` para `**.js`. O Prettier lê o `.editorconfig`, mas confirme o `tabWidth` no resultado.
- O JS legado está em `js/**`, `themes/default/js/{common,util}.js` e `app/modules/*/resources/**` (com cópias de bibliotecas em `lib/` e `*.min.js`, que não são lintadas). O inventário do README do backlog (coluna "JS") mostra dezenas de arquivos por módulo. O `common.js` usa `$` e `Raven` como globais (≈L222).
- O plano fixa o jQuery do front em 1.12.4 (seção F2), e os plugins são select2 3.4.5, jquery.mask, DataTables e o modal do Bootstrap 2.
- `.github/workflows/` tem hoje `docker-build-push.yml` e `sonarcloud-analysis.yml`. O `docker-build-push.yml` não espera nenhuma verificação.
- A catraca é o `scripts/frontend-metrics`, do R1 (README do backlog, "Catraca"). **Confirmar** nome e forma de invocação no card do R1 antes de chamá-la no CI.
- `frontend/pages/**` e `entries/*` ainda não têm arquivos; os comandos precisam passar com a pasta (quase) vazia.

## Objetivo
`npm run lint`, `typecheck`, `test`, `build` e `entries:check` rodam local e no CI, barram os padrões proibidos no código novo e congelam as violações do legado.

## Passos
1. **ESLint flat** (`eslint.config.js`) em `frontend/`:
   - `no-alert`;
   - `$` e `jQuery` globais proibidos (é preciso importar `jquery`);
   - `?r=` escrito à mão proibido (`no-restricted-syntax` em `Literal` e `TemplateElement`);
   - atribuição a `window.*` proibida fora de `frontend/legacy-bridge/**`;
   - `eslint-plugin-no-unsanitized` para `innerHTML` e afins, mais uma regra `no-restricted-syntax` para `.html(`, `.append(`, `.prepend(`, `.after(` e `.before(` com argumento que não seja literal nem o template `html`. **Confirmar:** que o `no-unsanitized` não cobre chamadas do jQuery; é por isso da regra extra;
   - `eslint-plugin-no-jquery`, com o preset de APIs depreciadas da versão instalada (confirmar o nome).
2. **ESLint no legado** com **bulk suppressions** (`eslint --suppress-all` grava `eslint-suppressions.json`; exige ESLint ≥ 9.24, **confirmar**). Escopo: `js/**`, `themes/default/js/{common,util}.js` e `app/modules/*/resources/**`, sem `lib/` nem `*.min.js`. As violações de hoje ficam congeladas, e as novas falham o CI. O legado **não** é reformatado.
3. **Prettier** só em `frontend/` (`tabWidth: 4`, igual ao `.editorconfig`), com `.prettierignore` para `build/` e `node_modules/`.
4. **Tipos:** `tsconfig.json` com `checkJs`, `strict` e `noEmit`, incluindo `frontend/**/*.js`. `frontend/types/plugins.d.ts` descreve `select2` (3.x, com chamada por string), `mask`, `DataTable`/`dataTable` e o plugin `modal`, `tooltip` e `collapse` do Bootstrap 2. JSDoc obrigatório nas funções exportadas (regra do ESLint).
5. **Vitest + jsdom** (`vitest.config.js`): o `setup` carrega o jQuery **1.12.4** (devDependency fixada, só para teste) e expõe `window.jQuery`. Cobertura em lcov (`coverage/lcov.info`). Um teste de exemplo em `frontend/test/` que mostra o padrão.
6. **`entries:check`** (`scripts/entries-check.mjs`): procura nos `.php` de `app/` e `themes/` as chamadas literais `TFrontend::registerEntry('...')` e `registerStyle('...')` e confere se cada nome existe no `build/.vite/manifest.json`. Sai com erro listando as que faltam.
7. **CI** (`.github/workflows/frontend.yml`): Node LTS fixa, `npm ci`, lint, typecheck, test, build, catraca e `entries:check`, em PR e no push para `main`. Acrescente o lcov ao Sonar no `sonarcloud-analysis.yml` (`sonar.javascript.lcov.reportPaths`); **confirmar** onde o Sonar lê as propriedades hoje.
8. Para provar que os controles pegam, abra um PR de teste (ou rode local) com `alert('x')`, `$('.a')` sem import e `'?r=site/login'` em `frontend/`: o lint deve falhar nos três.

## Fora de escopo
- Reformatar ou corrigir o JS legado.
- Migrar qualquer página para `frontend/` (R3 em diante).
- A ponte legada, o núcleo (`core/http.js`) e a catraca em si (R1).
- Tornar o workflow obrigatório na proteção de branch (decisão do time).

## Critérios de aceite
- [x] `npm run lint`, `typecheck`, `test`, `build` e `entries:check` passam com `frontend/` quase vazio (conferido também a partir de `git archive` num container Linux limpo).
- [x] Um `alert(`, um `$`/`jQuery` global e um `?r=` em `frontend/` falham o lint (e também `.html(variável)`, `window.x = ...`, `innerHTML` com valor inseguro, API depreciada do jQuery e função exportada sem JSDoc).
- [x] O legado passa o lint com as violações congeladas, e uma violação **nova** nele falha (arquivo existente e arquivo novo).
- [x] O `tsconfig.json` roda com `checkJs` e `strict`, com os tipos dos plugins.
- [x] O Vitest gera `coverage/lcov.info`; o job `frontend-coverage` do `ci.yml` o publica e o job `sonar` o baixa. **A leitura pelo Sonar só se confirma no primeiro CI** (ver Handoff).
- [x] O workflow `frontend.yml` roda no PR e executa a catraca (a primeira execução no GitHub é a deste PR).

## Como verificar
```bash
npm ci && npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
# entries:check falha quando uma view chama TFrontend::registerEntry('pages/nao-existe.js'):
echo "<?php TFrontend::registerEntry('pages/nao-existe.js');" > /tmp/x.php   # numa cópia de teste de app/
# lint barra o proibido:
printf "alert('x');\n\$('.a');\nconst u = '?r=site/login';\n" > frontend/pages/tmp.js && npm run lint   # esperado: 3 erros; apague o arquivo
```
- Confirmar: se o `eslint-suppressions.json` fica estável entre máquinas (caminhos relativos e ordem). Se oscilar, registre.
- Confirmar: a versão do jQuery para o setup do Vitest (1.12.4) com o card R2-FRONT-04.

## Handoff
- **Feito (22 arquivos):**

| Onde | O que |
|---|---|
| `package.json`, `package-lock.json` | scripts `lint`, `lint:prune`, `format`, `format:check`, `typecheck`, `test`, `test:coverage`, `entries:check`; ESLint 10.16, `@eslint/js` 10.0.1, `eslint-plugin-no-unsanitized` 4.1.5, `eslint-plugin-no-jquery` 6.0.2, `eslint-plugin-jsdoc` 65.6, `eslint-config-prettier`, `globals`, TypeScript 6.0.3, `@types/jquery` 4.0.1, Vitest 5.1.2, `@vitest/coverage-v8`, jsdom 31, Prettier 3.10 e `jquery` **1.12.4** (exato, só para teste); `engines.node` subiu para `>=22.13` (o ESLint 10 exige) |
| `eslint.config.js` | duas políticas: `frontend/` estrito e legado congelado (comentário no topo explica como atualizar) |
| `eslint-suppressions.json` | as violações do legado (20,6 KB) |
| `.prettierrc.json`, `.prettierignore`, `tsconfig.json`, `vitest.config.js` | `tabWidth 4`, `printWidth 120`, aspas simples; `checkJs` e `strict`; jsdom e cobertura lcov em `coverage/` |
| `frontend/types/` | `plugins.d.ts` (select2 3.x, mask, DataTable/dataTable, modal/tooltip/collapse do Bootstrap 2, `window.AppRoutes` e `window.TAG`) e `jquery-dist.d.ts` |
| `frontend/test/` | `setup.js` (carrega o jQuery 1.12.4 como a página), `jquery-global.test.js` (o padrão de teste) e `entries-check.test.js` |
| `scripts/entries-check.mjs`, `scripts/lib/entries-check.mjs` | o comando e a lógica pura (a parte pura é a que tem teste) |
| `.github/workflows/frontend.yml` e `ci.yml` | o workflow do front; no `ci.yml`, o job `frontend-coverage` e o `sonar` passa a depender dele e a baixar o lcov |
| `sonar-project.properties`, `.gitignore`, `.dockerignore` | `frontend` nas fontes do Sonar, lcov, exclusão de `frontend/test` e `frontend/types`; `coverage/` ignorado |

- **Diferenças do texto do card (conferidas no código):**
  - **O Sonar não está no `sonarcloud-analysis.yml`:** ele agora é o workflow do Snyk. O Sonar vive no `sonar-project.properties` e no job `sonar` do `ci.yml`, que baixa a cobertura dos jobs de teste como artifact. Segui o mesmo padrão (job `frontend-coverage` e artifact `coverage-frontend`) e **não alterei o `sonarcloud-analysis.yml`**.
  - **`docker-build-push.yml` não existe mais** (o R1-CI-01 o substituiu pelo `ci.yml`).
  - **A catraca já tinha um workflow próprio** (`frontend-metrics.yml`, do R1-FRONT-02), mas o card manda o `frontend.yml` executá-la, então ela roda nos dois (é rápida). O `frontend-metrics.yml` fica redundante e pode ser removido num card futuro.
  - **`write_scope` ampliado** (lista no frontmatter): `ci.yml`, `sonar-project.properties`, `.gitignore`, `.dockerignore`, `vite.config.js`, `frontend/vendor/**` e `scripts/lib/`.

- **Decisões:**
  - **Preset do jQuery: `flat/deprecated-3.7`** (o plano termina no 3.7 e o preset inclui o que o 1.12 atual já tem depreciado). O preset marca quase tudo como aviso; normalizei para **erro**, mantendo as opções de cada regra (sem isso o `no-class` passava a barrar todo `.addClass`).
  - **`$` e `jQuery` globais** caem no `no-undef` (a lista de globais do código novo não os tem); `window.$`, `window.jQuery` e equivalentes têm regra própria. O `import $ from 'jquery'` é o único jeito.
  - **`.html(x)`, `.append(x)`, `.prepend(x)`, `.after(x)`, `.before(x)`** com argumento que não seja texto literal, template sem expressões ou o template `html` são barrados por `no-restricted-syntax` (o `no-unsanitized` não enxerga o jQuery, como o card previa). **Efeito colateral aceito:** `.append(elementoDom)` também é barrado; use `eslint-disable-next-line` com justificativa.
  - **O legado usa um subconjunto das regras** (`no-alert`, `?r=`, os pontos de HTML do jQuery, `no-unsanitized` e o preset depreciado), sem `no-undef`, sem a regra de `window.*` e sem JSDoc: ele depende de globais, e seriam milhares de violações sem valor.
  - **`lint` usa `--pass-on-unpruned-suppressions`:** reduzir a dívida (apagar código) não derruba o lint. As supressões que sobram saem com `npm run lint:prune`. Sem esse flag, todo PR de limpeza falharia até alguém podar.
  - **Prettier só em `frontend/`**; as configs na raiz (`vite.config.js` etc.) seguem o `.editorconfig` (4 espaços) mas não passam pelo Prettier.
  - **TypeScript 6.0.3, não a 7.0.2** (a `latest` do registro): o `typescript-estree`, dependência do `eslint-plugin-jsdoc`, só aceita até a 6.x. Rever quando ele aceitar a 7.
  - **`entries:check` ignora linhas de comentário** (o próprio `TFrontend.php` traz exemplos no docblock, que seriam falsos positivos) e menções com `()` vazio; chamadas com nome não literal viram aviso, porque não dá para conferir sem executar o PHP.
  - **Bug que achei e corrigi do card anterior:** o alias `jquery` do Vite casava por **prefixo** (`jquery/dist/jquery.js` virava um caminho inexistente). Troquei por regex exata (`/^jquery$/`) no `vite.config.js` e no Vitest.
  - O `frontend/vendor/jquery-global.js` ganhou cast e JSDoc para passar no `strict` (o tipo exportado era `JQueryStatic | undefined`).
  - **Ajustes da revisão do guardião, já aplicados:** o ignore das bibliotecas era `**/lib/**` (valia para o repositório inteiro, e por isso o `scripts/lib/entries-check.mjs` não era lintado; qualquer `frontend/**/lib` também escaparia). Agora é só `js/**/lib/**` e `app/modules/*/resources/**/lib/**`. A regra de JSDoc passou a exigir também `export const f = () => {}` (arrow e function expression). `const self = this; self.x = ...` deixou de ser barrado (o `self` saiu da regra de `window.*`). Os dois jobs novos ganharam `timeout-minutes: 15`, e o `entries:check` sai com 2 e mensagem clara quando o manifest não é um JSON válido.

- **Legado congelado:** 159 arquivos analisados, **947 violações em 117 arquivos** e nenhum erro de parse. Por regra: `no-restricted-syntax` 574 (`?r=` e HTML do jQuery), `no-jquery/no-event-shorthand` 207, `no-alert` 40, `no-ready-shorthand` 38, `no-parse-json` 21, `no-sizzle` 13, `no-is-numeric` 12 e o resto menor.

- **Estabilidade do `eslint-suppressions.json` entre máquinas** (pedido do card): gerado duas vezes no Linux, **idêntico**; gerado no Windows (Node 22.15), **idêntico byte a byte** ao do Linux.

- **Gates:**

| Verificação | Resultado |
|---|---|
| `lint`, `format:check`, `typecheck`, `test`, `build`, `entries:check` | **todos saem com 0**, no host (Windows, Node 22) e a partir de `git archive` num container Linux limpo (`npm ci`) |
| Vitest | 13 testes OK; `coverage/lcov.info` gerado (caminhos relativos no Linux) |
| Código novo com `alert`, `$` sem import, `?r=` (literal e em template), `.html(variável)`, `window.x =`, `innerHTML` com valor inseguro, `$.parseJSON`, `.size()` e função exportada sem JSDoc | **cada um falha o lint** (arquivos temporários, removidos) |
| Legado: `alert(` novo num arquivo existente e um arquivo legado novo | **falham** (só a linha nova é apontada; as antigas seguem congeladas) |
| `entries:check` | estado real: 0 chamadas, saída 0; view de teste com entrada inexistente e com tipo trocado: **saída 1**, com arquivo e linha; sem manifest: **saída 2** |
| `actionlint` em `frontend.yml` e `ci.yml` | sem erro |
| `docker build --target frontend` | 20 s, 209 pacotes em 9 s; `node_modules` (184 MB) fica só no estágio, a imagem final continua recebendo só `build/` |
| Workflows rodando no GitHub e a leitura da cobertura pelo Sonar | **ainda não**: a primeira execução é a deste PR |

- **Pendências e riscos:**
  - **Sonar:** o lcov só se confirma no primeiro CI. Adicionei `frontend` às fontes do Sonar e excluí `frontend/test` e `frontend/types`; se o quality gate reclamar de algo novo, o ajuste é no `sonar-project.properties`.
  - **As regras do código novo foram provadas só com arquivos temporários**, porque `frontend/pages` ainda não existe. Elas passam a valer de verdade a partir do R3.
  - **Falsos positivos da regra de HTML do jQuery** (além do `.append(elementoDom)` já citado): `FormData.append(chave, valor)` e `URLSearchParams.append(k, v)` com variável também são barrados, porque o seletor casa qualquer `.append/.prepend/.after/.before/.html(x)`. Use `eslint-disable-next-line` com justificativa.
  - **Sinks de HTML do jQuery que a regra NÃO cobre** (o card pede só os cinco métodos): `$('<div>' + x + '</div>')` (construtor com HTML em texto), `.appendTo`, `.prependTo`, `.insertAfter`, `.insertBefore`, `.replaceWith`, `.wrap*`, `$.parseHTML` e o acesso computado `$x['html'](v)`. O mais comum de XSS é o construtor com concatenação. Fica para um card de acompanhamento.
  - **Brecha de política nas supressões (decisão humana):** com `--pass-on-unpruned-suppressions`, apagar violações não reduz o orçamento de um arquivo; um PR posterior pode reintroduzir o mesmo número de violações no mesmo arquivo e regra sem falhar. E um `npx eslint --suppress-all` num PR "perdoa" qualquer violação; hoje a proteção é só a revisão humana do diff do `eslint-suppressions.json`. Mitigações possíveis: um passo no CI que compare as contagens do arquivo com as da base (e falhe se subirem ou se aparecer chave `frontend/`), ou um `CODEOWNERS` para esse arquivo.
  - **Cobertura no Sonar:** o `include: frontend/**/*.js` conta arquivos sem teste (`entries/app.js` e `legacy-bridge/index.js`) como 0%; se o quality gate de cobertura em código novo reclamar, o ajuste é excluí-los no `sonar-project.properties`. O `sonar` agora depende do job `frontend-coverage`: se o Vitest falhar, a análise do Sonar é pulada (igual a `unit` e `integration`).
  - **Tornar o `frontend.yml` obrigatório na proteção de branch** (fora do escopo, decisão do time) e remover o `frontend-metrics.yml` redundante.
  - **O legado só melhora se alguém podar:** o lint passa com supressões que sobram; `npm run lint:prune` as remove. A catraca de métricas (`frontend-metrics`) segue sendo a que trava ganhos por módulo.
  - **`npm warn deprecated jquery@1.12.4`** aparece no `npm ci`: é esperado (versão do plano, só para teste).
  - **O bind mount do Windows dá `EIO` em um arquivo do legado** (`app/modules/school/resources/js/form/_initialization.js`) quando o Node roda em container com bind mount; não acontece no host nem no Linux limpo. Em dúvida, rode o `npm run lint` no host.
  - **O `docker build` passou a instalar 209 pacotes** (ferramentas de lint e teste incluídas) para compilar duas dependências; custa cerca de 10 s. Dá para enxugar movendo `vite` e `sass-embedded` para `dependencies` e usando `npm ci --omit=dev`, mas foge da convenção; deixei como está.
  - O `frontend-metrics.yml` ficou redundante com o passo da catraca do `frontend.yml`.
- **Riscos:** médio-baixo. Nada em `app/`, `themes/` ou `js/` mudou; o risco está nos workflows novos (barram PRs) e no Sonar. Rollback: reverter o commit.
