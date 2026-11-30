# ==============================================================================
# Estagio frontend: build do Vite (JS e CSS novos, ponte legada) => /app/build
# Node e node_modules ficam so neste estagio; a imagem final recebe apenas o build/.
# ==============================================================================
FROM node:26-alpine AS frontend

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js vite.bridge.config.js ./
COPY frontend ./frontend
# O design system (SCSS) entra no build pelo R2-FRONT-03; a pasta ja fica disponivel.
COPY sass/scss ./sass/scss
RUN npm run build

# ==============================================================================
# Estagio base: runtime PHP 8.3 + nginx versionado + arquivos e permissoes
# ==============================================================================
FROM ipti/yii2:8.3-fpm AS base

WORKDIR /app
USER root

# Composer fixado na linha 2.x (evita regressoes de composer:latest)
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# nginx versionado: root /app, timeouts de 2400 s, so o index.php executa PHP e arquivos sensiveis negados.
# Substitui o default.conf da imagem base (antes ajustado por sed).
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

# Ajustar o PHP
RUN sed -i "s|memory_limit=128M|memory_limit=512M|g" /usr/local/etc/php/conf.d/base.ini

# Copiar arquivos da aplicacao para o diretorio raiz
COPY . /app

# Build do front (manifest em build/.vite/manifest.json). Vem do estagio frontend: o .dockerignore descarta o
# build/ local, entao a imagem sempre carrega o build gerado a partir do codigo copiado acima.
COPY --from=frontend /app/build /app/build

# Ajustar permissoes para o usuario www-data
RUN mkdir -p /app/app/runtime /app/assets /app/app/export /app/app/import \
    && chown -R www-data:www-data /app/app/runtime /app/assets /app/app/export /app/app/import \
    && chmod +x /usr/local/bin/docker-run.sh \
    && chown www-data:www-data /usr/local/bin/docker-run.sh

# ==============================================================================
# Estagio dev: dependencias de desenvolvimento + pcov + xdebug desligado por padrao
# ==============================================================================
FROM base AS dev

USER root

# Desliga xdebug por padrao antes de instalar pcov (evita timeouts durante o build e conflito com pcov)
COPY docker/php/conf.d/xdebug-dev-off.ini /usr/local/etc/php/conf.d/xdebug.ini
RUN install-php-extensions pcov

# Instala as versoes do composer.lock (incluindo require-dev)
WORKDIR /app
RUN composer install --no-interaction

USER www-data

# ==============================================================================
# Estagio prod (ultimo estagio = padrao para `docker build .` no CI)
# ==============================================================================
FROM base AS prod

USER root

# Desativa o xdebug herdado da imagem base em producao
RUN rm -f /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini

# Instala apenas dependencias de producao com autoloader otimizado e remove pastas de dev
WORKDIR /app
RUN composer install --no-dev --optimize-autoloader --no-interaction \
    && composer clear-cache \
    && rm -rf /app/tests /app/docker /app/scripts /app/frontend /usr/local/bin/composer

USER www-data
