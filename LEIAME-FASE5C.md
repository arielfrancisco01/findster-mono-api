# Findster API — Fase 5C (imagem pública protegida e publicação automática de achados)

## Instalar
1. Copiar os ficheiros por cima dos existentes (substituem Document.php, DocumentService.php,
   PublicDocumentResource.php, PublicDocumentController.php e routes/api.php).
2. Não há migrations novas.
3. php artisan test

## Requisito: extensão GD do PHP
No Windows (XAMPP/Laragon/PHP puro) abrir o php.ini e confirmar que NÃO está comentada:
    extension=gd
Verificar com:  php -m | findstr /i gd
Sem GD, os achados ficam em "em_verificacao" (a imagem pública não é gerada) e os testes da imagem são ignorados.

## Fluxo de um achado
1. POST /documents {"kind":"found"}              -> rascunho
2. POST /documents/{code}/image                  -> fotografia (privada)
3. POST /documents/{code}/ocr {"consent":true}   -> leitura (guarda as caixas das palavras)
4. POST /documents/{code}/ocr/accept             -> o utilizador confirma os dados
5. PATCH + POST /documents/{code}/submit         -> se a imagem pública for gerada: "publicado"; senão "em_verificacao"
6. GET  /public/found/{code}/image               -> imagem pública (sem autenticação)
