# Resultados do benchmark OCR

Cada célula: campos recuperados exactos / aproximados (>= 85 % de semelhança).

| Cenário | tesseract | tesseract_prep | tesseract_deskew |
|---|---|---|---|
| baixa_resolucao |  35.7% /  64.3% | 100.0% / 100.0% |  42.9% /  57.1% |
| danificado |  57.1% /  71.4% |  64.3% /  71.4% |   7.1% /  42.9% |
| desfocada |   0.0% /  35.7% |   0.0% /   0.0% |   0.0% /  42.9% |
| inclinada |   0.0% /   0.0% |   0.0% /   0.0% |  50.0% /  57.1% |
| nitida | 100.0% / 100.0% | 100.0% / 100.0% |  35.7% /  85.7% |
| pouca_luz |  78.6% /  92.9% | 100.0% / 100.0% |   0.0% /   0.0% |
| ruido |  57.1% /  71.4% |  71.4% / 100.0% |   0.0% /   0.0% |
| **TOTAL** | ** 46.9% /  62.2%** | ** 62.2% /  67.3%** | ** 19.4% /  40.8%** |

## Por campo (aproximado)

| Campo | tesseract | tesseract_prep | tesseract_deskew |
|---|---|---|---|
| nome |  75.0% |  71.4% |  53.6% |
| numero |  50.0% |  57.1% |  39.3% |
| data_nascimento |  50.0% |  71.4% |  21.4% |
| filiacao |  85.7% |  71.4% |  57.1% |

## Tempo médio por imagem

| Motor | segundos |
|---|---|
| tesseract | 0.37 |
| tesseract_prep | 2.05 |
| tesseract_deskew | 1.89 |