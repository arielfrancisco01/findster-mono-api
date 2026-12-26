<?php

namespace App\Console\Commands;

use App\Models\DocumentField;
use Illuminate\Console\Command;
use Throwable;

class MatchingReindexCommand extends Command
{
    protected $signature = 'matching:reindex';

    protected $description = 'Recalcula o índice cego dos campos identificadores (após definir ou mudar a BLIND_INDEX_KEY)';

    public function handle(): int
    {
        $done = 0;
        $failed = 0;

        DocumentField::query()->orderBy('id')->chunkById(200, function ($fields) use (&$done, &$failed) {
            foreach ($fields as $field) {
                try {
                    $field->save(); // o evento "saving" do modelo recalcula o índice
                    $done++;
                } catch (Throwable $e) {
                    $failed++;
                    $this->warn("Campo #{$field->id} ignorado: ".class_basename($e));
                }
            }
        });

        $this->info("Índice recalculado em {$done} campos".($failed ? " ({$failed} falharam)" : '').'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
