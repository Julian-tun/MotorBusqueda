<x-layouts.app title="Biblioteca" page="library" :back="route('home')"
    description="Consulta, exporta y compara los artículos resumidos con Códice IA.">
    <x-slot:hero>
        <x-page-hero
            eyebrow="Biblioteca inteligente"
            title="Consulta, exporta y compara los artículos resumidos con Códice IA."
            lead="Descarga los resúmenes en distintos formatos, abre el chatbot académico o compara los artículos que selecciones."
        >
            <x-slot:aside>
                <div class="metric">
                    <span class="text-3xl font-black text-primary">{{ count($items) }}</span>
                    <p class="mt-2 text-[#d7e5f6]">{{ $query !== '' ? 'Resultados para tu búsqueda.' : 'Resúmenes en la biblioteca.' }}</p>
                </div>
                <div class="metric">
                    <span class="text-3xl font-black text-primary">PRO</span>
                    <p class="mt-2 text-[#d7e5f6]">Chatbot por secciones y comparación inteligente.</p>
                </div>
            </x-slot:aside>
        </x-page-hero>
    </x-slot:hero>

    <section class="card mb-5">
        <form method="get" action="{{ route('library') }}" role="search">
            <label for="q" class="field-label">Buscar en la biblioteca</label>
            <div class="grid gap-3 sm:grid-cols-[1fr_auto_auto]">
                <input id="q" name="q" type="search" class="input" value="{{ $query }}" maxlength="200" placeholder="Buscar por título…">
                <button type="submit" class="btn btn-primary"><x-icon name="search" /> Buscar</button>
                @if ($query !== '')
                    <a href="{{ route('library') }}" class="btn btn-secondary">Limpiar</a>
                @endif
            </div>
        </form>
    </section>

    @if ($error)
        <div class="alert alert-error mb-5" role="alert"><strong>Biblioteca no disponible.</strong> {{ $error }}</div>
    @endif

    @if (count($items) === 0 && ! $error)
        <section class="card text-center">
            <x-icon name="book-open" class="mx-auto size-10 text-ink-soft" />
            @if ($query !== '')
                <h2 class="mt-3 text-xl font-extrabold">Sin resultados para «{{ $query }}».</h2>
                <p class="mt-2 text-ink-soft">Prueba con otra palabra del título.</p>
            @else
                <h2 class="mt-3 text-xl font-extrabold">No hay resúmenes guardados todavía.</h2>
                <p class="mt-2 text-ink-soft">Genera un resumen desde el buscador o sube un PDF para que aparezca aquí.</p>
                <div class="mt-5 flex justify-center gap-3">
                    <a href="{{ route('home') }}" class="btn btn-primary">Ir al buscador</a>
                    <a href="{{ route('upload') }}" class="btn btn-secondary">Subir PDF</a>
                </div>
            @endif
        </section>
    @elseif (count($items) > 0)
        <form id="compare-form" method="get" action="{{ route('compare') }}" class="grid gap-5">
            <div class="sticky top-3 z-10 flex flex-col gap-3 rounded-3xl border border-white/15 bg-night-900/85 px-4 py-3 shadow-[var(--shadow-float)] backdrop-blur-xl sm:flex-row sm:items-center sm:justify-between">
                <span id="compare-status" aria-live="polite">Selecciona 2 o más artículos para comparar.</span>
                <button id="compare-button" type="submit" class="btn btn-primary" disabled>
                    <x-icon name="git-compare" /> Comparar artículos
                </button>
            </div>

            @foreach ($items as $item)
                <article class="card card-accent" data-library-item="{{ $item->paperId }}">
                    <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-ink-soft">
                        <label class="inline-flex items-center gap-2 rounded-full bg-[#edf6ff] px-3 py-1.5 font-extrabold text-[#172033]">
                            <input type="checkbox" name="paperIds[]" value="{{ $item->paperId }}" class="size-4 accent-primary" data-compare-checkbox>
                            Comparar
                        </label>
                        @if ($item->date())
                            <time datetime="{{ $item->date()->toIso8601String() }}">
                                {{ $item->date()->setTimezone(config('app.timezone'))->translatedFormat('d M Y, H:i') }}
                            </time>
                        @endif
                    </div>

                    <h2 class="mt-4 mb-1 text-xl font-extrabold tracking-tight">{{ $item->displayTitle() }}</h2>
                    <p class="mb-4 font-mono text-xs break-all text-ink-soft">ID: {{ $item->paperId }}</p>

                    <p class="panel-muted leading-7 text-[#2f3b4d]">{{ \Illuminate\Support\Str::limit($item->summary, 240) }}</p>

                    <details class="panel-muted mt-3">
                        <summary class="cursor-pointer font-extrabold">Ver resumen completo</summary>
                        <div class="summary-text mt-3">{{ $item->summary }}</div>
                    </details>

                    <x-download-actions :paper-id="$item->paperId" compact class="mt-5">
                        <x-pro-lock feature="Reporte académico automático">Reporte</x-pro-lock>
                        <button type="button" class="btn btn-danger" data-delete="{{ $item->paperId }}" data-title="{{ $item->displayTitle() }}">
                            <x-icon name="trash-2" /> Eliminar
                        </button>
                    </x-download-actions>
                </article>
            @endforeach
        </form>
    @endif

    <dialog id="delete-dialog" class="modal" aria-labelledby="delete-title">
        <form method="dialog" class="p-6">
            <h2 id="delete-title" class="text-xl font-black">¿Eliminar este resumen?</h2>
            <p class="mt-2 text-ink-soft">Se eliminará «<span data-slot="title"></span>» y su texto asociado. Esta acción no se puede deshacer.</p>
            <div class="mt-4" data-slot="token-field" hidden>
                <label for="admin-token" class="field-label">Token de administración</label>
                <input id="admin-token" type="password" class="input py-3" autocomplete="off">
            </div>
            <p class="alert alert-error mt-4" data-slot="error" role="alert" hidden></p>
            <div class="mt-6 flex justify-end gap-3">
                <button class="btn btn-secondary" value="cancel">Cancelar</button>
                <button class="btn btn-danger" value="confirm" data-slot="confirm"><x-icon name="trash-2" /> Eliminar</button>
            </div>
        </form>
    </dialog>

    <div hidden data-routes data-delete="{{ route('api.summaries.destroy', '__ID__') }}"></div>
</x-layouts.app>
