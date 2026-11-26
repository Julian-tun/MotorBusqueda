<?php

use Illuminate\Support\Facades\Route;

// Fase 1: ruta temporal. Las rutas definitivas (buscador, biblioteca, chat, comparador,
// descargas y redirecciones 301 del legado) se implementan en la Fase 5.
Route::get('/', fn () => response('Códice IA — migración a Laravel en curso.', 200));
