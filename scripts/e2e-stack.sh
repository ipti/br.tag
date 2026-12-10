#!/usr/bin/env bash
# Stack E2E descartavel do TAG (R4-INFRA-01): sobe, semeia, testa e derruba uma stack paralela a de
# desenvolvimento, sem tocar nela. Funciona em checkout, worktree, Linux e Windows (Git Bash).
#
# Uso: scripts/e2e-stack.sh <up|seed|test|status|down> [argumentos]   (--help para o detalhe)
#
# TRAVA DE SEGURANCA: o script so mexe em container, volume e rede cujo nome comeca com "tag-e2e" e se
# recusa a rodar se DB_CONTAINER ou APP_CONTAINER vierem de fora com outro valor. Os containers de
# desenvolvimento (tag-app, mysql, mysql-test, adminer) nunca sao alvo. Nao ha docker rm/stop/volume rm
# fora das funcoes que passam por guard_name.
set -euo pipefail
# Git Bash no Windows converte caminhos como /app/...; desliga a conversao para docker exec/run.
export MSYS_NO_PATHCONV=1

PROJECT="tag-e2e"
DB_C="tag-e2e-mysql"
APP_C="tag-e2e-app"
NET="tag-e2e-net"
NODE_VOL="tag-e2e-node-modules"
PW_NM_VOL="tag-e2e-pw-node-modules"
PW_RES_VOL="tag-e2e-pw-results"
PW_REP_VOL="tag-e2e-pw-report"
PW_AUTH_VOL="tag-e2e-pw-auth"
PW_C="tag-e2e-playwright"
CODE_VOL="tag-e2e-code"
PW_WORK_VOL="tag-e2e-pw-work"
SYNC_C="tag-e2e-sync"
PW_IMAGE_BASE="mcr.microsoft.com/playwright"
APP_IMAGE="brtag-tag"
NODE_IMAGE="node:26-alpine"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"

die() { echo "e2e-stack: $*" >&2; exit 1; }
log() { echo "==> $*"; }

# Caminho nativo (C:/...) quando o shell e o Git Bash; no Linux, o proprio caminho.
native_path() {
  local d
  d="$(cd "$1" && pwd -W 2>/dev/null)" || d="$(cd "$1" && pwd)"
  printf '%s' "$d"
}

# ---------------------------------------------------------------------------------------------
# Trava de seguranca
# ---------------------------------------------------------------------------------------------
guard_name() {
  case "${1:-}" in
    tag-e2e*) return 0 ;;
    *) die "TRAVA: recuso mexer em '${1:-}' (so containers, volumes e redes tag-e2e*)." ;;
  esac
}

guard_env() {
  if [ -n "${DB_CONTAINER:-}" ] && [ "$DB_CONTAINER" != "$DB_C" ]; then
    die "TRAVA: DB_CONTAINER='${DB_CONTAINER}' recusado; so '${DB_C}' e aceito (este script nunca toca no banco de desenvolvimento)."
  fi
  if [ -n "${APP_CONTAINER:-}" ] && [ "$APP_CONTAINER" != "$APP_C" ]; then
    die "TRAVA: APP_CONTAINER='${APP_CONTAINER}' recusado; so '${APP_C}' e aceito."
  fi
  guard_name "$PROJECT"; guard_name "$DB_C"; guard_name "$APP_C"; guard_name "$NET"; guard_name "$NODE_VOL"; guard_name "$PW_NM_VOL"; guard_name "$PW_RES_VOL"; guard_name "$PW_C"; guard_name "$CODE_VOL"; guard_name "$PW_WORK_VOL"; guard_name "$SYNC_C"
}

