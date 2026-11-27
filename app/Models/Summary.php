<?php

namespace App\Models;

use App\Data\Summary as SummaryData;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Documento de la colección de resúmenes (MONGO_COLLECTION, por defecto `resumenes_cache`).
 *
 * Los nombres de campo son los del legado y NO deben cambiarse.
 *
 * @property string $paperId
 * @property string|null $titulo
 * @property string|null $resumen
 * @property string|null $fecha_generacion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Summary extends Model
{
    protected $connection = 'mongodb';

    protected $fillable = ['paperId', 'titulo', 'resumen', 'fecha_generacion'];

    public function getTable(): string
    {
        return (string) config('codice.mongo.summaries_collection', 'resumenes_cache');
    }

    public function toData(): SummaryData
    {
        return new SummaryData(
            paperId: (string) $this->paperId,
            title: trim((string) $this->titulo),
            summary: trim((string) $this->resumen),
            generatedAt: self::parseIso($this->fecha_generacion),
            updatedAt: $this->updated_at instanceof DateTimeInterface
                ? CarbonImmutable::instance($this->updated_at)
                : null,
        );
    }

    private static function parseIso(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
