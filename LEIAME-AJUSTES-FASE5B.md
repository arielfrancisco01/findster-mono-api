# Ajustes da Fase 5B + Google Vision com conta de serviço

## 1. PROTEGER A CHAVE (fazer primeiro)
a) Mover o ficheiro .json para FORA da pasta do projecto, por exemplo:
     C:\Users\Ariel Francisco\secrets\findster-vision.json
b) Acrescentar ao .gitignore do projecto (por segurança, caso volte a ficar dentro da pasta):
     findster-*.json
     /credentials/
c) Verificar se já foi para o Git:   git log --all --oneline -- "findster-517021-*.json"
   Se aparecer algum commit, ou se o repositório já foi enviado para o GitHub com o ficheiro,
   TRATE A CHAVE COMO COMPROMETIDA: no Google Cloud > IAM e administração > Contas de serviço >
   a conta > Chaves > eliminar a chave e criar uma nova.

## 2. .env  (a variável do PowerShell só vale nessa janela; o Laravel lê o .env)
OCR_DRIVER=google
GOOGLE_APPLICATION_CREDENTIALS="C:/Users/Ariel Francisco/secrets/findster-vision.json"
(barras normais e aspas, por causa dos espaços no caminho)
Depois:  php artisan config:clear

## 3. Requisitos no Google Cloud
- API "Cloud Vision API" activada no projecto
- Faturação (billing) associada ao projecto (o Vision exige-a, mesmo dentro das 1000 unidades gratuitas/mês)
- Se der erro 403/PERMISSION_DENIED: ver storage/logs/laravel.log (linhas ocr.google_*)

## 4. Testar o motor sem passar pela API
php artisan ocr:test "C:/Users/Ariel Francisco/Downloads/WhatsApp Image 2026-12-07 at 23.32.22.jpeg"
(usar apenas documentos fictícios ou de teste)

## 5. Copiar os ficheiros do pacote por cima dos existentes e correr: php artisan test
