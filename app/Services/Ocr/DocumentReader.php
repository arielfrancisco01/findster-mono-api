<?php

namespace App\Services\Ocr;

use App\Models\DocumentType;
use App\Services\Ocr\Extractors\ExtractorRegistry;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Lê uma fotografia em dois andares:
 *  1. VALIDAR O TIPO: ver que documento é (rodando a fotografia se não se reconhecer nenhum) e cruzar com o
 *     tipo escolhido pelo utilizador;
 *  2. EXTRAIR OS DADOS com o extractor próprio desse tipo (só se o tipo foi confirmado).
 */
class DocumentReader
{
    public function __construct(
        private readonly OcrServiceInterface $ocr,
        private readonly DocumentTypeDetector $detector,
        private readonly ExtractorRegistry $extractors,
        private readonly ImageRotator $rotator,
        private readonly MrzReader $mrz,
    ) {}

    /** @param  Collection<int, DocumentType>|null  $types  tipos activos (com os campos); por omissão vai buscá-los */
    public function read(string $path, ?DocumentType $selected = null, ?Collection $types = null): ReadOutcome
    {
        $types ??= DocumentType::query()->where('is_active', true)->with('fields')->get();

        // $working é a fotografia na posição certa (a original, ou uma cópia rodada que se apaga no fim).
        [$result, $detection, $rotation, $working] = $this->readUpright($path, $this->ocr->recognize($path), $types);

        try {
            $resolution = $this->detector->resolve($selected, $detection);
            $suggestions = [];

            if ($resolution->canExtract()) {
                $type = $resolution->type->loadMissing('fields');

                // Se a fotografia mostra dois documentos, só se lê a faixa do documento escolhido.
                [$from, $to] = $detection->bandFor($type);
                $scoped = $from !== null ? $result->restrictToBand($from, $to) : $result;

                // Passaporte: segunda leitura, dedicada, da MRZ (os dígitos de controlo confirmam os dados).
                if (config("ocr_types.types.{$type->slug}.dedicated_mrz") && $this->mrz->available()) {
                    $scoped = $scoped->withMrzLines($this->mrz->read($working, $scoped));
                }

                $suggestions = $this->extractors->for($type)->extract($scoped, $type);
            }
        } finally {
            if ($working !== $path) {
                @unlink($working);
            }
        }

        return new ReadOutcome($result, $detection, $resolution, $rotation, $suggestions);
    }

    /**
     * Se a fotografia não mostra nenhum tipo, tenta rodá-la (de lado ou ao contrário). Só roda quando não se
     * reconhece nenhum tipo tal como está, para não gastar tempo nem arriscar piorar uma leitura boa.
     *
     * @param  Collection<int, DocumentType>  $types
     * @return array{0: OcrResult, 1: TypeDetection, 2: int, 3: string} leitura, detecção, graus rodados e caminho da fotografia na posição certa
     */
    private function readUpright(string $path, OcrResult $result, Collection $types): array
    {
        $detection = $this->detector->detect($result, $types);

        if ($detection->status !== TypeDetection::NONE || ! $this->rotator->available()) {
            return [$result, $detection, 0, $path];
        }

        foreach (config('ocr_types.rotations') as $degrees) {
            $copy = null;

            try {
                $copy = $this->rotator->rotatedCopy($path, (int) $degrees);
                $rotated = $this->ocr->recognize($copy);
                $found = $this->detector->detect($rotated, $types);
            } catch (Throwable) {
                if ($copy !== null) {
                    @unlink($copy);
                }

                continue; // uma rotação que falhe não impede as outras nem a leitura original
            }

            if ($found->status !== TypeDetection::NONE) {
                return [$rotated, $found, (int) $degrees, $copy]; // a cópia rodada fica para a leitura da MRZ; apaga-se em read()
            }

            @unlink($copy);
        }

        return [$result, $detection, 0, $path];
    }
}
