# Fase 7 — Pedidos de recuperação, verificação, pontos de recolha e entrega

## O que esta fase faz
- O cidadão pede a recuperação de um **achado** e responde às **perguntas de verificação do tipo de documento** (já existentes em `document_type_questions`). As respostas ficam **cifradas** e privadas.
- A equipa com `validar_pedidos` analisa: **assume**, **pede informação**, **aprova** (escolhendo o ponto de recolha) ou **rejeita** (com motivo).
- A equipa com `confirmar_entregas` regista a **entrega** no balcão; o achado passa a `devolvido`.
- **Pontos de recolha** geridos por quem tem `gerir_pontos_recolha`; lista pública dos activos.
- **Histórico** completo de cada pedido (`recovery_events`) e eventos `RecoveryStatusChanged` para a Fase 9 (notificações).

> Este zip é **cumulativo**: inclui a Fase 6 (com a regra «correspondências fracas não notificam»). Se já aplicou a Fase 6, pode sobrepor tudo na mesma.

## Instalação
1. Sobrepor os ficheiros do zip na raiz do projecto.
2. `php artisan migrate`
3. `php artisan test` — esperado: **177 testes** a passar (111 anteriores + 40 da Fase 6 + 26 da Fase 7).
4. Criar pelo menos um ponto de recolha (`POST /api/v1/admin/collection-points`), senão não há onde aprovar entregas. Não semeei pontos reais para não inventar moradas.

## Estados do pedido
`pendente → em_analise → aguarda_informacao ⇄ em_analise → aprovado → concluido`
Também: `rejeitado` (a partir de pendente, em análise, a aguardar informação ou aprovado) e `cancelado` (pelo requerente, ou por expiração).

## Endpoints
**Requerente (autenticado)**
| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/v1/found/{code}/verification-questions` | Perguntas activas do tipo do achado |
| POST | `/api/v1/recovery-requests` | `{found_code, answers:[{question_id, answer}], lost_code?, message?}` |
| GET | `/api/v1/me/recovery-requests` | Os meus pedidos |
| GET | `/api/v1/recovery-requests/{R-code}` | Detalhe (estado, nota da equipa, ponto de recolha, histórico) |
| POST | `/api/v1/recovery-requests/{R-code}/respond` | `{message}` — responde ao pedido de informação |
| POST | `/api/v1/recovery-requests/{R-code}/cancel` | Cancela (liberta o documento se estava aprovado) |
| GET | `/api/v1/meta/collection-points` | Pontos de recolha activos |

**Equipa — `validar_pedidos`**
| Método | Rota |
|---|---|
| GET | `/api/v1/admin/recovery-requests?status=&code=` |
| GET | `/api/v1/admin/recovery-requests/{code}` (respostas + dados reais do achado + correspondência; fica registado) |
| POST | `.../{code}/start` · `.../request-info {message}` · `.../approve {collection_point_id, note?}` · `.../reject {reason}` |

**Balcão — `confirmar_entregas`**
| Método | Rota |
|---|---|
| GET | `/api/v1/admin/deliveries?collection_point_id=` (aprovados por levantar) |
| GET | `/api/v1/admin/deliveries/{code}` (vista mínima) |
| POST | `/api/v1/admin/recovery-requests/{code}/complete` `{identity_verified: true, note?}` |

**Pontos de recolha — `gerir_pontos_recolha`**: `GET/POST /api/v1/admin/collection-points`, `PATCH/DELETE /api/v1/admin/collection-points/{id}`.

## Decisões desta fase (a validar)
1. **Um pedido não bloqueia o documento.** Só a aprovação passa o achado a `em_recuperacao`. Assim ninguém consegue «esconder» um achado só a submeter pedidos. Vários cidadãos podem reclamar o mesmo achado; a equipa decide, e só um pode ser aprovado.
2. **Prazo de levantamento: 15 dias** (`config/recovery.php`). Depois o pedido expira (`recovery:expire`, agendado às 03:30) e o achado volta a `publicado`.
3. **Máximo de 5 pedidos em curso por utilizador**, e um só por documento.
4. **Quem encontrou o documento não o pode reclamar**, e **a equipa não analisa pedidos que ela própria submeteu** (403).
5. **Privacidade:** o requerente nunca vê os valores reais do achado (só a vista pública: nome mascarado, imagem tapada), porque é isso que as perguntas protegem. Só a equipa com `validar_pedidos` os vê, e cada abertura fica no registo de actividades. Respostas, mensagens e notas estão cifradas; o registo de actividades só guarda estados. O número do documento do requerente **nunca é guardado** (a equipa apenas confirma `identity_verified`).
6. **Balcão com vista mínima:** nome de quem levanta, código, nome mascarado e ponto de recolha; sem respostas nem valores do documento.
7. **A equipa que valida pedidos passa a poder ver a imagem original do achado** (`viewImage`), porque precisa dela para comparar.
8. **Ao entregar:** o achado fica `devolvido`; o registo de perda ligado ao pedido (se houver) fica `encerrado`; os outros pedidos abertos desse documento são rejeitados com mensagem automática.
9. O grupo `/admin` passou a exigir também **conta activa** (antes uma conta suspensa da equipa com token válido ainda passava).
10. Se o requerente indicar o seu registo de perda (`lost_code`), a equipa vê a classe da correspondência da Fase 6 (e a pontuação, que só a equipa vê).

## Ficheiros
**Novos:** `config/recovery.php`; migrações `2026_12_12_000100_…` e `…000200_…`; modelos `CollectionPoint`, `RecoveryRequest`, `RecoveryAnswer`, `RecoveryEvent`; enums `RecoveryStatus`, `RecoveryEventType`; evento `RecoveryStatusChanged`; `app/Services/Recovery/RecoveryService.php`; `RecoveryRequestPolicy`; recursos `CollectionPoint`, `RecoveryRequest`, `RecoveryRequestSummary`, `RecoveryRequestStaff`, `Delivery`; controladores em `Api/V1/Recovery/` (4); 7 pedidos de validação em `Http/Requests/Recovery/`; comando `recovery:expire`; teste `RecoveryTest`.
**Alterados (completos):** `routes/api.php`, `routes/console.php`, `app/Http/Controllers/Api/V1/Meta/MetaController.php`, `app/Policies/DocumentPolicy.php` (+ os da Fase 6).

## Limitações conhecidas
- Sem notas internas da equipa (só notas visíveis ao requerente) nem reatribuição de analista.
- Sem UI: tudo é API; as ecrãs ficam para a Fase 8 e para o frontend.
- As notificações (Fase 9) ainda não existem: o requerente vê o estado ao consultar o pedido.
- As perguntas de verificação são de resposta livre e comparadas por pessoas; não há correcção automática.
