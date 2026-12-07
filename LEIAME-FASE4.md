# Findster API — Fase 4 (gestão de documentos)

## Instalar
1. Copiar os ficheiros para o projecto. Substituem: config/findster.php, routes/api.php, database/seeders/DatabaseSeeder.php.
2. php artisan migrate
3. php artisan db:seed          # municípios, tipos de documento (campos e perguntas) e, só em ambiente local, admin@findster.ao / Admin12345
4. php artisan test

## Requisitos PHP
- extensão fileinfo activa (validação do tipo real do ficheiro)
- upload_max_filesize e post_max_size >= 10M no php.ini (o limite da aplicação é 8 MB: UPLOAD_MAX_KB no .env)

## .env (opcional)
UPLOAD_MAX_KB=8192

## Teste manual (Postman)
POST /api/v1/documents            {"kind":"lost","document_type_id":1}
PATCH /api/v1/documents/P-1001    {"event_date":"2026-12-01","municipality_id":1,"neighbourhood":"Zango","fields":{"nome":"Ana Bengui"}}
POST /api/v1/documents/P-1001/submit  {"truthful":true}
GET  /api/v1/public/lost
