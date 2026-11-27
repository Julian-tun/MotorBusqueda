<?php

/*
| Pruebas contra un MongoDB real. Se omiten si no hay MONGO_TEST_URI.
|
|   docker network create codice-test
|   docker run -d --name codice-mongo --network codice-test mongo:8
|   docker run --rm --network codice-test -e MONGO_TEST_URI=mongodb://codice-mongo:27017 \
|     -v "$PWD:/var/www/html" codice-ia:dev php artisan test --testsuite=Integration
*/

use App\Models\ArticleText;
use App\Models\Summary;
use App\Repositories\Contracts\SummaryRepository;
use App\Repositories\Mongo\MongoArticleTextRepository;
use App\Repositories\Mongo\MongoSummaryRepository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\UTCDateTime;

beforeEach(function () {
    $uri = getenv('MONGO_TEST_URI') ?: '';

    if ($uri === '') {
        $this->markTestSkipped('MONGO_TEST_URI no definida.');
    }

    config([
        'database.connections.mongodb.dsn' => $uri,
        'database.connections.mongodb.database' => 'codice_test',
        'codice.mongo.summaries_collection' => 'resumenes_cache_test',
        'codice.mongo.texts_collection' => 'textos_articulos_test',
    ]);
    DB::purge('mongodb');

    Summary::query()->raw()->drop();
    ArticleText::query()->raw()->drop();
});

describe('MongoSummaryRepository', function () {
    summaryRepositoryContract(fn () => new MongoSummaryRepository);

    it('lee documentos con el esquema exacto del legado', function () {
        Summary::query()->raw()->insertOne([
            'paperId' => 'pdf_upload_sections_v1_legacy',
            'titulo' => 'Artículo legado',
            'resumen' => '1. Ficha rápida del artículo',
            'fecha_generacion' => '2026-03-01T10:00:00-06:00',
            'updated_at' => new UTCDateTime(strtotime('2026-03-01T16:00:00Z') * 1000),
            'created_at' => new UTCDateTime(strtotime('2026-03-01T16:00:00Z') * 1000),
        ]);

        $found = app(SummaryRepository::class)->find('pdf_upload_sections_v1_legacy');

        expect($found->title)->toBe('Artículo legado')
            ->and($found->generatedAt->toIso8601String())->toBe('2026-03-01T10:00:00-06:00')
            ->and($found->updatedAt->utc()->toIso8601String())->toBe('2026-03-01T16:00:00+00:00');
    });

    it('escribe los mismos campos que el legado y conserva created_at', function () {
        $repo = new MongoSummaryRepository;
        $repo->save('s2:abc', 'T', 'R');
        $first = Summary::query()->raw()->findOne(['paperId' => 's2:abc']);
        $this->travel(5)->minutes();
        $repo->save('s2:abc', 'T', 'R2');
        $second = Summary::query()->raw()->findOne(['paperId' => 's2:abc']);

        $fields = array_keys(iterator_to_array($second));
        sort($fields);

        expect($fields)->toBe(['_id', 'created_at', 'fecha_generacion', 'paperId', 'resumen', 'titulo', 'updated_at'])
            ->and($second['created_at'])->toEqual($first['created_at'])
            ->and($second['updated_at'] > $first['updated_at'])->toBeTrue();
    });

    it('crea los índices sin duplicados y se niega con duplicados', function () {
        (new MongoSummaryRepository)->save('a', 'A', 'r');
        expect(Artisan::call('codice:mongo-indexes'))->toBe(0);

        $names = array_map(fn ($i) => $i->getName(), iterator_to_array(Summary::query()->raw()->listIndexes()));
        expect($names)->toContain('paperId_unique', 'updated_at_desc');

        ArticleText::query()->raw()->drop();
        ArticleText::query()->raw()->insertMany([['paperId' => 'dup'], ['paperId' => 'dup']]);
        Artisan::call('codice:mongo-indexes');
        expect(Artisan::output())->toContain('duplicados');
    });
});

describe('MongoArticleTextRepository', function () {
    articleTextRepositoryContract(fn () => new MongoArticleTextRepository);
});
