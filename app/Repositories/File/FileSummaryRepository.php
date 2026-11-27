<?php

namespace App\Repositories\File;

use App\Data\Summary;
use App\Repositories\Concerns\NormalizesInput;
use App\Repositories\Contracts\SummaryRepository;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Resúmenes guardados como JSON en storage/app/codice/summaries (CODICE_STORAGE=file,
 * o respaldo automático cuando MongoDB no responde).
 */
final class FileSummaryRepository implements SummaryRepository
{
    use NormalizesInput;

    private readonly JsonDirectory $dir;

    public function __construct(?string $path = null)
    {
        $this->dir = new JsonDirectory($path ?? storage_path('app/codice/summaries'));
    }

    public function find(string $paperId): ?Summary
    {
        $paperId = trim($paperId);

        return $paperId === '' ? null : $this->toData($this->dir->read($paperId));
    }

    public function findMany(array $paperIds): array
    {
        return array_values(array_filter(array_map(fn (string $id) => $this->find($id), $this->uniqueIds($paperIds))));
    }

    public function save(string $paperId, string $title, string $summary): Summary
    {
        $paperId = $this->requirePaperId($paperId);
        $summary = trim($summary);

        if ($summary === '') {
            throw new InvalidArgumentException('No se puede guardar un resumen vacío.');
        }

        $now = now()->toImmutable();
        $created = $this->dir->read($paperId)['created_at'] ?? $now->toIso8601String();

        $this->dir->write($paperId, [
            'paperId' => $paperId,
            'titulo' => trim($title),
            'resumen' => $summary,
            'fecha_generacion' => $now->toIso8601String(),
            'updated_at' => $now->toIso8601String(),
            'created_at' => $created,
        ]);

        return new Summary($paperId, trim($title), $summary, $now, $now);
    }

    public function list(int $limit = 100, string $search = ''): array
    {
        $search = mb_strtolower(trim($search), 'UTF-8');

        $items = array_values(array_filter(array_map(fn (array $d) => $this->toData($d), $this->dir->all())));

        if ($search !== '') {
            $items = array_values(array_filter(
                $items,
                fn (Summary $s) => str_contains(mb_strtolower($s->title, 'UTF-8'), $search),
            ));
        }

        usort($items, fn (Summary $a, Summary $b) => ($b->date()?->getTimestamp() ?? 0) <=> ($a->date()?->getTimestamp() ?? 0));

        return array_slice($items, 0, $this->clampLimit($limit));
    }

    public function delete(string $paperId): bool
    {
        $paperId = trim($paperId);

        return $paperId !== '' && $this->dir->delete($paperId);
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private function toData(?array $data): ?Summary
    {
        if ($data === null || ! isset($data['paperId'])) {
            return null;
        }

        return new Summary(
            (string) $data['paperId'],
            (string) ($data['titulo'] ?? ''),
            (string) ($data['resumen'] ?? ''),
            self::date($data['fecha_generacion'] ?? null),
            self::date($data['updated_at'] ?? null),
        );
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }
}
