#!/bin/sh
# Roda o PHPStan do código novo (phpstan.src.neon) a partir da raiz do repositório.
#
# O PHPStan 2.x falha com "No files found to analyse" quando app/src ainda não tem nenhum .php, e não há
# opção para aceitar caminho vazio. Em vez de criar uma classe falsa, este script avisa e sai com sucesso
# enquanto app/src está vazio. Assim que o primeiro arquivo PHP entra (R1-BASE-07), a análise passa a rodar
# de verdade, com nível máximo e sem baseline.
#
# Uso: sh phpstan/run-src.sh [opções do phpstan, ex.: --error-format=github --memory-limit=1G]
cd "$(dirname "$0")/.." || exit 1

if [ -z "$(find app/src -name '*.php' -print -quit 2>/dev/null)" ]; then
    echo "phpstan.src.neon: app/src ainda não tem arquivos PHP; nada a analisar (as regras do anel passam a valer com o primeiro arquivo)."
    exit 0
fi

exec php -d xdebug.mode=off vendor/bin/phpstan analyse -c phpstan.src.neon --no-progress "$@"
