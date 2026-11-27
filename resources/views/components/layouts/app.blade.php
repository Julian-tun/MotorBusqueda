@props([
    'title' => null,
    'description' => 'Busca artículos científicos, resume abstracts y PDFs completos con IA, conversa con cada artículo y compara resultados.',
    'page' => 'generic',
    'back' => null,
])
@php
    $brand = config('codice.branding.name');
    $fullTitle = $title ? "{$title} | {$brand}" : "{$brand} | Investigación científica con IA";
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="theme-color" content="#07111f">
    <meta name="color-scheme" content="dark light">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $brand }}">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ asset('icon-512.png') }}">
    <meta name="twitter:card" content="summary">
    <link rel="canonical" href="{{ url()->current() }}">

    <link rel="icon" href="{{ asset('favicon-32.png') }}" type="image/png" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-page="{{ $page }}" @if ($back) data-back-fallback="{{ $back }}" @endif>
    <a href="#contenido" class="skip-link">Saltar al contenido</a>

    <div class="shell">
        <header class="pt-5 pb-4 sm:pt-7">
            <nav class="topbar" aria-label="Navegación principal">
                <a href="{{ route('home') }}" class="flex items-center rounded-2xl px-2 py-1" aria-label="{{ $brand }} — inicio">
                    <img src="{{ asset('images/codice-ia-logo.png') }}" alt="{{ $brand }}" width="221" height="56" class="h-9 w-auto sm:h-10">
                </a>

                <div class="flex flex-wrap items-center gap-1.5">
                    @if ($back)
                        <button type="button" class="nav-link border-white/15" data-back-link>
                            <x-icon name="arrow-left" /> Regresar
                        </button>
                    @endif
                    <a href="{{ route('home') }}" class="nav-link" @if (request()->routeIs('home')) aria-current="page" @endif>
                        <x-icon name="search" /> Buscador
                    </a>
                    <a href="{{ route('library') }}" class="nav-link" @if (request()->routeIs('library')) aria-current="page" @endif>
                        <x-icon name="library" /> Biblioteca
                    </a>
                    <a href="{{ route('upload') }}" class="nav-link" @if (request()->routeIs('upload')) aria-current="page" @endif>
                        <x-icon name="file-up" /> Subir PDF
                    </a>
                </div>
            </nav>
        </header>

        @isset($hero)
            {{ $hero }}
        @endisset

        <main id="contenido" tabindex="-1" class="pb-10 outline-none">
            <noscript>
                <div class="alert alert-warn mb-6">Códice IA necesita JavaScript para buscar y generar resúmenes.</div>
            </noscript>
            {{ $slot }}
        </main>

        <footer class="flex flex-col items-center justify-between gap-6 border-t border-white/10 py-10 text-sm text-mist sm:flex-row">
            <div class="text-center sm:text-left">
                <p><strong class="text-cloud">{{ $brand }}</strong> — {{ config('codice.branding.project') }}.</p>
                <p class="mt-1">Fuentes: Semantic Scholar y OpenAlex · Resúmenes generados con IA: verifica siempre con el artículo original.</p>
            </div>
            <div class="flex items-center gap-3">
                <span>Desarrollado por {{ config('codice.branding.studio') }}</span>
                <img src="{{ asset('images/nexora-studios.png') }}" alt="{{ config('codice.branding.studio') }}" width="56" height="47" class="h-12 w-auto rounded-lg" loading="lazy">
            </div>
        </footer>
    </div>

    <div id="toasts" class="pointer-events-none fixed inset-x-0 bottom-4 z-50 mx-auto flex w-[min(30rem,calc(100%-2rem))] flex-col gap-2" aria-live="polite" aria-atomic="false"></div>

    <dialog id="pro-dialog" class="modal" aria-labelledby="pro-dialog-title">
        <form method="dialog" class="p-6">
            <span class="badge-pro">Códice IA Premium</span>
            <h2 id="pro-dialog-title" class="mt-3 text-xl font-black">Función PRO</h2>
            <p class="mt-2 text-ink-soft" data-pro-text>Esta función pertenece a Códice IA Premium.</p>
            <div class="mt-6 flex justify-end">
                <button class="btn btn-primary" value="ok">Entendido</button>
            </div>
        </form>
    </dialog>
</body>
</html>
