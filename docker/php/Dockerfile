FROM composer:2 AS vendor
WORKDIR /app
COPY app/composer.json app/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY app/ ./
RUN composer dump-autoload --optimize --no-dev

FROM node:22-alpine AS frontend
WORKDIR /app
COPY app/package.json app/package-lock.json ./
RUN npm ci
COPY app/ ./
RUN npm run build

# composer.lock foi resolvido no host (PHP 8.5.5) e trava pelo menos uma
# dependência que exige PHP >= 8.4.1 em tempo de execução — descoberto ao
# correr o container a sério com uma imagem 8.3 (RuntimeException do
# próprio vendor/composer/platform_check.php). 8.4 é a versão mais baixa
# que satisfaz isso e ainda cumpre "PHP 8.3+" da spec.
FROM php:8.4-fpm-alpine AS app

RUN apk add --no-cache \
        postgresql-dev \
        postgresql16-client \
        icu-dev \
        oniguruma-dev \
        libzip-dev \
        git \
        $PHPIZE_DEPS \
    && docker-php-ext-install \
        pdo_pgsql \
        pgsql \
        bcmath \
        intl \
        mbstring \
        zip \
        pcntl \
    && apk del $PHPIZE_DEPS

# Bug real: o memory_limit por omissão da imagem base (128M) é baixo
# demais para App\Jobs\GerarChunksPublicacao processar diplomas muito
# longos — o maior do corpus real tem 3,3 milhões de caracteres (~1300
# chunks), e os objetos Eloquent + vetores de embedding acumulados durante
# UMA transação (todos os chunks de uma publicação, ver comentário na
# classe) excedem os 128M, o worker morre (exit 1) e reinicia num ciclo —
# a fila ficava presa a tentar sempre o mesmo documento, nunca progredindo.
RUN echo "memory_limit=1024M" > /usr/local/etc/php/conf.d/memory-limit.ini

WORKDIR /var/www/html

COPY --from=vendor /app /var/www/html
COPY --from=frontend /app/public/build /var/www/html/public/build

# Cópia "de origem" do public/ completo, fora do caminho onde o volume
# Docker vai ser montado em runtime — ver entrypoint.sh.
RUN cp -a /var/www/html/public /opt/public-src

COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN addgroup -g 1000 www && adduser -u 1000 -G www -s /bin/sh -D www \
    && chown -R www:www /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/public /opt/public-src \
    && mkdir -p /data/legalize-pt && chown -R www:www /data \
    && chmod +x /usr/local/bin/entrypoint.sh

USER www

EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
