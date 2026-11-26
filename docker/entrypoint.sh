#!/usr/bin/env bash
# Códice IA — arranque del contenedor (Render / local)
set -euo pipefail

cd /var/www/html

log() { echo "[entrypoint] $*" >&2; }

# 1) APP_KEY: Laravel la necesita para cifrar cookies/sesión.
#    Si el servicio de Render aún no la tiene, se genera una efímera para NO romper el despliegue.
#    Consecuencia: las sesiones se invalidan en cada reinicio. Defínela en Render para evitarlo.
if [[ -z "${APP_KEY:-}" ]]; then
    APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    export APP_KEY
    log "AVISO: APP_KEY no definida; se generó una clave efímera. Configúrala en Render (Environment)."
fi

# 2) Variables críticas: avisar (no abortar) para que /up siga respondiendo y el problema sea visible en logs.
for var in OPENAI_API_KEY SEMANTIC_SCHOLAR_API_KEY MONGO_URI MONGO_DB; do
    if [[ -z "${!var:-}" ]]; then
        log "AVISO: la variable ${var} no está definida; las funciones que dependen de ella fallarán."
    fi
done

# 3) Cachés de Laravel con las variables reales del entorno (se hace en runtime, no en build).
php artisan config:cache --no-ansi
php artisan route:cache --no-ansi
php artisan view:cache --no-ansi
php artisan event:cache --no-ansi

chown -R www-data:www-data storage bootstrap/cache

log "Códice IA listo en el puerto ${PORT:-80}"
exec "$@"
