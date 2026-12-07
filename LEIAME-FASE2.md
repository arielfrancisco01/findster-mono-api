# Findster API — Fase 2 (arquitectura base)

## 1. Criar o projecto (no teu computador, PHP >= 8.2, Composer, MySQL)
composer create-project laravel/laravel findster-mono-api "^12.0"
cd findster-mono-api
php artisan install:api          # instala o Sanctum e cria routes/api.php
php artisan config:publish cors  # cria config/cors.php (vamos substituí-lo)
composer require laravel-lang/common
php artisan lang:add pt          # mensagens padrão do Laravel em português (Portugal)

## 2. Copiar os ficheiros deste pacote para dentro do projecto
Substituem: bootstrap/app.php, routes/api.php, config/cors.php, app/Models/User.php
Novos: app/Support, app/Enums, app/Http/Middleware, a migration e tests/Feature/ApiBaseTest.php

## 3. .env (alterar estas chaves)
APP_NAME=Findster
APP_URL=http://localhost:8000
APP_LOCALE=pt
APP_FALLBACK_LOCALE=pt
APP_FAKER_LOCALE=pt_PT
FRONTEND_URL=http://localhost:3000
SANCTUM_STATEFUL_DOMAINS=localhost:3000
SESSION_DOMAIN=localhost
SESSION_DRIVER=database
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=findster
DB_USERNAME=root
DB_PASSWORD=
OCR_DRIVER=

## 4. Base de dados e execução
# criar a base de dados "findster" (utf8mb4) no MySQL, depois:
php artisan migrate
php artisan serve              # http://localhost:8000
# teste: abrir http://localhost:8000/api/v1/ping

## 5. Testes
php artisan test
