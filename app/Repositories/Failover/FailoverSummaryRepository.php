<?php

namespace App\Repositories\Failover;

use App\Data\Summary;
use App\Repositories\Contracts\SummaryRepository;

/**
 * MongoDB como almacenamiento principal y disco como respaldo automático: la biblioteca,
 * el chatbot y el comparador siguen funcionando aunque Atlas no responda.
 */
final class FailoverSummaryRepository implements SummaryRepository
{
    public function __construct(
        private readonly SummaryRepository $primary,
        private readonly SummaryRepository $fallback,
        private readonly StorageHealth $health,
    ) {}

    public function find(string $paperId): ?Summary
    {
        return $this->health->run(
            fn () => $this->primary->find($paperId) ?? $this->fallback->find($paperId),
            fn () => $this->fallback->find($paperId),
        );
    }

    public function findMany(array $paperIds): array
    {
        return $this->health->run(
            function () use ($paperIds) {
                $found = $this->primary->findMany($paperIds);

                return count($found) === count(array_unique(array_filter(array_map('trim', $paperIds))))
                    ? $found
                    : $this->merge($found, $this->fallback->findMany($paperIds), $paperIds);
            },
            fn () => $this->fallback->findMany($paperIds),
        );
    }

    public function save(string $paperId, string $title, string $summary): Summary
    {
        return $this->health->run(
            fn () => $this->primary->save($paperId, $title, $summary),
            fn () => $this->fallback->save($paperId, $title, $summary),
        );
    }

    public function list(int $limit = 100, string $search = ''): array
    {
        return $this->health->run(
            fn () => $this->primary->list($limit, $search),
            fn () => $this->fallback->list($limit, $search),
        );
    }

    public function delete(string $paperId): bool
    {
        $deletedLocal = $this->fallback->delete($paperId);

        return $this->health->run(
            fn () => $this->primary->delete($paperId) || $deletedLocal,
            fn () => $deletedLocal,
        );
    }

    /**
     * @param  list<Summary>  $a
     * @param  list<Summary>  $b
     * @param  list<string>  $order
     * @return list<Summary>
     */
    private function merge(array $a, array $b, array $order): array
    {
        $byId = [];

        foreach ([...$b, ...$a] as $s) {
            $byId[$s->paperId] = $s;
        }

        $ids = array_values(array_unique(array_map('trim', $order)));

        return array_values(array_filter(array_map(fn (string $id) => $byId[$id] ?? null, $ids)));
    }
}
