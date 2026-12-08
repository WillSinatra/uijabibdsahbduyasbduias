# Sistema Triangular em um contêiner: PHP 8.3 + Apache, servindo só a pasta public/.
# Usado pelo Render (render.yaml), mas roda em qualquer lugar: docker build -t triangular . && docker run -p 8080:8080 triangular
FROM php:8.3-apache

# A imagem oficial já traz pdo_sqlite, mbstring, zlib, iconv e simplexml. Falta ativar o mod_rewrite.
RUN a2enmod rewrite headers \
 && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
 && printf '%s\n' \
    '<Directory /var/www/html/public>' \
    '    AllowOverride All' \
    '    Require all granted' \
    '</Directory>' \
    '# Atrás do proxy com HTTPS (Render): o PHP precisa saber que a conexão é segura (cookies e links absolutos).' \
    'SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on' \
    'ServerName localhost' \
    > /etc/apache2/conf-available/triangular.conf \
 && a2enconf triangular \
 && { echo 'date.timezone=America/Argentina/Buenos_Aires'; echo 'upload_max_filesize=20M'; echo 'post_max_size=25M'; echo 'expose_php=Off'; } > /usr/local/etc/php/conf.d/triangular.ini

WORKDIR /var/www/html
COPY . .
# O app escreve em data/ (banco SQLite, anexos privados, travas das tarefas).
RUN mkdir -p data/privado data/bloqueos && chown -R www-data:www-data data

# O Render informa a porta em $PORT; localmente, 8080.
ENV PORT=8080
EXPOSE 8080
CMD sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf \
 && sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf \
 && exec apache2-foreground
