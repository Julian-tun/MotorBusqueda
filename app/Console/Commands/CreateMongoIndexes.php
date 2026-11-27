<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MongoDB\Collection;
use MongoDB\Laravel\Connection;
use Throwable;

/**
 * Crea los índices de las colecciones de Códice IA (hallazgo B8).
 *
 * Es idempotente: si el índice ya existe con la misma definición no hace nada.
 * Antes de crear el índice ÚNICO comprueba que no haya `paperId` duplicados; si los hay,
 * los lista y no crea ese índice (no borra datos nunca).
 */
#[Signature('codice:mongo-indexes {--dry-run : Solo comprueba duplicados y muestra lo que haría}')]
#[Description('Crea los índices de MongoDB (paperId único y updated_at) de forma segura')]
class CreateMongoIndexes extends Command
{
    public function handle(): int
    {
        /** @var Connection $connection */
        $connection = DB::connection('mongodb');

        $collections = [
            (string) config('codice.mongo.summaries_collection'),
            (string) config('codice.mongo.texts_collection'),
        ];

        $failed = false;

        foreach ($collections as $name) {
            $this->components->info("Colección «{$name}»");

            try {
                $failed = ! $this->indexCollection($connection->getCollection($name)) || $failed;
            } catch (Throwable $e) {
                $this->components->error("No se pudo procesar «{$name}»: {$e->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function indexCollection(Collection $collection): bool
    {
        $dryRun = (bool) $this->option('dry-run');
        $duplicates = $this->duplicatePaperIds($collection);

        if ($duplicates !== []) {
            $this->components->warn(count($duplicates).' paperId duplicados; NO se crea el índice único:');
            foreach (array_slice($duplicates, 0, 20) as $id => $count) {
                $this->line("    {$id} ({$count} documentos)");
            }
        }

        $indexes = [
            ['key' => ['updated_at' => -1], 'name' => 'updated_at_desc'],
        ];

        if ($duplicates === []) {
            $indexes[] = ['key' => ['paperId' => 1], 'name' => 'paperId_unique', 'unique' => true];
        }

        foreach ($indexes as $index) {
            $label = $index['name'];

            if ($dryRun) {
                $this->components->twoColumnDetail($label, 'se crearía');

                continue;
            }

            $collection->createIndex($index['key'], array_diff_key($index, ['key' => true]));
            $this->components->twoColumnDetail($label, '<fg=green>OK</>');
        }

        return $duplicates === [];
    }

    /**
     * @return array<string, int>
     */
    private function duplicatePaperIds(Collection $collection): array
    {
        $cursor = $collection->aggregate([
            ['$group' => ['_id' => '$paperId', 'count' => ['$sum' => 1]]],
            ['$match' => ['count' => ['$gt' => 1]]],
            ['$sort' => ['count' => -1]],
            ['$limit' => 100],
        ]);

        $duplicates = [];
        foreach ($cursor as $row) {
            $duplicates[(string) $row['_id']] = (int) $row['count'];
        }

        return $duplicates;
    }
}
