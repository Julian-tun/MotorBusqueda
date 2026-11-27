<?php

namespace App\Models;

use App\Data\ArticleText as ArticleTextData;
use App\Enums\TextOrigin;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Documento de la colección de textos (MONGO_TEXT_COLLECTION, por defecto `textos_articulos`).
 *
 * @property string $paperId
 * @property string|null $titulo
 * @property string|null $textoCompleto
 * @property string|null $textoContexto
 * @property string|null $origen
 * @property string|null $fecha_generacion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ArticleText extends Model
{
    protected $connection = 'mongodb';

    protected $fillable = ['paperId', 'titulo', 'textoCompleto', 'textoContexto', 'origen', 'fecha_generacion'];

    public function getTable(): string
    {
        return (string) config('codice.mongo.texts_collection', 'textos_articulos');
    }

    public function toData(): ArticleTextData
    {
        return new ArticleTextData(
            paperId: (string) $this->paperId,
            title: trim((string) $this->titulo),
            fullText: (string) $this->textoCompleto,
            contextText: (string) $this->textoContexto,
            origin: TextOrigin::fromStored($this->origen),
            updatedAt: $this->updated_at instanceof DateTimeInterface
                ? CarbonImmutable::instance($this->updated_at)
                : null,
        );
    }
}
