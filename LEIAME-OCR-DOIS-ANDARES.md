# OCR em dois andares — validar o tipo, depois extrair com regras de cada tipo

## A ideia
Antes: o OCR extraía campos com regras genéricas, qualquer que fosse o documento.
Agora, por esta ordem:

1. **1.º andar — validar o tipo de documento.** Vê-se que documento é a fotografia (BI, passaporte, carta de condução) e cruza-se com o tipo que o utilizador escolheu. **Se o tipo não for confirmado, não se extrai nada.**
2. **2.º andar — extrair os dados desse tipo**, com um extractor próprio de cada tipo, só depois de o tipo estar confirmado.

Efeito de privacidade: uma fotografia que não seja de um documento suportado (um recibo, uma fotografia qualquer) nem sequer chega a passar por extracção.

## 1.º andar (config/ocr_types.php)
- Cada tipo tem **marcadores** com peso (frases do próprio documento, em português e inglês). O tipo só conta se a soma chegar a 2: uma palavra solta («DRIVING», «REPÚBLICA DE ANGOLA») não chega.
- O passaporte reconhece-se também pela **linha MRZ** (`PNAGO...`).
- **Rotação automática:** se não se reconhece nenhum tipo, tenta-se rodar a fotografia (90°, 270°, 180°) e fica-se com a primeira orientação em que o tipo aparece. Só roda quando é preciso (custa até 3 leituras extra); a cópia rodada é temporária e apagada.
- **Dois documentos na mesma fotografia** (ex.: BI em cima e carta em baixo): separam-se por faixas verticais e só se lê o documento escolhido.

| Situação | `type_status` | Extrai? |
|---|---|---|
| Tipo escolhido e confirmado na fotografia | `confirmado` | Sim |
| Sem tipo escolhido, reconhece-se um | `sugerido` | Sim |
| Escolheu um tipo e a fotografia mostra outro | `tipo_diferente` | **Não** (sugere o tipo certo) |
| Escolheu um tipo que não se consegue confirmar | `tipo_nao_confirmado` | **Não** |
| Sem tipo escolhido e vários na fotografia | `varios_documentos` | **Não** (pede para escolher) |
| Não é nenhum dos 3 tipos | `tipo_nao_reconhecido` | **Não** |

> **Decisão a validar:** o rigor é total («tem de validar antes de extrair»). Se o título do documento estiver ilegível (desfocado, reflexo), mesmo com o tipo escolhido não se extrai e o utilizador preenche à mão. É mais seguro e evita lixo; se preferirem extrair com aviso nesses casos, muda-se numa linha.

## 2.º andar — só os dados comuns a todos os documentos
Decisão: extrair apenas o que aparece **na frente de todos** os documentos suportados:

| Dado | Todos os tipos |
|---|---|
| **Tipo de documento** | validado no 1.º andar |
| **Nome** | sim |
| **Número do documento** | sim (com validação de formato por tipo) |

Filiação, datas (nascimento, emissão, validade), nacionalidade e categoria **deixam de existir** nos três tipos: não aparecem em todos (o BI nem tem data de nascimento na frente), por isso não se pedem, não se extraem e não se guardam.

Cada tipo tem o seu extractor, mas só para chegar a estes dois dados:
- **Bilhete de Identidade:** nome e número pelos rótulos impressos; o número também pelo formato exacto (9+2+3). Os rótulos «Filiação» e «Data de nascimento» continuam a marcar **onde o nome termina** (sem isto o nome engolia a filiação); pontuação perdida pelo OCR («Da, Silva») é limpa.
- **Passaporte:** **MRZ** (com dígitos de controlo, norma ICAO 9303) + zona visual; nome na ordem «Nomes Apelido».
- **Carta de condução:** número da carta pelo formato (prefixo + 5 ou 6 algarismos), **nunca** o número do BI impresso no cartão; nome pela posição, em **todas as linhas** do nome.

**Passaporte e a MRZ.** Um valor só é dado como fiável se o dígito de controlo conferir. A leitura geral costuma truncar a MRZ; por isso há uma **leitura dedicada** (recorte só da zona da MRZ, só caracteres A-Z, 0-9 e «<»). Sem Tesseract ou sem GD usa-se a leitura geral. Qualquer falha aqui **nunca impede a leitura normal**.

**Leitura ampliada (fotografias pequenas).** O Tesseract perde texto pequeno ou colorido (foi o que fez perder o primeiro nome da carta). Para fotografias com menos de 1400 px de largura lê-se também uma cópia **ampliada 2×**, e as caixas voltam à escala original antes de se juntar às outras leituras. Configurável: `TESSERACT_UPSCALE`, `TESSERACT_UPSCALE_BELOW`, `TESSERACT_UPSCALE_FACTOR`.

