# Fase 6 — Índice cego e correspondências perdidos ↔ achados

## O que esta fase faz
- Compara números de documento **sem os guardar em claro**: um índice cego (HMAC-SHA256 com chave própria) fica ao lado do valor cifrado.
- Procura correspondências quando um registo fica **publicado** e guarda-as em `document_matches` (um par perdido/achado existe uma só vez).
- Classifica cada correspondência como **forte**, **provável** ou **fraca** (pontuação 0–100, configurável em `config/matching.php`).
- O dono do registo perdido vê as correspondências em `GET /api/v1/me/matches`, só com a classe e a vista **pública** do achado.
- Lança o evento `App\Events\DocumentMatched` (a Fase 9 liga aqui as notificações internas e por email).

## Instalação (antes de correr as migrações)
1. Copiar os ficheiros do zip para a raiz do projecto (sobrepor).
2. Gerar a chave do índice e juntá-la ao `.env`:
   ```
   php -r "echo base64_encode(random_bytes(32));"
   ```
   ```
   BLIND_INDEX_KEY=<resultado, sem aspas>
   ```
   Em produção é **obrigatória**. Em local/testes, se faltar, deriva-se da `APP_KEY` (só para não bloquear o arranque).
3. `php artisan migrate`
4. `php artisan matching:reindex` — preenche o índice dos registos que já existem.
5. `php artisan test` — esperado: 151 testes a passar (111 anteriores + 40 novos).

> **Guardar a BLIND_INDEX_KEY em local seguro.** Se for perdida ou alterada, os índices deixam de coincidir; corrija com `matching:reindex`.

## Como funciona
1. **Índice cego.** Ao gravar um campo identificador (`is_identifier`, ex.: número do documento), o modelo calcula `HMAC(chave, número normalizado)`. A normalização ignora espaços, hífenes, maiúsculas e acentos. Só se indexam números com 6 ou mais caracteres.
2. **Candidatos.** Para um registo publicado procuram-se, entre os do tipo oposto, do **mesmo tipo de documento**, de **outro utilizador** e **visíveis**: (a) os que têm o mesmo número, pelo índice cego, em qualquer data; (b) os dentro da janela de datas (achado até 365 dias depois da perda, com 7 dias de tolerância).
3. **Comparação em memória** só sobre esses candidatos: número igual ou com 1 carácter de diferença, nome (ignora ordem, acentos, partículas e pequenos erros de leitura), campos secundários e contexto (município, data).
4. **Estados.** Só as correspondências **fortes** passam os dois registos a `com_correspondencia`. As prováveis e fracas apenas notificam o dono do perdido.

## Pontuação (valores iniciais, a ajustar com dados reais)
| Sinal | Pontos |
|---|---|
| Número igual | +55 (com 1 carácter de diferença: +30) |
| Nome | até +35 (× semelhança, mínimo 0,6) |
| Campos secundários iguais | até +15 |
| Mesmo município / data plausível | +5 / +5 (só contam com um sinal pessoal) |
| Números diferentes nos dois registos | −20 |
| Data de nascimento diferente | −10 |

Classes: **forte ≥ 85**, **provável ≥ 55**, **fraca ≥ 35**. Só as **fortes e prováveis notificam** (evento `DocumentMatched`); as fracas ficam guardadas e visíveis na lista, sem aviso. Sem nome nem número não há correspondência (o contexto sozinho não chega).

## Privacidade (decisões desta fase)
- A resposta ao dono **nunca** inclui a pontuação nem os sinais usados: se incluísse, daria para descobrir, por tentativas, se um número de documento foi encontrado.
- Só as correspondências fortes alteram o estado público do achado, pelo mesmo motivo.
- O registo de actividades e a coluna `breakdown` guardam apenas classes e pontuação, nunca nomes nem números.
- Quem encontrou o documento não vê quem o perdeu (`403`).
- Os valores decifrados só existem em memória durante a comparação e só para candidatos já filtrados.