# ---------------------------------------------------------------------------------------------
# Caminhos
# ---------------------------------------------------------------------------------------------
CODE_DIR_RAW="${TAG_E2E_CODE_DIR:-$ROOT_DIR}"
[ -d "$CODE_DIR_RAW" ] || die "TAG_E2E_CODE_DIR='${CODE_DIR_RAW}' nao e um diretorio."
CODE_DIR="$(cd "$CODE_DIR_RAW" && pwd)"
CODE_NATIVE="$(native_path "$CODE_DIR")"
COMPOSE_NATIVE="$(native_path "$ROOT_DIR")/docker-compose.e2e.yml"
STACK_DIR="$ROOT_DIR/tests/e2e/.stack"
PW_FILE="$STACK_DIR/password"
UP_OK="$STACK_DIR/up-ok"   # marcador: so existe depois que o up terminou todo o bootstrap

dc() { guard_name "$PROJECT"; TAG_E2E_CODE_DIR="$CODE_NATIVE" docker compose -p "$PROJECT" -f "$COMPOSE_NATIVE" "$@"; }

usage() {
  cat <<'EOF'
Stack E2E descartavel do TAG (projeto tag-e2e, paralela a de desenvolvimento).

Uso: scripts/e2e-stack.sh <comando> [argumentos]

Comandos:
  up               Copia o codigo para o volume tag-e2e-code, sobe tag-e2e-mysql (tmpfs) e tag-e2e-app, roda
                   composer install (root, no container) e npm ci && npm run build (node:26-alpine, sobre o
                   volume do codigo; node_modules no volume tag-e2e-node-modules) e espera o MySQL (TCP) e a
                   app responderem.
  sync             Recopia o codigo do host para o volume tag-e2e-code (depois de editar o worktree).
  seed [--recreate]
                   Gera a senha descartavel (tests/e2e/.stack/password, nunca impressa) e chama
                   scripts/e2e-seed.sh sempre com DB_CONTAINER=tag-e2e-mysql e APP_CONTAINER=tag-e2e-app.
  test [args]      Envia tests/e2e para um volume e roda o Playwright na imagem oficial (versao do
                   @playwright/test), na rede da stack, em http://demo, como teste_superuser. Os argumentos vao ao playwright
                   (--project=smoke, -g ..., --update-snapshots).
  status           Mostra os containers tag-e2e-*, o commit montado e se a app responde.
  down             Derruba a stack, os volumes tag-e2e* e a rede. So mexe em nomes tag-e2e*.

Variaveis:
  TAG_E2E_CODE_DIR  Diretorio do codigo a montar em /app (padrao: o repositorio deste script;
                    aponte para um worktree para testar a branch dele).

Pre-requisito: a imagem brtag-tag (a do docker-compose.yml de desenvolvimento, target dev) ja construida.
Nunca use scripts/e2e-seed.sh sozinho: ele aponta para o banco de desenvolvimento (container mysql).
EOF
}

# ---------------------------------------------------------------------------------------------
# Auxiliares
# ---------------------------------------------------------------------------------------------
is_running() { [ "$(docker inspect -f '{{.State.Running}}' "$1" 2>/dev/null || echo false)" = "true" ]; }

require_stack() {
  is_running "$DB_C" && is_running "$APP_C" || die "a stack nao esta no ar. Rode: scripts/e2e-stack.sh up"
  [ -f "$UP_OK" ] || die "o bootstrap da stack nao terminou (o up falhou ou foi interrompido). Rode de novo: scripts/e2e-stack.sh up"
}

# Devolve o codigo HTTP de /?r=site/login visto de dentro da app, com Host: demo (000 se nao responde).
app_http_code() {
  guard_name "$APP_C"
  docker exec -i "$APP_C" php 2>/dev/null <<'PHP' || echo 000
<?php
$c = stream_context_create(['http' => ['header' => 'Host: demo', 'ignore_errors' => true, 'timeout' => 15]]);
@file_get_contents('http://127.0.0.1/?r=site/login', false, $c);
$h = $http_response_header[0] ?? '';
echo preg_match('/\s(\d{3})\s/', $h . ' ', $m) ? $m[1] : '000';
PHP
}

