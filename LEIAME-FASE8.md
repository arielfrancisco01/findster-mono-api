# Fase 8 — Painel da equipa: revisão de documentos, utilizadores e registo de actividades

## O que esta fase faz
Uma API de administração (`/api/v1/admin/...`) para a equipa:

- **Documentos:** fila de achados em verificação; **corrigir o nome e o número**; **aprovar** (publica) ou **rejeitar** (com motivo, que o dono vê).
- **Correspondências:** lista com pontuação e sinais (o cidadão nunca os vê).
- **Utilizadores** (só Administrador): lista, perfil, permissões e suspensão.
- **Registo de actividades** (só Administrador): filtrável, sem dados pessoais.
- **Resumo** do painel inicial, só com os números do que cada pessoa pode tratar.

Já existiam (Fase 7): pedidos de recuperação, entregas e pontos de recolha.

## Instalação
1. Sobrepor os ficheiros do zip (cumulativo: inclui as fases anteriores).
2. `php artisan migrate` (acrescenta 3 colunas, todas opcionais, à tabela `documents`).
3. `php artisan test` — esperado: **288 testes** a passar.

## Quem pode o quê
| Área | Quem |
|---|---|
| Documentos e correspondências | permissão `analisar_documentos` (o Administrador tem todas) |
| Pedidos de recuperação | `validar_pedidos` |
| Entregas | `confirmar_entregas` |
| Pontos de recolha | `gerir_pontos_recolha` |
| Utilizadores e registo de actividades | **só o perfil Administrador** |
| Resumo | qualquer membro da equipa (mostra só o que pode tratar) |

## Endpoints
**Documentos** (`analisar_documentos`)
| Método | Rota | Descrição |
|---|---|---|
| GET | `/admin/documents?status=&kind=&q=` | Lista (os que esperam revisão vêm primeiro; sem valores dos campos) |
| GET | `/admin/documents/{code}` | Detalhe com dados reais, contacto do dono, pedidos de recuperação e `original_image_path`. **Cada abertura fica registada** |
| PATCH | `/admin/documents/{code}/data` | `{fields: {nome?, numero?}}` — corrige os dados |
| POST | `/admin/documents/{code}/approve` | Aprova e publica um achado em verificação |
| POST | `/admin/documents/{code}/reject` | `{reason}` (5 a 500 caracteres) — rejeita; o dono vê o motivo |
| GET | `/admin/matches?classification=&status=` | Correspondências com `score` e `signals` |

**Utilizadores e registo** (Administrador)
| Método | Rota | Descrição |
|---|---|---|
| GET | `/admin/users?role=&is_active=&q=` | Lista (nome, email ou telefone) |
| GET | `/admin/users/{id}` | Detalhe com contagens |
| PATCH | `/admin/users/{id}` | `{role?, permissions?, is_active?}` |
| GET | `/admin/permissions` | Permissões possíveis, com rótulo para o ecrã |
| GET | `/admin/activity-logs?action=&user_id=&from=&to=` | `action` exacta ou prefixo (`recovery.`); datas `AAAA-MM-DD` |

**Resumo** (qualquer membro da equipa): `GET /admin/summary`.

## Corrigir o nome e o número
- Só **nome** e **número** (os dados comuns a todos os documentos); outros campos dão 422.
- O número passa pela **mesma validação de formato** do tipo e fica na **forma canónica**; o índice cego é actualizado.
- Permitido em `em_verificacao`, `publicado` e `com_correspondencia`. **Não** em `em_recuperacao`, nem depois de devolvido, encerrado ou rejeitado (409): mexer nos dados a meio de uma recuperação abriria a porta a abusos.
- Se o registo já estava publicado, **as correspondências são recalculadas**: as antigas (feitas com o número errado) apagam-se, os estados «com correspondência» que dependiam delas são libertados, e procura-se de novo.
- No registo de actividades ficam **só os nomes dos campos** editados, nunca os valores.

## Aprovar e rejeitar
- Só **achados em `em_verificacao`**. Aprovar exige nome e número (se faltar um, 422; a equipa pode completá-lo e voltar a aprovar).
- **Aprovar** publica e procura correspondências. Tenta gerar a imagem pública protegida; se não conseguir, **publica sem imagem** (aparecem só o tipo, o local, a data e o nome mascarado, como já acontece com os perdidos). A resposta traz `has_public_image`.
- **Rejeitar** é definitivo: o estado passa a `rejeitado`, o motivo fica **cifrado** e o dono vê-o em `GET /documents/{code}` (`review_note`; só aparece nos rejeitados). A imagem pública, se existir, é apagada.
- Quem registou o documento **não o pode rever** (403).
- Eventos `DocumentReviewed` (aprovado ou rejeitado) ficam prontos para as notificações da Fase 9.

## Utilizadores: regras
- **Ninguém altera o próprio perfil nem se suspende** (409). Como quem chega a estas rotas é sempre um administrador activo, nunca se fica sem administradores.
- As **permissões só existem em operadores**. Mudar de perfil sem indicar permissões não herda as antigas; num cidadão ou administrador ignoram-se (o administrador já tem todas).
- **Suspender** corta o acesso na hora: apaga os tokens e as sessões. Reactivar devolve a conta, com as mesmas permissões que tinha.
- Contas novas continuam a registar-se como cidadão; **para criar um operador, o administrador promove uma conta existente** (não há ainda criação directa de contas da equipa).
- O registo de actividades de uma alteração guarda só perfil, permissões e estado da conta, **nunca nome, email ou telefone**.

## Ficheiros
**Novos:** migração `2026_12_15_000100_add_review_fields_to_documents`; `app/Services/Review/DocumentReviewService.php`; `app/Events/DocumentReviewed.php`; controladores em `Api/V1/Admin/` (5); `UpdateDocumentDataRequest`, `RejectDocumentRequest`, `UpdateUserRequest`; recursos `AdminDocumentSummary`, `AdminUser`, `AdminMatch`, `ActivityLog`; testes `AdminPanelTest`, `AdminUsersTest`.
**Alterados (completos):** `Document` (campos de revisão), `User` (relações), `DocumentResource` (`review_note`), `MatchingService` (`reset`), `Permission` (rótulos), `routes/api.php`.

## Ainda não está nesta fase
- **Configurações editáveis no painel** (prazo de levantamento, limites, limiares das correspondências): hoje vivem em ficheiros de configuração. Falta decidir quais devem poder mudar sem um novo envio do código.
- **Criação directa de contas da equipa** (convite por email): depende das notificações (Fase 9).
- Sem ecrãs: é tudo API; os ecrãs são do frontend.
