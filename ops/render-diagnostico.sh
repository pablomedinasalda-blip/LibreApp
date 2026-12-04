#!/bin/bash
#
# Diagnóstico TEMPORAL de migraciones para Render (campo "Docker Command").
#
#   Docker Command: /var/www/html/ops/render-diagnostico.sh
#
# - Muestra php artisan migrate:status.
# - Comprueba que la ÚNICA migración pendiente es la de Sanctum.
# - Muestra el SQL con php artisan migrate --pretend (no se ejecuta).
# - Comprueba que el SQL solo afecta a la tabla personal_access_tokens.
# - No modifica la base de datos.
# - Si todo es correcto, restaura permisos e inicia Apache con el comando
#   original del Dockerfile. Si algo falla, termina con código 1 sin
#   iniciar Apache.
#
# Retirar este script cuando termine la migración.

set -Eeuo pipefail

readonly APP_DIR=/var/www/html
readonly EXPECTED_MIGRATION=2026_11_30_011044_create_personal_access_tokens_table
readonly EXPECTED_TABLE=personal_access_tokens

# Evita que Laravel recorte los nombres de migración al ancho del terminal.
export COLUMNS=200

log() { echo "===== LIBREAPP DIAGNOSTICO: $* ====="; }
fail() { log "FALLIDO: $*. Apache no se inicia"; exit 1; }
trap 'fail "error inesperado en la línea ${LINENO}"' ERR

cd "${APP_DIR}"

log "1/4 php artisan migrate:status"
if ! status_output=$(php artisan migrate:status --no-ansi 2>&1); then
    echo "${status_output}"
    fail "migrate:status no se pudo ejecutar"
fi
echo "${status_output}"

log "2/4 comprobación de migraciones pendientes"
pending=$(echo "${status_output}" | awk '$NF == "Pending" { print $1 }')
if [[ "${pending}" != "${EXPECTED_MIGRATION}" ]]; then
    echo "Pendientes encontradas:"
    echo "${pending:-(ninguna)}"
    fail "se esperaba exactamente una migración pendiente: ${EXPECTED_MIGRATION}"
fi
echo "Única pendiente: ${EXPECTED_MIGRATION}"

log "3/4 php artisan migrate --pretend --force (solo muestra el SQL, no lo ejecuta)"
if ! pretend_output=$(php artisan migrate --pretend --force --no-ansi 2>&1); then
    echo "${pretend_output}"
    fail "migrate --pretend no se pudo ejecutar"
fi
echo "${pretend_output}"
sql_lines=$(echo "${pretend_output}" | grep -cE '^\s*⇂ ' || true)
foreign_sql=$(echo "${pretend_output}" | grep -E '^\s*⇂ ' | grep -cv "\`${EXPECTED_TABLE}\`" || true)
if (( sql_lines == 0 || foreign_sql > 0 )); then
    fail "el SQL no corresponde solo a la tabla ${EXPECTED_TABLE} (sentencias: ${sql_lines}, ajenas: ${foreign_sql})"
fi
echo "SQL verificado: ${sql_lines} sentencias, todas sobre ${EXPECTED_TABLE}"

log "4/4 verificación posterior: la base de datos no cambió"
if ! after_output=$(php artisan migrate:status --no-ansi 2>&1); then
    echo "${after_output}"
    fail "migrate:status no se pudo ejecutar tras el diagnóstico"
fi
if [[ "$(echo "${after_output}" | awk '$NF == "Pending" { print $1 }')" != "${EXPECTED_MIGRATION}" ]]; then
    fail "el estado de las migraciones cambió durante el diagnóstico"
fi
echo "Estado sin cambios: ${EXPECTED_MIGRATION} sigue pendiente"

log "correcto, restaurando permisos e iniciando Apache con el comando original"
trap - ERR

# Permisos de Laravel, igual que en el Dockerfile: artisan se ejecuta como
# root y podría dejar archivos que Apache (www-data) no puede escribir.
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Comando original del CMD del Dockerfile, sin cambios. El primer ${PORT}
# va entre comillas simples a propósito: Apache lo expande al arrancar.
# shellcheck disable=SC2016
sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf && sed -i "s/<VirtualHost \\*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf && apache2-foreground
