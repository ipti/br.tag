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

1. Suba a stack e semeie um banco **novo** (o script se recusa a apagar um banco que já tenha tabelas, a menos que você passe `--recreate`):
   ```bash
   docker compose up -d tag mysql
   TAG_TEST_PASSWORD='<senha de dev>' scripts/e2e-seed.sh
   ```
2. Rode o Playwright **na imagem oficial** (os snapshots-base são gerados e comparados nela, para não variarem por máquina). A versão da imagem é a do `@playwright/test` do `package.json`:
   ```bash
   docker run --rm --ipc=host --network host \
     -e TAG_BASE_URL=http://localhost -e TAG_TEST_USER=teste_superuser -e TAG_TEST_PASSWORD \
     -v "$PWD/tests/e2e:/work" -w /work mcr.microsoft.com/playwright:v1.65.1-noble \
     sh -c "npm ci && npx playwright test"
   ```
3. Fora do Docker (só `--list` e `typecheck`): `npm ci && npx playwright test --list && npm run typecheck`.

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
