FROM php:8.2-apache
RUN docker-php-ext-install mysqli
# clean URLs (.htaccess) + upload folder outside the public web root
RUN a2enmod rewrite && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf
RUN mkdir -p /var/www/uploads && chown www-data:www-data /var/www/uploads
# PHPMailer (Gmail sending). Installed outside /var/www/html because docker-compose mounts the project folder over it;
# includes/mailer.php looks in /opt/mailer/vendor automatically.
RUN apt-get update && apt-get install -y --no-install-recommends unzip git && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
# Newer Composer refuses PHPMailer 6.9-6.12 (security advisories), so fall back to the newest safe release.
# PHPMailer is optional: if it cannot be installed at all, includes/mailer.php uses its built-in SMTP client and the build still succeeds.
RUN mkdir -p /opt/mailer && cd /opt/mailer && (composer require phpmailer/phpmailer:^6.9 --no-interaction --no-progress --prefer-dist || composer require phpmailer/phpmailer --no-interaction --no-progress --prefer-dist || echo "PHPMailer not installed: using the built-in SMTP client")
