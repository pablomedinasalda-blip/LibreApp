#!/bin/bash
#
# Migración TEMPORAL de Sanctum para Render (campo "Docker Command").
#
#   Docker Command: /var/www/html/ops/render-migracion.sh
#
# Aplica únicamente 2026_11_30_011044_create_personal_access_tokens_table.
#
# - Si es la ÚNICA migración pendiente y su SQL solo afecta a
#   personal_access_tokens, la ejecuta (solo ese archivo) y comprueba que
#   quedó registrada.
# - Si ya está aplicada y no hay nada pendiente (por ejemplo, al despertar
#   el servicio), no hace nada.
# - En cualquier otro caso termina con código 1 sin modificar la base de
#   datos y sin iniciar Apache.
# - Apache solo se inicia cuando todo termina correctamente.
#
# Retirar este script cuando termine la migración.

set -Eeuo pipefail

readonly APP_DIR=/var/www/html
readonly EXPECTED_MIGRATION=2026_11_30_011044_create_personal_access_tokens_table
readonly EXPECTED_TABLE=personal_access_tokens
readonly MIGRATION_PATH=database/migrations/${EXPECTED_MIGRATION}.php

# Evita que Laravel recorte los nombres de migración al ancho del terminal.
export COLUMNS=200

log() { echo "===== LIBREAPP MIGRACION: $* ====="; }
fail() { log "FALLIDA: $*. Apache no se inicia"; exit 1; }
trap 'fail "error inesperado en la línea ${LINENO}"' ERR

migration_status() {
    php artisan migrate:status --no-ansi 2>&1
}

pending_of() {
    echo "$1" | awk '$NF == "Pending" { print $1 }'
}

is_ran() {
    echo "$1" | awk -v m="${EXPECTED_MIGRATION}" '$1 == m && $NF == "Ran" { found = 1 } END { exit !found }'
}

start_apache() {
    trap - ERR
    # Permisos de Laravel, igual que en el Dockerfile: artisan se ejecuta como
    # root y podría dejar archivos que Apache (www-data) no puede escribir.
    chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
    chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

    # Comando original del CMD del Dockerfile, sin cambios. El primer ${PORT}
    # va entre comillas simples a propósito: Apache lo expande al arrancar.
    # shellcheck disable=SC2016
    sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf && sed -i "s/<VirtualHost \\*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf && apache2-foreground
}

cd "${APP_DIR}"

log "1/5 php artisan migrate:status"
if ! status_output=$(migration_status); then
    echo "${status_output}"
    fail "migrate:status no se pudo ejecutar"
fi
echo "${status_output}"
pending=$(pending_of "${status_output}")

if [[ -z "${pending}" ]] && is_ran "${status_output}"; then
    log "la migración ya estaba aplicada y no hay pendientes: no se ejecuta nada"
    log "correcto, restaurando permisos e iniciando Apache con el comando original"
    start_apache
    exit 0
fi

log "2/5 condiciones de seguridad"
if [[ "${pending}" != "${EXPECTED_MIGRATION}" ]]; then
    echo "Pendientes encontradas:"
    echo "${pending:-(ninguna)}"
    fail "se esperaba exactamente una migración pendiente: ${EXPECTED_MIGRATION}. No se modificó la base de datos"
fi
if [[ ! -f "${APP_DIR}/${MIGRATION_PATH}" ]]; then
    fail "no existe el archivo ${MIGRATION_PATH}. No se modificó la base de datos"
fi
if ! pretend_output=$(php artisan migrate --pretend --force --no-ansi --path="${MIGRATION_PATH}" 2>&1); then
    echo "${pretend_output}"
    fail "migrate --pretend no se pudo ejecutar. No se modificó la base de datos"
fi
echo "${pretend_output}"
sql_lines=$(echo "${pretend_output}" | grep -cE '^\s*⇂ ' || true)
foreign_sql=$(echo "${pretend_output}" | grep -E '^\s*⇂ ' | grep -cv "\`${EXPECTED_TABLE}\`" || true)
if (( sql_lines == 0 || foreign_sql > 0 )); then
    fail "el SQL no corresponde solo a la tabla ${EXPECTED_TABLE} (sentencias: ${sql_lines}, ajenas: ${foreign_sql}). No se modificó la base de datos"
fi
echo "Condiciones cumplidas: única pendiente ${EXPECTED_MIGRATION}; ${sql_lines} sentencias, todas sobre ${EXPECTED_TABLE}"

log "3/5 php artisan migrate --force (solo ${MIGRATION_PATH})"
if ! php artisan migrate --force --no-ansi --path="${MIGRATION_PATH}"; then
    fail "la migración falló"
fi

log "4/5 verificación posterior"
if ! after_output=$(migration_status); then
    echo "${after_output}"
    fail "migrate:status no se pudo ejecutar tras la migración"
fi
echo "${after_output}"
if ! is_ran "${after_output}" || [[ -n "$(pending_of "${after_output}")" ]]; then
    fail "la migración no quedó registrada como ejecutada o siguen quedando pendientes"
fi
echo "Verificado: ${EXPECTED_MIGRATION} registrada como Ran y sin pendientes"

log "5/5 correcto, restaurando permisos e iniciando Apache con el comando original"
start_apache
