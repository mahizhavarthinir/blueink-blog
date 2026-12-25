# BlueInk Blog — Production Container Image (Render + AWS RDS MariaDB 10.11)
FROM php:8.4-apache

# Install required OS libraries, CA certificates, and PHP extensions
# Note: dom, xml, libxml, fileinfo, openssl, session, filter, hash, json are built into php:8.4-apache
RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        libonig-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring \
    && rm -rf /var/lib/apt/lists/*

# Fetch official AWS RDS global TLS root CA bundle for strict certificate verification
RUN curl -fsSL https://truststore.pki.rds.amazonaws.com/global/global-bundle.pem \
        -o /etc/ssl/certs/aws-rds-global-bundle.pem \
    && chmod 644 /etc/ssl/certs/aws-rds-global-bundle.pem

# Enable Apache mod_rewrite and allow root & uploads .htaccess rules
# Update Debian's default security.conf directly so it cannot override ServerTokens/ServerSignature
RUN a2enmod rewrite \
    && sed -ri 's/^ServerTokens .*/ServerTokens Prod/; s/^ServerSignature .*/ServerSignature Off/' /etc/apache2/conf-available/security.conf \
    && printf '<Directory /var/www/html>\n    Options -Indexes +FollowSymLinks\n    AllowOverride All\n    Require all granted\n</Directory>\nServerTokens Prod\nServerSignature Off\n' \
        > /etc/apache2/conf-available/blueink-security.conf \
    && a2enconf blueink-security

# Install hardened production PHP configuration
COPY docker/php-prod.ini /usr/local/etc/php/conf.d/99-blueink-prod.ini

# Preserve uploads/.htaccess template outside /var/www/html/uploads
# so Persistent Disk mounts cannot mask it on startup
RUN mkdir -p /etc/blueink
COPY uploads/.htaccess /etc/blueink/uploads.htaccess

# Copy application source
WORKDIR /var/www/html
COPY . /var/www/html

# Ensure docker/ directory is not served and prepare entrypoint with LF endings
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh \
    && rm -rf /var/www/html/docker \
    && mkdir -p /var/www/html/uploads/avatars /var/www/html/uploads/covers \
    && chown -R www-data:www-data /var/www/html/uploads

# Render injects $PORT (defaults to 10000)
ENV PORT=10000 \
    DB_SSL_CA=/etc/ssl/certs/aws-rds-global-bundle.pem \
    DB_SSL_VERIFY=1

EXPOSE 10000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
