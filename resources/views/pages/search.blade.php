<x-layouts.app page="search">
    <x-slot:hero>
        <x-page-hero
            eyebrow="Búsqueda académica con IA"
            title="Encuentra artículos científicos y obtén su resumen en minutos."
            lead="Busca en millones de publicaciones, lee el abstract y genera un resumen estructurado del texto completo con un clic."
        >
            <form id="search-form" class="mt-8 max-w-3xl" role="search" novalidate>
                <label for="query" class="sr-only">Tema de investigación</label>
                <div class="search-box">
                    <div class="flex min-w-0 flex-1 items-center gap-1 pl-3">
                        <x-icon name="search" class="size-5 text-ink-faint" />
                        <input id="query" name="query" type="search" class="input" maxlength="300" required
                               placeholder="Ej.: inteligencia artificial en educación" autocomplete="off" enterkeyhint="search">
                    </div>
                    <button id="search-button" type="submit" class="btn btn-primary min-h-12 px-6">
                        Buscar artículos
                    </button>
                </div>
                <fieldset class="mt-4">
                    <legend class="sr-only">Qué artículos mostrar</legend>
                    <div class="grid gap-2 sm:inline-grid sm:grid-cols-2">
                        <label class="access-option">
                            <input type="radio" name="access" value="open" class="sr-only" checked>
                            <x-icon name="circle-check" class="mt-0.5 size-5 shrink-0" />
                            <span><strong class="block">Solo descargables</strong><span class="text-xs opacity-75">Acceso abierto: se descargan y resumen solos.</span></span>
                        </label>
                        <label class="access-option">
                            <input type="radio" name="access" value="all" class="sr-only">
                            <x-icon name="library" class="mt-0.5 size-5 shrink-0" />
                            <span><strong class="block">Todos los artículos</strong><span class="text-xs opacity-75">Incluye de pago: algunos requieren descarga manual.</span></span>
                        </label>
                    </div>
                </fieldset>
                <details class="filters mt-3" data-filters>
                    <summary class="inline-flex items-center gap-2 rounded-lg px-1 py-1 text-sm font-semibold text-white/85 hover:text-white">
                        <x-icon name="sliders-horizontal" /> Más filtros <span class="chip-accent hidden" data-filter-count></span>
                    </summary>
                    <div class="mt-3 grid gap-3 rounded-xl border border-white/15 bg-white/6 p-4 sm:grid-cols-[repeat(3,minmax(0,1fr))_auto] sm:items-end">
                        <label class="text-sm text-white/80">
                            <span class="mb-1.5 block font-semibold text-white">Desde el año</span>
                            <input type="number" name="desde" class="input py-2.5" min="1900" max="2100" inputmode="numeric" placeholder="Ej.: 2019">
                        </label>
                        <label class="text-sm text-white/80">
                            <span class="mb-1.5 block font-semibold text-white">Hasta el año</span>
                            <input type="number" name="hasta" class="input py-2.5" min="1900" max="2100" inputmode="numeric" placeholder="Ej.: {{ now()->year }}">
                        </label>
                        <label class="text-sm text-white/80">
                            <span class="mb-1.5 block font-semibold text-white">Ordenar por</span>
                            <select name="orden" class="input py-2.5">
                                <option value="relevance">Relevancia</option>
                                <option value="recent">Más recientes</option>
                                <option value="cited">Más citados</option>
                            </select>
                        </label>
                        <button type="button" class="btn btn-ghost-dark" data-clear-filters>Limpiar</button>
                        <label class="flex cursor-pointer items-start gap-3 text-sm text-white/80 sm:col-span-4">
                            <input type="checkbox" name="traducir" value="1" class="mt-0.5 size-4.5 shrink-0 accent-sky">
                            <span><strong class="text-white"><x-icon name="languages" class="mr-1 size-4 align-[-3px]" />Traducir mi búsqueda al inglés</strong> · la mayoría de los artículos científicos están en inglés, así encontrarás muchos más.</span>
                        </label>
                    </div>
                </details>
                <div class="mt-3 flex flex-wrap items-center gap-2" aria-label="Temas sugeridos">
                    <span class="text-sm text-white/60">Prueba con:</span>
                    @foreach ($topics as $query => $label)
                        <button type="button" class="btn btn-sm btn-ghost-dark rounded-full" data-topic="{{ $query }}">{{ $label }}</button>
                    @endforeach
                </div>
            </form>

            <ol class="mt-10 grid gap-3 text-sm sm:grid-cols-3" aria-label="Cómo funciona">
                @foreach ([
                    ['search', 'Busca', 'Semantic Scholar y OpenAlex, sin registrarte.'],
                    ['sparkles', 'Resume', 'Texto completo del PDF o, si está cerrado, el abstract.'],
                    ['message-square-text', 'Profundiza', 'Descarga, conversa con el artículo y compáralo.'],
                ] as $i => [$icon, $title, $text])
                    <li class="stat flex items-start gap-3">
                        <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-sky/15 text-sky"><x-icon :name="$icon" /></span>
                        <span><strong class="block text-white">{{ $i + 1 }}. {{ $title }}</strong><span class="text-white/65">{{ $text }}</span></span>
                    </li>
                @endforeach
            </ol>
        </x-page-hero>
    </x-slot:hero>

    <section aria-labelledby="results-title">
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 id="results-title" class="section-title">Resultados</h2>
                <p id="result-count" class="mt-1 text-sm text-ink-soft" role="status" aria-live="polite">Realiza una búsqueda para comenzar.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto" data-filter-group hidden>
                <div class="segmented" role="group" aria-label="Filtrar resultados">
                    <button type="button" data-filter="all" aria-pressed="true">Todos</button>
                    <button type="button" data-filter="pdf" aria-pressed="false">Descarga automática</button>
                    <button type="button" data-filter="abstract" aria-pressed="false">Con abstract</button>
                </div>
                <details class="menu">
                    <summary class="btn btn-secondary btn-sm"><x-icon name="download" /> Exportar</summary>
                    <div class="menu-panel" role="menu">
                        <p class="px-3 pt-1 pb-2 text-xs text-ink-soft">Resultados visibles, para Zotero, Mendeley o EndNote.</p>
                        <button type="button" role="menuitem" data-export="bibtex"><x-icon name="file-text" /> BibTeX (.bib)</button>
                        <button type="button" role="menuitem" data-export="ris"><x-icon name="file-text" /> RIS (.ris)</button>
                    </div>
                </details>
            </div>
        </div>
        <div id="results" class="grid gap-4" aria-busy="false">
            <div class="card flex flex-col items-center gap-3 py-12 text-center">
                <span class="grid size-12 place-items-center rounded-2xl bg-primary-soft text-primary"><x-icon name="book-open" class="size-6" /></span>
                <p class="font-semibold">Tus resultados aparecerán aquí.</p>
                <p class="max-w-md text-sm text-ink-soft">Escribe un tema arriba. Consejo: las palabras clave en inglés suelen dar más resultados.</p>
            </div>
        </div>
    </section>

    {{-- Plantilla de tarjeta: el JS solo asigna textContent (nunca HTML de fuentes externas). --}}
    <template id="paper-card-template">
        <article class="card">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1.5 text-sm text-ink-soft">
                <span class="chip-neutral tabular-nums" data-slot="index"></span>
                <span data-slot="year"></span>
                <span aria-hidden="true">·</span>
                <span class="max-w-[14rem] truncate sm:max-w-xs" data-slot="venue"></span>
                <span aria-hidden="true">·</span>
                <span data-slot="citations"></span>
                <span class="flex flex-wrap gap-1.5 sm:ml-auto">
                    <span class="chip-success" data-slot="pdf-badge" hidden><x-icon name="circle-check" class="size-3.5" /> Descarga automática</span>
                    <span class="chip-accent" data-slot="manual-badge" title="La editorial puede restringir el PDF: si no se descarga solo, ábrelo en el sitio original y súbelo en «Subir PDF»." hidden><x-icon name="triangle-alert" class="size-3.5" /> Puede requerir descarga manual</span>
                    <span class="chip-neutral" data-slot="source" hidden></span>
                </span>
            </div>

            <h3 class="mt-3 text-lg leading-snug font-bold tracking-tight text-heading sm:text-xl">
                <a class="decoration-primary/40 underline-offset-4 hover:text-primary hover:underline" data-slot="title" target="_blank" rel="noopener noreferrer"></a>
            </h3>
            <p class="mt-1 text-sm text-ink-soft" data-slot="authors"></p>

            <div class="mt-4">
                <p class="line-clamp-abstract text-[0.95rem] leading-7 text-ink/90" data-slot="abstract"></p>
                <button type="button" class="mt-1 text-sm font-semibold text-primary hover:underline" data-action="toggle-abstract" hidden>Leer abstract completo</button>
            </div>

            <div class="mt-5 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap [&>:last-child:nth-child(even)]:col-span-2">
                <button type="button" class="btn btn-primary col-span-2" data-action="full"></button>
                <button type="button" class="btn btn-secondary" data-action="pdf"><x-icon name="download" /> Descargar PDF</button>
                <button type="button" class="btn btn-ghost" data-action="abstract"><x-icon name="sparkles" /> Resumen rápido</button>
                <button type="button" class="btn btn-secondary" data-action="cite"><x-icon name="quote" /> Citar</button>
                <a class="btn btn-secondary" data-slot="link" target="_blank" rel="noopener noreferrer">
                    <x-icon name="external-link" /> Ver original
                </a>
            </div>
            <div class="mt-3" data-slot="pdf-status" aria-live="polite" hidden></div>

            <div class="panel-ai mt-4" data-slot="abstract-summary" aria-live="polite" hidden></div>
            <div class="panel mt-4" data-slot="full-summary" aria-live="polite" hidden></div>
        </article>
    </template>

    <template id="abstract-summary-template">
        <div class="mb-2 flex items-center gap-2 text-sm font-semibold text-primary-strong">
            <x-icon name="sparkles" /> Resumen rápido del abstract
        </div>
        <div class="summary-text" data-slot="text"></div>
    </template>

    <template id="full-summary-template">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <strong class="flex items-center gap-2 text-heading"><x-icon name="file-text" class="text-primary" /> <span data-slot="heading">Resumen del artículo</span></strong>
            <span class="chip-neutral" data-slot="source"></span>
        </div>
        <p class="alert alert-warn mb-3" data-slot="notice" hidden></p>
        <p class="alert alert-warn mb-3" data-slot="warning" hidden></p>
        <div class="summary-text" data-slot="text"></div>
        <div class="mt-5 border-t border-line pt-4" data-slot="actions">
            <p class="mb-2 text-xs font-semibold tracking-wide text-ink-soft uppercase">Descargar resumen</p>
            <div class="grid grid-cols-3 gap-2 sm:flex sm:flex-wrap">
                <a class="btn btn-secondary btn-sm" data-download="txt" download><x-icon name="download" /> TXT</a>
                <a class="btn btn-secondary btn-sm" data-download="pdf" download><x-icon name="download" /> PDF</a>
                <a class="btn btn-secondary btn-sm" data-download="word" download><x-icon name="download" /> Word</a>
            </div>
            <div class="mt-3 grid gap-2 sm:flex sm:flex-wrap">
                <a class="btn btn-primary" data-slot="chat"><x-icon name="message-square-text" /> Conversar con el artículo</a>
                <x-pro-lock feature="Comparar artículos">Comparar</x-pro-lock>
            </div>
        </div>
    </template>

    <template id="retrieval-error-template">
        <div class="alert alert-error" role="alert">
            <strong class="block" data-slot="message"></strong>
            <span class="mt-1 block">Puedes descargar el PDF desde el sitio de la editorial (si tienes acceso) y subirlo aquí para resumirlo.</span>
        </div>
        <div class="mt-3 grid gap-2 sm:flex">
            <a class="btn btn-secondary" data-slot="original" target="_blank" rel="noopener noreferrer"><x-icon name="external-link" /> Abrir el artículo original</a>
            <a class="btn btn-primary" href="{{ route('upload') }}"><x-icon name="file-up" /> Subir el PDF</a>
        </div>
    </template>

    <template id="skeleton-template">
        <div class="card" aria-hidden="true">
            <div class="skeleton-line w-1/3"></div>
            <div class="skeleton-line h-5 w-3/4"></div>
            <div class="skeleton-line"></div>
            <div class="skeleton-line w-5/6"></div>
        </div>
    </template>

    <dialog id="cite-dialog" class="modal modal-wide" aria-labelledby="cite-title">
        <div class="p-5 sm:p-6">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 id="cite-title" class="text-lg font-bold">Citar este artículo</h2>
                    <p class="mt-0.5 line-clamp-2 text-sm text-ink-soft" data-slot="cite-paper"></p>
                </div>
                <button type="button" class="btn btn-ghost btn-sm -mr-2 px-2" data-close aria-label="Cerrar"><x-icon name="x" class="size-5" /></button>
            </div>
            <div class="segmented mt-4 flex w-full overflow-x-auto" role="tablist" aria-label="Estilo de cita">
                @foreach (['apa' => 'APA', 'mla' => 'MLA', 'ieee' => 'IEEE', 'vancouver' => 'Vancouver', 'bibtex' => 'BibTeX', 'ris' => 'RIS'] as $style => $label)
                    <button type="button" role="tab" data-style="{{ $style }}" aria-selected="false" aria-pressed="false">{{ $label }}</button>
                @endforeach
            </div>
            <div class="citation-box mt-4" data-slot="cite-output" tabindex="0" aria-live="polite"></div>
            <p class="mt-2 text-xs text-ink-soft">Generada con los metadatos de la fuente: revisa mayúsculas, volumen y páginas antes de entregarla.</p>
            <div class="mt-5 grid gap-2 sm:flex sm:justify-end">
                <button type="button" class="btn btn-secondary" data-download-cite><x-icon name="download" /> <span>Descargar</span></button>
                <button type="button" class="btn btn-primary" data-copy><x-icon name="copy" /> Copiar cita</button>
            </div>
        </div>
    </dialog>

    <div hidden
         data-routes
         data-search="{{ route('api.search') }}"
         data-abstract="{{ route('api.abstract-summary') }}"
         data-full="{{ route('api.articles.summary') }}"
         data-pdf="{{ route('api.articles.pdf') }}"
         data-download="{{ route('summaries.download', ['__ID__', '__FMT__']) }}"
         data-chat="{{ route('articles.chat', '__ID__') }}"></div>
</x-layouts.app>
