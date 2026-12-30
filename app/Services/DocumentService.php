<?php

namespace App\Services;

use App\Models\OcrProcess;
use App\Enums\OcrStatus;
use App\Enums\DocumentKind;
use App\Enums\DocumentStatus;
use App\Enums\FieldSource;
use App\Events\DocumentNeedsReview;
use App\Exceptions\ApiException;
use App\Models\Document;
use App\Models\DocumentImage;
use App\Models\User;
use App\Services\Matching\MatchingService;
use App\Support\ActivityLogger;
use App\Support\DescriptionGuard;
use App\Support\DocumentNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class DocumentService
{
    public function __construct(
        private readonly PublicImageService $publicImages,
        private readonly MatchingService $matching,
    ) {}

    public function createDraft(User $user, array $data): Document
    {
        return DB::transaction(function () use ($user, $data) {
            $kind = DocumentKind::from($data['kind']);

            $document = Document::create([
                'kind' => $kind,
                'user_id' => $user->id,
                'document_type_id' => $data['document_type_id'] ?? null,
                'status' => DocumentStatus::Pendente,
            ]);

            // P-1001, A-1002... (o número vem do id, por isso é único e sequencial).
            $document->update(['public_code' => $kind->codePrefix().'-'.(1000 + $document->id)]);

            ActivityLogger::log('document.created', $document, ['kind' => $kind->value], $user);

            return $document;
        });
    }

    public function update(Document $document, array $data): Document
    {
        $this->assertEditable($document);

        return DB::transaction(function () use ($document, $data) {
            $document->fill(Arr::only($data, [
                'document_type_id', 'event_date', 'municipality_id', 'neighbourhood', 'landmark', 'description',
            ]))->save();

            // Mudar de tipo remove os campos que o novo tipo não possui.
            if (array_key_exists('document_type_id', $data)) {
                $document->unsetRelation('type');
                $allowed = $document->type?->fields()->pluck('key')->all() ?? [];
                $document->fields()->whereNotIn('key', $allowed)->delete();
            }

            foreach (($data['fields'] ?? []) as $key => $value) {
                $value = is_string($value) ? trim($value) : $value;

                if ($value === null || $value === '') {
                    $document->fields()->where('key', $key)->delete();

                    continue;
                }

                $document->fields()->updateOrCreate(['key' => $key], [
                    'value' => $this->canonicalFieldValue($document, $key, $value),
                    'source' => FieldSource::Manual,
                    'confidence' => null,
                    'confirmed_at' => now(),
                ]);
            }

            return $document->refresh();
        });
    }

    /**
     * O número do documento é validado pelo formato do tipo e guardado na forma canónica
     * (maiúsculas, sem espaços; carta de condução com hífen). Outros campos passam como estão.
     */
    public function canonicalFieldValue(Document $document, string $key, mixed $value): mixed
    {
        $document->loadMissing('type.fields');
        $type = $document->type;
        $field = $type?->fields->firstWhere('key', $key);

        if ($field === null || ! $field->is_identifier || ! is_string($value)) {
            return $value;
        }

        return DocumentNumber::canonicalOrFail($type, $value, "fields.{$key}");
    }

    public function attachImage(Document $document, UploadedFile $file): DocumentImage
    {
        $this->assertEditable($document);

        $disk = config('findster.private_disk');
        $previous = $document->originalImage;
        $previousDisk = $previous?->disk;
        $previousPath = $previous?->path;

        $mime = $file->getMimeType();
        $size = $file->getSize();
        $hash = hash_file('sha256', $file->getRealPath());

        // Nome aleatório: o nome original do ficheiro nunca é guardado nem exposto.
        $path = $file->storeAs(
            "documents/{$document->id}/original",
            Str::uuid()->toString().'.'.$file->extension(),
            $disk
        );

        // A versão pública pertence à fotografia anterior: deixa de ser válida.
        $this->publicImages->discard($document);

        $image = $document->images()->updateOrCreate(['variant' => 'original'], [
            'disk' => $disk,
            'path' => $path,
            'mime' => $mime,
            'size_bytes' => $size,
            'sha256' => $hash,
        ]);

        if ($previousPath && $previousPath !== $path) {
            Storage::disk($previousDisk)->delete($previousPath);
        }

        ActivityLogger::log('document.image_uploaded', $document, ['size_bytes' => $size]);

        return $image;
    }

    public function submit(Document $document): Document
    {
        $this->assertEditable($document);

        $document->load(['type.fields', 'fields', 'originalImage']);
        $this->assertComplete($document);

        // Achados: só publicam sozinhos se a imagem pública (dados ocultados) for gerada com segurança.
        // Se não for possível, ficam em verificação. Perdidos não têm imagem pública.
        $publicImage = $document->kind === DocumentKind::Found
            ? $this->publicImages->generate($document)
            : null;

        $target = ($document->kind === DocumentKind::Lost || $publicImage)
            ? DocumentStatus::Publicado
            : DocumentStatus::EmVerificacao;

        $submitted = DB::transaction(function () use ($document, $target, $publicImage) {
            $document->submitted_at = now();

            $document->transitionTo($target);

            ActivityLogger::log('document.submitted', $document, [
                'kind' => $document->kind->value,
                'status' => $target->value,
                'public_image' => $publicImage !== null,
            ]);

            return $document;
        });

        $this->findMatches($submitted);

        // Um achado que não publicou sozinho fica à espera da equipa.
        if ($submitted->status === DocumentStatus::EmVerificacao) {
            event(new DocumentNeedsReview($submitted));
        }

        return $submitted;
    }

    /**
     * Procura correspondências quando o registo fica publicado: ao submeter (perdidos, e achados cuja imagem
     * pública foi gerada) e quando um achado em verificação for aprovado (Fase 8 deve chamar isto).
     * Uma falha aqui nunca impede a submissão.
     */
    public function findMatches(Document $document): void
    {
        if ($document->status !== DocumentStatus::Publicado) {
            return;
        }

        try {
            $this->matching->run($document);
        } catch (Throwable $e) {
            report($e);
        }

        $document->refresh();
    }

    public function delete(Document $document): void
    {
        $this->assertEditable($document);

        $code = $document->public_code;
        $id = $document->id;
        $disk = config('findster.private_disk');

        DB::transaction(function () use ($document) {
            $document->delete();
        });

        Storage::disk($disk)->deleteDirectory("documents/{$id}");

        ActivityLogger::log('document.deleted', null, ['public_code' => $code]);
    }

    private function assertEditable(Document $document): void
    {
        if (! $document->isEditable()) {
            throw ApiException::conflict('Este registo já foi submetido e não pode ser alterado.');
        }
    }

    /** O tipo escolhido foi encontrado, pela última leitura, na fotografia actual. */
    private function typeRecognised(Document $document): bool
    {
        $reading = OcrProcess::query()
            ->where('document_id', $document->id)
            ->where('image_sha256', $document->originalImage->sha256)
            ->whereIn('status', [OcrStatus::AguardaRevisao, OcrStatus::ConcluidoComAvisos, OcrStatus::Concluido])
            ->latest('id')
            ->first();

        return in_array($document->document_type_id, $reading?->result['candidate_type_ids'] ?? [], true);
    }

    private function assertComplete(Document $document): void
    {
        $errors = [];

        if (! $document->document_type_id) {
            $errors['document_type_id'][] = 'Seleccione o tipo de documento.';
        }

        // Num achado sabe-se onde e quando; num perdido só são obrigatórios o tipo, o nome e o número
        // (data e zona são opcionais: quem perdeu o documento pode não saber).
        if ($document->kind === DocumentKind::Found) {
            if (! $document->event_date) {
                $errors['event_date'][] = 'Indique a data em que o documento foi encontrado.';
            }
            if (! $document->municipality_id) {
                $errors['municipality_id'][] = 'Seleccione o município.';
            }
            if (blank($document->neighbourhood)) {
                $errors['neighbourhood'][] = 'Indique o bairro ou zona.';
            }
        }
        if ($document->kind === DocumentKind::Found && ! $document->originalImage) {
            $errors['image'][] = 'A fotografia do documento encontrado é obrigatória.';
        }

        if ($document->kind === DocumentKind::Found && $document->originalImage && $document->document_type_id
            && config('ocr.require_type') && ! $this->typeRecognised($document)) {
            $errors['document_type_id'][] = 'O tipo de documento não foi reconhecido na fotografia. Tire outra fotografia, de frente, bem iluminada e sem reflexos.';
        }

        foreach ($document->type?->fields ?? [] as $field) {
            if ($field->is_required && ! $document->fields->firstWhere('key', $field->key)) {
                $errors["fields.{$field->key}"][] = "Indique o campo «{$field->label}».";
            }
        }

        // A descrição é pública: não pode conter o nome do titular, números nem contactos.
        if (DescriptionGuard::containsPersonalData($document->description, $document->fields)) {
            $errors['description'][] = 'A descrição é pública e não deve incluir nomes, números de documento, telefones ou emails. Descreva apenas o que ajuda a identificar o documento (ex.: «numa carteira vermelha»).';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
