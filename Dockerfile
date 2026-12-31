# RateDrift — Production Container Image (Apache + PHP 8.2)
# Supports Docker Compose, Render, Railway, Fly.io, and any OCI runtime.

FROM php:8.2-apache

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    PORT=80

# Install only required build libs + curl for container HEALTHCHECK
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        curl \
        libcurl4-openssl-dev \
        libonig-dev \
        libxml2-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql \
    && (php -m | grep -qi '^mbstring$' || docker-php-ext-install -j"$(nproc)" mbstring) \
    && (php -m | grep -qi '^curl$' || docker-php-ext-install -j"$(nproc)" curl) \
    && (php -m | grep -qi '^xml$' || docker-php-ext-install -j"$(nproc)" xml) \
    && (php -m | grep -qi '^simplexml$' || docker-php-ext-install -j"$(nproc)" simplexml) \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Configure Apache DocumentRoot to /var/www/html/public with AllowOverride All
RUN sed -ri -e 's!DocumentRoot[[:space:]]+/var/www/html!DocumentRoot ${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!<Directory /var/www/>!<Directory ${APACHE_DOCUMENT_ROOT}>!g' /etc/apache2/apache2.conf \
    && printf '%s\n' \
        'ServerTokens Prod' \
        'ServerSignature Off' \
        'TraceEnable Off' \
        '<Directory /var/www/html/public>' \
        '    Options -Indexes +FollowSymLinks' \
        '    AllowOverride All' \
        '    Require all granted' \
        '</Directory>' \
        > /etc/apache2/conf-available/ratedrift-security.conf \
    && a2enconf ratedrift-security

# Hardened production PHP defaults
RUN printf '%s\n' \
    'expose_php = Off' \
    'display_errors = Off' \
    'display_startup_errors = Off' \
    'log_errors = On' \
    'error_reporting = E_ALL' \
    'date.timezone = UTC' \
    'session.use_strict_mode = 1' \
    'session.use_only_cookies = 1' \
    'session.cookie_httponly = 1' \
    'upload_max_filesize = 2M' \
    'post_max_size = 2M' \
    'memory_limit = 128M' \
    > /usr/local/etc/php/conf.d/ratedrift.ini

WORKDIR /var/www/html

# Copy application source (secrets & local artifacts excluded via .dockerignore)
COPY . /var/www/html

# Least-privilege permissions: allow Apache (www-data) to write .env (root dir)
# and config/installed.lock (config dir) if web installer is run, while keeping
# PHP source files read-only to www-data.
RUN chown -R root:root /var/www/html \
    && find /var/www/html -type d -exec chmod 0755 {} \; \
    && find /var/www/html -type f -exec chmod 0644 {} \; \
    && chown root:www-data /var/www/html /var/www/html/config \
    && chmod 0775 /var/www/html /var/www/html/config \
    && cp /var/www/html/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh \
    && sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod 0755 /usr/local/bin/docker-entrypoint.sh

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${PORT:-80}/health.php" || exit 1

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["apache2-foreground"]
