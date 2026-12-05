# MK-RSS
Displays RSS Feed from external sources.

Runs on Symfony 7.4.

## Requirements
1. PHP 8.6 or higher
2. Apache

(Runs well on XAMPP, does not require database)

## Docker setup
1. Ensure you have Docker installed
2. Create file named "dockerfile" (without extension)
3. Paste this content into dockerfile
```
FROM php:8.6-apache

RUN a2enmod rewrite expires headers

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        unzip \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libwebp-dev \
        libfreetype6-dev \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-install zip gd \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
```
4. Create file named "docker-compose.yml"
5. Paste this content into docker-compose.yml
```
services:
  web:
    build:
      context: .
      dockerfile: dockerfile
    ports:
      - "8080:80"
    volumes:
      - ./public_html:/var/www/html

```
6. Open terminal
7. Run command "docker compose up --build -d" (rebuild after changing the dockerfile so Apache has rewrite, expires and headers)
8. Clone repository into "public_html" directory
9. Run command to install composer dependencies, eg. "docker exec -it mk-rss-web-1 composer install" in "public_html"
10. Open link http://localhost:8080/public/ in browser

![Alt text](/public/screenshots/homepage_desktop.png?raw=true "Homepage - desktop")
![Alt text](/public/screenshots/homepage_mobile.png?raw=true "Homepage - mobile")