wait_mysql() {
  guard_name "$DB_C"
  log "Esperando o MySQL aceitar conexao por TCP"
  local i
  for i in $(seq 1 60); do
    # TCP: durante a inicializacao o mysql so atende no socket; pelo TCP so responde o servidor final
    if docker exec "$DB_C" mysqladmin --protocol=tcp -h127.0.0.1 -uroot -proot ping --silent >/dev/null 2>&1; then
      return 0
    fi
    sleep 2
  done
  docker logs --tail 30 "$DB_C" >&2 || true
  die "o MySQL nao subiu a tempo."
}

# $1 = "any" (qualquer resposta HTTP) ou "200" (tela de login)
wait_app() {
  local want="$1" code="000" i
  log "Esperando a app responder (${want})"
  for i in $(seq 1 60); do
    code="$(app_http_code)"
    if [ "$want" = "200" ] && [ "$code" = "200" ]; then return 0; fi
    if [ "$want" = "any" ] && [ "$code" != "000" ]; then echo "    app respondeu HTTP ${code}"; return 0; fi
    sleep 2
  done
  docker logs --tail 40 "$APP_C" >&2 || true
  die "a app nao respondeu como esperado (ultimo HTTP: ${code}). Veja app/runtime/<INSTANCE>/<data>/application.log."
}

playwright_version() {
  local pj="$CODE_DIR/tests/e2e/package.json" v
  [ -f "$pj" ] || die "nao achei ${pj}."
  v="$(grep -o '"@playwright/test"[[:space:]]*:[[:space:]]*"[^"]*"' "$pj" | head -n1 | sed -E 's/.*:[[:space:]]*"[~^]?([^"]*)"/\1/')"
  [ -n "$v" ] || die "nao consegui ler a versao do @playwright/test em ${pj}."
  printf '%s' "$v"
}

gen_password() {
  if command -v openssl >/dev/null 2>&1; then
    openssl rand -hex 16
  else
    od -An -N16 -tx1 /dev/urandom | tr -d ' \n'
  fi
}

ensure_password() {
  if [ -s "$PW_FILE" ]; then return 0; fi
  ( umask 077; mkdir -p "$STACK_DIR"; gen_password > "$PW_FILE" )
  chmod 600 "$PW_FILE" 2>/dev/null || true
  log "Senha descartavel gerada em tests/e2e/.stack/password (ignorada pelo git; nao e impressa)"
}

# ---------------------------------------------------------------------------------------------
# Comandos
# ---------------------------------------------------------------------------------------------
# Envia um diretorio do host para um volume Docker SEM bind mount.
# No Docker Desktop do Windows o bind mount devolve EIO de forma intermitente (php-fpm sob carga, Rolldown, npm,
# Playwright e ate o tar de dentro do container, em arquivos diferentes a cada tentativa). Aqui o tar roda no HOST
# (leitura nativa do sistema de arquivos) e o fluxo entra no volume por `docker cp -`, sem passar pelo
# compartilhamento de arquivos da VM. $1 = diretorio, $2 = volume, $3 = regex (grep -E) dos nomes a NAO enviar.
# A copia sobrepoe os arquivos (nao apaga o que saiu do repositorio): para uma copia limpa, down e up.
push_dir() {
  local src="$1" vol="$2" exclude="$3" keep attempt rc
  guard_name "$vol"; guard_name "$SYNC_C"
  docker volume inspect "$vol" >/dev/null 2>&1 || docker volume create "$vol" >/dev/null
  keep="$(cd "$src" && ls -A | grep -vxE "$exclude" || true)"
  for attempt in 1 2 3; do
    docker rm -f "$SYNC_C" >/dev/null 2>&1 || true
    docker create --name "$SYNC_C" -v "${vol}:/dst" "$NODE_IMAGE" true >/dev/null
    # pipefail (ligado no topo do script): a falha do tar nao se perde.
    # shellcheck disable=SC2086
    if tar -C "$src" -cf - $keep | docker cp - "${SYNC_C}:/dst" >/dev/null; then
      docker rm -f "$SYNC_C" >/dev/null 2>&1 || true
      return 0
    fi
    rc=$?
    docker rm -f "$SYNC_C" >/dev/null 2>&1 || true
    echo "    o envio para ${vol} falhou (tentativa ${attempt}/3, rc=${rc}); tentando de novo..." >&2
    sleep 3
  done
  die "nao consegui enviar ${src} para o volume ${vol} (3 tentativas). Rode de novo: scripts/e2e-stack.sh up"
}

