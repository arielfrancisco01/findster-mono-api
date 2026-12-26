<?php

use App\Services\Ocr\Extractors\BilheteIdentidadeExtractor;
use App\Services\Ocr\Extractors\CartaConducaoExtractor;
use App\Services\Ocr\Extractors\PassaporteExtractor;

/*
|--------------------------------------------------------------------------
| Reconhecimento por tipo de documento
|--------------------------------------------------------------------------
| 1.º andar — VALIDAR O TIPO: cada tipo tem marcadores (frases do próprio documento, em português e
|             inglês) com um peso. Um tipo só conta como presente na fotografia se a soma chegar ao mínimo.
| 2.º andar — EXTRAIR OS DADOS: cada tipo tem o seu extractor, com regras próprias do seu desenho.
|             Só corre depois de o tipo estar confirmado.
|
| As frases são comparadas sem acentos, em minúsculas e sem espaços.
*/
return [
    // Soma mínima dos pesos para o tipo contar como presente (uma palavra solta não chega).
    'min_score' => 2,

    // Rotações tentadas (por esta ordem) quando não se reconhece nenhum tipo na fotografia tal como está.
    'rotations' => [90, 270, 180],

    'types' => [
        'bilhete_identidade' => [
            'extractor' => BilheteIdentidadeExtractor::class,
            'markers' => [
                'bilhete de identidade' => 3,
                'cidadao nacional' => 3,
                'identidade de cidadao' => 2,
            ],
        ],

        'passaporte' => [
            'extractor' => PassaporteExtractor::class,
            'markers' => [
                'passaporte' => 3,
                'passport' => 3,
                'given names' => 1,
                'surname' => 1,
                'apelido' => 1,
            ],
            // Linha MRZ: começa por «P», um carácter de tipo e o código do país (PNAGO..., P<AGO...).
            'mrz_marker_weight' => 2,
            // Faz uma segunda leitura, só da zona da MRZ (recorte e só caracteres válidos). A MRZ vem em fonte
            // própria e a leitura geral costuma truncá-la; com os dígitos de controlo, a dedicada confirma os dados.
            'dedicated_mrz' => true,
        ],

        'carta_conducao' => [
            'extractor' => CartaConducaoExtractor::class,
            'markers' => [
                'carta de conducao' => 3,
                'driving licence' => 3,
                'driving license' => 3,
                'conducao' => 1,
                'driving' => 1,
                'licence' => 1,
            ],
        ],
    ],
];
