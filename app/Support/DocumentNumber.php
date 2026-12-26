<?php

namespace App\Support;

use App\Models\DocumentType;
use Illuminate\Validation\ValidationException;

/**
 * Validação e forma canónica do número de documento de cada tipo (config/document_numbers.php).
 *
 * A forma canónica é a que se guarda e se indexa: maiúsculas, sem espaços e, na carta de condução,
 * com hífen depois das letras (LD-123143). "ld 123143", "LD123143" e "LD-123143" dão o mesmo número.
 */
class DocumentNumber
{
    /** @return array{pattern: string, example: ?string, hint: string, hyphen: bool} */
    public static function format(DocumentType $type): array
    {
        $field = $type->fields->firstWhere('is_identifier', true);
        $config = config("document_numbers.types.{$type->slug}", config('document_numbers.default'));

        return [
            'pattern' => $field?->value_pattern ?: $config['pattern'],
            'example' => $field?->value_example ?: $config['example'],
            'hint' => $field?->value_hint ?: $config['hint'],
            'hyphen' => (bool) ($config['hyphen'] ?? false),
        ];
    }

    /** Número na forma canónica, ou null se não respeitar o formato do tipo. */
    public static function canonical(DocumentType $type, ?string $raw): ?string
    {
        $normalized = Normalizer::identifier($raw);
        $format = self::format($type);

        if ($normalized === '' || ! preg_match('~'.$format['pattern'].'~', $normalized)) {
            return null;
        }

        return $format['hyphen']
            ? (string) preg_replace('/^([A-Z]+)(\d+)$/', '$1-$2', $normalized)
            : $normalized;
    }

    /** Como {@see canonical()}, mas lança um erro de validação (422) com o exemplo do tipo. */
    public static function canonicalOrFail(DocumentType $type, ?string $raw, string $errorKey): string
    {
        $canonical = self::canonical($type, $raw);

        if ($canonical === null) {
            $format = self::format($type);
            $example = $format['example'] ? " Exemplo: {$format['example']}." : '';

            throw ValidationException::withMessages([
                $errorKey => ["O número não é válido para «{$type->name}». {$format['hint']}{$example}"],
            ]);
        }

        return $canonical;
    }
}
