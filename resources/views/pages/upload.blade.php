<x-layouts.app title="Subir PDF" page="upload" :back="route('home')"
    description="Genera un resumen académico con IA a partir de un PDF científico.">
    <x-slot:hero>
        <x-page-hero compact
            eyebrow="Subir PDF"
            title="Resume cualquier artículo desde tu PDF"
            lead="Úsalo cuando la editorial no permita descargar el texto completo desde el buscador."
        />
    </x-slot:hero>

    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="card">
            <form id="upload-form" enctype="multipart/form-data" novalidate>
                <label for="pdf-file" class="dropzone" data-dropzone>
                    <span class="grid size-14 place-items-center rounded-2xl bg-primary-soft text-primary"><x-icon name="file-up" class="size-7" /></span>
                    <span class="text-base font-bold sm:hidden">Toca para elegir tu PDF</span>
                    <span class="hidden text-lg font-bold sm:inline">Arrastra tu PDF aquí o haz clic para elegirlo</span>
                    <span class="text-sm text-ink-soft">Solo archivos PDF con texto seleccionable · máximo {{ $maxMb }} MB</span>
                    <span class="chip mt-1 max-w-full truncate" data-slot="file-name" hidden></span>
                    <input id="pdf-file" name="pdfFile" type="file" accept="application/pdf,.pdf" class="sr-only" required
                           data-max-bytes="{{ $maxMb * 1024 * 1024 }}">
                </label>

                <div class="mt-5 grid gap-3 sm:flex sm:items-center">
                    <button id="upload-button" type="submit" class="btn btn-primary" disabled>
                        <x-icon name="sparkles" /> Generar resumen
                    </button>
                    <p class="text-sm text-ink-soft">Puede tardar hasta un par de minutos en artículos largos.</p>
                </div>

                <div class="mt-5" data-slot="progress" hidden>
                    <div class="mb-2 flex justify-between text-sm font-semibold text-ink-soft">
                        <span data-slot="progress-label" role="status" aria-live="polite">Subiendo…</span>
                        <span data-slot="progress-value" class="tabular-nums">0%</span>
                    </div>
                    <div class="progress" role="progressbar" aria-label="Progreso de subida" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                        <span class="w-0"></span>
                    </div>
                </div>
            </form>

            <div id="upload-result" class="panel mt-6" aria-live="polite" hidden></div>
        </section>

        <aside class="card">
            <h2 class="font-bold text-midnight">Para un mejor resultado</h2>
            <ul class="mt-3 grid gap-3 text-sm text-ink-soft">
                @foreach ([
                    ['circle-check', 'El PDF debe tener texto seleccionable (no una imagen escaneada).'],
                    ['circle-check', 'Funciona mejor con artículos que tienen secciones: introducción, método, resultados y conclusiones.'],
                    ['shield-check', 'El archivo solo se usa para generar el resumen y su texto se guarda para el chatbot.'],
                ] as [$icon, $tip])
                    <li class="flex gap-2.5"><x-icon :name="$icon" class="mt-0.5 text-success" /> <span>{{ $tip }}</span></li>
                @endforeach
            </ul>
        </aside>
    </div>

    <template id="full-summary-template">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <strong class="min-w-0 text-midnight">Resumen: <span data-slot="title"></span></strong>
            <span class="chip-neutral" data-slot="source"></span>
        </div>
        <p class="alert alert-warn mb-3" data-slot="warning" hidden></p>
        <div class="summary-text" data-slot="text"></div>
        <div class="mt-5 border-t border-line pt-4" data-slot="actions">
            <p class="mb-2 text-xs font-semibold tracking-wide text-ink-soft uppercase">Descargar resumen</p>
            <div class="grid grid-cols-3 gap-2 sm:flex sm:flex-wrap">
                <a class="btn btn-secondary btn-sm" data-download="txt" download><x-icon name="download" /> TXT</a>
                <a class="btn btn-secondary btn-sm" data-download="pdf" download><x-icon name="download" /> PDF</a>
                <a class="btn btn-secondary btn-sm" data-download="word" download><x-icon name="download" /> Word</a>
            </div>
            <a class="btn btn-primary mt-3 w-full sm:w-auto" data-slot="chat"><x-icon name="message-square-text" /> Conversar con el artículo</a>
        </div>
    </template>

    <div hidden data-routes
         data-upload="{{ route('api.pdf-summary') }}"
         data-download="{{ route('summaries.download', ['__ID__', '__FMT__']) }}"
         data-chat="{{ route('articles.chat', '__ID__') }}"></div>
</x-layouts.app>
