#!/bin/sh
set -eu

# If a custom command is supplied (e.g. Render Cron Job running
# `php /var/www/html/scripts/publish_scheduled.php`), execute it directly
# and exit instead of starting Apache.
if [ "$#" -gt 0 ]; then
    exec "$@"
fi

PORT="${PORT:-10000}"

# Bind Apache to Render-assigned $PORT
sed -ri "s/Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Recreate upload subdirectories & security .htaccess if masked by a Persistent Disk mount
UPLOAD_ROOT="/var/www/html/uploads"
mkdir -p "${UPLOAD_ROOT}/avatars" "${UPLOAD_ROOT}/covers"

if [ -f /etc/blueink/uploads.htaccess ]; then
    cp -f /etc/blueink/uploads.htaccess "${UPLOAD_ROOT}/.htaccess"
    chmod 644 "${UPLOAD_ROOT}/.htaccess"
fi

# Ensure Apache (www-data) owns and can write to upload directories
chown -R www-data:www-data "${UPLOAD_ROOT}"
chmod 755 "${UPLOAD_ROOT}" "${UPLOAD_ROOT}/avatars" "${UPLOAD_ROOT}/covers"

# Validate Apache configuration before starting
apache2ctl configtest

exec apache2-foreground
