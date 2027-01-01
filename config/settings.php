<?php

/*
|--------------------------------------------------------------------------
| Definições que o Administrador pode alterar no painel
|--------------------------------------------------------------------------
| Cada chave é o caminho de um valor de configuração já existente (ex.: «recovery.collect_days»). O valor por
| omissão é o que está nesse ficheiro de configuração; o painel guarda só as diferenças.
|
| NÃO se expõem (de propósito): chaves e credenciais (APP_KEY, BLIND_INDEX_KEY, Google Vision), o motor e os
| caminhos do OCR, o URL do frontend (um link de email alterado seria um vector de phishing), e as regras de
| privacidade (descrição sem dados pessoais, mascaramento de nomes). Cada valor tem limites mínimo e máximo
| para que uma alteração por engano não desligue protecções (ex.: o limite de tentativas de login).
*/
return [
    'groups' => [
        'recovery' => 'Recuperação de documentos',
        'matching' => 'Correspondências',
        'limits' => 'Limites de utilização',
        'uploads' => 'Fotografias',
        'ocr' => 'Reconhecimento (OCR)',
        'notifications' => 'Notificações',
    ],

    'definitions' => [
        // ----- Recuperação -----
        'recovery.max_open_per_user' => [
            'group' => 'recovery', 'type' => 'int', 'min' => 1, 'max' => 50, 'unit' => 'pedidos',
            'label' => 'Pedidos em curso por utilizador',
            'description' => 'Quantos pedidos de recuperação em curso cada pessoa pode ter ao mesmo tempo.',
        ],
        'recovery.collect_days' => [
            'group' => 'recovery', 'type' => 'int', 'min' => 1, 'max' => 180, 'unit' => 'dias',
            'label' => 'Prazo para levantar o documento',
            'description' => 'Dias que o requerente tem para ir buscar o documento depois da aprovação. Depois o pedido expira.',
        ],
        'recovery.max_answer_length' => [
            'group' => 'recovery', 'type' => 'int', 'min' => 50, 'max' => 5000, 'unit' => 'caracteres',
            'label' => 'Tamanho máximo de cada resposta de verificação',
            'description' => 'Limite de caracteres de cada resposta às perguntas de verificação.',
        ],
        'recovery.max_message_length' => [
            'group' => 'recovery', 'type' => 'int', 'min' => 100, 'max' => 5000, 'unit' => 'caracteres',
            'label' => 'Tamanho máximo das mensagens',
            'description' => 'Limite de caracteres da mensagem do requerente e dos pedidos de informação.',
        ],

        // ----- Correspondências -----
        'matching.weights.identifier' => [
            'group' => 'matching', 'type' => 'int', 'min' => 0, 'max' => 100, 'unit' => 'pontos',
            'label' => 'Peso do número do documento',
            'description' => 'Pontos quando o número é exactamente o mesmo (é a chave da correspondência). Tem de ser pelo menos o limiar «fraca».',
        ],
        'matching.weights.name' => [
            'group' => 'matching', 'type' => 'int', 'min' => 0, 'max' => 100, 'unit' => 'pontos',
            'label' => 'Peso do nome',
            'description' => 'Pontos máximos quando o nome coincide (multiplicados pela semelhança).',
        ],
        'matching.weights.secondary' => [
            'group' => 'matching', 'type' => 'int', 'min' => 0, 'max' => 100, 'unit' => 'pontos',
            'label' => 'Peso de outros campos iguais',
            'description' => 'Pontos quando outros campos presentes nos dois registos coincidem.',
        ],
        'matching.weights.municipality' => [
            'group' => 'matching', 'type' => 'int', 'min' => 0, 'max' => 50, 'unit' => 'pontos',
            'label' => 'Peso do mesmo município',
            'description' => 'Pontos quando o perdido e o achado são do mesmo município.',
        ],
        'matching.weights.date' => [
            'group' => 'matching', 'type' => 'int', 'min' => 0, 'max' => 50, 'unit' => 'pontos',
            'label' => 'Peso da data plausível',
            'description' => 'Pontos quando o achado é posterior à perda, dentro da janela de datas.',
        ],
        'matching.penalties.strict_field_mismatch' => [
            'group' => 'matching', 'type' => 'int', 'min' => 0, 'max' => 100, 'unit' => 'pontos',
            'label' => 'Penalização por campo estrito diferente',
            'description' => 'Pontos retirados quando um campo estrito (ex.: data de nascimento) é diferente nos dois registos.',
        ],
        'matching.thresholds.forte' => [
            'group' => 'matching', 'type' => 'int', 'min' => 2, 'max' => 100, 'unit' => 'pontos',
            'label' => 'Limiar da correspondência forte',
            'description' => 'Pontuação mínima para «forte» (passa os dois registos a «com correspondência»). Tem de ser maior que «provável».',
        ],
        'matching.thresholds.provavel' => [
            'group' => 'matching', 'type' => 'int', 'min' => 2, 'max' => 99, 'unit' => 'pontos',
            'label' => 'Limiar da correspondência provável',
            'description' => 'Pontuação mínima para «provável» (notifica o dono do perdido). Tem de estar entre «fraca» e «forte».',
        ],
        'matching.thresholds.fraca' => [
            'group' => 'matching', 'type' => 'int', 'min' => 1, 'max' => 98, 'unit' => 'pontos',
            'label' => 'Limiar da correspondência fraca',
            'description' => 'Pontuação mínima para guardar uma correspondência (não notifica).',
        ],
        'matching.name_min_similarity' => [
            'group' => 'matching', 'type' => 'float', 'min' => 0, 'max' => 1, 'unit' => '0 a 1',
            'label' => 'Semelhança mínima do nome',
            'description' => 'Abaixo desta semelhança o nome não conta (0 a 1).',
        ],
        'matching.tolerance_days' => [
            'group' => 'matching', 'type' => 'int', 'min' => 0, 'max' => 60, 'unit' => 'dias',
            'label' => 'Tolerância da data',
            'description' => 'Dias em que o achado pode ser anterior à perda (datas aproximadas) e mesmo assim contar como plausível.',
        ],
        'matching.window_days' => [
            'group' => 'matching', 'type' => 'int', 'min' => 1, 'max' => 1825, 'unit' => 'dias',
            'label' => 'Janela máxima da data',
            'description' => 'Dias depois da perda em que o achado ainda conta como plausível.',
        ],
        'matching.max_candidates' => [
            'group' => 'matching', 'type' => 'int', 'min' => 10, 'max' => 2000, 'unit' => 'registos',
            'label' => 'Máximo de candidatos por procura',
            'description' => 'Quantos registos com o mesmo número se comparam, no máximo, em cada procura.',
        ],

        // ----- Limites de utilização (protegem contra abuso; os mínimos e máximos impedem desligá-los) -----
        'findster.limits.login_per_minute' => [
            'group' => 'limits', 'type' => 'int', 'min' => 1, 'max' => 30, 'unit' => 'por minuto',
            'label' => 'Tentativas de início de sessão',
            'description' => 'Por endereço IP. Protege contra tentativas de adivinhar palavras-passe.',
        ],
        'findster.limits.auth_per_minute' => [
            'group' => 'limits', 'type' => 'int', 'min' => 1, 'max' => 60, 'unit' => 'por minuto',
            'label' => 'Registo e recuperação de palavra-passe',
            'description' => 'Por endereço IP.',
        ],
        'findster.limits.public_reads_per_minute' => [
            'group' => 'limits', 'type' => 'int', 'min' => 10, 'max' => 600, 'unit' => 'por minuto',
            'label' => 'Consultas à área pública',
            'description' => 'Por utilizador ou endereço IP.',
        ],
        'findster.limits.image_uploads_per_minute' => [
            'group' => 'limits', 'type' => 'int', 'min' => 1, 'max' => 60, 'unit' => 'por minuto',
            'label' => 'Envio de fotografias',
            'description' => 'Por utilizador.',
        ],
        'findster.limits.ocr_runs_per_minute' => [
            'group' => 'limits', 'type' => 'int', 'min' => 1, 'max' => 60, 'unit' => 'por minuto',
            'label' => 'Leituras automáticas (OCR)',
            'description' => 'Por utilizador. Cada leitura demora alguns segundos de processamento.',
        ],
        'findster.limits.number_search_per_hour' => [
            'group' => 'limits', 'type' => 'int', 'min' => 1, 'max' => 500, 'unit' => 'por hora',
            'label' => 'Pesquisas por número',
            'description' => 'Por utilizador. Trava quem testa números em massa.',
        ],
        'findster.limits.lost_alerts_per_hour' => [
            'group' => 'limits', 'type' => 'int', 'min' => 1, 'max' => 200, 'unit' => 'por hora',
            'label' => 'Avisos «avisar-me se aparecer»',
            'description' => 'Por utilizador.',
        ],

        // ----- Fotografias -----
        'findster.uploads.max_kb' => [
            'group' => 'uploads', 'type' => 'int', 'min' => 512, 'max' => 20480, 'unit' => 'KB',
            'label' => 'Tamanho máximo de cada fotografia',
            'description' => 'O servidor também tem o seu limite (PHP: upload_max_filesize e post_max_size); o valor efectivo é o menor dos dois.',
        ],

        // ----- Notificações -----
        'notifications.max_attempts' => [
            'group' => 'notifications', 'type' => 'int', 'min' => 1, 'max' => 10, 'unit' => 'tentativas',
            'label' => 'Tentativas de envio de cada email',
            'description' => 'Depois destas tentativas (com espera crescente entre elas) o email passa a «falhado» e o administrador pode reenviá-lo.',
        ],
        'notifications.batch_size' => [
            'group' => 'notifications', 'type' => 'int', 'min' => 1, 'max' => 200, 'unit' => 'emails',
            'label' => 'Emails por execução',
            'description' => 'Quantos emails se enviam de cada vez que corre o envio agendado (todos os minutos). Ajustar ao limite de envios do alojamento.',
        ],
        'notifications.collect_reminder_days' => [
            'group' => 'notifications', 'type' => 'int', 'min' => 0, 'max' => 14, 'unit' => 'dias',
            'label' => 'Lembrete do prazo de levantamento',
            'description' => 'Quantos dias antes do fim do prazo se lembra o requerente (0 desliga o lembrete).',
        ],

        // ----- OCR -----
        'ocr.review_unrecognised_type' => [
            'group' => 'ocr', 'type' => 'bool',
            'label' => 'Validar achados antes de publicar quando o OCR falha',
            'description' => 'Ligado: um achado sem tipo reconhecido ou sem imagem pública segura espera pela aprovação de um administrador. Desligado: é publicado de imediato, sem aprovação.',
        ],
        'ocr_types.min_score' => [
            'group' => 'ocr', 'type' => 'int', 'min' => 1, 'max' => 10, 'unit' => 'pontos',
            'label' => 'Pontuação mínima para reconhecer o tipo',
            'description' => 'Soma mínima dos marcadores do documento. Mais alto = mais rigor (menos falsos reconhecimentos, mais fotografias recusadas).',
        ],
        'ocr.min_confidence' => [
            'group' => 'ocr', 'type' => 'float', 'min' => 0, 'max' => 1, 'unit' => '0 a 1',
            'label' => 'Confiança mínima da leitura',
            'description' => 'Abaixo desta confiança média a leitura é considerada fraca (aviso ao utilizador).',
        ],
        'ocr.min_word_confidence' => [
            'group' => 'ocr', 'type' => 'float', 'min' => 0, 'max' => 1, 'unit' => '0 a 1',
            'label' => 'Confiança mínima de cada palavra',
            'description' => 'Palavras lidas com menos confiança são descartadas.',
        ],
        'ocr.drivers.tesseract.multi_pass' => [
            'group' => 'ocr', 'type' => 'bool',
            'label' => 'Várias passagens de leitura (Tesseract)',
            'description' => 'Lê a fotografia com mais do que um tratamento da imagem e junta os resultados. Melhora a leitura; demora mais.',
        ],
        'ocr.drivers.tesseract.upscale' => [
            'group' => 'ocr', 'type' => 'bool',
            'label' => 'Ampliar fotografias pequenas (Tesseract)',
            'description' => 'Lê também uma cópia ampliada das fotografias pequenas. Recupera texto pequeno ou colorido; demora mais.',
        ],
        'ocr.drivers.tesseract.upscale_below' => [
            'group' => 'ocr', 'type' => 'int', 'min' => 400, 'max' => 6000, 'unit' => 'píxeis',
            'label' => 'Ampliar fotografias com menos de',
            'description' => 'Largura (em píxeis) abaixo da qual se lê também a cópia ampliada.',
        ],
        'ocr.drivers.tesseract.upscale_factor' => [
            'group' => 'ocr', 'type' => 'int', 'min' => 2, 'max' => 4, 'unit' => 'vezes',
            'label' => 'Factor de ampliação',
            'description' => 'Quantas vezes se amplia a fotografia nessa leitura extra.',
        ],
        'ocr.drivers.tesseract.timeout' => [
            'group' => 'ocr', 'type' => 'int', 'min' => 10, 'max' => 300, 'unit' => 'segundos',
            'label' => 'Tempo máximo de cada leitura',
            'description' => 'Passado este tempo a leitura é interrompida.',
        ],
    ],
];
