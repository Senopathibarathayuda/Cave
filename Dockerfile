FROM php:8.4-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libpq-dev libonig-dev libxml2-dev libzip-dev libicu-dev && docker-php-ext-install pdo_pgsql mbstring dom xml zip intl && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer create-project --prefer-dist --no-interaction --no-scripts laravel/laravel . '^12.0' && rm -f database/migrations/*.php tests/Feature/ExampleTest.php
COPY app/ app/
COPY database/ database/
COPY resources/ resources/
COPY routes/ routes/
COPY public/ public/
COPY tests/ tests/
RUN sed -i '/name="DB_CONNECTION"/d; /name="DB_DATABASE"/d' phpunit.xml
COPY docker-start.sh /usr/local/bin/sela-start
RUN chmod +x /usr/local/bin/sela-start && composer dump-autoload --optimize --no-interaction
EXPOSE 8000
CMD ["/usr/local/bin/sela-start"]
