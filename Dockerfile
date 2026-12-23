FROM alpine:3.23
LABEL org.opencontainers.image.title="Inventar" \
      org.opencontainers.image.description="Haushalts-Inventar für Geräte, Räume und Lager"

RUN apk add --no-cache nginx php84 php84-fpm php84-pdo_mysql php84-mbstring \
        php84-session php84-openssl php84-opcache ca-certificates tzdata

COPY docker/nginx.conf   /etc/nginx/nginx.conf
COPY docker/php-fpm.conf /etc/php84/php-fpm.conf
COPY docker/php.ini      /etc/php84/conf.d/99-inventar.ini
COPY --chmod=755 docker/entrypoint.sh /entrypoint.sh

WORKDIR /app
COPY assets/   assets/
COPY includes/ includes/
COPY *.php favicon.ico manifest.webmanifest ./
COPY docker/config.php config.php

ENV TZ=Europe/Berlin
USER nginx
EXPOSE 8080
STOPSIGNAL SIGTERM
HEALTHCHECK --interval=60s --timeout=5s --start-period=10s \
    CMD wget -q -O /dev/null http://127.0.0.1:8080/healthz || exit 1
ENTRYPOINT ["/entrypoint.sh"]
