<?php

namespace App\Services\Ocr;

use App\Models\DocumentType;

/**
 * O que a fotografia mostra, antes de extrair seja o que for.
 *
 * estado: «confirmado» (um único tipo), «varios» (mais de um tipo na mesma fotografia) ou «nenhum».
 */
final class TypeDetection
{
    public const CONFIRMED = 'confirmado';

    public const SEVERAL = 'varios';

    public const NONE = 'nenhum';

    /**
     * @param  array<string, int>  $scores  slug => pontuação (só os tipos com pontuação)
     * @param  array<string, float>  $anchors  slug => posição vertical (y) da linha que identifica o tipo
     * @param  list<DocumentType>  $present  tipos presentes, do mais ao menos provável
     */
    public function __construct(
        public readonly string $status,
        public readonly array $scores,
        public readonly array $anchors,
        public readonly array $present,
    ) {}

    public function primary(): ?DocumentType
    {
        return $this->present[0] ?? null;
    }

    public function has(?DocumentType $type): bool
    {
        return $type !== null && collect($this->present)->contains(fn (DocumentType $t) => $t->id === $type->id);
    }

    public function totalScore(): int
    {
        return array_sum($this->scores);
    }

    /**
     * Faixa vertical (de, até) que corresponde a este documento quando a fotografia mostra mais de um:
     * o de cima começa no topo da imagem, os outros na linha que os identifica, e cada um acaba onde começa o seguinte. Sem faixa (null, null)
     * se houver um só documento ou se não for possível separá-los (ex.: lado a lado).
     *
     * @return array{0: ?float, 1: ?float}
     */
    public function bandFor(DocumentType $type): array
    {
        if ($this->status !== self::SEVERAL || ! isset($this->anchors[$type->slug])) {
            return [null, null];
        }

        $own = $this->anchors[$type->slug];
        $others = array_filter(
            array_intersect_key($this->anchors, array_flip(array_map(fn (DocumentType $t) => $t->slug, $this->present))),
            fn ($y, $slug) => $slug !== $type->slug,
            ARRAY_FILTER_USE_BOTH
        );

        // Documentos na mesma altura (lado a lado): não se separam por faixas verticais.
        foreach ($others as $y) {
            if (abs($y - $own) < 1.0) {
                return [null, null];
            }
        }

        $next = array_filter($others, fn ($y) => $y > $own);

        // O documento de cima começa no topo da imagem: o seu título pode não ter sido lido e a âncora ter caído
        // numa etiqueta mais abaixo (ex.: «Bilhete de Identidade N.º»), o que cortaria o nome. O de baixo começa
        // na sua âncora.
        $isTop = array_filter($others, fn ($y) => $y < $own) === [];

        return [$isTop ? 0.0 : $own, $next === [] ? null : min($next)];
    }
}
