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
    '# Segurança: o servidor não revela versão, não lista pastas, não aceita TRACE e não entrega arquivos ocultos ou de código.' \
    'ServerTokens Prod' \
    'ServerSignature Off' \
    'TraceEnable Off' \
    'FileETag None' \
    '<Directory /var/www/html>' \
    '    Options -Indexes -Includes -ExecCGI' \
    '</Directory>' \
    '<FilesMatch "^\.|\.(sqlite|sqlite-.*|bak|old|orig|swp|ini|log|sh|sql|md|lock|dist)$|~$">' \
    '    Require all denied' \
    '</FilesMatch>' \
    'LimitRequestBody 27262976' \
    > /etc/apache2/conf-available/triangular.conf \
 && a2enconf triangular \
 && { echo 'date.timezone=America/Argentina/Buenos_Aires'; echo 'upload_max_filesize=20M'; echo 'post_max_size=25M'; echo 'expose_php=Off'; \
      echo 'display_errors=Off'; echo 'display_startup_errors=Off'; echo 'log_errors=On'; echo 'allow_url_include=Off'; \
      echo 'session.use_strict_mode=1'; echo 'session.use_only_cookies=1'; echo 'session.cookie_httponly=1'; echo 'session.cookie_samesite=Lax'; \
      echo 'max_input_vars=5000'; echo 'max_execution_time=60'; echo 'memory_limit=256M'; } > /usr/local/etc/php/conf.d/triangular.ini \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

WORKDIR /var/www/html
COPY . .
# O app escreve em data/ (banco SQLite, anexos privados, travas das tarefas).
# O código fica somente leitura para o usuário do Apache: uma falha no app não consegue alterar os arquivos PHP.
RUN mkdir -p data/privado data/bloqueos public/uploads \
 && chown -R root:root /var/www/html && chmod -R a-w,u+w /var/www/html \
 && chown -R www-data:www-data data public/uploads

# O Render informa a porta em $PORT; localmente, 8080.
ENV PORT=8080
EXPOSE 8080
CMD sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf \
 && sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf \
 && exec apache2-foreground