## Endpoints novos (autenticados)
| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/v1/me/matches` | Correspondências activas dos perdidos do utilizador (mais fortes primeiro; paginado) |
| GET | `/api/v1/documents/{code}/matches` | Correspondências de um perdido do utilizador (403 para achados e para outros utilizadores) |
| POST | `/api/v1/matches/{id}/dismiss` | O dono indica que «não é o meu documento» (os estados voltam a `publicado` se já não houver correspondência forte) |

Exemplo de item:
```json
{ "id": "01KC...", "classification": "forte", "status": "ativa", "lost_document_code": "P-1004",
  "found": { "code": "A-1003", "type": {...}, "municipality": "Viana", "neighbourhood": "Zango",
             "masked_name": "A*** Ben***", "...": "..." },
  "created_at": "2026-12-11T10:00:00+00:00" }
```

## Comandos
- `php artisan matching:reindex` — recalcula o índice cego (após definir/mudar a chave).
- `php artisan matching:rescan` — volta a procurar correspondências para todos os perdidos visíveis. Está agendado para as 03:00 (`routes/console.php`); em cPanel precisa de uma tarefa cron a correr `php artisan schedule:run` a cada minuto (será tratado na fase de produção).

## Ficheiros
**Novos:** `config/matching.php`; migrações `2026_12_11_000100_…` e `…000200_…`; `app/Support/{BlindIndex,Normalizer,NameSimilarity}.php`; `app/Services/Matching/{MatchingService,MatchScorer,MatchProfile}.php`; `app/Models/DocumentMatch.php`; `app/Enums/{MatchClassification,MatchStatus}.php`; `app/Events/DocumentMatched.php`; `app/Http/Controllers/Api/V1/Documents/MatchController.php`; `app/Http/Resources/MatchResource.php`; `app/Policies/DocumentMatchPolicy.php`; 2 comandos; testes `MatchingTest`, `MatchScorerTest`, `NameSimilarityTest`, `NormalizerTest`.

**Alterados (ficheiros completos):** `app/Models/Document.php` (relações), `app/Models/DocumentField.php` (hook do índice), `app/Policies/DocumentPolicy.php` (`viewMatches`), `app/Services/DocumentService.php` (procura após submeter + `findMatches()`), `config/findster.php`, `routes/api.php`, `routes/console.php`, `phpunit.xml`, `.env.example`.

## Ligação com a Fase 5C
Esta fase foi construída **sobre o commit `1d5a820` (Fase 5C)**. Os achados que publicam sozinhos (imagem pública gerada) passam por `DocumentService::submit()`, que chama `findMatches()` logo a seguir; por isso perdidos e achados ficam cobertos sem mais ligações.

Os achados que ficam em `em_verificacao` (sem OCR ou sem imagem pública) só procuram correspondências quando forem aprovados: **a aprovação da Fase 8 tem de chamar `DocumentService::findMatches($document)`** depois de os passar a `publicado`. A `matching:rescan` nocturna é a rede de segurança (percorre os perdidos visíveis e apanha esses achados).

O dono do perdido vê o achado pela vista pública, incluindo a **imagem pública já com os dados ocultados** (`public_image_url`).

## Limitações conhecidas
- Erros de OCR em **vários** caracteres do número não são apanhados (só 1 de diferença). Os nomes toleram pequenos erros.
- Nomes de uma só palavra não contam como sinal.
- Os pesos e limiares são pontos de partida: ajustar com registos reais antes da demonstração.
- Os valores decifrados dos candidatos passam por memória (até 500 por pesquisa). Adequado à escala do projecto; para volumes grandes seria preciso pré-filtrar mais.
- Ainda não há vista de equipa (Fase 8) nem notificações (Fase 9) nem pedido de recuperação com perguntas de verificação (Fase 7): a correspondência é um **aviso**, não uma entrega.
