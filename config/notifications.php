<?php

return [
    // Tentativas de envio de cada email (a primeira conta como tentativa). Editável no painel.
    'max_attempts' => 5,

    // Quantos emails se enviam por execução do comando agendado. Editável no painel.
    'batch_size' => 50,

    // Dias antes do fim do prazo de levantamento em que se envia o lembrete (0 desliga). Editável no painel.
    'collect_reminder_days' => 3,

    // Espera, em minutos, antes de cada nova tentativa (1.ª falha, 2.ª, 3.ª...). A última repete-se.
    'backoff_minutes' => [1, 5, 15, 60, 360],

    // Retenção (dias) para não guardar mais do que o necessário.
    'keep_read_days' => 90,
    'keep_unread_days' => 365,
    'keep_sent_email_days' => 30,
    'keep_failed_email_days' => 90,

    // Caminhos do frontend a que as mensagens ligam ({code} = código público). Ajustar quando o frontend estiver feito.
    'paths' => [
        'recovery' => '/cidadao/pedidos/{code}',
        'document' => '/cidadao/documentos/{code}',
        'admin_recovery' => '/admin/pedidos/{code}',
        'admin_document' => '/admin/documentos/{code}',
        'admin_delivery' => '/admin/entregas/{code}',
    ],
];
