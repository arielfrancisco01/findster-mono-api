# Fase 9 — Notificações internas e por email

## O que esta fase faz
- **Notificações internas:** aparecem na plataforma (lista, contador de não lidas, marcar como lida), para cidadãos e equipa.
- **Email:** os mesmos acontecimentos, para os cidadãos, em português, com SMTP configurável. O email **não sai durante o pedido**: vai para uma **caixa de saída** e um comando agendado envia-o, com **nova tentativa espaçada** e falhas registadas. Só precisa de `cron`, **sem workers permanentes**.
- O cidadão pode **desligar os emails** no perfil; as notificações internas ficam sempre.

## Instalação
1. Sobrepor os ficheiros do zip (cumulativo: inclui as fases anteriores).
2. `php artisan migrate` (tabelas `notifications` e `email_deliveries`; campo `users.notify_by_email`; campo `recovery_requests.reminder_sent_at`).
3. No `.env` (ver `.env.example`):
   ```
   APP_NAME=Findster
   APP_LOCALE=pt
   FRONTEND_URL=https://o-seu-dominio.ao

   MAIL_MAILER=smtp
   MAIL_HOST=...        # o servidor SMTP do alojamento
   MAIL_PORT=587
   MAIL_USERNAME=...
   MAIL_PASSWORD=...
   MAIL_ENCRYPTION=tls
   MAIL_FROM_ADDRESS=nao-responder@o-seu-dominio.ao
   MAIL_FROM_NAME="${APP_NAME}"
   ```
   Enquanto `MAIL_MAILER=log` (o valor por omissão), os emails ficam escritos em `storage/logs` em vez de serem enviados: serve para desenvolver.
4. **Cron** (uma linha, todos os minutos). É ele que envia os emails, os lembretes e a limpeza:
   ```
   * * * * * cd /caminho/do/projecto && php artisan schedule:run >> /dev/null 2>&1
   ```
5. Verificar o SMTP: `POST /api/v1/admin/notifications/test-email` (como Administrador) envia um email de teste para o **teu próprio** endereço e devolve o erro (sem endereços) se falhar.
6. `php artisan test` — esperado: **370 testes** a passar.

## Quem é avisado, de quê e por onde
| Acontecimento | Quem | Interna | Email |
|---|---|---|---|
| Correspondência provável ou forte | dono do perdido (**não** quem achou) | sim | sim |
| Pedido de recuperação submetido | requerente | sim | sim |
| Pedido de recuperação submetido | equipa com `validar_pedidos` | sim | não |
| A equipa pede informação | requerente | sim | sim |
| O requerente responde | analista atribuído | sim | não |
| Pedido aprovado (com o prazo) | requerente | sim | sim |
| Pedido aprovado | equipa com `confirmar_entregas` | sim | não |
| Pedido rejeitado | requerente | sim | sim |
| Prazo de levantamento expirou | requerente | sim | sim |
| Documento entregue a outro requerente | requerentes dos outros pedidos | sim | sim |
| Entrega registada | requerente | sim | sim |
| Entrega registada | quem registou o achado («foi devolvido») | sim | sim |
| Faltam N dias para o prazo (lembrete, uma só vez) | requerente | sim | sim |
| Achado aprovado ou rejeitado pela equipa | quem o registou | sim | sim |
| Achado em verificação | equipa com `analisar_documentos` | sim | não |

O que o próprio utilizador faz (por exemplo, cancelar o seu pedido) não o avisa a ele. A equipa que é também requerente não se avisa a si própria. Contas suspensas não recebem nada.

## Privacidade (regra do catálogo)
As mensagens, internas e por email, só levam **códigos públicos** (`P-1004`, `R-1002`, `A-1003`), a **data do prazo** e frases genéricas. **Nunca** nomes, números de documento, locais, o ponto de recolha, as respostas de verificação, nem o texto livre escrito pela equipa (motivos de rejeição, pedidos de informação): isso vê-se **dentro da plataforma**, depois de iniciar sessão. Um email pode ser lido por outra pessoa, ficar numa caixa partilhada ou ser reencaminhado. Um teste garante que dados extra passados por engano ao catálogo não saem.

