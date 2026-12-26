<?php

return [
    // URL do frontend; usada nos links dos emails (ex.: recuperação de palavra-passe).
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    // Disco onde ficam as imagens originais. "local" é privado (storage/app/private), sem URL pública.
    'private_disk' => env('FINDSTER_PRIVATE_DISK', 'local'),

    // Chave secreta do índice cego (HMAC) usado para comparar números de documento sem os guardar em claro.
    // Gerar uma vez: php -r "echo base64_encode(random_bytes(32));"
    // Se for perdida ou alterada, correr: php artisan matching:reindex
    // Em produção é obrigatória; em local/testes, se faltar, deriva-se da APP_KEY.
    'blind_index_key' => env('BLIND_INDEX_KEY'),

    // Limites de utilização (pedidos por minuto ou por hora). Editáveis no painel dentro de limites seguros.
    'limits' => [
        'login_per_minute' => 5,
        'auth_per_minute' => 10,
        'public_reads_per_minute' => 60,
        'image_uploads_per_minute' => 20,
        'ocr_runs_per_minute' => 10,
        'number_search_per_hour' => 20,
        'lost_alerts_per_hour' => 10,
    ],

    'uploads' => [
        // Tamanho máximo de cada fotografia, em KB (8192 = 8 MB, igual ao frontend).
        'max_kb' => (int) env('UPLOAD_MAX_KB', 8192),
    ],
];
