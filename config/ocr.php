<?php

return [
    // Motor activo: none | tesseract | google | fake. Definido no .env (OCR_DRIVER).
    // "none" desactiva o reconhecimento automático; o registo manual continua a funcionar.
    'driver' => env('OCR_DRIVER', 'none'),

    // Um achado cujo tipo o OCR não reconheceu na fotografia não é publicado sozinho:
    // fica em verificação até a equipa o validar. Editável no painel.
    'review_unrecognised_type' => (bool) env('OCR_REVIEW_UNRECOGNISED_TYPE', true),

    // Abaixo desta confiança (0 a 1) o campo é marcado para o utilizador confirmar com atenção.
    'min_confidence' => (float) env('OCR_MIN_CONFIDENCE', 0.7),

    // Palavras com confiança abaixo disto são descartadas antes de juntar as leituras.
    'min_word_confidence' => (float) env('OCR_MIN_WORD_CONFIDENCE', 0.3),

    'drivers' => [
        'tesseract' => [
            // No Windows use barras normais: 'C:/Program Files/Tesseract-OCR/tesseract.exe'
            'binary' => env('TESSERACT_PATH', 'tesseract'),
            'lang' => env('TESSERACT_LANG', 'por'),
            // Pasta que contém por.traineddata (opcional se o Tesseract já a encontra).
            'tessdata' => env('TESSERACT_TESSDATA'),
            'psm' => (int) env('TESSERACT_PSM', 11),
            'timeout' => (int) env('TESSERACT_TIMEOUT', 60),
            // Duas leituras (normal + binarização adaptativa Sauvola) fundidas. Mais precisa, ~2x mais lenta.
            'multi_pass' => filter_var(env('TESSERACT_MULTI_PASS', true), FILTER_VALIDATE_BOOLEAN),
            // Fotografias pequenas (largura abaixo de upscale_below, em píxeis): lê-se também uma cópia ampliada
            // (upscale_factor vezes) em tons de cinzento. Recupera texto pequeno ou colorido; custa mais uma leitura.
            'upscale' => filter_var(env('TESSERACT_UPSCALE', true), FILTER_VALIDATE_BOOLEAN),
            'upscale_below' => (int) env('TESSERACT_UPSCALE_BELOW', 1400),
            'upscale_factor' => (int) env('TESSERACT_UPSCALE_FACTOR', 2),
        ],

        'google' => [
            // Recomendado: ficheiro .json da conta de serviço (guardar FORA do repositório).
            // Use barras normais e aspas no .env: "C:/Users/Nome/secrets/findster-vision.json"
            'credentials' => env('GOOGLE_APPLICATION_CREDENTIALS'),
            // Alternativa mais simples (menos segura): chave de API.
            'key' => env('GOOGLE_VISION_API_KEY'),
            'timeout' => (int) env('GOOGLE_VISION_TIMEOUT', 30),
        ],

        // Texto fictício para demonstrações e testes sem motor instalado.
        'fake' => [
            'lines' => [
                'REPÚBLICA DE ANGOLA', 'BILHETE DE IDENTIDADE',
                'NOME', 'TERESA DOMINGAS MUKUAXI',
                'N.º', '004872913LA042',
                'NASCIMENTO', '12/03/1991',
                'FILIAÇÃO', 'ALBERTO MUKUAXI E JOANA NDALA',
            ],
        ],
    ],
];
