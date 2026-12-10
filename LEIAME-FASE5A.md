# Fase 5A — Diagnóstico do cPanel e benchmark de OCR

## 1. Diagnóstico do alojamento (5 minutos)
Cópia de `cpanel-check.php` para o cPanel e execução (ver instruções no topo do ficheiro).
Envie o resultado completo (sem a chave). Pode apagar o ficheiro depois.

## 2. Benchmark no seu computador (Windows)
1. Instalar Python 3.10+ (https://www.python.org) e marcar "Add to PATH".
2. Instalar o Tesseract (build UB Mannheim) e, no instalador, seleccionar o idioma "Portuguese".
   Caminho habitual: C:\Program Files\Tesseract-OCR\tesseract.exe
3. No PowerShell, dentro da pasta ocr-benchmark:
     python -m venv .venv ; .\.venv\Scripts\Activate.ps1
     pip install opencv-python numpy pillow
     python generate.py                 # opcional: já vêm 28 imagens fictícias geradas
     python bench.py --engines tesseract tesseract_prep tesseract_deskew
4. Motores opcionais (descarregam modelos, são pesados; testar um de cada vez):
     pip install easyocr                 -> python bench.py --engines easyocr
     pip install paddleocr paddlepaddle  -> python bench.py --engines paddleocr
5. Google Cloud Vision (opcional; 1000 unidades/mês gratuitas):
     pip install google-cloud-vision
     $env:GOOGLE_APPLICATION_CREDENTIALS="C:\caminho\chave.json"
     python bench.py --engines google
6. Resultados em summary.md e results.csv.

## 3. Imagens reais (muito importante)
As 28 imagens incluídas são sintéticas e "limpas" (fundo simples, fonte nítida): servem para comparar motores
de forma repetível, mas são mais fáceis do que fotografias reais. Para a decisão final, acrescente à pasta
images/ fotografias de TESTE de documentos fictícios ou de colegas que autorizem (nunca documentos de terceiros
sem autorização), tiradas com telemóvel em condições reais, e registe o valor esperado em ground_truth.json.
