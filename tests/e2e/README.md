# Suíte E2E (Playwright)

Rede de segurança visual e de erros de JS das ~25 páginas principais do TAG (card R1-FRONT-01). É a proteção das limpezas de front (R1-FRONT-03 a 05) e, depois, do bloqueio de acesso e do CSRF (R2 e R3).

Isolada do `package.json` da raiz: `npm` aqui dentro, nada na raiz.

## Dois projetos

| Projeto | O que faz |
|---|---|
| `smoke` | Abre a página e falha em HTTP ≥ 400, em `pageerror` ou em `console.error`. Terceiros (Google Tag, Sentry/Raven, Hotjar, fontes) são bloqueados para ficar offline e determinístico. |
| `visual` | `toHaveScreenshot` da página inteira, com máscara em gráficos, datas e contadores. |

Cada página é definida em `specs/<módulo>.spec.ts` (uma linha por página) e vira um teste em cada projeto. O ano letivo é fixo (`TAG_TEST_YEAR`, padrão 2026) e o fuso é `America/Sao_Paulo`.

## Variáveis de ambiente

| Variável | Para quê |
|---|---|
| `TAG_BASE_URL` | URL da aplicação (padrão `http://localhost`) |
| `TAG_TEST_USER` | usuário de teste, por exemplo `teste_superuser` |
| `TAG_TEST_PASSWORD` | senha do usuário de teste. **Nunca fica no repositório.** |
| `TAG_TEST_ADMIN_USER` | usuário com perfil admin, que enxerga os menus do `fullmenu` (padrão `teste_admin`, **com a mesma senha**; o `yiic seedtestusers` cria os dois) |
| `TAG_TEST_YEAR` | ano letivo (padrão `2026`) |

Sem `TAG_TEST_USER` e `TAG_TEST_PASSWORD` a suíte falha logo no `global-setup` com uma mensagem clara.

## Rodar localmente

Siga `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação do plano antes de rodar contra um ambiente que não seja descartável.

> **AVISO: não rode `scripts/e2e-seed.sh` sozinho na sua máquina.** Sem `DB_CONTAINER` e `APP_CONTAINER` ele aponta para o container `mysql` e para o banco `demo.tag.ong.br`, que é o seu banco de **desenvolvimento** (o `instance.php` mapeia `localhost` para ele). Com `--recreate`, esses dados são apagados. Use sempre o `scripts/e2e-stack.sh`, que semeia uma stack descartável. (O CI usa o `e2e-seed.sh` direto porque a stack dele já é descartável.)

Use o `scripts/e2e-stack.sh` (Linux, macOS e Git Bash no Windows). Ele sobe uma stack paralela à de desenvolvimento (projeto `tag-e2e`: `tag-e2e-mysql` em `tmpfs` e `tag-e2e-app`, sem portas publicadas, com o alias de rede `demo`) e só mexe em containers, volumes e rede cujo nome começa com `tag-e2e`:

```bash
scripts/e2e-stack.sh up                       # sobe, composer install, build do front, espera MySQL e app
scripts/e2e-stack.sh seed                     # senha descartável em tests/e2e/.stack/password (ignorada pelo git)
scripts/e2e-stack.sh test --project=smoke     # Playwright na imagem oficial; aceita -g, --update-snapshots, etc.
scripts/e2e-stack.sh sync                     # recopia o código para a stack (depois de editar PHP, sem recriar)
scripts/e2e-stack.sh status
scripts/e2e-stack.sh down                     # remove containers, volumes e rede tag-e2e*
```

- Pré-requisito: a imagem `brtag-tag` (a do `docker-compose.yml` de desenvolvimento) já construída.
- Para testar outro checkout ou worktree, aponte `TAG_E2E_CODE_DIR=<diretório>`.
- O código e os specs **não são montados por bind mount**: o script os copia (`tar` no host → `docker cp`) para os volumes `tag-e2e-code` e `tag-e2e-pw-work`. No Docker Desktop do Windows o bind mount devolve EIO intermitente (`os error 5`, `npm ci`, Vite, php-fpm). A cópia só sobrepõe, não apaga: arquivo removido no checkout continua na stack até o `down`/`up`.
- O `up` só grava o marcador `tests/e2e/.stack/up-ok` quando termina inteiro; `seed` e `test` recusam rodar sem ele. O `composer install` tem 3 tentativas, timeout de 30 min e cache no volume `tag-e2e-composer-cache`.
- `seed --recreate` apaga e recria só o banco da stack descartável. Se `DB_CONTAINER`/`APP_CONTAINER` vierem de fora com outro valor, o script recusa e sai com erro.
- Os snapshots-base são gerados e comparados na imagem oficial do Playwright (versão do `@playwright/test` do `package.json`), para não variarem por máquina. O `test` já usa essa imagem, na rede da stack, com `TAG_BASE_URL=http://demo`. Não existe `--network host` no Docker Desktop do Windows.
- Fora do Docker (só `--list` e `typecheck`): `npm ci && npx playwright test --list && npm run typecheck`.

