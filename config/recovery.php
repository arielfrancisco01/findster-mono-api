<?php

return [
    // Pedidos em curso (pendente, em análise, a aguardar informação ou aprovado) por utilizador.
    'max_open_per_user' => 5,

    // Dias que o requerente tem para ir buscar o documento depois da aprovação; depois o pedido expira
    // e o documento volta a ficar disponível.
    'collect_days' => 15,

    // Limites de texto (caracteres).
    'max_answer_length' => 1000,
    'max_message_length' => 1000,
];
