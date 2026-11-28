FROM docker.io/library/node:22-bookworm-slim AS frontend

RUN npm install --prefix /opt/homecrop-assets --no-save --package-lock=false \
    jquery@3.7.1 \
    bootstrap@4.6.2 \
    jquery.easing@1.4.1 \
    datatables.net@1.13.11 \
    datatables.net-bs4@1.13.11 \
    @fortawesome/fontawesome-free@6.7.2

FROM docker.io/library/php:8.2-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl tzdata \
    && docker-php-ext-install pdo_mysql mysqli \
    && a2enmod rewrite \
    && printf 'ServerName localhost\n' > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername \
    && printf '%s\n' 'SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1' > /etc/apache2/conf-available/authorization.conf \
    && a2enconf authorization \
    && rm -rf /var/lib/apt/lists/*

ENV TZ=America/Bogota
RUN ln -snf /usr/share/zoneinfo/America/Bogota /etc/localtime \
    && printf 'America/Bogota\n' > /etc/timezone \
    && printf 'date.timezone=America/Bogota\n' > /usr/local/etc/php/conf.d/timezone.ini

WORKDIR /var/www/html

COPY . /var/www/html/

COPY --from=frontend /opt/homecrop-assets/node_modules/jquery/dist/jquery.min.js /var/www/html/dashboard/vendor/jquery/jquery.min.js
COPY --from=frontend /opt/homecrop-assets/node_modules/bootstrap/dist/css/bootstrap.min.css /var/www/html/dashboard/vendor/bootstrap/css/bootstrap.min.css
COPY --from=frontend /opt/homecrop-assets/node_modules/bootstrap/dist/js/bootstrap.bundle.min.js /var/www/html/dashboard/vendor/bootstrap/js/bootstrap.bundle.min.js
COPY --from=frontend /opt/homecrop-assets/node_modules/jquery.easing/jquery.easing.min.js /var/www/html/dashboard/vendor/jquery-easing/jquery.easing.min.js
COPY --from=frontend /opt/homecrop-assets/node_modules/datatables.net/js/jquery.dataTables.min.js /var/www/html/dashboard/vendor/datatables/jquery.dataTables.min.js
COPY --from=frontend /opt/homecrop-assets/node_modules/datatables.net-bs4/js/dataTables.bootstrap4.min.js /var/www/html/dashboard/vendor/datatables/dataTables.bootstrap4.min.js
COPY --from=frontend /opt/homecrop-assets/node_modules/datatables.net-bs4/css/dataTables.bootstrap4.min.css /var/www/html/dashboard/vendor/datatables/dataTables.bootstrap4.min.css
COPY --from=frontend /opt/homecrop-assets/node_modules/@fortawesome/fontawesome-free/css/all.min.css /var/www/html/dashboard/vendor/fontawesome-free/css/all.min.css
COPY --from=frontend /opt/homecrop-assets/node_modules/@fortawesome/fontawesome-free/webfonts /var/www/html/dashboard/vendor/fontawesome-free/webfonts

RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
