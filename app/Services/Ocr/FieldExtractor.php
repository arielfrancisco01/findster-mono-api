<?php

namespace App\Services\Ocr;

use App\Models\DocumentType;
use Illuminate\Support\Str;

/**
 * Transforma o texto lido em campos sugeridos, usando a configuração de cada tipo de documento
 * (rótulos impressos e padrão do valor). É independente do motor OCR.
 *
 * Os valores são SUGESTÕES: nunca ficam confirmados sem revisão do utilizador.
 */
class FieldExtractor
{
    private const PARTICLES = '/\s(E|Da|De|Do|Dos|Das)\s/u';

    /**
     * @param  iterable<\App\Models\DocumentTypeField>  $fields
     * @return array<string, array{label: string, value: string, confidence: float}>
     */
    public function extract(OcrResult $ocr, iterable $fields): array
    {
        $fields = collect($fields);

        $allLabels = $fields
            ->flatMap(fn ($f) => $f->ocr_labels ?? [])
            ->map(fn ($l) => $this->compact($l))
            ->filter()
            ->all();

        $out = [];

        foreach ($fields as $field) {
            $found = $this->fromLabels($ocr->lines, $field, $allLabels) ?? $this->fromPattern($ocr->lines, $field);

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

    private function fromLabels(array $lines, $field, array $allLabels): ?array
    {
        $labels = collect($field->ocr_labels ?? [])
            ->map(fn ($l) => $this->compact($l))
            ->filter()
            ->sortByDesc(fn ($l) => strlen($l)) // "nome completo" antes de "nome"
            ->values();

        foreach ($lines as $i => $line) {
            foreach ($labels as $label) {
                $rest = $this->wordsAfterLabel($line['words'], $label);

                if ($rest === null) {
                    continue;
                }

                $rest = $this->meaningful($rest);

                // Valor na linha seguinte (rótulo em cima, valor por baixo).
                if ($rest === []) {
                    $next = $lines[$i + 1] ?? null;

                    if ($next === null || in_array($this->compact($next['text']), $allLabels, true)) {
                        break;
                    }

                    $rest = $this->meaningful($next['words']);
                }

                $parsed = $rest === [] ? null : $this->parseValue($rest, $field);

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

    /** Remove palavras que são só pontuação (":" "-"). */
    private function meaningful(array $words): array
    {
        return array_values(array_filter($words, fn ($w) => $this->compact($w['text']) !== ''));
    }

    private function parseValue(array $words, $field): ?array
    {
        $text = trim(implode(' ', array_column($words, 'text')), " :-");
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

    /** "TERESA MUKUAXI" -> "Teresa Mukuaxi" (só quando vem todo em maiúsculas). */
    private function tidy(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($text === mb_strtoupper($text)) {
            $text = mb_convert_case(mb_strtolower($text), MB_CASE_TITLE);
            $text = (string) preg_replace_callback(self::PARTICLES, fn ($m) => ' '.mb_strtolower(trim($m[0])).' ', $text);
        }

        return $text;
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
