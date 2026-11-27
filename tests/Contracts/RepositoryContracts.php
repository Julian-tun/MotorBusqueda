<?php

/*
|--------------------------------------------------------------------------
| Contratos de repositorio
|--------------------------------------------------------------------------
| Las mismas pruebas se ejecutan contra la implementación en memoria (Unit) y contra
| MongoDB real (Integration), garantizando que ambas se comportan igual.
*/

use App\Data\ArticleText;
use App\Enums\TextOrigin;
use App\Repositories\Contracts\ArticleTextRepository;
use App\Repositories\Contracts\SummaryRepository;

function summaryRepositoryContract(Closure $factory): void
{
    it('guarda y recupera un resumen por paperId', function () use ($factory) {
        /** @var SummaryRepository $repo */
        $repo = $factory();
        $repo->save('pdf_upload_sections_v1_abc', '  Título  ', "  Resumen  \n");

        $found = $repo->find('pdf_upload_sections_v1_abc');

        expect($found)->not->toBeNull()
            ->and($found->paperId)->toBe('pdf_upload_sections_v1_abc')
            ->and($found->title)->toBe('Título')
            ->and($found->summary)->toBe('Resumen')
            ->and($found->date())->not->toBeNull();
    });

    it('actualiza en lugar de duplicar (upsert)', function () use ($factory) {
        $repo = $factory();
        $repo->save('s2:1', 'A', 'uno');
        $repo->save('s2:1', 'A2', 'dos');

        expect($repo->find('s2:1')->summary)->toBe('dos')
            ->and($repo->list())->toHaveCount(1);
    });

    it('rechaza paperId o resumen vacíos', function () use ($factory) {
        $repo = $factory();

        expect(fn () => $repo->save('  ', 'T', 'R'))->toThrow(InvalidArgumentException::class)
            ->and(fn () => $repo->save('s2:1', 'T', '   '))->toThrow(InvalidArgumentException::class);
    });

    it('devuelve null si no existe', function () use ($factory) {
        expect($factory()->find('no-existe'))->toBeNull()
            ->and($factory()->find(''))->toBeNull();
    });

    it('findMany respeta el orden pedido y omite inexistentes y duplicados', function () use ($factory) {
        $repo = $factory();
        $repo->save('a', 'A', 'ra');
        $repo->save('b', 'B', 'rb');
        $repo->save('c', 'C', 'rc');

        $ids = array_map(fn ($s) => $s->paperId, $repo->findMany(['c', 'x', 'a', 'c', ' ']));

        expect($ids)->toBe(['c', 'a'])
            ->and($repo->findMany([]))->toBe([]);
    });

    it('lista los más recientes primero y respeta el límite', function () use ($factory) {
        $repo = $factory();

        $this->travelTo(now()->subMinutes(3));
        $repo->save('viejo', 'Viejo', 'r');
        $this->travelBack();
        $this->travelTo(now()->subMinute());
        $repo->save('nuevo', 'Nuevo', 'r');
        $this->travelBack();

        expect(array_map(fn ($s) => $s->paperId, $repo->list()))->toBe(['nuevo', 'viejo'])
            ->and($repo->list(1))->toHaveCount(1);
    });

    it('busca por título sin distinguir mayúsculas y escapando la expresión', function () use ($factory) {
        $repo = $factory();
        $repo->save('1', 'Machine Learning en salud', 'r');
        $repo->save('2', 'Redes (neuronales) profundas', 'r');
        $repo->save('3', 'Educación', 'r');

        expect(array_map(fn ($s) => $s->paperId, $repo->list(100, 'machine')))->toBe(['1'])
            ->and(array_map(fn ($s) => $s->paperId, $repo->list(100, '(neuronales)')))->toBe(['2'])
            ->and($repo->list(100, '.*'))->toBe([]);
    });

    it('elimina e informa si existía', function () use ($factory) {
        $repo = $factory();
        $repo->save('borrar', 'T', 'R');

        expect($repo->delete('borrar'))->toBeTrue()
            ->and($repo->find('borrar'))->toBeNull()
            ->and($repo->delete('borrar'))->toBeFalse();
    });
}

function articleTextRepositoryContract(Closure $factory): void
{
    it('guarda y recupera el texto del artículo', function () use ($factory) {
        /** @var ArticleTextRepository $repo */
        $repo = $factory();
        $repo->save(new ArticleText('p1', ' Título ', "Texto\0 completo", 'Contexto', TextOrigin::Upload));

        $found = $repo->find('p1');

        expect($found->title)->toBe('Título')
            ->and($found->fullText)->toBe('Texto completo')
            ->and($found->contextText)->toBe('Contexto')
            ->and($found->origin)->toBe(TextOrigin::Upload)
            ->and($found->bestText())->toBe('Texto completo');
    });

    it('recorta el texto a los límites configurados', function () use ($factory) {
        config(['codice.pdf.max_full_text_chars' => 10, 'codice.pdf.max_context_store_chars' => 5]);
        $repo = $factory();
        $repo->save(new ArticleText('p2', 'T', str_repeat('á', 50), str_repeat('b', 50), TextOrigin::Search));

        $found = $repo->find('p2');

        expect(mb_strlen($found->fullText))->toBe(10)
            ->and(mb_strlen($found->contextText))->toBe(5);
    });

    it('rechaza texto vacío', function () use ($factory) {
        expect(fn () => $factory()->save(new ArticleText('p3', 'T', ' ', "\0")))
            ->toThrow(InvalidArgumentException::class);
    });

    it('elimina el texto', function () use ($factory) {
        $repo = $factory();
        $repo->save(new ArticleText('p4', 'T', 'x'));

        expect($repo->delete('p4'))->toBeTrue()
            ->and($repo->find('p4'))->toBeNull()
            ->and($repo->delete('p4'))->toBeFalse();
    });
}
