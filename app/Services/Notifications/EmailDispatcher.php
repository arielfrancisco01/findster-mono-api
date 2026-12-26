<?php

namespace App\Services\Notifications;

use App\Mail\NotificationMail;
use App\Models\EmailDelivery;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envia os emails da caixa de saída. Pensado para correr por `cron` (php artisan notifications:send, todos os minutos),
 * sem workers permanentes: cada execução trata de um lote, e o que falhar fica agendado para mais tarde com espera
 * crescente. Depois de `notifications.max_attempts` tentativas o email passa a «falhado» (visível ao administrador,
 * que o pode reenviar).
 */
class EmailDispatcher
{
    /** @return array{sent: int, retry: int, failed: int, cancelled: int} */
    public function sendDue(?int $limit = null): array
    {
        $limit ??= (int) config('notifications.batch_size');
        $result = ['sent' => 0, 'retry' => 0, 'failed' => 0, 'cancelled' => 0];

        $due = EmailDelivery::query()
            ->where('status', EmailDelivery::PENDING)
            ->where('next_attempt_at', '<=', now())
            ->with('user')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($due as $delivery) {
            $outcome = $this->attempt($delivery);

            if ($outcome !== null) {
                $result[$outcome]++;
            }
        }

        return $result;
    }

    /** O administrador volta a pôr um email falhado na fila, com as tentativas a zero. */
    public function retry(EmailDelivery $delivery): EmailDelivery
    {
        $delivery->update(['status' => EmailDelivery::PENDING, 'attempts' => 0, 'last_error' => null, 'next_attempt_at' => now()]);

        return $delivery;
    }

    /** Envia já um email de teste (para verificar o SMTP). Lança a excepção se falhar. */
    public function sendTest(User $user): void
    {
        Mail::to($user->email)->send(new NotificationMail(
            'Email de teste',
            'Email de teste do Findster',
            'Se está a ler isto, o envio de emails da plataforma está a funcionar.',
            null,
        ));
    }

    /** Tira dos erros os endereços de email (dados pessoais) e limita o tamanho. */
    public static function sanitize(Throwable $e): string
    {
        $message = (string) preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/', '[email]', $e->getMessage());

        return mb_substr(class_basename($e).': '.trim(preg_replace('/\s+/', ' ', $message)), 0, 250);
    }

    private function attempt(EmailDelivery $delivery): ?string
    {
        // Reserva a linha: se duas execuções se sobrepuserem, só uma envia.
        $claimed = EmailDelivery::query()
            ->whereKey($delivery->id)
            ->where('status', EmailDelivery::PENDING)
            ->where('attempts', $delivery->attempts)
            ->update(['attempts' => $delivery->attempts + 1]);

        if ($claimed === 0) {
            return null;
        }

        $attempts = $delivery->attempts + 1;
        $user = $delivery->user;

        // A pessoa pode ter desligado os emails ou a conta ter sido suspensa entretanto.
        if ($user === null || ! $user->is_active || ! $user->notify_by_email || ! $user->email) {
            $delivery->update(['status' => EmailDelivery::CANCELLED, 'next_attempt_at' => null]);

            return 'cancelled';
        }

        try {
            Mail::to($user->email)->send(new NotificationMail(
                $delivery->subject, $delivery->subject, $delivery->body, $this->absoluteUrl($delivery->action_url),
            ));

            $delivery->update(['status' => EmailDelivery::SENT, 'sent_at' => now(), 'next_attempt_at' => null, 'last_error' => null]);

            return 'sent';
        } catch (Throwable $e) {
            $error = self::sanitize($e);

            if ($attempts >= (int) config('notifications.max_attempts')) {
                $delivery->update(['status' => EmailDelivery::FAILED, 'next_attempt_at' => null, 'last_error' => $error]);
                ActivityLogger::log('notification.email_failed', $delivery, ['type' => $delivery->type, 'attempts' => $attempts]);

                return 'failed';
            }

            $delivery->update(['next_attempt_at' => now()->addMinutes($this->backoff($attempts)), 'last_error' => $error]);

            return 'retry';
        }
    }

    /** Espera antes da próxima tentativa; depois da lista repete-se o último valor. */
    private function backoff(int $attempts): int
    {
        $steps = config('notifications.backoff_minutes');

        return (int) ($steps[$attempts - 1] ?? end($steps));
    }

    private function absoluteUrl(?string $path): ?string
    {
        return $path ? rtrim((string) config('findster.frontend_url'), '/').$path : null;
    }
}
