<?php

namespace App\Services\Ocr\Extractors;

use App\Models\DocumentType;
use App\Services\Ocr\OcrResult;
use App\Support\DocumentNumber;

/**
 * Carta de condução (Angola). Tem DOIS números: o do BI do titular («N.º do BI / National ID N.º»)
 * e o da própria carta («Carta / Licence N.º», com prefixo e hífen). O identificador do Findster é o da carta.
 *
 * Extrai: nome e número da carta. A categoria e as datas (primeira emissão, período de validade) ficam para
 * preencher à mão até se confirmar o que cada uma significa no cartão.
 */
class CartaConducaoExtractor extends BaseExtractor
{
    /** Linhas que já não fazem parte do nome (começa o resto do cartão). */
    private const STOP = ['sexo', 'sex', 'nascimento', 'birth', 'national', 'restric', 'pessoais', 'validade', 'validity'];

    /** Linhas do cabeçalho do cartão. */
    private const HEADER = ['driving', 'licence', 'license', 'conducao', 'carta', 'sadc', 'angola', 'name', 'nome'];

    public function extract(OcrResult $ocr, DocumentType $type): array
    {
        return $this->number($ocr, $type) + $this->name($ocr, $type);
    }

    private function number(OcrResult $ocr, DocumentType $type): array
    {
        $pattern = $this->identifierPattern($type, '^[A-Z]{2,3}\d{5,6}$');
        $found = $this->findByPattern($this->candidates($ocr), $pattern, ['licence', 'carta']);

        if ($found === null) {
            return [];
        }

        // Forma canónica com hífen (LD-123143), a mesma que se guarda e indexa.
        $canonical = DocumentNumber::canonical($type, $found['value']) ?? $found['value'];

        return $this->suggest($type, 'numero', $canonical, $found['confidence']);
    }

    /**
     * O nome vem a seguir ao cabeçalho («CARTA DE CONDUÇÃO / DRIVING LICENCE / Nome/Name») e antes do número
     * do BI. Os rótulos pequenos quase nunca são lidos, por isso usa-se esta posição.
     */
    private function name(OcrResult $ocr, DocumentType $type): array
    {
        $lines = $ocr->lines;
        $start = null;

        foreach ($lines as $i => $line) {
            $plain = $this->plain($line['text']);

            if (str_contains($plain, 'driving') || str_contains($plain, 'conduc')) {
                $start = $i; // fica com a última linha do cabeçalho
            }

            if ($start !== null && $i > $start + 1) {
                break;
            }
        }

        if ($start === null) {
            return [];
        }

        $words = [];
        $confidences = [];

        for ($k = $start + 1; $k < min(count($lines), $start + 5); $k++) {
            $line = $lines[$k];
            $plain = $this->plain($line['text']);

            if ($this->isStop($plain, $line['text'])) {
                break;
            }

            if ($this->isHeader($plain) || $this->mixesLettersAndDigits($line['text']) || ! $this->looksLikeName($line, 0.6, 1)) {
                continue;
            }

            $kept = $this->nameWords($line['text']);

            // Ruído de OCR no fim da linha (um «E» solto, algarismos).
            while ($kept !== [] && strtolower(end($kept)) === 'e') {
                array_pop($kept);
            }

            if ($kept !== []) {
                array_push($words, ...$kept);
                $confidences[] = $line['confidence'];
            }
        }

        if (count($words) < 2) {
            return [];
        }

        // Valor deduzido pela posição (não por rótulo): confiança limitada para o utilizador rever.
        return $this->suggest($type, 'nome', $this->titleCase(implode(' ', $words)), min(0.75, array_sum($confidences) / count($confidences)));
    }

    /** Uma palavra com letras e algarismos juntos («BOLAO39») é um número mal lido, não um nome. */
    private function mixesLettersAndDigits(string $text): bool
    {
        return preg_match('/\p{L}\d|\d\p{L}/u', $text) === 1;
    }

    private function isStop(string $plain, string $text): bool
    {
        foreach (self::STOP as $word) {
            if (str_contains($plain, $word)) {
                return true;
            }
        }

        // O número do BI (muitos algarismos) marca o fim do nome.
        return preg_match_all('/\d/', $text) >= 6;
    }

    private function isHeader(string $plain): bool
    {
        foreach (preg_split('/[^a-z]+/', $plain) ?: [] as $word) {
            if (in_array($word, self::HEADER, true)) {
                return true;
            }
        }

        return false;
    }
}
