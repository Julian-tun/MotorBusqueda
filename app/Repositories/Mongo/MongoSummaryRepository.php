<?php

namespace App\Repositories\Mongo;

use App\Data\Summary;
use App\Exceptions\StorageUnavailableException;
use App\Models\Summary as SummaryModel;
use App\Repositories\Concerns\NormalizesInput;
use App\Repositories\Contracts\SummaryRepository;
use Closure;
use InvalidArgumentException;
use MongoDB\BSON\Regex;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;
use MongoDB\Driver\Exception\Exception as MongoException;

final class MongoSummaryRepository implements SummaryRepository
{
    use NormalizesInput;

    public function find(string $paperId): ?Summary
    {
        $paperId = trim($paperId);

        if ($paperId === '') {
            return null;
        }

        return $this->guard('leer el resumen', function () use ($paperId) {
            return SummaryModel::query()->where('paperId', $paperId)->first()?->toData();
        });
    }

    public function findMany(array $paperIds): array
    {
        $ids = $this->uniqueIds($paperIds);

        if ($ids === []) {
            return [];
        }

        /** @var array<string, Summary> $byId */
        $byId = $this->guard('leer los resúmenes seleccionados', function () use ($ids) {
            return SummaryModel::query()->whereIn('paperId', $ids)->get()
                ->mapWithKeys(fn (SummaryModel $m) => [(string) $m->paperId => $m->toData()])
                ->all();
        });

        return array_values(array_filter(array_map(fn (string $id) => $byId[$id] ?? null, $ids)));
    }

    public function save(string $paperId, string $title, string $summary): Summary
    {
        $paperId = $this->requirePaperId($paperId);
        $title = trim($title);
        $summary = trim($summary);

        if ($summary === '') {
            throw new InvalidArgumentException('No se puede guardar un resumen vacío.');
        }

        $now = now();

        // Upsert atómico con $setOnInsert: misma semántica que guardarResumenCache() del legado.
        $this->guard('guardar el resumen', function () use ($paperId, $title, $summary, $now) {
            $this->collection()->updateOne(
                ['paperId' => $paperId],
                [
                    '$set' => [
                        'paperId' => $paperId,
                        'titulo' => $title,
                        'resumen' => $summary,
                        'fecha_generacion' => $now->toIso8601String(),
                        'updated_at' => new UTCDateTime($now),
                    ],
                    '$setOnInsert' => ['created_at' => new UTCDateTime($now)],
                ],
                ['upsert' => true],
            );
        });

        return new Summary($paperId, $title, $summary, $now->toImmutable(), $now->toImmutable());
    }

    public function list(int $limit = 100, string $search = ''): array
    {
        $search = trim($search);

        return $this->guard('listar la biblioteca', function () use ($limit, $search) {
            $query = SummaryModel::query();

            if ($search !== '') {
                // Se escapa la búsqueda: el usuario no puede inyectar expresiones regulares.
                $query->where('titulo', 'regex', new Regex(preg_quote($search, '/'), 'i'));
            }

            return $query
                ->orderBy('updated_at', 'desc')
                ->orderBy('created_at', 'desc')
                ->orderBy('fecha_generacion', 'desc')
                ->limit($this->clampLimit($limit))
                ->get()
                ->map(fn (SummaryModel $m) => $m->toData())
                ->values()
                ->all();
        });
    }

    public function delete(string $paperId): bool
    {
        $paperId = trim($paperId);

        if ($paperId === '') {
            return false;
        }

        return $this->guard('eliminar el resumen', function () use ($paperId) {
            return $this->collection()->deleteOne(['paperId' => $paperId])->getDeletedCount() > 0;
        });
    }

    private function collection(): Collection
    {
        return SummaryModel::query()->raw();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function guard(string $operation, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (MongoException $e) {
            report($e);

            throw StorageUnavailableException::because($operation, $e);
        }
    }
}
