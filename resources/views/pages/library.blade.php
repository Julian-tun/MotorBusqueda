<x-layouts.app title="Biblioteca" page="library" :back="route('home')"
    description="Consulta, exporta y compara los artículos resumidos con Códice IA.">
    <x-slot:hero>
        <x-page-hero compact
            eyebrow="Biblioteca"
            title="Tus artículos resumidos"
            lead="Descarga cada resumen, conversa con el artículo o selecciona varios para compararlos."
        >
            <x-slot:aside>
                <div class="stat">
                    <span class="block text-2xl font-bold tabular-nums">{{ count($items) }}</span>
                    <span class="text-sm text-white/65">{{ $query !== '' ? 'resultados' : 'resúmenes guardados' }}</span>
                </div>
            </x-slot:aside>

            <form method="get" action="{{ route('library') }}" role="search" class="mt-6 max-w-2xl">
                <label for="q" class="sr-only">Buscar en la biblioteca</label>
                <div class="search-box">
                    <div class="flex min-w-0 flex-1 items-center gap-1 pl-3">
                        <x-icon name="search" class="size-5 text-ink-faint" />
                        <input id="q" name="q" type="search" class="input" value="{{ $query }}" maxlength="200" placeholder="Buscar por título…">
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="btn btn-primary flex-1 sm:flex-none">Buscar</button>
                        @if ($query !== '')
                            <a href="{{ route('library') }}" class="btn btn-secondary">Limpiar</a>
                        @endif
                    </div>
                </div>
            </form>
        </x-page-hero>
    </x-slot:hero>

    @if ($error)
        <div class="alert alert-error mb-5" role="alert"><strong>Biblioteca no disponible.</strong> {{ $error }}</div>
    @endif

    @if (count($items) === 0 && ! $error)
        <section class="card flex flex-col items-center py-12 text-center">
            <span class="grid size-12 place-items-center rounded-2xl bg-primary-soft text-primary"><x-icon name="book-open" class="size-6" /></span>
            @if ($query !== '')
                <h2 class="mt-4 text-lg font-bold">Sin resultados para «{{ $query }}».</h2>
                <p class="mt-2 text-ink-soft">Prueba con otra palabra del título.</p>
            @else
                <h2 class="mt-4 text-lg font-bold">No hay resúmenes guardados todavía.</h2>
                <p class="mt-2 max-w-md text-ink-soft">Genera un resumen desde el buscador o sube un PDF para que aparezca aquí.</p>
                <div class="mt-6 grid w-full gap-2 sm:flex sm:w-auto">
                    <a href="{{ route('home') }}" class="btn btn-primary"><x-icon name="search" /> Ir al buscador</a>
                    <a href="{{ route('upload') }}" class="btn btn-secondary"><x-icon name="file-up" /> Subir PDF</a>
                </div>
            @endif
        </section>
    @elseif (count($items) > 0)
        <form id="compare-form" method="get" action="{{ route('compare') }}">
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ($items as $item)
                    <article class="card flex flex-col" data-library-item="{{ $item->paperId }}">
                        <div class="flex items-center justify-between gap-3 text-sm text-ink-soft">
                            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg px-1 py-1 font-semibold text-ink">
                                <input type="checkbox" name="paperIds[]" value="{{ $item->paperId }}" class="size-4.5 accent-primary" data-compare-checkbox>
                                Comparar
                            </label>
                            <span class="flex items-center gap-2">
                                @if (str_ends_with($item->paperId, ':abstract'))
                                    <span class="chip-accent">Abstract</span>
                                @endif
                                @if ($item->date())
                                    <time datetime="{{ $item->date()->toIso8601String() }}">
                                        {{ $item->date()->setTimezone(config('app.timezone'))->translatedFormat('d M Y') }}
                                    </time>
                                @endif
                            </span>
                        </div>

                        <h2 class="mt-3 text-lg leading-snug font-bold tracking-tight text-midnight">{{ $item->displayTitle() }}</h2>
                        <p class="mt-2 line-clamp-3 text-sm leading-6 text-ink-soft">{{ \Illuminate\Support\Str::limit($item->summary, 320) }}</p>

                        <details class="group mt-3">
                            <summary class="inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
                                <span class="group-open:hidden">Ver resumen completo</span>
                                <span class="hidden group-open:inline">Ocultar resumen</span>
                            </summary>
                            <div class="summary-text panel-muted mt-3 max-h-[28rem] overflow-y-auto text-sm">{{ $item->summary }}</div>
                        </details>

                        <div class="mt-auto pt-5">
                            <x-download-actions :paper-id="$item->paperId" compact>
                                <x-pro-lock feature="Reporte académico automático" class="btn-sm">Reporte</x-pro-lock>
                                <button type="button" class="btn btn-danger btn-sm" data-delete="{{ $item->paperId }}" data-title="{{ $item->displayTitle() }}" aria-label="Eliminar «{{ $item->displayTitle() }}»">
                                    <x-icon name="trash-2" /> Eliminar
                                </button>
                            </x-download-actions>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="action-bar mt-6">
                <span id="compare-status" aria-live="polite">Selecciona 2 o más artículos para comparar.</span>
                <button id="compare-button" type="submit" class="btn btn-accent btn-sm shrink-0" disabled>
                    <x-icon name="git-compare" /> Comparar
                </button>
            </div>
        </form>
    @endif

    <dialog id="delete-dialog" class="modal" aria-labelledby="delete-title">
        <form method="dialog" class="p-6">
            <h2 id="delete-title" class="text-lg font-bold">¿Eliminar este resumen?</h2>
            <p class="mt-2 text-ink-soft">Se eliminará «<span data-slot="title"></span>» y su texto asociado. Esta acción no se puede deshacer.</p>
            <div class="mt-4" data-slot="token-field" hidden>
                <label for="admin-token" class="field-label">Token de administración</label>
                <input id="admin-token" type="password" class="input" autocomplete="off">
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
