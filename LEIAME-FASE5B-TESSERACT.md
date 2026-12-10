# Tesseract com duas leituras + valores em várias linhas

## Instalar
1. Copiar os ficheiros do pacote por cima dos existentes (substituem TesseractOcrService, FieldExtractor,
   DocumentTypeField, config/ocr.php e DocumentTypeSeeder).
2. php artisan migrate
3. php artisan db:seed --class=DocumentTypeSeeder
4. php artisan config:clear
5. php artisan test

## Opções (.env, todas opcionais)
TESSERACT_MULTI_PASS=true        # false = só a leitura normal (mais rápida, menos precisa)
OCR_MIN_WORD_CONFIDENCE=0.3

## Testar
php artisan ocr:test "C:/caminho/imagem.jpg"
