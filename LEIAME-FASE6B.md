# Fase 6B — Pesquisa por número, «avisar-me se aparecer» e formato do número por tipo

## Decisões que esta fase implementa
1. **Só três tipos de documento nesta versão:** Bilhete de Identidade, Passaporte e Carta de condução. Os outros três (cartão de eleitor, cartão profissional, «outro») ficam **inactivos** (não se apagam).
2. **O número do documento é a chave.** A correspondência perdido ↔ achado exige o **mesmo tipo e o número EXACTAMENTE igual**: sem tolerância a erros de digitação e sem correspondência só por nome. O nome, os restantes campos e o contexto apenas reforçam ou enfraquecem (um nome muito diferente com o mesmo número fica «provável», não «forte»).
3. **Perdido:** tipo, **nome** e **número** obrigatórios; data, município, bairro, ponto de referência e descrição são **opcionais** («não sei»). Achado: continua a exigir data e zona (quem encontra sabe onde), e passa a exigir também o número.
4. **«Procurar o meu documento»:** só para utilizadores autenticados, por **tipo + número exacto**. Não há pesquisa por nome.
5. **«Avisar-me se aparecer»** é o registo de perdido num só passo (tipo, número e nome).
6. **Formato do número por tipo**, validado ao gravar, pesquisar e avisar, com **exemplo** para a interface.

## Instalação
1. Sobrepor os ficheiros do zip na raiz do projecto (o zip é cumulativo: inclui as Fases 6 e 7).
2. `php artisan migrate` — acrescenta as colunas do formato, **desactiva os 3 tipos não suportados**, torna o número obrigatório e preenche os padrões. Funciona sobre uma base que já tenha dados.
3. `php artisan test` — esperado: **216 testes** a passar (177 + 39 novos).

## Formato do número (config/document_numbers.php)
O padrão aplica-se ao valor **em maiúsculas e sem espaços nem hífenes**. O que se guarda e indexa é a forma canónica.

| Tipo | Formato | Exemplo | Notas |
|---|---|---|---|
| Bilhete de Identidade | 9 algarismos + 2 letras + 3 algarismos (14 caracteres) | `123456789LA012` | Valida-se só a **estrutura** (ver pontos a confirmar) |
| Passaporte | 2 letras + 7 algarismos; modelos anteriores: 1 letra + 7 algarismos | `AB1234567` / `A1234567` | As duas variantes são aceites |
| Carta de condução | prefixo de 2 ou 3 letras + hífen + **5 ou 6** algarismos | `LD-123143` | Guarda-se sempre com hífen: `ld 123143`, `LD123143` e `LD-123143` são o mesmo número |

Para outros tipos (se algum dia for activado): regra genérica de 6 a 20 letras ou algarismos.

## Endpoints novos (autenticados)
| Método | Rota | Descrição |
|---|---|---|
| POST | `/api/v1/found/search` | `{document_type_id, number}` → achados disponíveis com esse número (vista pública). Limite: 20 pesquisas/hora por conta |
| POST | `/api/v1/lost-alerts` | `{document_type_id, number, name, truthful, event_date?, municipality_id?, neighbourhood?, landmark?, description?}` → regista e publica o perdido. Limite: 10/hora por conta |

**`found/search` devolve:** `results[]` (vista pública do achado: código, tipo, local e data, nome mascarado, imagem tapada, `my_request_code` se já tem pedido em curso) e `alert_code` (código do aviso activo, se já existir um para este número). Sem resultados: mensagem «Não encontrámos… pode pedir para ser avisado».

**`GET /api/v1/meta/document-types`** passa a incluir, em cada tipo, `number_format: {example, hint, pattern, hyphen}` para a interface mostrar o exemplo depois de escolher o tipo e validar à medida que se escreve (aplicar o `pattern` ao valor em maiúsculas e sem espaços nem hífenes).

**Erros:** número inválido → 422 em `number` (na pesquisa e no aviso) ou `fields.numero` (ao gravar um registo), com a dica e o exemplo do tipo. Aviso repetido para o mesmo número → 409.

## Fluxo no ecrã
1. O cidadão escolhe o tipo → aparece o exemplo → escreve o número → **Procurar**.
2. **Há resultado** → vê o achado (nome mascarado, imagem tapada, local e data) → «É este?» → perguntas de verificação (Fase 7).
3. **Não há** → **Avisar-me se aparecer** (pede só o nome; data e zona opcionais) → o registo fica publicado e a correspondência acontece quando o achado for publicado.

## Privacidade
- A pesquisa usa o **índice cego**: o número nunca é decifrado. O registo de actividades guarda só quantos resultados houve, **nunca o número pesquisado**.
- Só a vista pública: nunca número, nome completo, filiação, data de nascimento nem a imagem original. A barreira real continua a ser as perguntas de verificação, a equipa e a entrega presencial.
- O limite é por **conta**, não por IP (o IP contorna-se), e a pesquisa exige autenticação para ser possível identificar e bloquear quem teste números em massa.
- O achado do próprio utilizador não aparece nos seus resultados.

## O que mudou em comportamentos anteriores
- **Fase 6:** deixou de haver tolerância de 1 carácter e correspondência só por nome. A classe «fraca» só surge agora quando o número é igual mas há penalizações (ex.: data de nascimento diferente). As fracas continuam sem notificar.
- **Fase 7:** sem alterações.
- Os achados passam a exigir o número (quem tem o documento na mão consegue lê-lo). Um achado sem número já não pode ser publicado.

## Pontos a confirmar
1. **Carta de condução: 5 ou 6 algarismos.** Nos exemplos que enviou há uma carta cujo número tem **5 algarismos** (prefixo de 2 letras), por isso o formato aceita 5 ou 6. Se for só um caso antigo e quiser só 6, é uma linha em `config/document_numbers.php`.
2. **BI: «caracteres de controlo».** Não tenho o algoritmo de controlo do BI e não o vou inventar: valida-se a estrutura (9 + 2 + 3) e o formato exacto. Se tiver a fonte do algoritmo, acrescenta-se como validação adicional.
3. **Passaporte: verificação pelo MRZ (melhoria futura).** Nos dois passaportes dos exemplos, a linha MRZ traz um dígito de controlo do número (norma ICAO, pesos 7-3-1) que confere com o número impresso. Dá para usar, quando o OCR ler a MRZ, para confirmar ou corrigir o número lido da fotografia. Não está nesta versão.
4. As fotografias dos exemplos mostram documentos de pessoas reais: usei-as só para confirmar formatos. **Convém não as guardar no repositório** nem usá-las em testes (os testes usam números inventados).

## Ficheiros
**Novos:** `config/document_numbers.php`; migração `2026_12_13_000100_…`; `app/Support/DocumentNumber.php`; `NumberSearchController`, `LostAlertController`; `SearchByNumberRequest`, `StoreLostAlertRequest`; teste `NumberSearchTest`.
**Alterados (completos):** `DocumentService` (valida o número, perdido só exige tipo/nome/número), `OcrPipeline` (valida ao aceitar), `MatchingService`, `MatchScorer`, `MatchProfile`, `config/matching.php`, `DocumentTypeField`, `DocumentTypeSeeder`, `MetaController`, `AppServiceProvider` (limites), `routes/api.php`, e os testes `DocumentTest`, `MatchingTest`, `MatchScorerTest`, `PublicImageTest`.
