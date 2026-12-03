# syntax=docker/dockerfile:1

# Versões fixadas na tag menor (reprodutível; "composer:2" e "latest" mudam sem aviso). O composer
# 2.11 é o que gerou o composer.lock (plugin-api-version). Para atualizar, troque a tag e
# reconstrua com "docker compose build --pull". O PHP fica em 8.5 (a base recebe os patches
# de segurança dentro da série) e o Node em 22 (igual ao .nvmrc).

# ---- 1) Dependências PHP (sem pacotes de desenvolvimento) ----
FROM composer:2.11 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
# Defesa em profundidade (o .dockerignore já exclui): os manifestos gerados em desenvolvimento
# listam providers de pacotes require-dev, que não existem aqui, e derrubam o boot.
RUN rm -f bootstrap/cache/*.php
RUN composer dump-autoload --no-dev --optimize --no-scripts

# ---- 2) Build do front-end (Vite + Tailwind) ----
# Node 22: mantenha igual ao .nvmrc.
FROM node:22-alpine AS assets
WORKDIR /app
# O .npmrc (ignore-scripts=true) precisa estar aqui antes do npm ci; copiado só depois do
# "COPY . .", os scripts de instalação dos pacotes rodariam no build.
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY . .
RUN npm run build

# ---- 3) Imagem final: PHP-FPM + Nginx ----
FROM php:8.5-fpm-alpine AS app

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
# sqlite: o CLI é usado pelo Laravel para carregar o dump de schema no 1º start.
# O CLI também faz o backup a quente do banco (docker/backup.sh, ".backup").
# Extensões: gd e zip (PhpSpreadsheet e Dompdf). O opcache NÃO entra na lista: a partir do PHP 8.5
# ele é compilado dentro do PHP (não é mais uma extensão separada), então instalá-lo seria
# redundante; o php.ini só o liga. O último comando do RUN derruba o build se ele faltar.
# As demais extensões que o composer.lock exige já vêm na imagem base; intl, bcmath e exif não são
# exigidas por nenhum pacote nem pelo código.
# O "mlocati/php-extension-installer" acima está sem versão (acompanha o mais recente): para
# fixar, use uma tag publicada em https://github.com/mlocati/docker-php-extension-installer/releases.
RUN apk add --no-cache nginx supervisor sqlite \
    && install-php-extensions gd zip \
    && php -r 'exit(function_exists("opcache_get_status") ? 0 : 1);'

WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build

COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
# "zzz-" para ser lido depois do zz-docker.conf da imagem oficial (que manda o FPM escutar em
# todas as interfaces) e sobrescrever o "listen".
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zzz-app.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
# O .dockerignore deixa o storage de fora (uploads e logs vivem nos volumes): a imagem cria a
# estrutura que o Laravel espera.
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && rm -f /var/www/html/.env \
    && mkdir -p /data storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache /data

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=30s CMD wget -qO- http://127.0.0.1/up >/dev/null || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["supervisord", "-n", "-c", "/etc/supervisord.conf"]
