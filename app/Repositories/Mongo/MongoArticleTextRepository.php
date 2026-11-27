<?php

namespace App\Repositories\Mongo;

use App\Data\ArticleText;
use App\Exceptions\StorageUnavailableException;
use App\Models\ArticleText as ArticleTextModel;
use App\Repositories\Concerns\NormalizesInput;
use App\Repositories\Contracts\ArticleTextRepository;
use Closure;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;
use MongoDB\Driver\Exception\Exception as MongoException;

final class MongoArticleTextRepository implements ArticleTextRepository
{
    use NormalizesInput;

    public function find(string $paperId): ?ArticleText
    {
        $paperId = trim($paperId);

        if ($paperId === '') {
            return null;
        }

        return $this->guard('leer el texto del artículo', function () use ($paperId) {
            return ArticleTextModel::query()->where('paperId', $paperId)->first()?->toData();
        });
    }

    public function save(ArticleText $text): ArticleText
    {
        $text = $this->prepareText($text);
        $now = now();

        $this->guard('guardar el texto del artículo', function () use ($text, $now) {
            $this->collection()->updateOne(
                ['paperId' => $text->paperId],
                [
                    '$set' => [
                        'paperId' => $text->paperId,
                        'titulo' => $text->title,
                        'textoCompleto' => $text->fullText,
                        'textoContexto' => $text->contextText,
                        'origen' => $text->origin->value,
                        'fecha_generacion' => $now->toIso8601String(),
                        'updated_at' => new UTCDateTime($now),
                    ],
                    '$setOnInsert' => ['created_at' => new UTCDateTime($now)],
                ],
                ['upsert' => true],
            );
        });

        return new ArticleText(
            $text->paperId, $text->title, $text->fullText, $text->contextText, $text->origin, $now->toImmutable(),
        );
    }

    public function delete(string $paperId): bool
    {
        $paperId = trim($paperId);

        if ($paperId === '') {
            return false;
        }

        return $this->guard('eliminar el texto del artículo', function () use ($paperId) {
            return $this->collection()->deleteOne(['paperId' => $paperId])->getDeletedCount() > 0;
        });
    }

    private function collection(): Collection
    {
        return ArticleTextModel::query()->raw();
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