Armadilhas que o script já cobre (explicação, para quando algo falhar): o `instance.php` usa o primeiro rótulo do host como tenant, daí o alias `demo`; o `vendor` da imagem pode ser mais velho que o `composer.lock` (`Alias "Tag.Shared..." é inválido`), daí o `composer install` no `up`; o `build/` do Vite é ignorado pelo git e some ou envelhece em worktree (`ViteManifestException`, HTTP 500), daí o `npm run build` no `up`; em worktree o `.git` é um arquivo, daí o compose não montar `/app/.git`.

## Seed (`seed/`)

`scripts/e2e-seed.sh` monta o tenant `demo.tag.ong.br` a partir de arquivos versionados, sem nenhum dado real:

- `schema.sql`: DDL das tabelas, views e triggers, sem dados.
- `reference.sql.gz`: dados públicos de referência (tabelas `edcenso_*` do Censo, RBAC `auth_item*` e `feature_flags`).
- `fixtures.sql`: dados **fictícios e determinísticos**, gerados por `generate-fixtures.mjs` (Faker pt_BR com semente fixa, ids em `ids.json`). Para mudar, edite o gerador e rode `npm run seed:generate`; o resultado deve ser commitado. O seed inclui calendário escolar, o quadro de horário de março de 2026 da turma 9001 (16 aulas) e o vínculo do professor ao `teste_instructor` (feito pelo `e2e-seed.sh` depois do `seedtestusers`), para os fluxos do diário de classe.
- Usuários `teste_*`: criados por `yiic seedtestusers`, com a senha de `TAG_TEST_PASSWORD`.

Nunca versione dado real de aluno, professor ou responsável.

## Snapshots-base

Ficam em `specs/__snapshots__/` e **só mudam por decisão de uma pessoa**: `npm run update-snapshots` (na imagem oficial) e revisão do diff de imagens no PR. Rodar duas vezes seguidas sem `--update-snapshots` deve dar diferença zero.

## Ruído conhecido (allowlist) e defeitos conhecidos

- `support/noise-allowlist.ts` é o **único** lugar onde um erro de JS pode ser ignorado. Cada entrada traz o motivo, o card que a remove e, se possível, a página. Não ponha um erro novo ali só para o teste passar.
- `knownIssue` em uma página (por exemplo `resultsmanagement-index`) marca um defeito conhecido: o smoke vira "falha esperada" (se a página for corrigida, o teste passa a falhar e a marca deve ser removida) e o visual é pulado.

## CI

`.github/workflows/e2e.yml` sobe `tag` e `mysql` do `docker-compose.yml`, semeia com uma senha gerada na execução, roda a suíte na imagem oficial e publica o relatório e os traces como artefato. Roda em PRs que mexam em `themes/**`, `css/**`, `js/**`, `sass/**`, `app/modules/**/views/**` ou nesta pasta.