CODE_EXCLUDE='node_modules|\.git|vendor|db|docs|releases|assets|docker|tests|\.claude|\.qwen|\.codex|\.gemini|\.agents|\.github|\.semgrep|metrics|phpstan|build'
sync_code() {
  log "Enviando o codigo para o volume ${CODE_VOL} (${CODE_NATIVE})"
  push_dir "$CODE_DIR" "$CODE_VOL" "$CODE_EXCLUDE"
}

cmd_up() {
  docker image inspect "$APP_IMAGE" >/dev/null 2>&1 \
    || die "a imagem '${APP_IMAGE}' nao existe. Construa a de desenvolvimento antes (docker compose build tag, no repositorio principal)."
  [ -f "$CODE_DIR/composer.json" ] || die "TAG_E2E_CODE_DIR='${CODE_DIR}' nao parece o repositorio do TAG (sem composer.json)."

  rm -f "$UP_OK"   # so volta a existir quando este up terminar com sucesso
  sync_code
  log "Subindo a stack ${PROJECT}"
  dc up -d

  wait_mysql

  log "composer install no ${APP_C} (root; o vendor da imagem pode ser mais velho que o composer.lock)"
  guard_name "$APP_C"
  # Download de pacote grande pode estourar o timeout da rede (padrao do Composer: 300 s, aqui 30 min). O cache do
  # Composer vive no volume tag-e2e-composer-cache, entao cada nova tentativa retoma o que ja foi baixado.
  local attempt composer_ok=0
  for attempt in 1 2 3; do
    if docker exec -u root -e COMPOSER_ALLOW_SUPERUSER=1 "$APP_C" sh -c \
      "mkdir -p /app/tests/providers && cd /app && php -d default_socket_timeout=1800 /usr/local/bin/composer install --no-interaction --no-progress"; then
      composer_ok=1
      break
    fi
    echo "    composer install falhou (tentativa ${attempt}/3); tentando de novo..." >&2
  done
  [ "$composer_ok" -eq 1 ] || die "composer install falhou 3 vezes (rede?). Rode de novo: scripts/e2e-stack.sh up"
  # Pastas gravaveis pelo php-fpm (www-data), como o e2e.yml faz no CI
  docker exec -u root "$APP_C" sh -c \
    "mkdir -p /app/app/runtime /app/app/export /app/app/import /app/assets && chmod -R a+rwX /app/app/runtime /app/app/export /app/app/import /app/assets" || true

  log "Build do front (npm ci && npm run build em ${NODE_IMAGE}, sobre o volume ${CODE_VOL}; node_modules em ${NODE_VOL})"
  guard_name "$NODE_VOL"
  local build_ok=0
  for attempt in 1 2 3; do
    guard_name "tag-e2e-node-build"; docker rm -f "tag-e2e-node-build" >/dev/null 2>&1 || true
    # O build le e escreve no volume do codigo (o build/ ja fica onde a app o serve), sem bind mount.
    if docker run --rm --name "tag-e2e-node-build" \
      -v "${CODE_VOL}:/app" -v "${NODE_VOL}:/app/node_modules" -w /app \
      "$NODE_IMAGE" sh -c "npm ci --no-audit --no-fund && npm run build"; then
      build_ok=1
      break
    fi
    echo "    build do front falhou (tentativa ${attempt}/3); tentando de novo..." >&2
  done
  [ "$build_ok" -eq 1 ] || die "o build do front falhou 3 vezes. Rode de novo: scripts/e2e-stack.sh up"

  # Antes do seed o banco demo.tag.ong.br ainda nao existe: aqui basta o servidor web responder.
  wait_app any
  mkdir -p "$STACK_DIR" && : > "$UP_OK"
  echo "Stack no ar. Proximo passo: scripts/e2e-stack.sh seed"
}

