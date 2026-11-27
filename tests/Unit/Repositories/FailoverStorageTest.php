<?php

use App\Data\ArticleText;
use App\Data\Summary;
use App\Enums\TextOrigin;
use App\Exceptions\StorageUnavailableException;
use App\Repositories\Contracts\SummaryRepository;
use App\Repositories\Failover\FailoverArticleTextRepository;
use App\Repositories\Failover\FailoverSummaryRepository;
use App\Repositories\Failover\StorageHealth;
use App\Repositories\File\FileArticleTextRepository;
use App\Repositories\File\FileSummaryRepository;
use App\Repositories\InMemory\InMemoryArticleTextRepository;
use App\Repositories\InMemory\InMemorySummaryRepository;
use Illuminate\Support\Facades\Cache;

function tempStorageDir(): string
{
    $dir = sys_get_temp_dir().'/codice-test-'.bin2hex(random_bytes(6));
    mkdir($dir);

    return $dir;
}

/** Repositorio que simula MongoDB caído y cuenta los intentos. */
function brokenSummaryRepository(): SummaryRepository
{
    return new class implements SummaryRepository
    {
        public int $calls = 0;

        private function fail(): never
        {
            $this->calls++;

            throw StorageUnavailableException::because('probar', new RuntimeException('DNS'));
        }

        public function find(string $paperId): ?Summary
        {
            $this->fail();
        }

        public function findMany(array $paperIds): array
        {
            $this->fail();
        }

        public function save(string $paperId, string $title, string $summary): Summary
        {
            $this->fail();
        }

        public function list(int $limit = 100, string $search = ''): array
        {
            $this->fail();
        }

        public function delete(string $paperId): bool
        {
            $this->fail();
        }
    };
}

describe('FileSummaryRepository', function () {
    it('guarda, lista, busca y elimina en disco', function () {
        $repo = new FileSummaryRepository(tempStorageDir());

        $repo->save('p1', 'Aprendizaje automático', 'Resumen uno');
        $this->travel(1)->seconds();
        $repo->save('p2', 'Cambio climático', 'Resumen dos');

        expect($repo->find('p1')->summary)->toBe('Resumen uno')
            ->and(array_map(fn ($s) => $s->paperId, $repo->list()))->toBe(['p2', 'p1'])
            ->and($repo->list(search: 'CLIMÁ'))->toHaveCount(1)
            ->and($repo->findMany(['p2', 'x', 'p1']))->toHaveCount(2)
            ->and($repo->delete('p1'))->toBeTrue()
            ->and($repo->find('p1'))->toBeNull()
            ->and($repo->delete('p1'))->toBeFalse();
    });

    it('persiste entre instancias', function () {
        $dir = tempStorageDir();
        (new FileSummaryRepository($dir))->save('p1', 'T', 'S');

        expect((new FileSummaryRepository($dir))->find('p1')?->title)->toBe('T');
    });
});

describe('FileArticleTextRepository', function () {
    it('guarda el texto para el chatbot', function () {
        $repo = new FileArticleTextRepository(tempStorageDir());
        $repo->save(new ArticleText('p1', 'T', 'Texto completo', '', TextOrigin::Upload));

        expect($repo->find('p1')->bestText())->toBe('Texto completo')
            ->and($repo->find('p1')->origin)->toBe(TextOrigin::Upload)
            ->and($repo->delete('p1'))->toBeTrue()
            ->and($repo->find('p1'))->toBeNull();
    });
});

describe('Respaldo automático cuando MongoDB falla', function () {
    beforeEach(fn () => Cache::flush());

    it('usa el disco y deja de reintentar MongoDB durante un rato', function () {
        $primary = brokenSummaryRepository();
        $repo = new FailoverSummaryRepository($primary, new FileSummaryRepository(tempStorageDir()), new StorageHealth);

        $repo->save('p1', 'T', 'S');

        expect($repo->find('p1')?->summary)->toBe('S')
            ->and($repo->list())->toHaveCount(1)
            ->and($primary->calls)->toBe(1);
    });

    it('usa MongoDB cuando responde y completa con lo guardado en disco', function () {
        $primary = new InMemorySummaryRepository;
        $local = new FileSummaryRepository(tempStorageDir());
        $primary->save('mongo', 'M', 'S');
        $local->save('local', 'L', 'S');

        $repo = new FailoverSummaryRepository($primary, $local, new StorageHealth);

        expect($repo->find('local')?->title)->toBe('L')
            ->and(array_map(fn ($s) => $s->paperId, $repo->findMany(['local', 'mongo'])))->toBe(['local', 'mongo'])
            ->and($repo->delete('local'))->toBeTrue();
    });

    it('aplica lo mismo a los textos del chatbot', function () {
        $local = new FileArticleTextRepository(tempStorageDir());
        $repo = new FailoverArticleTextRepository(new InMemoryArticleTextRepository, $local, new StorageHealth);
        $local->save(new ArticleText('p1', 'T', 'Texto'));

        expect($repo->find('p1')?->fullText)->toBe('Texto');
        $repo->save(new ArticleText('p2', 'T', 'Otro'));
        expect($repo->find('p2')?->fullText)->toBe('Otro')
            ->and($repo->delete('p1'))->toBeTrue();
    });
});
