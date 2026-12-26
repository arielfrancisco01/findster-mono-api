<?php

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use InvalidArgumentException;

/**
 * Textos das notificações, em português.
 *
 * REGRA DE PRIVACIDADE: as mensagens só levam códigos públicos (P-1004, R-1002, A-1003), datas de prazo e frases
 * genéricas. Nunca nomes, números de documento, locais, respostas de verificação nem o texto livre escrito pela
 * equipa (motivos, pedidos de informação): isso vê-se dentro da plataforma, depois de entrar. Um email pode ser lido
 * por outra pessoa, ficar numa caixa de correio partilhada ou ser reencaminhado.
 */
class NotificationCatalog
{
    /**
     * @param  array<string, scalar|null>  $params  códigos e datas (ex.: lost_code, found_code, code, date, days)
     * @return array{title: string, body: string, url: string|null}
     */
    public function render(NotificationType $type, array $params): array
    {
        [$title, $body, $path] = match ($type) {
            NotificationType::MatchFound => [
                'Possível correspondência encontrada',
                'O seu aviso {lost_code} tem uma possível correspondência com o achado {found_code}. Entre na plataforma para ver os detalhes e, se for o seu documento, pedir a recuperação.',
                ['document', 'lost_code'],
            ],
            NotificationType::RecoverySubmitted => [
                'Pedido de recuperação recebido',
                'O seu pedido {code} foi recebido e vai ser analisado pela equipa. Pode acompanhar o estado na plataforma.',
                ['recovery', 'code'],
            ],
            NotificationType::RecoveryInfoRequested => [
                'A equipa precisa de mais informação',
                'O pedido {code} aguarda uma resposta sua. Entre na plataforma para ver o que foi pedido e responder.',
                ['recovery', 'code'],
            ],
            NotificationType::RecoveryApproved => [
                'Pedido aprovado',
                'O seu pedido {code} foi aprovado. Entre na plataforma para ver onde pode levantar o documento. O prazo é até {date}.',
                ['recovery', 'code'],
            ],
            NotificationType::RecoveryRejected => [
                'Pedido não aprovado',
                'O seu pedido {code} não foi aprovado. Entre na plataforma para ver o motivo.',
                ['recovery', 'code'],
            ],
            NotificationType::RecoveryExpired => [
                'Prazo de levantamento terminado',
                'O prazo para levantar o documento do pedido {code} terminou e o pedido foi encerrado. Se ainda precisar do documento, pode fazer um novo pedido.',
                ['recovery', 'code'],
            ],
            NotificationType::RecoveryClosedDelivered => [
                'Pedido encerrado',
                'O documento do pedido {code} já foi entregue ao seu titular, por isso o pedido foi encerrado.',
                ['recovery', 'code'],
            ],
            NotificationType::RecoveryCompleted => [
                'Entrega registada',
                'A entrega do documento do pedido {code} foi registada. Obrigado por usar o Findster.',
                ['recovery', 'code'],
            ],
            NotificationType::FoundReturned => [
                'O documento que encontrou foi devolvido',
                'O documento do seu registo {code} foi devolvido ao titular. Obrigado pela sua ajuda!',
                ['document', 'code'],
            ],
            NotificationType::CollectReminder => [
                'Lembrete: levantar o documento',
                'O prazo para levantar o documento do pedido {code} termina em {date}. Entre na plataforma para ver onde o levantar.',
                ['recovery', 'code'],
            ],
            NotificationType::DocumentPublished => [
                'Achado publicado',
                'O seu registo {code} foi aprovado e já está visível na área pública, com os dados protegidos.',
                ['document', 'code'],
            ],
            NotificationType::DocumentRejected => [
                'Registo não aprovado',
                'O seu registo {code} não foi aprovado. Entre na plataforma para ver o motivo.',
                ['document', 'code'],
            ],
            NotificationType::StaffRecoveryNew => [
                'Novo pedido de recuperação',
                'Há um novo pedido {code} à espera de análise.',
                ['admin_recovery', 'code'],
            ],
            NotificationType::StaffRecoveryInfoReceived => [
                'Resposta do requerente',
                'O requerente respondeu ao pedido de informação do pedido {code}.',
                ['admin_recovery', 'code'],
            ],
            NotificationType::StaffDocumentNeedsReview => [
                'Achado à espera de verificação',
                'O achado {code} ficou em verificação e precisa de ser revisto.',
                ['admin_document', 'code'],
            ],
            NotificationType::StaffDeliveryPending => [
                'Levantamento previsto',
                'O pedido {code} foi aprovado e aguarda levantamento no balcão.',
                ['admin_delivery', 'code'],
            ],
        };

        return [
            'title' => $title,
            'body' => $this->fill($body, $params),
            'url' => $this->url($path, $params),
        ];
    }

    /** Substitui {chave} pelos parâmetros; um parâmetro em falta é um erro de programação, não uma mensagem partida. */
    private function fill(string $text, array $params): string
    {
        return (string) preg_replace_callback('/\{(\w+)\}/', function (array $m) use ($params) {
            if (! array_key_exists($m[1], $params) || $params[$m[1]] === null || $params[$m[1]] === '') {
                throw new InvalidArgumentException("Falta o parâmetro «{$m[1]}» da notificação.");
            }

            return (string) $params[$m[1]];
        }, $text);
    }

    /** @param  array{0: string, 1: string}  $path  [chave em config('notifications.paths'), parâmetro com o código] */
    private function url(array $path, array $params): ?string
    {
        $template = config("notifications.paths.{$path[0]}");

        return $template ? str_replace('{code}', (string) ($params[$path[1]] ?? ''), $template) : null;
    }
}
