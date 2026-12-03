#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

# Ajustar Apache al puerto dinámico que asigna Railway
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Asegurar permisos del directorio de comprobantes
mkdir -p /var/www/html/storage/comprobantes_transferencia
chown -R www-data:www-data /var/www/html/storage

# Inicializar tablas y cuentas base en MySQL si es el primer despliegue
php /var/www/html/database/bootstrap_railway.php || true

exec apache2-foreground
