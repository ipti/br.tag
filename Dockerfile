FROM ipti/yii2:8.3-fpm

# Definir o diretório principal
WORKDIR /app
USER root

# Copiar arquivos para o contêiner no diretório raiz da aplicação
COPY . /app

COPY --from=composer:latest /usr/bin/composer /usr/local/bin/composer

# nginx versionado: root /app, timeouts de 2400 s, só o index.php executa PHP e arquivos sensíveis negados.
# Substitui o default.conf da imagem base (antes ajustado por sed).
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

# Ajustar o PHP
RUN sed -i "s|memory_limit=128M|memory_limit=512M|g" /usr/local/etc/php/conf.d/base.ini

# Voltar para o diretório principal (/app) e executar comandos adicionais
WORKDIR /app
# Instala as versões do composer.lock: o composer update resolvia tudo de
# novo a cada build e passou a falhar com os bloqueios de segurança do Composer
RUN composer install --no-interaction

# Conctruir arquivos css do sass
# RUN vendor/scssphp/scssphp/bin/pscss --no-source-map --style=compressed sass/scss:sass/css

# Ajustar permissões para o usuário www-data
RUN chown -R www-data:www-data /app/app/runtime \
    && mkdir -p /app/assets && chown -R www-data:www-data /app/assets \
    && chown -R www-data:www-data /app/app/export \
    && chown -R www-data:www-data /app/app/import


RUN chmod +x /usr/local/bin/docker-run.sh \
    && chown www-data:www-data /usr/local/bin/docker-run.sh

# Mudar para o usuário não-root
USER www-data
