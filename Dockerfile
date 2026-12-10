# Etapa 1: compilar los archivos frontend
FROM node:22-alpine AS frontend

WORKDIR /app

COPY package*.json ./
RUN npm install

COPY . .
RUN npm run build


# Etapa 2: preparar Laravel y Apache
FROM php:8.3-apache

RUN apt-get update && apt-get install -y \
    git unzip zip libicu-dev libzip-dev libonig-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql intl zip mbstring gd \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Instalar Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Directorio de Laravel
WORKDIR /var/www/html

# Copiar el proyecto
COPY . .

# Certificado SSL de TiDB Cloud
ENV MYSQL_ATTR_SSL_CA=/var/www/html/certs/isrgrootx1.pem

# Copiar frontend compilado
COPY --from=frontend /app/public/build ./public/build

# Instalar dependencias PHP
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Configurar Apache para usar la carpeta public de Laravel
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" \
    /etc/apache2/sites-available/000-default.conf \
    /etc/apache2/apache2.conf

# Permitir .htaccess de Laravel
RUN sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Crear directorios necesarios para Laravel de forma explícita
RUN mkdir -p /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/cache \
    /var/www/html/storage/framework/views \
    /var/www/html/bootstrap/cache

# Asignar permisos correctos al usuario de Apache (www-data) de forma absoluta
RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Puerto de Render
ENV PORT=10000
EXPOSE 10000

# Aplicar migraciones pendientes e iniciar Apache con el puerto dinámico de Render
# (ver docker/render/start.sh).
CMD ["/var/www/html/docker/render/start.sh"]
