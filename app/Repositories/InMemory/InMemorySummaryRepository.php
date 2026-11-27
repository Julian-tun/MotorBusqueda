<?php

namespace App\Repositories\InMemory;

use App\Data\Summary;
use App\Repositories\Concerns\NormalizesInput;
use App\Repositories\Contracts\SummaryRepository;
use InvalidArgumentException;

/**
 * Implementación en memoria para tests y para desarrollo sin MongoDB (CODICE_STORAGE=memory).
 */
final class InMemorySummaryRepository implements SummaryRepository
{
    use NormalizesInput;

    /** @var array<string, Summary> */
    private array $items = [];

    public function find(string $paperId): ?Summary
    {
        return $this->items[trim($paperId)] ?? null;
    }

    public function findMany(array $paperIds): array
    {
        return array_values(array_filter(array_map(
            fn (string $id) => $this->items[$id] ?? null,
            $this->uniqueIds($paperIds),
        )));
    }

    public function save(string $paperId, string $title, string $summary): Summary
    {
        $paperId = $this->requirePaperId($paperId);
        $summary = trim($summary);

        if ($summary === '') {
            throw new InvalidArgumentException('No se puede guardar un resumen vacío.');
        }

        $now = now()->toImmutable();

        return $this->items[$paperId] = new Summary($paperId, trim($title), $summary, $now, $now);
    }

    public function list(int $limit = 100, string $search = ''): array
    {
        $search = mb_strtolower(trim($search), 'UTF-8');
        $items = array_values($this->items);

        if ($search !== '') {
            $items = array_values(array_filter(
                $items,
                fn (Summary $s) => str_contains(mb_strtolower($s->title, 'UTF-8'), $search),
            ));
        }

        // Más recientes primero; a igualdad de fecha, el último insertado primero.
        $items = array_reverse($items);
        usort($items, fn (Summary $a, Summary $b) => ($b->date()?->getTimestamp() ?? 0) <=> ($a->date()?->getTimestamp() ?? 0));

        return array_slice($items, 0, $this->clampLimit($limit));
    }

    public function delete(string $paperId): bool
    {
        $paperId = trim($paperId);

        if (! isset($this->items[$paperId])) {
            return false;
        }

        unset($this->items[$paperId]);

        return true;
    }
}
