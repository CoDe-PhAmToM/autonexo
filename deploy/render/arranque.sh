#!/bin/sh
set -eu
umask 027
case "$PORT" in ''|*[!0-9]*) exit 1 ;; esac
printf 'Listen 0.0.0.0:%s\n' "$PORT" > /etc/apache2/ports.conf
export APP_URL="$RENDER_EXTERNAL_URL"
export APP_KEY="$(php -r 'echo "base64:".base64_encode(hash("sha256",getenv("AUTONEXO_APP_SECRET"),true));')"
export PGSSLMODE=require
php -r '
foreach (["AUTONEXO_APP_SECRET","AUTONEXO_ACTIVACION","AUTONEXO_TAREA","BACKUP_ARCHIVE_PASSWORD"] as $name) {
    if (strlen((string)getenv($name)) < 32) {fwrite(STDERR, "Falta un secreto seguro en $name\n"); exit(1);}
}
foreach (["DB_HOST","DB_USERNAME","DB_PASSWORD","AWS_ACCESS_KEY_ID","AWS_SECRET_ACCESS_KEY","AWS_DEFAULT_REGION","AWS_ENDPOINT","AWS_BUCKET","AWS_BACKUP_BUCKET"] as $name) {
    if (!getenv($name)) {fwrite(STDERR, "Falta configurar $name\n"); exit(1);}
}
if (getenv("APP_ENV") !== "production" || getenv("APP_DEBUG") !== "false"
    || !str_starts_with(getenv("APP_URL"), "https://")
    || !str_starts_with(getenv("AWS_ENDPOINT"), "https://")
    || !str_starts_with(getenv("DB_USERNAME"), "autonexo_app.")
    || getenv("AWS_BUCKET") === getenv("AWS_BACKUP_BUCKET")
    || getenv("DB_SEARCH_PATH") !== "autonexo" || getenv("DB_SSLMODE") !== "require") {
    fwrite(STDERR, "Revisa las variables de producción de render.yaml\n"); exit(1);
}'
if [ -n "${RESEND_KEY:-}" ] && [ -n "${MAIL_FROM_ADDRESS:-}" ]; then
    export MAIL_MAILER=resend
else
    export MAIL_MAILER=array
fi
php artisan package:discover --no-ansi
php artisan config:cache
php artisan migrate --force --no-interaction
chown -R www-data:www-data storage bootstrap/cache
exec apache2-foreground
