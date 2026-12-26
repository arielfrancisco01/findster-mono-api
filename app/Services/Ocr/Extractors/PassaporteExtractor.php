<?php

namespace App\Services\Ocr\Extractors;

use App\Models\DocumentType;
use App\Services\Ocr\MrzParser;
use App\Services\Ocr\OcrResult;

/**
 * Passaporte: extrai o número e o nome (os dados comuns à frente de todos os documentos suportados).
 * Junta duas fontes e dá prioridade ao que se consegue validar:
 *  - a zona visual (número; apelido e nomes);
 *  - a MRZ, cujo dígito de controlo confirma o número e cuja linha de nomes completa o apelido.
 *
 * O nome sai na ordem «Nomes Apelido» (como num BI).
 */
class PassaporteExtractor extends BaseExtractor
{
    private const NOISE = [
        'surname', 'apelido', 'given', 'names', 'nome', 'nomes', 'estado', 'civil', 'marital', 'status',
        'profissao', 'occupation', 'nacionalidade', 'nationality', 'sexo', 'sex', 'data', 'date', 'birth',
        'nascimento', 'place', 'local', 'passaporte', 'passport', 'republica', 'angola', 'validade', 'expiry',
        'emissao', 'issue', 'signature', 'assinatura', 'tipo', 'type', 'codigo', 'country', 'code',
    ];

    public function extract(OcrResult $ocr, DocumentType $type): array
    {
        // A leitura dedicada da MRZ (quando existe) vai primeiro: o analisador fica com a primeira linha que validar.
        $mrz = MrzParser::parse(array_merge($ocr->mrzLines, array_column($ocr->lines, 'text')));

        return $this->number($ocr, $type, $mrz)
            + $this->name($ocr, $type, $mrz);
    }

    private function number(OcrResult $ocr, DocumentType $type, ?array $mrz): array
    {
        $pattern = $this->identifierPattern($type, '^[A-Z]{1,2}\d{7}$');

        // Número lido na MRZ e confirmado pelo seu dígito de controlo: é o mais fiável.
        if ($mrz && $mrz['number_valid'] && preg_match('~'.$pattern.'~', (string) $mrz['number'])) {
            return $this->suggest($type, 'numero', $mrz['number'], 0.95);
        }

        $found = $this->findByPattern($this->candidates($ocr), $pattern, ['passaporte', 'passport']);

        return $found ? $this->suggest($type, 'numero', $found['value'], $found['confidence']) : [];
    }

    private function name(OcrResult $ocr, DocumentType $type, ?array $mrz): array
    {
        [$surname, $given, $confidence] = $this->visualNames($ocr);

        $mrzGiven = $mrz['given'] ?? null;
        $mrzSurname = $mrz['surname'] ?? null;

        $given ??= $mrzGiven;

        // Apelido: o da MRZ só vale se estiver completo; senão fica o mais comprido dos dois quando são compatíveis.
        if ($mrzSurname !== null && ($surname === null || ($mrz['surname_complete'] ?? false))) {
            $surname = $mrzSurname;
        } elseif ($mrzSurname !== null && $surname !== null && strlen($mrzSurname) > strlen($surname)
            && str_contains($this->alnum($mrzSurname), $this->alnum($surname))) {
            $surname = $mrzSurname;
        }

        if ($given === null && $surname === null) {
            return [];
        }

        $parts = array_filter([$given, $surname]);
        $confidence ??= 0.6;

        // Confiança baixa para o utilizador rever: só uma das partes, ou apelido que pode estar truncado.
        if (count($parts) < 2) {
            $confidence = min($confidence, 0.5);
        } elseif (! ($mrz['surname_complete'] ?? false)) {
            $confidence = min($confidence, 0.7);
        } else {
            // Linha dos nomes da MRZ lida por inteiro (apelido e nomes). Não tem dígito de controlo, mas vem de
            // uma leitura dedicada e completa, por isso merece mais confiança do que a leitura visual.
            $confidence = max($confidence, 0.85);
        }

        return $this->suggest($type, 'nome', $this->titleCase(implode(' ', $parts)), $confidence);
    }

    /**
     * Apelido e nomes pela zona visual: pelos rótulos («Apelido / Surname», «Nome / Given names») se foram lidos;
     * senão pelas duas linhas em maiúsculas que vêm a seguir à linha do tipo e do código do país («PN AGO»).
     *
     * @return array{0: ?string, 1: ?string, 2: ?float} apelido, nomes, confiança
     */
    private function visualNames(OcrResult $ocr): array
    {
        $lines = $ocr->lines;

        $surname = $this->valueBelow($lines, ['surname', 'apelido']);
        $given = $this->valueBelow($lines, ['givennames', 'nomes']);

        if ($surname === null || $given === null) {
            $start = null;

            foreach ($lines as $i => $line) {
                if (preg_match('/^p[a-z]{0,2}ago/', $this->plain((string) preg_replace('/[^A-Za-z0-9]/', '', $line['text'])))) {
                    $start = $i;
                    break;
                }
            }

            if ($start !== null) {
                $values = [];

                for ($k = $start + 1; $k < count($lines) && count($values) < 2; $k++) {
                    if ($this->usable($lines[$k])) {
                        $values[] = $lines[$k];
                    }
                }

                $surname ??= isset($values[0]) ? $values[0] : null;
                $given ??= isset($values[1]) ? $values[1] : null;
            }
        }

        $words = fn (?array $line) => $line ? implode(' ', $this->nameWords($line['text'])) : null;
        $confidences = array_filter([$surname['confidence'] ?? null, $given['confidence'] ?? null], fn ($c) => $c !== null);

        return [
            $words($surname) ?: null,
            $words($given) ?: null,
            $confidences ? array_sum($confidences) / count($confidences) : null,
        ];
    }

    /** Primeira linha utilizável a seguir a uma linha que contém um dos rótulos. */
    private function valueBelow(array $lines, array $labels): ?array
    {
        foreach ($lines as $i => $line) {
            $compact = $this->alnum($line['text']);

            foreach ($labels as $label) {
                if (str_contains($compact, strtoupper($label))) {
                    for ($k = $i + 1; $k < min(count($lines), $i + 3); $k++) {
                        if ($this->usable($lines[$k])) {
                            return $lines[$k];
                        }
                    }
                }
            }
        }

        return null;
    }

    /** Linha em maiúsculas que parece um nome e não é um rótulo impresso. */
    private function usable(array $line): bool
    {
        if (! $this->looksLikeName($line)) {
            return false;
        }

        foreach (preg_split('/[^a-z]+/', $this->plain($line['text'])) ?: [] as $word) {
            if (in_array($word, self::NOISE, true)) {
                return false;
            }
        }

        return true;
    }
}