## Resultado nas 5 fotografias de teste (motor real, Tesseract em português)
| Fotografia | Tipo | Nome | Número |
|---|---|---|---|
| Passaporte de frente | ✓ | ✓ completo (70%) | ✓ (92%) |
| Passaporte rodado 90° | ✓ após rodar 270° | ✓ completo, da MRZ (85%) | ✓ (95%) |
| BI + carta, escolhido BI | ✓ | ✓ (94%) | ✓ (82%) |
| BI + carta, escolhida carta | ✓ | ✓ (75%) | ✓ (45%) |
| BI + carta, **sem escolher** | `varios_documentos` | pede para escolher | pede para escolher |
| BI + carta (qualidade baixa), BI | ✓ | ✓ (93%), já sem a filiação | ✗ não lido |
| Carta sozinha (nome em 2 linhas) | ✓ | ✓ **as duas linhas** (75%) | ✗ não lido |

São 5 fotografias reais: é um sinal, não uma estatística. Escolhendo passaporte numa fotografia de BI, recusa-se (`tipo_diferente`) e não se extrai nada. Cada leitura demora agora **2 a 4 s** (a passagem ampliada e a MRZ dedicada custam uma leitura cada).

**O que se corrigiu em relação à versão anterior**
- Carta com o nome em duas linhas: saía só a segunda. O OCR **nunca chegava a ler** a primeira linha (letras azuis sobre fundo claro); a leitura ampliada recupera-a.
- Apelido do passaporte truncado («Mirand»): passou a sair completo. Confiança do número desse passaporte: 52% → 92%.
- Nome do BI a engolir a filiação (e a vírgula perdida): corrigido.

**O que ainda falha** (o utilizador corrige no ecrã de revisão; o número tem validação de formato):
- Número do BI em fotografias de baixa resolução, e número da carta em cartões com holograma (testado: mesmo um recorte directo leu um algarismo a mais; um número mal lido é pior do que nenhum, por isso não se tenta adivinhar).
- Acentos: a leitura ampliada devolve em maiúsculas sem acento («MOISES»); o utilizador corrige se quiser.

## Para o frontend (`GET/POST .../ocr`)
O recurso do processo passa a incluir `type_status`, `rotation` (0, 90, 180, 270), `candidates` (tipos possíveis, quando há vários), `suggested_type` e `suggestions` (vazio quando não se extraiu). Novos códigos em `warnings`: `tipo_diferente`, `tipo_nao_confirmado`, `varios_documentos`, `tipo_nao_reconhecido`, `tipo_sugerido`, `imagem_rodada`.
Ecrã sugerido: se `type_status` ≠ `confirmado`/`sugerido`, mostrar a mensagem e deixar escolher o tipo (os `candidates` ou o `suggested_type`) e repetir o reconhecimento.

## Instalação
1. Sobrepor os ficheiros do zip (cumulativo: inclui as fases anteriores).
2. `php artisan migrate` — retira das definições dos 3 tipos os campos que não sejam nome e número. **Valores já guardados em registos existentes não se apagam** (deixam de ser pedidos e mostrados). Se preferir recomeçar de zero: `php artisan migrate:fresh --seed`.
3. `php artisan test` — esperado: **262 testes** a passar.
4. Verificar o OCR com uma fotografia: `php artisan ocr:test <imagem> [--type=passaporte] [--text]` (com `OCR_DRIVER=tesseract` e `TESSERACT_TESSDATA` no `.env`). Mostra o 1.º andar (tipo, rotação, pontuações) e o 2.º (campos).
5. Precisa da extensão **GD** do PHP para rodar e recortar. Sem GD, tudo funciona menos a rotação e a leitura dedicada da MRZ.

## Limitações conhecidas
- Dois documentos lado a lado (e não um por cima do outro) não se separam; fica a leitura geral.
- Fotografias com orientação só nos metadados EXIF podem ter caixas desencontradas com o recorte da MRZ (os valores da MRZ só são usados se os dígitos de controlo conferirem, por isso o pior caso é não ajudar).
- O Google Vision continua integrado mas **não foi testado** aqui (sem credenciais); como lê bem a MRZ no texto geral, a leitura dedicada só se aplica ao Tesseract.

## Ficheiros
**Novos (esta alteração):** migração `2026_12_14_000100_keep_only_name_and_number_fields`; testes `FieldsMigrationTest`, `TesseractScaleTest`.
**Novos (anteriores):** `config/ocr_types.php`; `app/Services/Ocr/{DocumentReader, DocumentTypeDetector, TypeDetection, TypeResolution, ReadOutcome, ImageRotator, MrzParser, MrzReader}.php`; `app/Services/Ocr/Extractors/*` (6); testes `OcrTypeValidationTest`, `MrzParserTest`.
**Alterados (completos):** `OcrPipeline`, `OcrResult`, `FieldExtractor`, `OcrProcessResource`, `OcrTestCommand`, `TesseractOcrService` (passagem ampliada), `config/ocr.php`, `DocumentTypeSeeder`, e os testes `DocumentTest`, `OcrTest`.
