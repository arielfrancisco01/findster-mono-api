<?php

namespace App\Services\Ocr;

use App\Models\DocumentType;
use App\Models\DocumentTypeField;
use Illuminate\Support\Str;

/**
 * Transforma o texto lido em campos sugeridos, usando a configuração de cada tipo de documento
 * (rótulos impressos, padrão do valor e número máximo de linhas). É independente do motor OCR.
 *
 * Os valores são SUGESTÕES: nunca ficam confirmados sem revisão do utilizador.
 */
class FieldExtractor
{
    private const PARTICLES = '/\s(E|Da|De|Do|Dos|Das)\s/u';

    /** Palavras de texto com confiança abaixo disto são ruído (ex.: "q" solto). */
    private const MIN_TEXT_CONFIDENCE = 0.45;

    /** Um espaço maior que isto (x altura das palavras) separa colunas (ex.: "ASSINATURA DO TITULAR"). */
    private const COLUMN_GAP = 3.5;

    /** Distância vertical máxima (x altura das palavras) entre linhas do mesmo valor. */
    private const LINE_GAP = 2.2;

    /**
     * @param  iterable<DocumentTypeField>  $fields
     * @param  list<string>  $stopLabels  rótulos de dados que NÃO se extraem mas que marcam onde um valor termina
     *                                    (ex.: «Filiação» num BI, para o nome não a engolir)
     * @return array<string, array{label: string, value: string, confidence: float}>
     */
    public function extract(OcrResult $ocr, iterable $fields, array $stopLabels = []): array
    {
        $fields = collect($fields);
        $medianHeight = $this->medianHeight($ocr);

        $allLabels = $fields
            ->flatMap(fn ($f) => $f->ocr_labels ?? [])
            ->concat($stopLabels)
            ->map(fn ($l) => $this->compact($l))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $out = [];

        foreach ($fields as $field) {
            $found = $this->fromLabels($ocr->lines, $field, $allLabels, $medianHeight)
                ?? $this->fromPattern($ocr->lines, $field);

            if ($found !== null) {
                $out[$field->key] = [
                    'label' => $field->label,
                    'value' => $found['value'],
                    'confidence' => round($found['confidence'], 3),
                ];
            }
        }

        return $out;
    }

    /** Identifica o tipo de documento pelas palavras-chave impressas (ex.: "BILHETE DE IDENTIDADE"). */
    public function detectType(OcrResult $ocr, iterable $types): ?DocumentType
    {
        $haystack = ' '.$this->normalize($ocr->text).' ';
        $best = null;
        $bestScore = 0;
        $tie = false;

        foreach ($types as $type) {
            $score = 0;

            foreach ($type->ocr_keywords ?? [] as $keyword) {
                if (str_contains($haystack, ' '.$this->normalize($keyword).' ')) {
                    $score++;
                }
            }

            if ($score > $bestScore) {
                [$best, $bestScore, $tie] = [$type, $score, false];
            } elseif ($score === $bestScore && $score > 0) {
                $tie = true;
            }
        }

        return $tie ? null : $best;
    }

    private function fromLabels(array $lines, $field, array $allLabels, float $medianHeight): ?array
    {
        $labels = collect($field->ocr_labels ?? [])
            ->map(fn ($l) => $this->compact($l))
            ->filter()
            ->unique()
            ->sortByDesc(fn ($l) => strlen($l)) // "nome completo" antes de "nome"
            ->values();

        $textual = $field->kind === 'text' && blank($field->ocr_pattern);
        $maxLines = max(1, (int) ($field->ocr_max_lines ?? 1));

        foreach ($lines as $i => $line) {
            foreach ($labels as $label) {
                $rest = $this->wordsAfterLabel($line['words'], $label);

                if ($rest === null) {
                    continue;
                }

                // Valor na mesma linha do rótulo (depois dele)...
                $parts = [];
                $first = $this->meaningful($this->trimColumns($rest, $medianHeight), $textual);

                if ($first !== []) {
                    $parts[] = $first;
                }

                // ...e/ou nas linhas seguintes, até ao próximo rótulo ou ao limite de linhas do campo.
                $previousTop = $line['box'][1];

                for ($k = $i + 1; $k < count($lines) && count($parts) < $maxLines; $k++) {
                    $next = $lines[$k];

                    // A distância máxima entre linhas do mesmo valor mede-se pelo tamanho do texto dessa linha:
                    // o valor impresso costuma ser maior que as etiquetas pequenas que dominam a mediana.
                    if ($this->isLabelLine($next['words'], $allLabels)
                        || $next['box'][1] - $previousTop > self::LINE_GAP * max($medianHeight, (float) $next['box'][3])) {
                        break;
                    }

                    $words = $this->meaningful($this->trimColumns($next['words'], $medianHeight), $textual);

                    if ($words !== []) {
                        $parts[] = $words;
                    }

                    $previousTop = $next['box'][1];
                }

                $parsed = $parts === [] ? null : $this->parseValue(array_merge(...$parts), $field);

                if ($parsed !== null) {
                    return $parsed;
                }

                break; // este rótulo não deu valor útil; segue para a linha seguinte
            }
        }

        return null;
    }

