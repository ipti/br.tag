#!/usr/bin/env bash
# Semeia o banco do tenant de desenvolvimento (demo.tag.ong.br) para a suite E2E (R1-FRONT-01).
#
# Carrega, nesta ordem: schema (DDL, sem dados), dados de referência do Censo e RBAC (públicos),
# fixtures fictícias (geradas por tests/e2e/seed/generate-fixtures.mjs) e os usuários de teste
# (yiic seedtestusers). Nenhum dado real de aluno, professor ou responsável.
#
# Uso:
#   TAG_TEST_PASSWORD='<senha de dev>' scripts/e2e-seed.sh [--recreate]
#
# Por segurança o script NÃO apaga um banco que já tenha tabelas: sem --recreate ele para.
# ATENÇÃO: o instance.php mapeia localhost para demo.tag.ong.br, o banco de desenvolvimento local.
# Com --recreate, num ambiente de desenvolvimento, é ESSE banco (e os dados dele) que é apagado.
# Para não perder dados, rode numa stack descartável (como o e2e.yml faz).
# Variáveis opcionais: DB_CONTAINER (mysql), APP_CONTAINER (tag-app), MYSQL_ROOT_PASSWORD (root),
# DB_NAME (demo.tag.ong.br; o seedtestusers só aceita bancos que começam com "demo.").
set -euo pipefail
# Git Bash no Windows converte caminhos como /app/...; desliga a conversão para o docker exec.
export MSYS_NO_PATHCONV=1

DB_CONTAINER="${DB_CONTAINER:-mysql}"
APP_CONTAINER="${APP_CONTAINER:-tag-app}"
MYSQL_ROOT_PASSWORD="${MYSQL_ROOT_PASSWORD:-root}"
DB_NAME="${DB_NAME:-demo.tag.ong.br}"
SEED_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../tests/e2e/seed" && pwd)"
RECREATE=0
[ "${1:-}" = "--recreate" ] && RECREATE=1

if [ -z "${TAG_TEST_PASSWORD:-}" ]; then
  echo "Defina TAG_TEST_PASSWORD (senha dos usuários de teste). Ela nunca fica no repositório." >&2
  exit 1
fi
case "$DB_NAME" in
  demo.*) ;;
  *) echo "DB_NAME deve começar com 'demo.' (o seed só roda em base de desenvolvimento)." >&2; exit 1 ;;
esac

# A senha vai por MYSQL_PWD (sem o aviso do -p na linha de comando), e os erros do mysql NÃO são escondidos.
mysql_exec() { docker exec -i -e MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$DB_CONTAINER" mysql -uroot --default-character-set=utf8mb4 "$@"; }

tables="$(mysql_exec -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_NAME}'" 2>/dev/null || echo 0)"
if [ "${tables:-0}" -gt 0 ] && [ "$RECREATE" -ne 1 ]; then
  echo "O banco '${DB_NAME}' já tem ${tables} tabelas. Para apagar e recriar, use --recreate (isso destrói os dados)." >&2
  exit 1
fi

[ "$RECREATE" -eq 1 ] && echo "AVISO: --recreate apaga o banco '${DB_NAME}' em '${DB_CONTAINER}'." >&2
echo "==> Criando o banco ${DB_NAME}"
# Logo depois de subir, o mysql pode reiniciar uma vez (entrypoint da imagem): tenta de novo antes de desistir.
created=0
for attempt in 1 2 3 4 5 6 7 8 9 10; do
  if mysql_exec -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`; CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"; then
    created=1
    break
  fi
  echo "mysql ainda não aceitou o comando (tentativa ${attempt}/10); aguardando..." >&2
  sleep 3
done
[ "$created" -eq 1 ] || { echo "Não foi possível criar o banco ${DB_NAME}." >&2; exit 1; }

# sql_mode vazio, como o mysql do docker-compose (mysqld --sql_mode="")
load() { docker exec -i -e MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$DB_CONTAINER" mysql -uroot --default-character-set=utf8mb4 --init-command="SET SESSION sql_mode=''; SET FOREIGN_KEY_CHECKS=0; SET UNIQUE_CHECKS=0;" "$DB_NAME"; }

echo "==> Schema"
load < "$SEED_DIR/schema.sql"
echo "==> Dados de referência (Censo e RBAC)"
gzip -dc "$SEED_DIR/reference.sql.gz" | load
echo "==> Fixtures fictícias"
load < "$SEED_DIR/fixtures.sql"

echo "==> Usuários de teste (yiic seedtestusers)"
docker exec -e TAG_SEED_PASSWORD="$TAG_TEST_PASSWORD" "$APP_CONTAINER" php /app/app/yiic seedtestusers

echo "==> Vínculo do professor de teste ao usuário teste_instructor"
# O seedtestusers já cria um professor próprio para o teste_instructor (sem turma); solta esse vínculo
# para o usuário ficar com um só professor, o das fixtures (9001, que leciona na turma 9001).
mysql_exec "$DB_NAME" -e "UPDATE instructor_identification SET users_fk = NULL WHERE id <> 9001 AND users_fk = (SELECT id FROM users WHERE username = 'teste_instructor'); UPDATE instructor_identification SET users_fk = (SELECT id FROM users WHERE username = 'teste_instructor') WHERE id = 9001;"

echo "Seed concluído. Use TAG_TEST_USER=teste_superuser com a senha informada."