# Recopia o codigo do host para o volume (depois de editar o worktree) sem recriar a stack.
cmd_sync() {
  require_stack
  sync_code
  echo "Codigo recopiado. Se mudou o frontend/, rode o build de novo: scripts/e2e-stack.sh up"
}

cmd_seed() {
  local recreate=()
  case "${1:-}" in
    "") ;;
    --recreate) recreate=(--recreate) ;;
    *) die "seed aceita apenas --recreate (recebido: '${1}')." ;;
  esac
  require_stack
  local seed="$CODE_DIR/scripts/e2e-seed.sh"
  [ -f "$seed" ] || die "nao achei ${seed}."
  ensure_password

  log "Semeando ${DB_C} (so a stack descartavel)"
  # Sempre os dois containers tag-e2e, nunca o padrao do script (mysql/tag-app = desenvolvimento).
  # A senha vai por variavel de ambiente, nunca pela linha de comando.
  DB_CONTAINER="$DB_C" APP_CONTAINER="$APP_C" MYSQL_ROOT_PASSWORD="root" \
    TAG_TEST_PASSWORD="$(cat "$PW_FILE")" \
    bash "$seed" ${recreate[@]+"${recreate[@]}"}

  wait_app 200
  echo "Seed concluido. Proximo passo: scripts/e2e-stack.sh test --project=smoke"
}

cmd_test() {
  require_stack
  [ -s "$PW_FILE" ] || die "sem senha descartavel. Rode: scripts/e2e-stack.sh seed"
  local ver image
  ver="$(playwright_version)"
  image="${PW_IMAGE_BASE}:v${ver}-noble"
  guard_name "$NET"
  log "Playwright ${ver} (${image}) em http://demo, rede ${NET}"
  # A senha entra pelo ambiente (-e NOME sem valor), nunca na linha de comando. Sem --network host
  # (nao funciona no Docker Desktop do Windows): a app e alcancada pelo alias de rede "demo".
  # Nada passa por bind mount: no Docker Desktop do Windows ele dava EIO intermitente (npm ci, artefatos, .auth).
  # node_modules, test-results, playwright-report e .auth ficam em volumes; os specs vao por push_dir.
  guard_name "$PW_NM_VOL"; guard_name "$PW_RES_VOL"; guard_name "$PW_REP_VOL"; guard_name "$PW_AUTH_VOL"; guard_name "$PW_C"; guard_name "$PW_WORK_VOL"
  docker rm -f "$PW_C" >/dev/null 2>&1 || true
  # Specs, suporte e snapshots vao para um volume (sem bind mount, ver push_dir).
  log "Enviando tests/e2e para o volume ${PW_WORK_VOL}"
  push_dir "$CODE_DIR/tests/e2e" "$PW_WORK_VOL" 'node_modules|test-results|playwright-report|\.auth|\.stack'
  local rc=0
  TAG_TEST_PASSWORD="$(cat "$PW_FILE")" docker run --ipc=host --name "$PW_C" \
    --network "$NET" \
    -e TAG_BASE_URL=http://demo -e TAG_TEST_USER=teste_superuser -e TAG_TEST_PASSWORD \
    -v "${PW_WORK_VOL}:/work" -v "${PW_NM_VOL}:/work/node_modules" -v "${PW_RES_VOL}:/work/test-results" \
    -v "${PW_REP_VOL}:/work/playwright-report" -v "${PW_AUTH_VOL}:/work/.auth" -w /work \
    "$image" \
    sh -c 'npm ci --no-audit --no-fund && npx playwright test "$@"' sh "$@" || rc=$?
  # Traz os artefatos (diffs, capturas) para o host, mesmo quando o teste falha.
  rm -rf "$CODE_DIR/tests/e2e/test-results" "$CODE_DIR/tests/e2e/playwright-report"
  docker cp "${PW_C}:/work/test-results" "$CODE_DIR/tests/e2e/test-results" >/dev/null 2>&1 \
    && echo "Artefatos em tests/e2e/test-results (diffs de imagem, capturas)." || true
  docker cp "${PW_C}:/work/playwright-report" "$CODE_DIR/tests/e2e/playwright-report" >/dev/null 2>&1 \
    && echo "Relatorio HTML em tests/e2e/playwright-report." || true
  # --update-snapshots: os snapshots novos estavam no volume; grava de volta no repositorio.
  local a
  for a in "$@"; do
    if [ "$a" = "--update-snapshots" ] || [ "$a" = "-u" ]; then
      docker cp "${PW_C}:/work/specs/__snapshots__/." "$CODE_DIR/tests/e2e/specs/__snapshots__/" >/dev/null 2>&1 \
        && echo "Snapshots atualizados em tests/e2e/specs/__snapshots__ (revise o diff antes de commitar)." || true
      break
    fi
  done
  docker rm -f "$PW_C" >/dev/null 2>&1 || true
  return "$rc"
}

