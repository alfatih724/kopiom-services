#!/bin/sh
# Satu image, tiga tugas: web, scheduler, migrate. Argumen lain diteruskan ke artisan.
set -e
case "$1" in
  web)
    php artisan config:cache --quiet
    php artisan route:cache --quiet
    exec frankenphp php-server --listen :8000 --root public/
    ;;
  scheduler) exec php artisan schedule:work ;;
  migrate) exec php artisan migrate --seed --force ;;
  *) exec php artisan "$@" ;;
esac
