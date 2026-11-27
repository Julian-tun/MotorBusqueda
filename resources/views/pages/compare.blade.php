<x-layouts.app title="Comparador" page="compare" :back="route('library')"
    description="Compara objetivos, metodología, resultados y conclusiones de varios artículos con IA.">
    <div class="mb-5">
        <span class="eyebrow"><x-icon name="git-compare" /> Comparador IA <span class="badge-pro">IA PRO</span></span>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-midnight sm:text-3xl">Comparación académica de artículos</h1>
    </div>

    <section class="card">
        @if (count($docs) < 2)
            <div class="alert alert-error" role="alert">
                <strong>Selección insuficiente.</strong> Regresa a la biblioteca y selecciona al menos 2 artículos.
            </div>
            <a class="btn btn-primary mt-5" href="{{ route('library') }}">Volver a la biblioteca</a>
        @else
            <p class="text-ink-soft">
                Artículos seleccionados: <strong>{{ count($docs) }}</strong>. Se compararán objetivos, metodología, resultados,
                conclusiones, similitudes y diferencias.
            </p>

            <ol class="mt-4 grid gap-3 md:grid-cols-2">
                @foreach ($docs as $doc)
                    <li class="panel-muted" data-compare-id="{{ $doc->paperId }}">
                        <span class="chip-neutral tabular-nums">Artículo {{ $loop->iteration }}</span>
                        <strong class="mt-2 block leading-snug text-midnight">{{ $doc->displayTitle() }}</strong>
                        <p class="mt-2 line-clamp-3 text-sm leading-6 text-ink-soft">{{ \Illuminate\Support\Str::limit($doc->summary, 240) }}</p>
                    </li>
                @endforeach
            </ol>

            <div class="mt-5 grid gap-2 sm:flex">
                <button id="compare-button" type="button" class="btn btn-primary">
                    <x-icon name="git-compare" /> Generar comparación inteligente
                </button>
                <x-pro-lock feature="Exportar comparación en reporte académico">Exportar reporte</x-pro-lock>
            </div>

            <div id="compare-result" class="mt-5" aria-live="polite" hidden></div>
            <div hidden data-routes data-compare-api="{{ route('api.compare') }}"></div>
        @endif
    </section>
</x-layouts.app>
