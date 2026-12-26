<?php

/*
|--------------------------------------------------------------------------
| Correspondências entre perdidos e achados (Fase 6)
|--------------------------------------------------------------------------
| Todos os valores abaixo são pontos de partida a ajustar com dados reais.
| A pontuação final vai de 0 a 100.
*/
return [
    'weights' => [
        // Número do documento EXACTAMENTE igual (encontrado através do índice cego). Sem ele não há correspondência.
        'identifier' => 55,
        // Nome: o peso é multiplicado pela semelhança (0 a 1).
        'name' => 35,
        // Outros campos iguais nos dois registos (ex.: data de nascimento, filiação).
        'secondary' => 15,
        // Contexto (opcional: num perdido a data e a zona podem não ser conhecidas).
        'municipality' => 5,
        'date' => 5,
    ],

    // Penalizações: indícios de que se trata de pessoas diferentes apesar de o número coincidir.
    'penalties' => [
        'strict_field_mismatch' => 10, // por campo "estrito" diferente
    ],

    // Campos que, quando existem nos dois registos e são diferentes, penalizam a pontuação.
    'strict_fields' => ['data_nascimento'],

    // Pontuação mínima de cada classe.
    'thresholds' => [
        'forte' => 85,
        'provavel' => 55,
        'fraca' => 35,
    ],

    // Semelhança mínima do nome (0 a 1) para contar como sinal.
    'name_min_similarity' => 0.6,

    // O achado é posterior à perda: aceita-se uma tolerância (datas aproximadas) e uma janela máxima.
    'tolerance_days' => 7,
    'window_days' => 365,

    // Máximo de achados com o mesmo número comparados por pesquisa.
    'max_candidates' => 500,
];
