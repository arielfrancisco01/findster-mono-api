<?php

/*
|--------------------------------------------------------------------------
| Formato do número de cada tipo de documento (primeira versão: 3 tipos)
|--------------------------------------------------------------------------
| O padrão aplica-se ao número NORMALIZADO: maiúsculas, sem espaços nem hífenes.
| «hyphen» indica que o formato oficial escreve um hífen entre as letras e os algarismos.
*/
return [
    // Tipos suportados nesta versão; os restantes ficam inactivos.
    'supported' => ['bilhete_identidade', 'passaporte', 'carta_conducao'],

    // Regra para um tipo sem formato definido: 6 a 20 letras ou algarismos.
    'default' => [
        'pattern' => '^[A-Z0-9]{6,20}$',
        'example' => null,
        'hint' => 'Entre 6 e 20 letras ou algarismos.',
        'hyphen' => false,
    ],

    'types' => [
        // 14 caracteres: 9 algarismos + 2 letras + 3 algarismos.
        // O algoritmo dos caracteres de controlo não está documentado: valida-se só a estrutura.
        'bilhete_identidade' => [
            'pattern' => '^\d{9}[A-Z]{2}\d{3}$',
            'example' => '123456789LA012',
            'hint' => '9 algarismos, 2 letras e 3 algarismos (14 caracteres).',
            'hyphen' => false,
        ],

        // Modelos actuais: 2 letras + 7 algarismos. Modelos anteriores: 1 letra + 7 algarismos.
        'passaporte' => [
            'pattern' => '^[A-Z]{1,2}\d{7}$',
            'example' => 'AB1234567',
            'hint' => '2 letras e 7 algarismos (modelos anteriores: 1 letra e 7 algarismos, ex.: A1234567).',
            'hyphen' => false,
        ],

        // Prefixo de 2 ou 3 letras (série geográfica), hífen e algarismos.
        // Aceitam-se 5 ou 6 algarismos: existem cartas reais com 5 (ex.: prefixo de 2 letras + 5 algarismos).
        'carta_conducao' => [
            'pattern' => '^[A-Z]{2,3}\d{5,6}$',
            'example' => 'LD-123143',
            'hint' => 'Prefixo de 2 ou 3 letras, hífen e 5 ou 6 algarismos (ex.: LD-123143).',
            'hyphen' => true,
        ],
    ],
];
