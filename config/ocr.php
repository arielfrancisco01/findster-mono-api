<?php

return [
    // Motor activo: none | tesseract | google | fake. Definido no .env (OCR_DRIVER).
    // "none" desactiva o reconhecimento automático; o registo manual continua a funcionar.
    'driver' => env('OCR_DRIVER', 'none'),

    // Abaixo desta confiança (0 a 1) o campo é marcado para o utilizador confirmar com atenção.
    'min_confidence' => (float) env('OCR_MIN_CONFIDENCE', 0.7),

    'drivers' => [
        'tesseract' => [
            // No Windows use barras normais: 'C:/Program Files/Tesseract-OCR/tesseract.exe'
            'binary' => env('TESSERACT_PATH', 'tesseract'),
            'lang' => env('TESSERACT_LANG', 'por'),
            // Pasta que contém por.traineddata (opcional se o Tesseract já a encontra).
            'tessdata' => env('TESSERACT_TESSDATA'),
            'psm' => (int) env('TESSERACT_PSM', 11),
            'timeout' => (int) env('TESSERACT_TIMEOUT', 60),
        ],

        'google' => [
            // A chave fica só no servidor. Nunca no frontend.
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
