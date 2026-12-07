<?php

return [
    // URL do frontend; usada nos links dos emails (ex.: recuperação de palavra-passe).
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    // Disco onde ficam as imagens originais. "local" é privado (storage/app/private), sem URL pública.
    'private_disk' => env('FINDSTER_PRIVATE_DISK', 'local'),

    'uploads' => [
        // Tamanho máximo de cada fotografia, em KB (8192 = 8 MB, igual ao frontend).
        'max_kb' => (int) env('UPLOAD_MAX_KB', 8192),
    ],
];
