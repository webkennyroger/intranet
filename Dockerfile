# syntax=docker/dockerfile:1

# ---- 1) Dependências PHP (sem pacotes de desenvolvimento) ----
FROM composer:2 AS vendor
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
# Extensões: gd e zip (PhpSpreadsheet e Dompdf) e opcache. As demais que o composer.lock exige já
# vêm na imagem base; intl, bcmath e exif não são exigidas por nenhum pacote nem pelo código.
RUN apk add --no-cache nginx supervisor sqlite \
    && install-php-extensions gd zip opcache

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
