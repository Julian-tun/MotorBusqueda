<?php

use App\Data\ArticleText;
use App\Exceptions\StorageUnavailableException;
use App\Repositories\Contracts\SummaryRepository;

it('muestra el buscador con los temas rápidos, CSRF y CSP', function () {
    $response = $this->get('/')->assertOk()
        ->assertSee('Encuentra artículos científicos', false)
        ->assertSee('data-topic="machine learning in education"', false)
        ->assertSee('name="csrf-token"', false)
        ->assertSee('id="paper-card-template"', false)
        ->assertSee('Proyecto académico JoPPI 2026')
        ->assertSee('Nexora Studios');

    expect($response->headers->get('Content-Security-Policy'))
        ->toContain("script-src 'self'")
        ->not->toContain('unsafe');
});

describe('Biblioteca', function () {
    it('lista los resúmenes con descargas, chat, comparar y eliminar', function () {
        $this->summaries()->save('s2:abc', 'Aprendizaje automático', str_repeat('Resumen largo. ', 40));

        $this->get('/biblioteca')->assertOk()
            ->assertSee('Aprendizaje automático')
            ->assertSee('/resumenes/s2:abc/descargar/word', false)
            ->assertSee('/articulos/s2:abc/chat', false)
            ->assertSee('name="paperIds[]" value="s2:abc"', false)
            ->assertSee('data-delete="s2:abc"', false)
            ->assertSee('Reporte');
    });

    it('filtra por título y muestra estado vacío', function () {
        $this->summaries()->save('a', 'Salud pública', 'r');
        $this->summaries()->save('b', 'Robótica', 'r');

        $this->get('/biblioteca?q=salud')->assertOk()->assertSee('Salud pública')->assertDontSee('Robótica');
        $this->get('/biblioteca?q=zzz')->assertOk()->assertSee('Sin resultados para «zzz».', false);
        $this->get('/biblioteca?q[]=x')->assertOk();
    });

    it('escapa títulos maliciosos', function () {
        $this->summaries()->save('x', '<script>alert(1)</script>', 'r');

        $this->get('/biblioteca')->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    });

    it('muestra un aviso si MongoDB no responde', function () {
        $this->app->instance(SummaryRepository::class, Mockery::mock(SummaryRepository::class, function ($m) {
            $m->shouldReceive('list')->andThrow(new StorageUnavailableException('timeout'));
        }));

        $this->get('/biblioteca')->assertOk()->assertSee('Biblioteca no disponible.');
    });
});

it('muestra la página de subida con el límite de 50 MB', function () {
    $this->get('/subir-pdf')->assertOk()
        ->assertSee('máximo 50 MB')
        ->assertSee('data-max-bytes="52428800"', false);
});

describe('Chat', function () {
    it('muestra el artículo, el estado del texto y las 8 frases', function () {
        $this->summaries()->save('s2:abc', 'Artículo', 'Resumen');
        $this->texts()->save(new ArticleText('s2:abc', 'Artículo', 'Texto completo'));

        $this->get('/articulos/s2:abc/chat')->assertOk()
            ->assertSee('Texto completo disponible')
            ->assertSee('Detállame la metodología del artículo')
            ->assertSee('Dame palabras clave importantes y explica por qué son relevantes')
            ->assertSee('/api/articles/s2:abc/chat', false);
    });

    it('avisa si no hay texto y devuelve 404 si no existe', function () {
        $this->summaries()->save('s2:abc', 'Artículo', 'Resumen');

        $this->get('/articulos/s2:abc/chat')->assertOk()->assertSee('se usará el resumen');
        $this->get('/articulos/nada/chat')->assertNotFound()->assertSee('No se encontró el resumen.');
    });
});

describe('Comparador', function () {
    it('muestra los artículos seleccionados por GET o POST', function () {
        $this->summaries()->save('a', 'Uno', 'ra');
        $this->summaries()->save('b', 'Dos', 'rb');

        $this->get('/comparar?paperIds[]=a&paperIds[]=b')->assertOk()
            ->assertSee('Artículos seleccionados: <strong>2</strong>', false)
            ->assertSee('data-compare-id="a"', false);

        $this->post('/comparar', ['paperIds' => ['a', 'b']])->assertOk()->assertSee('Generar comparación inteligente');
    });

    it('pide al menos 2 artículos', function () {
        $this->get('/comparar')->assertOk()->assertSee('Selección insuficiente.');
        $this->get('/comparar?paperIds=a')->assertOk()->assertSee('Selección insuficiente.');
    });
});

it('muestra páginas de error propias', function () {
    $this->get('/no-existe')->assertNotFound()->assertSee('Página no encontrada');
});
