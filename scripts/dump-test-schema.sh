#!/usr/bin/env bash
# Gera tests/_data/schema.sql a partir do tenant demo no container MySQL do TAG.
#
# O dump contem:
#   1. Estrutura completa (--no-data) de todas as tabelas, views, rotinas e triggers.
#   2. Apenas dados das tabelas de referencia: edcenso_*, auth_item, auth_item_child e grade_calculation.
#      (auth_assignment e excluida de proposito: referencia users.id e contem vinculos de usuarios.)
#   3. Nenhum dado de aluno, professor, usuario, turma ou escola.
#
# Uso (a partir da raiz do repositorio, com o container mysql em execucao):
#   bash scripts/dump-test-schema.sh
#
# Variaveis opcionais:
#   MYSQL_CONTAINER (padrao: mysql)
#   MYSQL_USER      (padrao: root)
#   MYSQL_PASSWORD  (padrao: root)
#   SOURCE_DB       (padrao: demo.tag.ong.br)
#   OUTPUT_FILE     (padrao: tests/_data/schema.sql)

set -euo pipefail

MYSQL_CONTAINER="${MYSQL_CONTAINER:-mysql}"
MYSQL_USER="${MYSQL_USER:-root}"
MYSQL_PASSWORD="${MYSQL_PASSWORD:-root}"
SOURCE_DB="${SOURCE_DB:-demo.tag.ong.br}"
OUTPUT_FILE="${OUTPUT_FILE:-tests/_data/schema.sql}"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
TARGET_PATH="${REPO_ROOT}/${OUTPUT_FILE}"

mkdir -p "$(dirname "${TARGET_PATH}")"

REF_TABLES=$(docker exec -e MYSQL_PWD="${MYSQL_PASSWORD}" "${MYSQL_CONTAINER}" \
    mysql -u"${MYSQL_USER}" -N -B "${SOURCE_DB}" -e "
        SELECT table_name
        FROM information_schema.tables
        WHERE table_schema = '${SOURCE_DB}'
          AND table_type = 'BASE TABLE'
          AND (
              table_name LIKE 'edcenso_%'
              OR table_name IN ('auth_item', 'auth_item_child', 'grade_calculation')
          )
        ORDER BY table_name;
    " | tr -d '\r')

if [ -z "${REF_TABLES}" ]; then
    echo "ERRO: nenhuma tabela de referencia encontrada em ${SOURCE_DB}." >&2
    exit 1
fi

TMP_FILE="$(mktemp)"
trap 'rm -f "${TMP_FILE}"' EXIT

{
    echo "-- Schema de teste gerado por scripts/dump-test-schema.sh a partir de ${SOURCE_DB}"
    echo "-- Contem estrutura completa + dados apenas de edcenso_*, auth_item, auth_item_child e grade_calculation."
    echo "-- NENHUM dado de aluno ou usuario."
    echo ""
    echo "SET NAMES utf8mb4;"
    echo "SET FOREIGN_KEY_CHECKS = 0;"
    echo ""
} > "${TMP_FILE}"

# 1. Estrutura completa sem dados (remove clausula DEFINER para portabilidade entre usuarios/ambientes)
docker exec -e MYSQL_PWD="${MYSQL_PASSWORD}" "${MYSQL_CONTAINER}" \
    mysqldump -u"${MYSQL_USER}" \
        --no-data \
        --routines \
        --triggers \
        --single-transaction \
        --set-gtid-purged=OFF \
        --no-tablespaces \
        --skip-comments \
        "${SOURCE_DB}" \
    | sed -E 's/DEFINER=`[^`]+`@`[^`]+`//g; s/ AUTO_INCREMENT=[0-9]+//g' \
    | tr -d '\r' >> "${TMP_FILE}"

{
    echo ""
    echo "-- Dados de referencia (edcenso_*, auth_item, auth_item_child, grade_calculation)"
    echo ""
} >> "${TMP_FILE}"

# 2. Dados somente das tabelas de referencia (sem triggers para evitar efeitos colaterais na carga)
# shellcheck disable=SC2086
docker exec -e MYSQL_PWD="${MYSQL_PASSWORD}" "${MYSQL_CONTAINER}" \
    mysqldump -u"${MYSQL_USER}" \
        --no-create-info \
        --skip-triggers \
        --single-transaction \
        --set-gtid-purged=OFF \
        --no-tablespaces \
        --skip-comments \
        --complete-insert \
        "${SOURCE_DB}" \
        ${REF_TABLES} \
    | tr -d '\r' >> "${TMP_FILE}"

{
    echo ""
    echo "SET FOREIGN_KEY_CHECKS = 1;"
} >> "${TMP_FILE}"

# Guarda de integridade e privacidade: garantir que houve INSERTs de referencia e nenhum fora da lista permitida
if ! grep -q '^INSERT INTO `' "${TMP_FILE}"; then
    echo "ERRO: nenhum INSERT INTO de tabela de referencia foi gerado." >&2
    exit 1
fi

UNEXPECTED_INSERTS=$(grep -E '^INSERT INTO `' "${TMP_FILE}" \
    | sed -E 's/^INSERT INTO `([^`]+)`.*/\1/' \
    | sort -u \
    | grep -Ev '^(edcenso_|auth_item$|auth_item_child$|grade_calculation$)' || true)

if [ -n "${UNEXPECTED_INSERTS}" ]; then
    echo "ERRO: encontrados INSERTs fora da lista permitida:" >&2
    echo "${UNEXPECTED_INSERTS}" >&2
    exit 1
fi

mv "${TMP_FILE}" "${TARGET_PATH}"
echo "Schema de teste gerado com sucesso em ${OUTPUT_FILE}."
