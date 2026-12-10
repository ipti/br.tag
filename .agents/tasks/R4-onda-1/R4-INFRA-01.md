---
id: R4-INFRA-01
title: "Criar a stack E2E descartável reproduzível (docker-compose.e2e.yml e scripts/e2e-stack.sh)"
release: R4
module: plataforma
type: fundacao
skill: tag-e2e-testing
agents: [tag-qa, tag-e2e-env, tag-plan-guardian]
status: concluido
depends_on: [R1-TEST-02, R4-CLASSDIARY-05]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.6 (rede de proteção) e .agents/rules/e2e-testing.md"
write_scope:
  - docker-compose.e2e.yml
  - scripts/e2e-stack.sh
  - tests/e2e/README.md
  - .agents/agents/tag-e2e-env.md
  - .agents/skills/tag-e2e-testing/SKILL.md
  - .claude/skills/tag-e2e-testing/SKILL.md
  - .gitignore
read_only:
  - docker-compose.yml
  - scripts/e2e-seed.sh
  - .github/workflows/e2e.yml
  - tests/e2e/seed/**
  - tests/e2e/specs/**
  - tests/e2e/support/**
  - instance.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - docker-compose.yml
  - scripts/e2e-seed.sh
acceptance:
  - "bash -n scripts/e2e-stack.sh e shellcheck scripts/e2e-stack.sh (quando disponível): sem erro"
  - "docker compose -f docker-compose.e2e.yml config: válido, sem porta publicada e sem nenhum container_name que não comece com tag-e2e"
  - "scripts/e2e-stack.sh up && scripts/e2e-stack.sh seed && scripts/e2e-stack.sh test --project=smoke: a stack sobe do zero, o seed termina sem erro e o smoke passa, com a stack de desenvolvimento (tag-app, mysql) rodando ao mesmo tempo e intacta"
  - "scripts/e2e-stack.sh down: remove só os containers, a rede e os volumes tag-e2e; docker ps depois mostra só os containers de desenvolvimento"
  - "php scripts/check-task-scope --branch=task/R4-INFRA-01 --base=origin/docs/plano-modernizacao"
---

# R4-INFRA-01: Criar a stack E2E descartável reproduzível

## Contexto
Rodar o E2E do TAG num ambiente que não seja o do CI exige montar uma stack paralela à de desenvolvimento, e hoje isso é feito à mão. Na execução do R4-CLASSDIARY-05 isso consumiu mais tempo do que o próprio card, e cada passo escondia uma armadilha:

- O `scripts/e2e-seed.sh` aponta por padrão para o container `mysql` e para o banco `demo.tag.ong.br`, que é o banco de **desenvolvimento** da pessoa (o `instance.php` mapeia `localhost` para ele). Sem `DB_CONTAINER` e `APP_CONTAINER` explícitos, um `--recreate` apaga os dados de desenvolvimento. O README do E2E só diz para "subir a stack", sem avisar disso.
- O `docker-compose.yml` fixa `container_name` e publica as portas 80 e 3306, então uma segunda stack não sobe ao lado da de desenvolvimento.
- O `instance.php` usa o **primeiro rótulo** de `HTTP_HOST` como nome do tenant. `localhost:8081` ou o nome do container resultam num banco inexistente (`localhost:8081.tag.ong.br`). Dentro da rede Docker a app precisa ser alcançada por um host `demo`.
- O volume anônimo `/app/vendor` nasce da imagem `brtag-tag`, que pode ser mais velha que o `composer.lock`: sem o mapeamento PSR-4 `Tag\\`, a app responde `Alias "Tag.Shared.Infrastructure.Yii" é inválido`. Foi preciso `composer install` como root dentro do container.
- O `build/` do Vite é ignorado pelo git. Em worktree ele não existe, e uma cópia de outro checkout pode estar velha: o resultado é `ViteManifestException` e HTTP 500 em dezenas de páginas, o que parece uma regressão da mudança testada.
- Em worktree o `.git` é um arquivo; o volume `/app/.git` do compose de desenvolvimento não monta.
- No Docker Desktop do Windows o `--network host` do README não funciona.
- O `yiic seedtestusers` cria dados próprios (um professor "Teste Professor" para o `teste_instructor`), o que interfere em vínculos feitos pelo seed.

O agente `tag-e2e-env` (`.agents/agents/tag-e2e-env.md`) descreve a receita, mas ela depende de cada execução reconstruí-la. Este card a transforma em código versionado.

## Objetivo
Um comando sobe, semeia, testa e derruba uma stack E2E descartável, isolada da de desenvolvimento, e funciona igual em checkout, worktree, Linux e Windows (Git Bash).

## Passos
1. `docker-compose.e2e.yml` (projeto `tag-e2e`):
   - `tag-e2e-mysql`: `mysql:8.0`, `--sql_mode=""`, `--max_allowed_packet=536870912`, dados em `tmpfs`, sem portas publicadas;
   - `tag-e2e-app`: a imagem `brtag-tag` (a mesma do `docker-compose.yml`, `target: dev`), `HOST_DB_TAG=tag-e2e-mysql`, `ACCESS_POLICY_MODE=log`, `CSRF_MODE=log`, `YII_DEBUG=1`, sem portas publicadas;
   - o código vem do diretório indicado por `TAG_E2E_CODE_DIR` (padrão o repositório) e é **copiado para o volume `tag-e2e-code`** pelo script (`tar` → `docker cp`), sem bind mount (decisão registrada no Handoff: o bind dá EIO no Docker Desktop do Windows), com volumes anônimos para `/app/vendor`, `/app/app/vendor`, `/app/assets` e `/app/db`, **sem** `/app/.git`;
   - rede própria, com o alias `demo` no `tag-e2e-app`.
2. `scripts/e2e-stack.sh` com os subcomandos:
   - `up`: sobe a stack e faz o bootstrap: `composer install --no-interaction` como root dentro do `tag-e2e-app` e `npm ci && npm run build` num container `node:26-alpine` (com `node_modules` em volume nomeado `tag-e2e-node-modules`, para não sujar o diretório de código). Espera o MySQL aceitar conexão pelo TCP e a app devolver a tela de login;
   - `seed`: gera uma senha descartável (`tests/e2e/.stack/password`, ignorada pelo git, permissão restrita), chama o `scripts/e2e-seed.sh` **sempre** com `DB_CONTAINER=tag-e2e-mysql` e `APP_CONTAINER=tag-e2e-app` e passa `--recreate` quando a pessoa pedir;
   - `test [args do playwright]`: roda a suíte na imagem oficial `mcr.microsoft.com/playwright:v<versão do @playwright/test>-noble`, na rede da stack, com `TAG_BASE_URL=http://demo`, `TAG_TEST_USER=teste_superuser` e a senha do arquivo; repassa os argumentos (`--project=smoke`, `-g ...`, `--update-snapshots`);
   - `status`: mostra os containers `tag-e2e-*`, o commit montado e se a app responde;
   - `down`: derruba a stack, os volumes `tag-e2e-*` e a rede.
3. **Trava de segurança no script:** recusar qualquer container ou volume cujo nome não comece com `tag-e2e`, e sair com erro se a variável `DB_CONTAINER` vier de fora e não for `tag-e2e-mysql`. O script nunca deve chamar `docker rm`, `docker stop` ou `docker volume rm` sem passar por essa checagem.
4. Compatibilidade com Windows e worktree: `MSYS_NO_PATHCONV=1`, caminhos de volume convertidos com `pwd -W` quando disponível, nenhum `--network host`.
5. Atualizar `tests/e2e/README.md`: a seção "Rodar localmente" passa a usar o `scripts/e2e-stack.sh` e traz o **aviso** de que o `e2e-seed.sh` sozinho aponta para o banco de desenvolvimento.
6. Atualizar o `tag-e2e-env` e a skill `tag-e2e-testing` para apontar para o script (em vez de descrever a receita à mão) e espelhar a skill com `php scripts/sync-agent-skills`.
7. Acrescentar `tests/e2e/.stack/` ao `.gitignore`.

## Fora de escopo
- Alterar o `scripts/e2e-seed.sh` (o CI depende do comportamento atual) e o `.github/workflows/e2e.yml`. Um card futuro pode fazer o CI reaproveitar o `docker-compose.e2e.yml`.
- Adicionar scripts ao `composer.json` (arquivo com dono; o acesso é pelo `scripts/e2e-stack.sh`).
- Mudar o `docker-compose.yml` de desenvolvimento ou a imagem `brtag-tag`.
- Corrigir o autoload velho da imagem (o `composer install` do `up` contorna; reconstruir a imagem é decisão de infra).
- Escrever ou alterar specs e snapshots.

## Critérios de aceite
- [x] `docker compose -f docker-compose.e2e.yml config` é válido, sem porta publicada e com todos os nomes `tag-e2e-*`.
- [x] `up`, `seed` e `test --project=smoke` funcionam do zero num checkout limpo **e** num worktree, com a stack de desenvolvimento rodando ao mesmo tempo e sem ser alterada (mesmos containers, mesmos volumes, mesmos dados em `demo.tag.ong.br`).
- [x] `down` deixa só os containers de desenvolvimento no `docker ps` e nenhum volume `tag-e2e-*`.
- [x] A trava recusa um nome fora do padrão `tag-e2e*` (testado com `DB_CONTAINER=mysql scripts/e2e-stack.sh seed`, que deve sair com erro sem tocar em nada).
- [x] A senha descartável nunca aparece no log nem fica versionada.
- [x] README, agente e skill apontam para o script, e `php scripts/sync-agent-skills --check` passa.

## Como verificar
```bash
bash -n scripts/e2e-stack.sh
docker compose -f docker-compose.e2e.yml config | grep -E "ports|container_name"   # sem 'ports'; só nomes tag-e2e-*
docker ps --format '{{.Names}}'                                                      # anote os containers de desenvolvimento
scripts/e2e-stack.sh up
scripts/e2e-stack.sh seed
scripts/e2e-stack.sh test --project=smoke                                            # esperado: tudo verde
DB_CONTAINER=mysql scripts/e2e-stack.sh seed; echo "exit=$?"                         # esperado: erro de recusa e exit != 0
scripts/e2e-stack.sh down
docker ps --format '{{.Names}}'                                                      # esperado: igual ao de antes
php scripts/sync-agent-skills --check
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano. Aqui a URL é sempre `http://demo` dentro da rede da stack, e a credencial é a senha descartável que o próprio script gera.

## Handoff
- **Feito:** `scripts/e2e-stack.sh` (`up`, `seed [--recreate]`, `test [args]`, `sync`, `status`, `down`) e `docker-compose.e2e.yml` (projeto `tag-e2e`, sem portas, alias `demo`); docs do `tag-e2e-env`, da skill `tag-e2e-testing` e do `tests/e2e/README.md`; `tests/e2e/.stack/` no `.gitignore`.
- **Decisões:** (1) trava: só toca em nomes `tag-e2e*` e recusa `DB_CONTAINER`/`APP_CONTAINER` externos; (2) **sem bind mount**: código e specs vão por `tar` no host → `docker cp` para os volumes `tag-e2e-code` e `tag-e2e-pw-work`, porque no Docker Desktop do Windows o bind mount deu EIO intermitente (`os error 5`) em `npm ci`, Vite, php-fpm e Playwright; (3) marcador `up-ok`: `seed` e `test` recusam se o `up` não terminou; (4) `composer install` com 3 tentativas, timeout de 30 min e cache no volume `tag-e2e-composer-cache`; (5) `mkdir tests/providers` no container, pois o sync não envia `tests/` e o `composer.json` faz classmap dela.
- **Gates (do zero, com a stack de dev rodando):** `bash -n` OK; `docker compose -f docker-compose.e2e.yml config` OK, sem `ports`; `up` exit 0 e app 200; `seed` exit 0; `test --project=smoke` → **150 passed**, 0 EIO; `status` OK; `DB_CONTAINER=mysql ... seed` → exit 1 (recusado); `down` → 0 containers, volumes e redes `tag-e2e*`; containers de dev (`tag-app`, `mysql`, `mysql-test`, `brtag-adminer-1`) com os mesmos IDs de antes. `php scripts/sync-agent-skills --check` OK.
- **Não verificado:** `shellcheck` (não instalado) e `scripts/check-task-scope` (worktree sem `vendor/`; escopo conferido por diff e pelo validador de cards).
- **Pendências:** o `sync` só sobrepõe (arquivo apagado no checkout permanece até `down`/`up`). Fora do escopo: `scripts/e2e-seed.sh` segue apontando para o banco de dev se rodado sozinho (aviso no README).
- **Riscos:** o `up` baixa dependências do GitHub e pode falhar por rede lenta (retentativas e cache mitigam). `status` mostra a revisão do código como "desconhecido" em worktree.
