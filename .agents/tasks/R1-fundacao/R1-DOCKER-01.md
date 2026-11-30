---
id: R1-DOCKER-01
title: "Dockerfile multi-stage (dev e prod) e remoção do use do PHPUnit na view studentimc"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: []
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, bloco Docker multi-stage)"
write_scope:
  - Dockerfile
  - docker-compose.yml
  - .dockerignore
  - docker/php/conf.d/**
  - app/modules/student/views/studentimc/studentIndex.php
read_only:
  - composer.json
  - composer.lock
  - .github/workflows/docker-build-push.yml
  - docker/php/conf.d/xdebug.ini
forbidden:
  - composer.json
  - app/config/**
  - themes/**
  - .github/**
acceptance:
  - "docker compose build tag   (alvo dev)"
  - "docker build --target prod -t tag-prod-check .   (sem vendor/bin/phpunit, sem tests/, docker/ e scripts/)"
  - "docker run --rm tag-prod-check sh -c 'test ! -d /app/tests && test ! -d /app/scripts && test ! -f /app/vendor/bin/phpunit && echo ok'"
  - "git grep -n 'PHPUnit' -- app/modules/student/views   (sem resultados)"
  - "Smoke: login, home, tela do IMC (studentimc) e um comando yiic funcionam nos dois alvos"
---

# R1-DOCKER-01: Dockerfile multi-stage (dev e prod) e remoção do use do PHPUnit na view studentimc

## Contexto
**Card com revisão humana obrigatória** (mexe em Docker). Hoje há um único estágio.

Fatos:
- `Dockerfile` (L1) usa `FROM ipti/yii2:8.3-fpm`, copia o repositório inteiro (`COPY . /app`), copia o Composer de `composer:latest` (sem versão fixa) e roda `composer install --no-interaction`, **que instala também as dependências de desenvolvimento** (phpunit, codeception, phpstan, rector, phpmd). Não há pcov nem xdebug no `Dockerfile`; o `docker/php/conf.d/xdebug.ini` só é usado se a linha comentada do compose for habilitada (`docker-compose.yml` ≈L27) e o compose tem `PHP_ENABLE_XDEBUG: 0`. **Confirmar** se a imagem base já traz xdebug e se tem `install-php-extensions` ou ferramentas de build para o pcov.
- `docker-compose.yml`: o serviço `tag` usa `build: .` (≈L3), monta `.:/app` e mascara `/app/vendor`, `/app/app/vendor`, `/app/assets`, `/app/db` e `/app/.git` com volumes anônimos. Por isso, depois de mudar dependências, o volume de `vendor` precisa ser recriado (`docker compose up -d --build -V`).
- O CI (`.github/workflows/docker-build-push.yml`, L40) faz `docker build` sem `--target`, então hoje publica o estágio único. **O último estágio do novo Dockerfile precisa ser o `prod`**, para esse comando continuar publicando a imagem de produção.
- O `Dockerfile` ajusta o nginx com `sed` (root `/app/web` → `/app`) e dá permissão a `app/runtime`, `assets`, `app/export` e `app/import`; o `docker-run.sh` vem da imagem base. Esses passos valem para os dois alvos.
- Em produção as ferramentas de desenvolvimento não são usadas: `yiic`, `sqlmigration` e `migrate.sh` dependem do Yii, não de pacotes dev. `require` (produção) já inclui `fakerphp/faker`, `scssphp`, `jms/serializer`, `guzzle`, `sentry`; **confirmar** com um `composer install --no-dev` que nenhum código de produção usa pacote de `require-dev`.
- `app/modules/student/views/studentimc/studentIndex.php` (L3) tem `use PHPUnit\Extensions\Selenium2TestCase\ElementCommand\Value;`. O `Value` não é usado em nenhum outro ponto do arquivo (só a linha do `use`). O pacote `phpunit-selenium` sai no R1-BASE-02.

## Objetivo
O Dockerfile gera `dev` (com pcov, xdebug e dependências de desenvolvimento) e `prod` (`composer install --no-dev -o`, sem `tests/`, `docker/` e `scripts/`), com o compose usando o alvo `dev`.

## Passos
1. Reestruture o `Dockerfile` em estágios: `base` (imagem, nginx, php.ini, diretórios e permissões), `dev` (a partir de `base`: `composer install`, pcov e xdebug desligado por padrão) e `prod` (a partir de `base`: `composer install --no-dev -o --no-interaction` e `rm -rf` de `tests`, `docker` e `scripts`). `prod` é o **último** estágio.
2. Fixe a imagem do Composer (`composer:2` ou digest) em vez de `latest`; registre a versão escolhida.
3. `docker-compose.yml`: `build: { context: ., target: dev }` no serviço `tag`. Não mude portas, volumes nem variáveis.
4. Se for preciso, `.dockerignore` ganha entradas (por exemplo `.git`, `node_modules`, `docker/mysql`) sem excluir nada que o `prod` use (`app/migrations` precisa ir para a imagem).
5. Remova a linha 3 de `studentIndex.php` (e a linha em branco que sobrar), sem tocar no resto do arquivo.
6. Construa os dois alvos, suba o `dev` com o compose e confirme os critérios abaixo.

## Fora de escopo
- Estágio Node e nginx versionado (F1 e R0-INFRA).
- Subir para PHP 8.4, trocar a imagem base ou mudar o `docker-run.sh`.
- Alterar `composer.json` ou `composer.lock` (R1-BASE-02 e R1-TEST-01).
- Alterar o workflow de build (R1-CI-01).

## Critérios de aceite
- [x] `docker compose build tag` constrói o alvo `dev` e o `docker build .` (sem `--target`) constrói o `prod`.
- [x] O `prod` não tem `vendor/bin/phpunit`, `tests/`, `docker/` nem `scripts/`, e mantém `app/migrations`.
- [x] O `dev` tem pcov (`php -m | grep pcov`) e xdebug instalado mas desligado por padrão.
- [x] `studentIndex.php` não referencia mais `PHPUnit`.
- [x] **O comportamento não muda:** com o compose (alvo `dev`), login, home e a tela do IMC funcionam (verificados via smoke HTTP autenticado; E2E de navegador não executado); no `prod`, `yiic help` e a página de login respondem.

## Como verificar
```bash
docker compose build tag
docker compose up -d --build -V      # recria o volume de vendor
docker exec tag-app php -m | grep -i -E "pcov|xdebug"
docker build --target prod -t tag-prod-check .
docker run --rm --entrypoint /bin/sh tag-prod-check -c 'test ! -d /app/tests && test ! -d /app/scripts && test ! -d /app/docker && test ! -f /app/vendor/bin/phpunit && test -d /app/app/migrations && echo ok'
docker run --rm --entrypoint /usr/local/bin/php tag-prod-check /app/app/yiic help
git grep -n "PHPUnit" -- app/modules/student/views   # esperado: sem resultados
```
Smoke no navegador (seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes): login, home e `?r=student/studentimc/studentIndex`. O `prod` não sobe sozinho sem banco: valide só `yiic help` e, se houver MySQL, `?r=site/login`.

## Handoff
### Feito
- Reestruturado `Dockerfile` em 3 estágios (`base`, `dev` e `prod`, com `prod` como último estágio para manter compatibilidade com `docker build .` sem `--target` em `.github/workflows/docker-build-push.yml`):
  - `base`: `FROM ipti/yii2:8.3-fpm`, `composer:2` (`2.10.1` no build atual, substituindo `composer:latest`), nginx versionado (`docker/nginx/default.conf`), `memory_limit=512M`, `COPY . /app`, `mkdir -p` + `chown www-data` em `/app/app/runtime`, `/app/assets`, `/app/app/export`, `/app/app/import` e `docker-run.sh`.
  - `dev`: copia `docker/php/conf.d/xdebug-dev-off.ini` para `/usr/local/etc/php/conf.d/xdebug.ini` (desligando o Xdebug 3.3.2 herdado da imagem base por padrão antes de instalar extensões), instala `pcov` (`1.0.12`) via `install-php-extensions pcov` e roda `composer install --no-interaction` (com `require-dev`).
  - `prod`: remove `/usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini` e `/usr/local/etc/php/conf.d/xdebug.ini` (sem Xdebug em produção), roda `composer install --no-dev --optimize-autoloader --no-interaction && composer clear-cache`, e remove `/app/tests`, `/app/docker`, `/app/scripts` e `/usr/local/bin/composer` mantendo `/app/app/migrations`.
- Atualizado `docker-compose.yml` (`services.tag.build: { context: ., target: dev }`) sem alterar portas, volumes ou variáveis.
- Atualizado `.dockerignore` adicionando `/docker/mysql`, `/docker/bytebase-data`, `/node_modules`, `/.codegraph/` e `/dump.sql` (preservando `docker/nginx/`, `docker/php/` e `app/migrations/`).
- Criado `docker/php/conf.d/xdebug-dev-off.ini` (`xdebug.mode="off"`, `xdebug.start_with_request=trigger`), preservando intacto o arquivo `read_only` `docker/php/conf.d/xdebug.ini`.
- Removido `use PHPUnit\Extensions\Selenium2TestCase\ElementCommand\Value;` (não utilizado) de `app/modules/student/views/studentimc/studentIndex.php`.

### Decisões
- **Composer fixado em `composer:2` (`2.10.1`):** evita quebras de major version mantendo atualizações de segurança da linha 2.x.
- **Desativação do Xdebug herdado da imagem base:** constatou-se que `ipti/yii2:8.3-fpm` (Alpine 3.20) já traz `xdebug 3.3.2` carregado com `xdebug.mode=develop,coverage,debug,profile` e `xdebug.start_with_request=yes` (enquanto `base.ini` tinha apenas o obsoleto `xdebug.default_enable=off` do Xdebug 2). Em `dev`, sobrescrevemos `/usr/local/etc/php/conf.d/xdebug.ini` com `xdebug-dev-off.ini` (`xdebug.mode="off"`, ativável por `XDEBUG_MODE=debug` ou descomentando o volume de `xdebug.ini` no compose). Em `prod`, os arquivos `.ini` do Xdebug são removidos para evitar overhead e exposição em produção.
- **Pacotes `require-dev` no código de produção:** varredura `git grep` em `app/` e `themes/` encontrou apenas `app/modules/student/views/studentimc/studentIndex.php` (removido) e o teste legado `app/modules/sedsp/usecases/tests/GetEscolasFromSEDUseCaseTest.php` (fora do caminho de produção).
- **Entrypoint da imagem base:** `ipti/yii2:8.3-fpm` define `ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]`, que ignora argumentos e inicia `forego` (nginx + php-fpm + cron). Como trocar a imagem base / entrypoint está fora de escopo, comandos pontuais `docker run --rm` sobre a imagem precisam passar `--entrypoint /bin/sh` ou `--entrypoint /usr/local/bin/php`.

### Gates
| Comando / Verificação | Resultado |
|---|---|
| `docker compose build tag` (alvo `dev`, `852 MB`) | PASS (`exit 0`) |
| `docker compose up -d --no-deps -V tag` | PASS (`tag-app` recriado com novo volume `vendor`) |
| `docker exec tag-app php -m \| grep -i -E "pcov\|xdebug"` | PASS (`pcov` 1.0.12 + `xdebug` 3.3.2) |
| `php --ri xdebug` padrão vs `-e XDEBUG_MODE=debug` | PASS (`xdebug.mode => off`, todas features desativadas; com `XDEBUG_MODE=debug`, `Step Debugger => enabled`) |
| `docker exec tag-app test -f /app/vendor/bin/phpunit` | PASS (`DEV_PHPUNIT=ok`) |
| `docker build --target prod -t tag-prod-check .` (`786 MB`, vs `904 MB` anterior) | PASS (`exit 0`) |
| `docker build -t tag-prod-default-check .` (build padrão sem `--target`) | PASS (`DEFAULT_IS_PROD=ok`) |
| Verificação estrutural `prod` (`!tests`, `!scripts`, `!docker`, `!vendor/bin/phpunit`, `!composer`, `app/migrations` presente) | PASS (`PROD_STRUCTURE=ok`) |
| `docker run --rm --entrypoint /usr/local/bin/php tag-prod-check -m` (sem `pcov`/`xdebug`) | PASS (`PROD_NO_DEV_EXT=ok`) |
| `docker run --rm --entrypoint /usr/local/bin/php tag-prod-check /app/app/yiic help` | PASS |
| Smoke HTTP `prod` contra `mysql` (`GET /?r=site/login`) | PASS (`HTTP 200`, `7385 B`, sem erros PHP) |
| Smoke HTTP autenticado `dev` (`site/login`, `site/index`, `student/studentimc/studentIndex`) | PASS (`login 302 -> /`, `home 200 31619 B`, `studentIndex 200 110880 B` com `<h1>Alunos</h1>`, `0` erros PHP, usuário temporário removido) |
| `php -l` + `php-cs-fixer --dry-run` em `studentIndex.php` | PASS (`0` erros, `0` diffs) |
| `git grep -n 'PHPUnit' -- app/modules/student/views` | PASS (sem resultados) |
| Smoke E2E interativo em navegador (`.agents/rules/e2e-testing.md`) | NÃO VERIFICADO (aguarda URL/credenciais/aprovação se desejado) |
| Revisão cruzada do Guardião (`tag-plan-guardian`) em outro provedor | PENDENTE (verificação local de `write_scope`, `forbidden` e critérios: APROVADO) |

### Pendências e issues sugeridas
- O `entrypoint.sh` da imagem base `ipti/yii2:8.3-fpm` ignora argumentos passados em `docker run <img\> <cmd\>` (inicia sempre `forego`), exigindo `--entrypoint` para comandos ad-hoc (`yiic`, checagens em CI). Vale avaliar ajuste na imagem base `ipti/yii2` ou documentar no `R1-CI-01`.
- `app/modules/sedsp/usecases/tests/GetEscolasFromSEDUseCaseTest.php` importa `PHPUnit\Framework\TestCase` dentro de `app/modules/` (não é carregado em produção, mas vale mover para `tests/` no `R1-TEST-01`).

### Riscos
- **Revisão humana obrigatória** (altera `Dockerfile`, `docker-compose.yml` e `.dockerignore`).
- Após o merge, desenvolvedores precisam rodar `docker compose up -d --build -V tag` uma vez para recriar o volume anônimo `/app/vendor` com a nova imagem `dev`.
- **Rollback:** reverter o commit da branch `task/R1-DOCKER-01` e reconstruir com `docker compose up -d --build -V tag`.
