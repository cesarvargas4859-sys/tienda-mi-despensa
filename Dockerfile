FROM php:8.2-apache

# Instalar extensiones PHP necesarias (MySQL PDO, Zip para Excel .xlsx, GD, mbstring, intl)
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libzip-dev \
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        libonig-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) pdo pdo_mysql zip gd mbstring \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Permitir reglas .htaccess (como la protección de storage/.htaccess)
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Configuración PHP recomendada para subida de comprobantes (máx. 5 MB)
RUN { \
        echo "upload_max_filesize = 8M"; \
        echo "post_max_size = 10M"; \
        echo "memory_limit = 256M"; \
        echo "date.timezone = America/Mexico_City"; \
    } > /usr/local/etc/php/conf.d/tienda.ini

WORKDIR /var/www/html

COPY . /var/www/html

# Permisos de escritura para comprobantes de transferencia y ejecución del entrypoint
RUN mkdir -p /var/www/html/storage/comprobantes_transferencia \
    && chown -R www-data:www-data /var/www/html/storage \
    && chmod -R 775 /var/www/html/storage \
    && sed -i 's/\r$//' /var/www/html/docker/entrypoint.sh \
    && chmod +x /var/www/html/docker/entrypoint.sh

EXPOSE 8080

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
