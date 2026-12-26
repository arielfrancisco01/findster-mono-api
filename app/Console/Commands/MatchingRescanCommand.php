<?php

namespace App\Console\Commands;

use App\Enums\DocumentKind;
use App\Models\Document;
use App\Services\Matching\MatchingService;
use Illuminate\Console\Command;
use Throwable;

class MatchingRescanCommand extends Command
{
    protected $signature = 'matching:rescan';

    protected $description = 'Procura correspondências para todos os perdidos visíveis (cada par perdido/achado é guardado uma só vez)';

    public function handle(MatchingService $matching): int
    {
        $count = 0;

        Document::query()
            ->where('kind', DocumentKind::Lost)
            ->publiclyVisible()
            ->orderBy('id')
            ->chunkById(100, function ($documents) use ($matching, &$count) {
                foreach ($documents as $document) {
                    try {
                        $count += $matching->run($document)->count();
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        $this->info("Correspondências verificadas: {$count}.");

        return self::SUCCESS;
    }
}
