#!/bin/sh
set -e

# A chave fica no volume compartilhado de storage, então app e worker usam a mesma
# e ela sobrevive a recriações do container. Em produção, defina APP_KEY no ambiente.
if [ -z "$APP_KEY" ]; then
    key_file=storage/app/.docker-app-key
    if [ ! -s "$key_file" ]; then
        php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$key_file"
    fi
    APP_KEY=$(cat "$key_file")
    export APP_KEY
fi

mkdir -p storage/app/public storage/framework/cache storage/framework/sessions \
    storage/framework/views storage/logs

if [ "$RUN_MIGRATIONS" = "true" ]; then
    php artisan migrate --force
    [ "$SEED_DEMO_DATA" = "true" ] && php artisan db:seed --force
    php artisan storage:link --force >/dev/null
fi

exec "$@"
