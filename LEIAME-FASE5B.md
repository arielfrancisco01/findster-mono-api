# Findster API — Fase 5B (camada OCR independente do motor)

## Instalar
1. Copiar os ficheiros para o projecto. Substituem: bootstrap/providers.php, routes/api.php,
   database/seeders/DocumentTypeSeeder.php, app/Models/DocumentType.php, app/Models/DocumentTypeField.php.
2. php artisan migrate
3. php artisan db:seed --class=DocumentTypeSeeder      # actualiza rótulos/padrões OCR dos tipos
4. php artisan test

## Escolher o motor (.env)  — nenhum é obrigatório; sem OCR_DRIVER o registo manual continua a funcionar
OCR_DRIVER=none          # none | tesseract | google | fake

# Tesseract no Windows (instalar com o idioma Portuguese). Use BARRAS NORMAIS nos caminhos:
OCR_DRIVER=tesseract
TESSERACT_PATH="C:/Program Files/Tesseract-OCR/tesseract.exe"
TESSERACT_TESSDATA="C:/Program Files/Tesseract-OCR/tessdata"

# Google Cloud Vision (a imagem é enviada à Google; 1000 unidades/mês gratuitas)
OCR_DRIVER=google
GOOGLE_VISION_API_KEY=...

# Demonstração sem instalar nada (devolve um BI fictício)
OCR_DRIVER=fake

Depois de alterar o .env:  php artisan config:clear

## Fluxo da API (achado)
POST /api/v1/documents {"kind":"found"}                      -> rascunho
POST /api/v1/documents/{code}/image  (multipart: image)      -> fotografia
POST /api/v1/documents/{code}/ocr {"consent":true}           -> leitura + campos sugeridos
POST /api/v1/documents/{code}/ocr/accept {"document_type_id":1,"fields":{...}}  -> utilizador confirma/corrige
POST /api/v1/documents/{code}/submit {"truthful":true}
