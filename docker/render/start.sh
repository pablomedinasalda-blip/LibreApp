#!/bin/bash
#
# Arranque del contenedor en Render.
#
# Render Free no ofrece "Pre-Deploy Command" ni Shell, así que las
# migraciones se aplican aquí, antes de iniciar Apache:
# - Ya fueron revisadas (pull request) y probadas contra TiDB antes de desplegarse.
# - --isolated usa un bloqueo en la base de datos: nunca se ejecutan dos a la vez.
# - Si una migración falla, el contenedor termina con código 1 y Apache no se
#   inicia; Render marca el despliegue como fallido y mantiene la versión anterior.
# - Al reiniciar o despertar el servicio, migrate no hace nada ("Nothing to migrate").

set -Eeuo pipefail

cd /var/www/html

echo "===== LIBREAPP ARRANQUE: php artisan migrate --force --isolated ====="
if ! php artisan migrate --force --isolated --no-interaction; then
    echo "===== LIBREAPP ARRANQUE: FALLÓ LA MIGRACIÓN. Apache no se inicia ====="
    exit 1
fi

# Permisos de Laravel, igual que en el Dockerfile: artisan se ejecuta como root.
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

echo "===== LIBREAPP ARRANQUE: iniciando Apache ====="
# Puerto dinámico de Render (mismo comando que usaba el CMD original).
# shellcheck disable=SC2016
sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf
sed -i "s/<VirtualHost \\*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
exec apache2-foreground
