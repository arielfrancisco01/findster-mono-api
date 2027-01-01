<?php

namespace Tests;

use App\Models\Document;
use App\Support\BlindIndex;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * O número pedido ou, se já houver um registo do mesmo lado com ele, outro da mesma série
     * (a API não aceita dois registos activos com o mesmo número).
     */
    protected function freeNumber(string $code, string $number): string
    {
        $kind = Document::where('public_code', $code)->value('kind');
        $candidate = $number;

        while (Document::where('kind', $kind)->where('public_code', '!=', $code)
            ->whereHas('fields', fn ($q) => $q->where('value_blind_index', BlindIndex::forIdentifier($candidate)))->exists()) {
            $candidate = preg_replace_callback('/\d{6}/', fn ($m) => sprintf('%06d', $m[0] + 1), $candidate, 1);
        }

        return $candidate;
    }
}
