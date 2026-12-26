# Fase 8B — Configuração editável no painel

Tudo o que é seguro o Administrador alterar passa a poder mudar-se no painel, **sem novo envio de código**. Só o perfil **Administrador** tem acesso.

## Instalação
1. Sobrepor os ficheiros do zip (cumulativo: inclui as fases anteriores).
2. `php artisan migrate` (cria a tabela `settings`).
3. `php artisan test` — esperado: **331 testes** a passar.

## 1. Definições (`/admin/settings`)
| Método | Rota | Descrição |
|---|---|---|
| GET | `/admin/settings` | Todas as definições, agrupadas, com valor actual, valor por omissão, limites e unidade |
| PATCH | `/admin/settings` | `{values: {chave: valor, ...}}` — altera várias de uma vez; **`null` repõe o valor por omissão** |
| POST | `/admin/settings/reset` | Repõe todas, ou só as de `{keys: [...]}` |

**Como funciona:** guarda-se só a **diferença** em relação aos ficheiros de configuração; no arranque os valores guardados são aplicados ao `config()`. Por isso todo o código existente passa a usá-los sem alterações, e uma alteração vale **logo** (nos pedidos seguintes). Ficam em cache, que se limpa em cada alteração.

| Grupo | O que se pode mudar (mínimo a máximo) |
|---|---|
| **Recuperação** | pedidos em curso por utilizador (1–50); prazo para levantar (1–180 dias); tamanho máximo das respostas (50–5000) e das mensagens (100–5000) |
| **Correspondências** | pesos: número (0–100), nome (0–100), outros campos (0–100), município (0–50), data (0–50); penalização por campo estrito (0–100); limiares forte / provável / fraca; semelhança mínima do nome (0–1); tolerância (0–60 dias) e janela da data (1–1825 dias); candidatos por procura (10–2000) |
| **Limites de utilização** | login (1–30/min); registo e recuperação de palavra-passe (1–60/min); área pública (10–600/min); envio de fotografias (1–60/min); leituras OCR (1–60/min); pesquisas por número (1–500/hora); avisos «avisar-me» (1–200/hora) |
| **Fotografias** | tamanho máximo (512–20480 KB; o servidor também tem o seu limite PHP, vale o menor) |
| **OCR** | pontuação mínima para reconhecer o tipo (1–10); confiança mínima da leitura e de cada palavra (0–1); várias passagens e ampliação de fotografias pequenas (liga/desliga, largura 400–6000, factor 2–4); tempo máximo (10–300 s) |

**Regras entre definições** (o erro aparece no campo que se alterou):
- limiar **forte > provável > fraca**;
- o **peso do número ≥ limiar «fraca»** (com número exacto a pontuação mínima é o peso do número; se ficasse abaixo, nenhuma correspondência seria guardada).

**Validação:** tipo e limites de cada valor; **é tudo ou nada** (um erro não deixa gravar os restantes); definições desconhecidas dão 422. Os **mínimos e máximos dos limites de utilização impedem desligar protecções** (ex.: o login nunca passa de 30 tentativas por minuto).

**Registo de actividades:** `settings.updated` / `settings.reset` guardam o valor de antes e de depois (as definições não são dados pessoais).

### O que NÃO é editável, de propósito
- **Chaves e credenciais:** `APP_KEY`, `BLIND_INDEX_KEY` (mudá-la invalida o índice cego), Google Vision.
- **Motor e caminhos do OCR** (driver, binário, dados do Tesseract): infraestrutura; um valor errado deixaria o OCR parado.
- **URL do frontend:** os emails de recuperação de palavra-passe apontam para lá; se a conta de um administrador fosse comprometida, um link alterado seria um vector de phishing.
- **Regras de privacidade:** o filtro de dados pessoais nas descrições e o mascaramento dos nomes.
- **Marcadores e extractores do OCR de cada tipo** e o **formato `hyphen`** da carta: exigem conhecimento técnico e um engano estraga o reconhecimento sem dar erro.

