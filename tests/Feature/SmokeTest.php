<?php

it('responde el health check que usa Render', function () {
    $this->get('/up')->assertOk();
});

it('usa MongoDB y las mismas colecciones que el despliegue legado', function () {
    expect(config('database.default'))->toBe('mongodb')
        ->and(config('codice.mongo.summaries_collection'))->toBe('resumenes_cache')
        ->and(config('codice.mongo.texts_collection'))->toBe('textos_articulos')
        ->and(config('codice.openai.model'))->toBe('gpt-4o-mini');
});