    private function fromPattern(array $lines, $field): ?array
    {
        if (blank($field->ocr_pattern)) {
            return null;
        }

        foreach ($lines as $line) {
            $compact = strtoupper((string) preg_replace('/[\s.\-]/', '', $line['text']));

            if (preg_match($field->ocr_pattern, $compact, $m)) {
                return ['value' => $m[0], 'confidence' => (float) $line['confidence']];
            }
        }

        return null;
    }

    /** Palavras que vêm depois do rótulo, ou null se a linha não começa pelo rótulo. */
    private function wordsAfterLabel(array $words, string $label): ?array
    {
        $consumed = '';
        $used = 0;

        foreach ($words as $word) {
            if (strlen($consumed) >= strlen($label)) {
                break;
            }

            $consumed .= $this->compact($word['text']);
            $used++;
        }

        return $consumed === $label ? array_slice($words, $used) : null;
    }

    /** Rótulos curtos (ex.: "n.º") só contam como rótulo quando estão sozinhos na linha. */
    private function isLabelLine(array $words, array $allLabels): bool
    {
        foreach ($allLabels as $label) {
            $rest = $this->wordsAfterLabel($words, $label);

            if ($rest !== null && (strlen($label) >= 4 || $rest === [])) {
                return true;
            }
        }

        return false;
    }

    /** Corta a linha onde começa outra coluna (espaço grande entre palavras). */
    private function trimColumns(array $words, float $medianHeight): array
    {
        usort($words, fn ($a, $b) => $a['box'][0] <=> $b['box'][0]);

        $kept = [];

        foreach ($words as $word) {
            if ($kept !== []) {
                $last = $kept[array_key_last($kept)];

                if ($word['box'][0] - ($last['box'][0] + $last['box'][2]) > self::COLUMN_GAP * $medianHeight) {
                    break;
                }
            }

            $kept[] = $word;
        }

        return $kept;
    }

    /**
     * Remove pontuação solta e, em campos de texto, ruído: palavras de confiança baixa, sem letras,
     * ou com uma só letra (excepto "e", como em "Pai e Mãe").
     */
    private function meaningful(array $words, bool $textual): array
    {
        $words = array_values(array_filter($words, fn ($w) => $this->compact($w['text']) !== ''));

        if (! $textual) {
            return $words;
        }

        return array_values(array_filter($words, fn ($w) => $w['confidence'] >= self::MIN_TEXT_CONFIDENCE
            && preg_match('/\p{L}/u', $w['text'])
            && (mb_strlen($this->compact($w['text'])) > 1 || Str::lower($w['text']) === 'e')));
    }

    private function parseValue(array $words, $field): ?array
    {
        $text = trim(implode(' ', array_column($words, 'text')), ' :-');
        $confidence = array_sum(array_column($words, 'confidence')) / count($words);

        if ($field->kind === 'date') {
            $date = $this->parseDate($text);

            return $date ? ['value' => $date, 'confidence' => $confidence] : null;
        }

        if (filled($field->ocr_pattern)) {
            $compact = strtoupper((string) preg_replace('/[\s.\-]/', '', $text));

            return preg_match($field->ocr_pattern, $compact, $m)
                ? ['value' => $m[0], 'confidence' => $confidence]
                : null;
        }

        return mb_strlen($text) >= 2 ? ['value' => $this->tidy($text), 'confidence' => $confidence] : null;
    }

    /** dd/mm/aaaa (ou com - ou .) para aaaa-mm-dd; null se a data não existir. */
    private function parseDate(string $text): ?string
    {
        if (! preg_match('/(\d{1,2})\s*[\/\-.]\s*(\d{1,2})\s*[\/\-.]\s*(\d{4})/', $text, $m)) {
            return null;
        }

        [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];

        if ($year < 1900 || $year > 2100 || ! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /** "TERESA MUKUAXI E ANA" -> "Teresa Mukuaxi e Ana" (quando a maior parte vem em maiúsculas). */
    private function tidy(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text), " \t,.;:-");
        $letters = (string) preg_replace('/[^\p{L}]/u', '', $text);
        $length = mb_strlen($letters);

        if ($length > 0 && preg_match_all('/\p{Lu}/u', $letters) / $length >= 0.7) {
            $text = mb_convert_case(mb_strtolower($text), MB_CASE_TITLE);
            $text = (string) preg_replace_callback(self::PARTICLES, fn ($m) => ' '.mb_strtolower(trim($m[0])).' ', $text);
        }

        return $text;
    }

    private function medianHeight(OcrResult $ocr): float
    {
        $heights = array_map(fn ($w) => $w['box'][3], $ocr->words);

        if ($heights === []) {
            return 20.0;
        }

        sort($heights);

        return (float) max(1, $heights[intdiv(count($heights), 2)]);
    }

    private function normalize(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));
    }

    private function compact(string $text): string
    {
        return str_replace(' ', '', $this->normalize($text));
    }
}