### Efeito de cada alteração
- Limites de pedidos, tamanho das fotografias, prazos e limites de recuperação: **imediato**.
- **Limiares e pesos das correspondências:** aplicam-se às **procuras futuras**; correspondências já guardadas mantêm a classe que tinham.
- **OCR:** na próxima leitura.

## 2. Tipos de documento (`/admin/document-types`)
| Método | Rota | Descrição |
|---|---|---|
| GET | `/admin/document-types` | Todos os tipos (também os inactivos), com formato do número, campos, nº de perguntas e de documentos, e `supported_by_ocr` |
| PATCH | `/admin/document-types/{id}` | `{name?, is_active?, number_format?: {pattern?, example?, hint?}}` |

- **Activar/desactivar:** um tipo inactivo deixa de aparecer em `/meta/document-types` e não aceita novos registos (os existentes não mudam). **Tem de ficar sempre um tipo activo** (409).
- Os tipos inactivos (cartão de eleitor, cartão profissional, «outro») **podem ser activados**: usam a regra genérica de 6 a 20 letras ou algarismos e registam-se à mão, porque o OCR só reconhece os 3 tipos com marcadores (`supported_by_ocr`).
- **Formato do número:** o padrão aplica-se ao número em maiúsculas e sem espaços nem hífenes, tem de começar em `^` e acabar em `$`, e o **exemplo tem de o respeitar**. **Só se aceitam classes de caracteres e quantificadores (sem grupos nem alternativas)**: assim ninguém escreve, por engano ou má-fé, uma expressão que bloqueie o servidor (ex.: `^(a+)+$` é recusada). Dica ou exemplo vazios repõem o texto de `config/document_numbers.php`.
- A mudança de formato aplica-se a **novos** registos; números já guardados não são revalidados.
- Não se criam tipos novos aqui: um tipo novo precisa de marcadores e de um extractor para o OCR (código).

## 3. Perguntas de verificação
| Método | Rota | Descrição |
|---|---|---|
| GET | `/admin/document-types/{id}/questions` | Todas (activas e inactivas), ordenadas |
| POST | `/admin/document-types/{id}/questions` | `{question (5–255), sort_order?, is_active?}` — por omissão fica no fim e activa |
| PATCH | `/admin/verification-questions/{id}` | `{question?, sort_order?, is_active?}` |
| DELETE | `/admin/verification-questions/{id}` | Elimina |

- Quem pede a recuperação de um achado tem de responder às perguntas **activas** do tipo; acrescentar uma pergunta torna-a obrigatória nos pedidos seguintes.
- **Pedidos já feitos não mudam:** guardam o texto que lhes foi mostrado, por isso editar ou apagar uma pergunta não altera o histórico.
- O registo de actividades guarda **que** pergunta se criou, alterou ou eliminou, **nunca o texto**.

## Ficheiros
**Novos:** `config/settings.php`; migração `2026_12_16_000100_create_settings_table`; `Setting`; `app/Support/Settings.php`; `SettingsController`, `DocumentTypeAdminController`, `VerificationQuestionController`; `UpdateSettingsRequest`, `UpdateDocumentTypeRequest`, `VerificationQuestionRequest`; `AdminDocumentTypeResource`, `AdminQuestionResource`; testes `AdminSettingsTest`, `AdminConfigTest`.
**Alterados (completos):** `AppServiceProvider` (aplica as definições e os limites lidos da configuração), `config/findster.php` (limites, antes escritos no código), `routes/api.php` (limitadores com nome), `DocumentType`.

## Notas
- Com `php artisan config:cache` em produção, as definições do painel continuam a valer (aplicam-se depois de a configuração ser carregada).
- Para as definições ficarem em cache entre pedidos, a cache da aplicação tem de ser persistente (ficheiros ou base de dados, não `array`).
