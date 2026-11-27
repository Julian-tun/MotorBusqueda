<x-layouts.app page="search">
    <x-slot:hero>
        <x-page-hero
            eyebrow="Búsqueda académica + IA generativa"
            title="Encuentra artículos científicos, revisa su abstract y resume el PDF completo cuando lo necesites."
            lead="Búsqueda rápida, lectura asistida y síntesis estructurada sin pedirte API Keys: la clave se protege en el servidor."
        >
            <form id="search-form" class="glass mt-8 p-5 sm:p-6" role="search" novalidate>
                <label for="query" class="field-label">Tema de investigación</label>
                <div class="grid gap-3 sm:grid-cols-[1fr_auto]">
                    <input id="query" name="query" type="search" class="input" maxlength="300" required
                           placeholder="Ejemplo: inteligencia artificial en educación" autocomplete="off" enterkeyhint="search">
                    <button id="search-button" type="submit" class="btn btn-primary">
                        <x-icon name="search" /> Buscar artículos
                    </button>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-2" aria-label="Temas sugeridos">
                    <span class="text-sm text-mist">Prueba con:</span>
                    @foreach ($topics as $query => $label)
                        <button type="button" class="btn-ghost-dark btn min-h-9 px-3.5 py-2" data-topic="{{ $query }}">{{ $label }}</button>
                    @endforeach
                </div>
            </form>

            <x-slot:aside>
                @foreach ([
                    ['01', 'Busca literatura científica en Semantic Scholar, con OpenAlex como respaldo.'],
                    ['02', 'Lee abstract, autores, año, citas y enlace original.'],
                    ['03', 'Genera resúmenes completos con IA desde el servidor.'],
                ] as [$n, $text])
                    <div class="metric">
                        <span class="text-3xl font-black text-primary">{{ $n }}</span>
                        <p class="mt-2 text-[#d7e5f6]">{{ $text }}</p>
                    </div>
                @endforeach
            </x-slot:aside>
        </x-page-hero>

        <section class="mb-8 grid gap-3 sm:grid-cols-3" aria-label="Características">
            @foreach ([
                ['shield-check', 'Sin API Key del usuario', 'La clave se protege en el backend.'],
                ['file-text', 'PDF completo', 'Resume artículos de acceso abierto.'],
                ['database', 'Caché MongoDB', 'Evita reprocesar resúmenes.'],
            ] as [$icon, $title, $text])
                <div class="flex gap-3 rounded-2xl border border-white/15 bg-white/9 p-4">
                    <x-icon :name="$icon" class="mt-0.5 size-5 text-primary" />
                    <div>
                        <strong class="block">{{ $title }}</strong>
                        <span class="mt-1 block text-sm text-mist">{{ $text }}</span>
                    </div>
                </div>
            @endforeach
        </section>
    </x-slot:hero>

    <section aria-labelledby="results-title">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-4">
            <div>
                <span class="eyebrow">Resultados</span>
                <h2 id="results-title" class="mt-1.5 text-3xl font-extrabold text-white">Artículos encontrados</h2>
            </div>
            <p id="result-count" class="text-mist" role="status" aria-live="polite">Realiza una búsqueda para comenzar.</p>
        </div>
        <div id="results" class="grid gap-5" aria-busy="false"></div>
    </section>

    {{-- Plantilla de tarjeta: el JS solo asigna textContent (nunca HTML de fuentes externas). --}}
    <template id="paper-card-template">
        <article class="card">
            <div class="flex flex-wrap items-center gap-2 text-sm text-ink-soft">
                <span class="chip" data-slot="index"></span>
                <span data-slot="year"></span>
                <span aria-hidden="true">·</span>
                <span data-slot="venue"></span>
                <span aria-hidden="true">·</span>
                <span data-slot="citations"></span>
                <span class="ml-auto hidden rounded-full bg-[#f1ecff] px-2.5 py-0.5 text-xs font-bold text-violet" data-slot="source"></span>
            </div>

            <h3 class="mt-4 mb-2 text-xl font-extrabold tracking-tight text-ink sm:text-2xl" data-slot="title"></h3>
            <p class="mb-4 text-ink-soft" data-slot="authors"></p>

            <details class="panel-muted group" open>
                <summary class="cursor-pointer font-extrabold">Abstract del artículo</summary>
                <p class="mt-3 leading-7 text-[#2f3b4d]" data-slot="abstract"></p>
            </details>

            <div class="panel mt-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <strong class="flex items-center gap-2"><x-icon name="sparkles" class="size-4 text-violet" /> Resumen inteligente del abstract</strong>
                    <button type="button" class="btn btn-ghost min-h-9 px-4 py-2" data-action="abstract"></button>
                </div>
                <div class="text-[#243143]" data-slot="abstract-summary" aria-live="polite"></div>
            </div>

            <div class="mt-5 flex flex-wrap gap-3">
                <a class="btn btn-secondary" data-slot="link" target="_blank" rel="noopener noreferrer">
                    <x-icon name="external-link" /> Ver artículo original
                </a>
                <button type="button" class="btn btn-primary" data-action="full"></button>
            </div>

            <div class="panel mt-4" data-slot="full-summary" aria-live="polite" hidden></div>
        </article>
    </template>

    <template id="full-summary-template">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <strong>Resumen completo del artículo</strong>
            <span class="chip" data-slot="source"></span>
        </div>
        <p class="alert alert-warn mb-3 py-2" data-slot="warning" hidden></p>
        <div class="summary-text" data-slot="text"></div>
        <div class="mt-4 flex flex-wrap gap-2.5" data-slot="actions">
            <a class="btn btn-secondary" data-download="txt" download><x-icon name="download" /> Descargar TXT</a>
            <a class="btn btn-secondary" data-download="pdf" download><x-icon name="download" /> Descargar PDF</a>
            <a class="btn btn-secondary" data-download="word" download><x-icon name="download" /> Descargar Word</a>
            <a class="btn btn-primary" data-slot="chat"><x-icon name="message-square-text" /> Chatbot IA</a>
            <x-pro-lock feature="Comparar artículos">Comparar</x-pro-lock>
        </div>
    </template>

    <template id="skeleton-template">
        <div class="card" aria-hidden="true">
            <div class="skeleton-line w-1/4"></div>
            <div class="skeleton-line h-6 w-3/4"></div>
            <div class="skeleton-line"></div>
            <div class="skeleton-line"></div>
        </div>
    </template>

    <div hidden
         data-routes
         data-search="{{ route('api.search') }}"
         data-abstract="{{ route('api.abstract-summary') }}"
         data-full="{{ route('api.articles.summary') }}"
         data-download="{{ route('summaries.download', ['__ID__', '__FMT__']) }}"
         data-chat="{{ route('articles.chat', '__ID__') }}"></div>
</x-layouts.app>
