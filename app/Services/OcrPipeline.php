<?php

namespace App\Services;

use App\Enums\FieldSource;
use App\Enums\OcrStatus;
use App\Exceptions\ApiException;
use App\Exceptions\OcrException;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\OcrProcess;
use App\Services\Ocr\DocumentReader;
use App\Services\Ocr\OcrServiceInterface;
use App\Services\Ocr\TypeResolution;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Orquestra: imagem original -> motor OCR -> campos sugeridos -> revisão pelo utilizador.
 * Corre de forma síncrona (sem depender de workers). Está isolada para poder passar a Job mais tarde.
 */
class OcrPipeline
{
    public function __construct(
        private readonly OcrServiceInterface $ocr,
        private readonly DocumentReader $reader,
        private readonly DocumentService $documents,
    ) {}

    public function run(Document $document): OcrProcess
    {
        if (! $document->isEditable()) {
            throw ApiException::conflict('Este registo já foi submetido e não pode ser alterado.');
        }

        $image = $document->originalImage
            ?? throw ApiException::conflict('Carregue a fotografia do documento antes de iniciar o reconhecimento.');

        $process = OcrProcess::create([
            'document_id' => $document->id,
            'status' => OcrStatus::EmProcessamento,
            'engine' => $this->ocr->name(),
            'image_sha256' => $image->sha256,
            'consented_at' => now(),
            'started_at' => now(),
        ]);

        try {
            // 1.º andar: validar o tipo; 2.º andar: extrair os dados desse tipo (ver DocumentReader).
            $read = $this->reader->read(Storage::disk($image->disk)->path($image->path), $document->type);
            [$result, $detection, $resolution, $rotation, $suggestions] = [$read->result, $read->detection, $read->resolution, $read->rotation, $read->suggestions];

            $warnings = $this->warnings($result->averageConfidence(), $suggestions, $resolution, $document, $rotation);

            $process->update([
                'status' => $suggestions === [] ? OcrStatus::ConcluidoComAvisos : OcrStatus::AguardaRevisao,
                'average_confidence' => round($result->averageConfidence(), 3),
                'duration_ms' => $result->durationMs,
                'warnings' => $warnings ?: null,
                'result' => $result->toArray() + [
                    'suggested_type_id' => $resolution->suggested?->id ?? $detection->primary()?->id,
                    'type_status' => $resolution->status,
                    'candidate_type_ids' => array_map(fn (DocumentType $t) => $t->id, $resolution->candidates),
                    'rotation' => $rotation,
                    'suggestions' => $suggestions,
                ],
                'finished_at' => now(),
            ]);
        } catch (OcrException $e) {
            $process->update([
                'status' => OcrStatus::Falhado,
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
        }

        // Só estados e contagens; o texto lido nunca vai para o registo de actividades.
        ActivityLogger::log('document.ocr_run', $document, [
            'status' => $process->status->value,
            'engine' => $process->engine,
            'duration_ms' => $process->duration_ms,
        ]);

        return $process;
    }

    /**
     * O utilizador confirma (e pode corrigir) os campos. Cada valor guarda a origem:
     * "ocr" se igual à leitura automática, "manual" se foi escrito ou corrigido por ele.
     *
     * @param  array{document_type_id?: int|null, fields?: array<string, string|null>}  $data
     */
    public function accept(Document $document, OcrProcess $process, array $data): Document
    {
        if (! $document->isEditable()) {
            throw ApiException::conflict('Este registo já foi submetido e não pode ser alterado.');
        }

        if (! in_array($process->status, [OcrStatus::AguardaRevisao, OcrStatus::ConcluidoComAvisos], true)) {
            throw ApiException::conflict('Não há resultados de reconhecimento para rever.');
        }

        if ($document->originalImage?->sha256 !== $process->image_sha256) {
            throw ApiException::conflict('A fotografia foi alterada. Execute novamente o reconhecimento.');
        }

        return DB::transaction(function () use ($document, $process, $data) {
            if (array_key_exists('document_type_id', $data)) {
                $document = $this->documents->update($document, ['document_type_id' => $data['document_type_id']]);
            }

            $suggestions = $process->result['suggestions'] ?? [];

            foreach (($data['fields'] ?? []) as $key => $value) {
                $value = is_string($value) ? trim($value) : $value;

                if ($value === null || $value === '') {
                    $document->fields()->where('key', $key)->delete();

                    continue;
                }

                $suggested = $suggestions[$key] ?? null;
                $fromOcr = $suggested !== null && $this->same($suggested['value'], $value);

                // O número é validado pelo formato do tipo e guardado na forma canónica.
                $document->fields()->updateOrCreate(['key' => $key], [
                    'value' => $this->documents->canonicalFieldValue($document, $key, $value),
                    'source' => $fromOcr ? FieldSource::Ocr : FieldSource::Manual,
                    'confidence' => $fromOcr ? $suggested['confidence'] : null,
                    'confirmed_at' => now(),
                ]);
            }

            $process->update(['status' => OcrStatus::Concluido]);

            ActivityLogger::log('document.ocr_accepted', $document, ['fields' => count($data['fields'] ?? [])]);

            return $document->refresh();
        });
    }

    private function warnings(float $average, array $suggestions, TypeResolution $resolution, Document $document, int $rotation): array
    {
        $threshold = (float) config('ocr.min_confidence');
        $warnings = [];

        if ($average < 0.5) {
            $warnings[] = ['code' => 'imagem_pouco_legivel', 'message' => 'A fotografia está pouco legível. Tente uma imagem mais nítida e bem iluminada.'];
        }

        if ($rotation !== 0) {
            $warnings[] = ['code' => 'imagem_rodada', 'message' => 'A fotografia estava virada: foi rodada para a leitura. Da próxima vez tire-a com o documento na posição normal.'];
        }

        $selected = $document->type?->name;
        $suggested = $resolution->suggested?->name;

        $warnings = array_merge($warnings, match ($resolution->status) {
            TypeResolution::DIFFERENT => [['code' => 'tipo_diferente', 'message' => "A fotografia parece ser de «{$suggested}», mas escolheu «{$selected}». Corrija o tipo de documento ou tire outra fotografia."]],
            TypeResolution::UNCONFIRMED => [['code' => 'tipo_nao_confirmado', 'message' => "Não conseguimos confirmar que a fotografia é de «{$selected}». Tire outra fotografia, de frente, bem iluminada e sem reflexos, ou preencha os dados manualmente."]],
            TypeResolution::SEVERAL => [['code' => 'varios_documentos', 'message' => 'Encontrámos mais de um documento na fotografia ('.implode(', ', array_map(fn (DocumentType $t) => $t->name, $resolution->candidates)).'). Escolha o tipo que pretende registar.']],
            TypeResolution::UNRECOGNISED => [['code' => 'tipo_nao_reconhecido', 'message' => 'Não foi possível identificar o documento. Tire outra fotografia ou seleccione o tipo manualmente.']],
            TypeResolution::SUGGESTED => [['code' => 'tipo_sugerido', 'message' => "Tipo de documento sugerido: {$suggested}. Confirme se está correcto."]],
            default => [],
        });

        foreach ($resolution->type?->fields ?? [] as $field) {
            $suggestion = $suggestions[$field->key] ?? null;

            if (! $suggestion && $field->is_required) {
                $warnings[] = ['code' => 'campo_em_falta', 'field' => $field->key, 'message' => "Não foi possível ler «{$field->label}». Preencha-o manualmente."];
            } elseif ($suggestion && $suggestion['confidence'] < $threshold) {
                $warnings[] = ['code' => 'baixa_confianca', 'field' => $field->key, 'message' => "Confirme «{$field->label}»: a leitura é pouco segura."];
            }
        }

        return $warnings;
    }

    private function same(string $a, string $b): bool
    {
        $norm = fn (string $s) => preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($s)));

        return $norm($a) === $norm($b);
    }
}
