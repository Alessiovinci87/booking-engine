#!/bin/sh
# Avvio dell'immagine dell'applicazione (ADR-0021). Il ruolo arriva da APP_ROLE.
#
#   web      FrankenPHP su $PORT. Le migration NON girano qui: sono il comando di pre-deploy del servizio
#            web (php artisan migrate --database=pgsql_migrator --force), con app_migrator.
#   cron     Solo staging dimostrativo: scheduler e worker delle code in un unico servizio avviato da
#            Railway ogni 5 minuti. Esegue le attività pianificate dovute, smaltisce la coda e termina
#            (Railway richiede che un cron finisca prima dell'esecuzione successiva). In produzione si
#            usano worker e scheduler sempre accesi (ADR-0015).
#   migrate  Migration con app_migrator (uso manuale: railway ssh o comando di pre-deploy).
set -eu

cd /app

# Configurazione, rotte, eventi e viste in cache a ogni avvio: dipendono dalle variabili d'ambiente.
php artisan optimize --no-interaction >/dev/null

case "${APP_ROLE:-web}" in
  web)
    exec frankenphp php-server --root public --listen ":${PORT:-8080}"
    ;;
  cron)
    php artisan schedule:run --no-interaction
    exec php artisan queue:work --stop-when-empty --max-time=240 --no-interaction
    ;;
  migrate)
    exec php artisan migrate --database=pgsql_migrator --force --no-interaction
    ;;
  *)
    echo "APP_ROLE non valido: ${APP_ROLE}" >&2
    exit 64
    ;;
esac
