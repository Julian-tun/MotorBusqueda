<x-layouts.app title="Comparador" page="compare" :back="route('library')"
    description="Compara objetivos, metodología, resultados y conclusiones de varios artículos con IA.">
    <section class="card mt-4">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <span class="eyebrow text-violet">Comparador IA</span>
                <h1 class="mt-1.5 text-2xl font-extrabold sm:text-3xl">Comparación académica de artículos</h1>
            </div>
            <span class="badge-pro">IA PRO</span>
        </div>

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

            <div class="mt-4 grid gap-3 md:grid-cols-2">
                @foreach ($docs as $doc)
                    <article class="panel-muted" data-compare-id="{{ $doc->paperId }}">
                        <strong class="block">{{ $doc->displayTitle() }}</strong>
                        <p class="mt-2 text-sm leading-6 text-[#2f3b4d]">{{ \Illuminate\Support\Str::limit($doc->summary, 240) }}</p>
                    </article>
                @endforeach
            </div>

            <div class="mt-5 flex flex-wrap gap-3">
                <button id="compare-button" type="button" class="btn btn-primary">
                    <x-icon name="git-compare" /> Generar comparación inteligente
                </button>
                <x-pro-lock feature="Exportar comparación en reporte académico">Exportar reporte</x-pro-lock>
            </div>

            <div id="compare-result" class="panel mt-5" aria-live="polite" hidden></div>
            <div hidden data-routes data-compare-api="{{ route('api.compare') }}"></div>
        @endif
    </section>
</x-layouts.app>
