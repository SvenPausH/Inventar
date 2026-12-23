#!/bin/sh
# Startet PHP-FPM und nginx. Fällt einer der beiden aus, endet der Container,
# damit Docker ihn neu starten kann.
set -u
mkdir -p /tmp/sessions
php-fpm84 --nodaemonize &
fpm=$!
nginx -g 'daemon off;' &
web=$!

stop() { kill -QUIT "$fpm" "$web" 2>/dev/null; wait; exit 0; }
trap stop TERM INT QUIT

while kill -0 "$fpm" 2>/dev/null && kill -0 "$web" 2>/dev/null; do
    sleep 5 &
    wait $!
done
echo "PHP-FPM oder nginx wurde beendet, Container stoppt." >&2
kill "$fpm" "$web" 2>/dev/null
exit 1
