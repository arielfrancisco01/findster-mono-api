<?php

namespace App\Services\Ocr\Extractors;

use App\Models\DocumentType;
use App\Services\Ocr\OcrResult;
use Illuminate\Support\Str;

/** Ferramentas comuns aos extractores por tipo. */
abstract class BaseExtractor implements DocumentExtractor
{
    private const PARTICLES = ['e', 'da', 'de', 'do', 'dos', 'das'];

    /** Sugestão para um campo do tipo (vazio se o tipo não tem esse campo). */
    protected function suggest(DocumentType $type, string $key, string $value, float $confidence): array
    {
        $field = $type->fields->firstWhere('key', $key);

        if ($field === null || trim($value) === '') {
            return [];
        }

        return [$key => ['label' => $field->label, 'value' => $value, 'confidence' => round(max(0.0, min(1.0, $confidence)), 3)]];
    }

    /** Padrão (com ^ e $) do campo identificador do tipo, ou o por omissão. */
    protected function identifierPattern(DocumentType $type, string $default): string
    {
        return $type->fields->firstWhere('is_identifier', true)?->value_pattern ?: $default;
    }

    /**
     * Palavras (e pares de palavras seguidas, como «N» «2924341») em maiúsculas e só com letras e algarismos.
     *
     * @return list<array{value: string, confidence: float, line: int, text: string}>
     */
    protected function candidates(OcrResult $ocr, bool $skipMrzLines = true): array
    {
        $out = [];

        foreach ($ocr->lines as $i => $line) {
            if ($skipMrzLines && substr_count($line['text'], '<') >= 3) {
                continue;
            }

            $words = $line['words'];

            foreach ($words as $k => $word) {
                $out[] = ['value' => $this->alnum($word['text']), 'confidence' => (float) $word['confidence'], 'line' => $i, 'text' => $line['text']];

                if (isset($words[$k + 1])) {
                    $out[] = [
                        'value' => $this->alnum($word['text'].$words[$k + 1]['text']),
                        'confidence' => ($word['confidence'] + $words[$k + 1]['confidence']) / 2,
                        'line' => $i,
                        'text' => $line['text'],
                    ];
                }
            }
        }

        return array_values(array_filter($out, fn ($c) => $c['value'] !== ''));
    }

    /**
     * Primeiro candidato que respeita o padrão, preferindo os que estão numa linha com um dos termos dados.
     *
     * @param  list<string>  $preferNear  termos (sem acentos, em minúsculas) que reforçam a escolha
     */
    protected function findByPattern(array $candidates, string $pattern, array $preferNear = []): ?array
    {
        $matches = array_values(array_filter($candidates, fn ($c) => preg_match('~'.$pattern.'~', $c['value']) === 1));

        if ($matches === []) {
            return null;
        }

        foreach ($matches as $match) {
            $line = Str::lower(Str::ascii($match['text']));

            foreach ($preferNear as $term) {
                if (str_contains($line, $term)) {
                    return $match;
                }
            }
        }

        return $matches[0];
    }

    protected function alnum(string $text): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii($text)));
    }

    protected function plain(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }

    /** «WILTON VIEGAS» -> «Wilton Viegas»; partículas (da, de, e...) em minúsculas fora do início. */
    protected function titleCase(string $text): string
    {
        $words = preg_split('/\s+/u', trim(mb_strtolower($text))) ?: [];

        return implode(' ', array_map(
            fn ($w, $i) => ($i > 0 && in_array($w, self::PARTICLES, true)) ? $w : mb_convert_case($w, MB_CASE_TITLE),
            $words,
            array_keys($words)
        ));
    }

    /** Palavras de um nome: só letras, sem ruído de OCR (1 letra solta, algarismos, pontuação). */
    protected function nameWords(string $text): array
    {
        $words = preg_split('/[^\p{L}\'-]+/u', $text) ?: [];

        return array_values(array_filter($words, fn ($w) => mb_strlen(trim($w, "'-")) >= 2 || Str::lower($w) === 'e'));
    }

    /** Linha em maiúsculas e quase só com letras (um nome ou apelido impresso); tolera até $maxDigits algarismos de ruído. */
    protected function looksLikeName(array $line, float $minConfidence = 0.4, int $maxDigits = 0): bool
    {
        $letters = (string) preg_replace('/[^\p{L}]/u', '', $line['text']);
        $length = mb_strlen($letters);

        if ($length < 3 || $line['confidence'] < $minConfidence) {
            return false;
        }

        $upper = preg_match_all('/\p{Lu}/u', $letters);
        $digits = preg_match_all('/\d/', $line['text']);

        return $upper / $length >= 0.8 && $digits <= $maxDigits;
    }
}