cmd_status() {
  log "Containers tag-e2e-*"
  docker ps -a --filter "name=^tag-e2e" --format 'table {{.Names}}\t{{.Status}}\t{{.Image}}'
  local sha="(desconhecido)"
  sha="$(git -C "$CODE_DIR" rev-parse --short HEAD 2>/dev/null || echo desconhecido)"
  echo "Codigo montado: ${CODE_NATIVE} @ ${sha}"
  if is_running "$APP_C"; then
    echo "App (login, Host: demo): HTTP $(app_http_code)"
  else
    echo "App: parada ou inexistente"
  fi
}

cmd_down() {
  local names n v
  log "Derrubando a stack ${PROJECT}"
  rm -f "$UP_OK"
  # Confere cada container do projeto antes de qualquer remocao.
  names="$(docker ps -a --filter "label=com.docker.compose.project=${PROJECT}" --format '{{.Names}}' || true)"
  for n in $names; do guard_name "$n"; done
  dc down -v --remove-orphans

  # Volumes tag-e2e* (o nomeado do node e quaisquer outros da stack), um a um, sempre pela trava.
  for v in $(docker volume ls -q --filter "name=^tag-e2e" || true); do
    guard_name "$v"
    docker volume rm "$v" >/dev/null && echo "    volume ${v} removido"
  done
  if docker network inspect "$NET" >/dev/null 2>&1; then
    guard_name "$NET"
    docker network rm "$NET" >/dev/null && echo "    rede ${NET} removida"
  fi
  echo "Stack derrubada. Containers restantes (devem ser so os de desenvolvimento):"
  docker ps --format '    {{.Names}}'
}

# ---------------------------------------------------------------------------------------------
main() {
  local sub="${1:-}"
  case "$sub" in
    ""|-h|--help|help) usage; return 0 ;;
  esac
  shift
  guard_env
  case "$sub" in
    up) cmd_up "$@" ;;
    sync) cmd_sync "$@" ;;
    seed) cmd_seed "$@" ;;
    test) cmd_test "$@" ;;
    status) cmd_status "$@" ;;
    down) cmd_down "$@" ;;
    *) usage >&2; die "comando desconhecido: '${sub}'." ;;
  esac
}

main "$@"