## Email: tentativas e falhas
- O comando `notifications:send` corre todos os minutos e envia um lote (`notifications.batch_size`, 50 por omissão).
- Se falhar, repete com espera crescente: **1, 5, 15, 60 e 360 minutos**. Depois de `notifications.max_attempts` tentativas (5 por omissão) o email passa a **falhado**.
- Guarda-se a classe do erro e a mensagem **sem endereços de email**. Cada falha definitiva fica no registo de actividades (`notification.email_failed`).
- **Duas execuções sobrepostas nunca enviam o mesmo email duas vezes** (a linha é reservada antes de enviar).
- Se, entre a fila e o envio, a pessoa desligou os emails ou a conta foi suspensa, o email é **cancelado**.

## Endpoints
**Cidadãos e equipa (autenticados)**
| Método | Rota | Descrição |
|---|---|---|
| GET | `/me/notifications?unread=1` | Lista (mais recentes primeiro; `unread=1` só as não lidas) |
| GET | `/me/notifications/unread-count` | `{unread}` |
| POST | `/me/notifications/{id}/read` | Marca como lida (só as suas) |
| POST | `/me/notifications/read-all` | Marca todas como lidas |
| PATCH | `/me` | `notify_by_email` (verdadeiro ou falso) |

**Administrador**
| Método | Rota | Descrição |
|---|---|---|
| GET | `/admin/notification-deliveries?status=&type=` | Emails da caixa de saída, com `counts` por estado. **Não mostra o texto nem o endereço** |
| POST | `/admin/notification-deliveries/{id}/retry` | Volta a pôr um email **falhado** na fila |
| POST | `/admin/notifications/test-email` | Email de teste para o próprio administrador |

Cada notificação interna traz `type`, `title`, `body`, `url` (caminho do frontend), `is_read` e datas.

## Definições (no painel, `/admin/settings`, grupo «Notificações»)
- Tentativas de envio de cada email (1–10)
- Emails por execução (1–200): ajustar ao limite de envios do alojamento
- Dias antes do prazo para o lembrete (0–14; 0 desliga)

## Comandos agendados (`routes/console.php`)
- `notifications:send`: todos os minutos
- `notifications:remind-collection`: todos os dias às 08:00. Apanha também os que ficaram para trás se o cron falhou um dia
- `notifications:prune`: domingos às 04:00. Apaga notificações lidas há mais de 90 dias, por ler há mais de 1 ano, emails enviados há mais de 30 dias e falhados há mais de 90 (`config/notifications.php`)

## Ligar ao frontend
`config/notifications.php` → `paths` define para onde cada mensagem aponta (`/cidadao/pedidos/{code}`, `/admin/pedidos/{code}`...). **Ajustar quando o frontend estiver feito.**

## Ficheiros
**Novos:** migração `2026_12_17_000100_create_notification_tables`; `config/notifications.php`; `NotificationType`; `NotificationCatalog`, `Notifier`, `EmailDispatcher`; `AppNotification`; `NotificationMail` e `resources/views/emails/notification.blade.php`; `EmailDelivery`; evento `DocumentNeedsReview`; 4 ouvintes (`NotifyMatchOwner`, `NotifyRecoveryParties`, `NotifyDocumentReview`, `NotifyStaffOfReviewQueue`); 3 comandos; `NotificationController`, `NotificationDeliveryController`; recursos; teste `NotificationsTest`.
**Alterados (completos):** `User` (preferência e valor por omissão), `RecoveryRequest` (`reminder_sent_at`), `DocumentService` (avisa a equipa quando um achado fica em verificação), perfil e `UserResource`, `config/settings.php`, `routes/api.php`, `routes/console.php`, `.env.example`.

## Limitações
- Só email e notificações internas (sem SMS nem push). Só há um interruptor global de email por utilizador, não por tipo de aviso.
- **Não foi testado contra um servidor SMTP real** (só com o transporte de log): usar o email de teste do painel antes de ir para produção.
- O email de recuperação de palavra-passe continua a ser o do Laravel (fluxo à parte).
