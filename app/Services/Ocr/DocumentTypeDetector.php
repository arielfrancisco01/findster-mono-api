<?php

namespace App\Services\Ocr;

use App\Models\DocumentType;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * 1.º andar do reconhecimento: validar o TIPO de documento antes de extrair dados.
 *
 * Cada tipo tem marcadores com peso (config/ocr_types.php). Um tipo está presente se a soma chegar ao mínimo.
 * Assim uma fotografia que não seja de um documento suportado (ou de um tipo diferente do escolhido)
 * não passa por extracção nenhuma.
 */
class DocumentTypeDetector
{
    /** @param  Collection<int, DocumentType>  $types */
    public function detect(OcrResult $ocr, Collection $types): TypeDetection
    {
        $min = (int) config('ocr_types.min_score');
        $compactLines = array_map(fn ($l) => $this->compact($l['text']), $ocr->lines);
        $compactAll = implode('', $compactLines);

        $scores = [];
        $anchors = [];

        foreach ($types as $type) {
            $config = config("ocr_types.types.{$type->slug}");

            if ($config === null) {
                continue;
            }

            $score = 0;
            $anchor = null;

            foreach ($config['markers'] as $phrase => $weight) {
                $needle = $this->compact($phrase);

                if (! str_contains($compactAll, $needle)) {
                    continue;
                }

                $score += $weight;

                // A linha onde o marcador aparece primeiro marca onde começa este documento na fotografia.
                foreach ($compactLines as $i => $line) {
                    if (str_contains($line, $needle)) {
                        $y = (float) $ocr->lines[$i]['box'][1];
                        $anchor = $anchor === null ? $y : min($anchor, $y);
                        break;
                    }
                }
            }

            if (isset($config['mrz_marker_weight']) && ($y = $this->mrzLineY($ocr, $compactLines)) !== null) {
                $score += (int) $config['mrz_marker_weight'];
                $anchor ??= $y;
            }

            if ($score > 0) {
                $scores[$type->slug] = $score;
                $anchors[$type->slug] = $anchor ?? 0.0;
            }
        }

        arsort($scores);

        $present = $types
            ->filter(fn (DocumentType $t) => ($scores[$t->slug] ?? 0) >= $min)
            ->sortByDesc(fn (DocumentType $t) => $scores[$t->slug])
            ->values()
            ->all();

        $status = match (count($present)) {
            0 => TypeDetection::NONE,
            1 => TypeDetection::CONFIRMED,
            default => TypeDetection::SEVERAL,
        };

        return new TypeDetection($status, $scores, $anchors, $present);
    }

    /**
     * Decide com que tipo se pode extrair, cruzando o que a fotografia mostra com o tipo que o utilizador escolheu.
     */
    public function resolve(?DocumentType $selected, TypeDetection $detection): TypeResolution
    {
        $candidates = $detection->present;

        if ($selected !== null) {
            if ($detection->has($selected)) {
                return new TypeResolution(TypeResolution::OK, $selected, null, $candidates);
            }

            return $detection->primary() !== null
                ? new TypeResolution(TypeResolution::DIFFERENT, null, $detection->primary(), $candidates)
                : new TypeResolution(TypeResolution::UNCONFIRMED, null, null, []);
        }

        return match ($detection->status) {
            TypeDetection::CONFIRMED => new TypeResolution(TypeResolution::SUGGESTED, $detection->primary(), $detection->primary(), $candidates),
            TypeDetection::SEVERAL => new TypeResolution(TypeResolution::SEVERAL, null, null, $candidates),
            default => new TypeResolution(TypeResolution::UNRECOGNISED, null),
        };
    }

    /** Posição (y) da primeira linha que parece a MRZ de um passaporte (P + tipo + código do país). */
    private function mrzLineY(OcrResult $ocr, array $compactLines): ?float
    {
        foreach ($compactLines as $i => $line) {
            $mrz = strtoupper((string) preg_replace('/[^A-Za-z0-9<]/', '', $ocr->lines[$i]['text']));

            if (preg_match('/^P[A-Z<]{1,2}AGO[A-Z<]{3,}/', $mrz)) {
                return (float) $ocr->lines[$i]['box'][1];
            }
        }

        return null;
    }

    private function compact(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($text)));
    }
}
