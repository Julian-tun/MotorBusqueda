@props([
    'title' => null,
    'description' => 'Busca artículos científicos, resume abstracts y PDFs completos con IA, conversa con cada artículo y compara resultados.',
    'page' => 'generic',
    'back' => null,
])
@php
    $brand = config('codice.branding.name');
    $fullTitle = $title ? "{$title} | {$brand}" : "{$brand} | Investigación científica con IA";
    $nav = [
        ['home', 'search', 'Buscador', 'Buscar'],
        ['library', 'library', 'Biblioteca', 'Biblioteca'],
        ['upload', 'file-up', 'Subir PDF', 'Subir PDF'],
    ];
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="theme-color" content="#0b1b33">
    <meta name="color-scheme" content="light dark">
    <script src="{{ asset('theme.js') }}"></script>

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
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ $brand }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-page="{{ $page }}" @if ($back) data-back-fallback="{{ $back }}" @endif class="pb-[calc(4.25rem+env(safe-area-inset-bottom))] md:pb-0">
    <a href="#contenido" class="skip-link">Saltar al contenido</a>

    <header class="site-header">
        <nav class="shell flex h-16 items-center justify-between gap-3" aria-label="Navegación principal">
            <div class="flex min-w-0 items-center gap-2">
                @if ($back)
                    <button type="button" class="nav-link -ml-2 px-2.5" data-back-link aria-label="Regresar">
                        <x-icon name="arrow-left" class="size-5" />
                    </button>
                @endif
                <a href="{{ route('home') }}" class="flex shrink-0 items-center rounded-lg py-1" aria-label="{{ $brand }} — inicio">
                    <img src="{{ asset('images/codice-ia-logo.png') }}" alt="{{ $brand }}" width="221" height="56" class="h-8 w-auto sm:h-9">
                </a>
            </div>

            <div class="flex items-center gap-1">
                <div class="hidden items-center gap-1 md:flex">
                    @foreach ($nav as [$route, $icon, $label])
                        <a href="{{ route($route) }}" class="nav-link" @if (request()->routeIs($route)) aria-current="page" @endif>
                            <x-icon :name="$icon" /> {{ $label }}
                        </a>
                    @endforeach
                </div>
                <button type="button" class="theme-toggle" data-theme-toggle aria-label="Cambiar a modo oscuro" title="Cambiar tema">
                    <span data-theme-icon="dark"><x-icon name="moon" class="size-5" /></span>
                    <span data-theme-icon="light" hidden><x-icon name="sun" class="size-5" /></span>
                </button>
            </div>
        </nav>
    </header>

    @isset($hero)
        {{ $hero }}
    @endisset

    <main id="contenido" tabindex="-1" class="shell py-6 outline-none sm:py-10">
        <noscript>
            <div class="alert alert-warn mb-6">Códice IA necesita JavaScript para buscar y generar resúmenes.</div>
        </noscript>
        {{ $slot }}
    </main>

    <footer class="border-t border-line bg-surface">
        <div class="shell flex flex-col gap-6 py-8 text-sm text-ink-soft sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p><strong class="text-ink">{{ $brand }}</strong> · {{ config('codice.branding.project') }}.</p>
                <p class="mt-1 max-w-xl">Fuentes: Semantic Scholar, OpenAlex y Europe PMC. Los resúmenes se generan con IA: verifícalos siempre con el artículo original.</p>
                <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 font-medium">
                    <a class="hover:text-primary hover:underline" href="{{ route('about') }}">Acerca de</a>
                    <a class="hover:text-primary hover:underline" href="{{ route('privacy') }}">Privacidad</a>
                    <a class="hover:text-primary hover:underline" href="{{ route('terms') }}">Términos de uso</a>
                </p>
            </div>
            <div class="flex items-center gap-3">
                <span>Desarrollado por {{ config('codice.branding.studio') }}</span>
                <span class="rounded-lg bg-midnight p-1.5">
                    <img src="{{ asset('images/nexora-studios.png') }}" alt="{{ config('codice.branding.studio') }}" width="56" height="47" class="h-9 w-auto" loading="lazy">
                </span>
            </div>
        </div>
    </footer>

    <nav class="tabbar" aria-label="Navegación rápida">
        @foreach ($nav as [$route, $icon, , $short])
            <a href="{{ route($route) }}" class="tab-link" @if (request()->routeIs($route)) aria-current="page" @endif>
                <x-icon :name="$icon" /> {{ $short }}
            </a>
        @endforeach
    </nav>

    <div id="toasts" class="pointer-events-none fixed inset-x-0 bottom-[calc(5rem+env(safe-area-inset-bottom))] z-50 mx-auto flex w-[min(30rem,calc(100%-2rem))] flex-col gap-2 md:bottom-5" aria-live="polite" aria-atomic="false"></div>

    <dialog id="pro-dialog" class="modal" aria-labelledby="pro-dialog-title">
        <form method="dialog" class="p-6">
            <span class="badge-pro">Códice IA Premium</span>
            <h2 id="pro-dialog-title" class="mt-3 text-xl font-bold">Función PRO</h2>
            <p class="mt-2 text-ink-soft" data-pro-text>Esta función pertenece a Códice IA Premium.</p>
            <div class="mt-6 flex justify-end">
                <button class="btn btn-primary" value="ok">Entendido</button>
            </div>
        </form>
    </dialog>
</body>
</html>
