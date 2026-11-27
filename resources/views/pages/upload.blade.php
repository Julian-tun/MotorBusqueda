<x-layouts.app title="Subir PDF" page="upload" :back="route('home')"
    description="Genera un resumen académico con IA a partir de un PDF científico.">
    <x-slot:hero>
        <x-page-hero
            eyebrow="Carga manual de documentos"
            title="Genera un resumen académico a partir de un PDF científico."
            lead="Utiliza esta opción cuando el artículo no tenga un PDF abierto disponible desde el buscador principal."
        />
    </x-slot:hero>

    <section class="card">
        <form id="upload-form" enctype="multipart/form-data" novalidate>
            <label for="pdf-file" class="dropzone" data-dropzone>
                <x-icon name="file-up" class="size-10 text-violet" />
                <span class="text-lg font-extrabold">Arrastra tu PDF aquí o haz clic para elegirlo</span>
                <span class="text-sm text-ink-soft">Solo archivos PDF con texto seleccionable · máximo {{ $maxMb }} MB</span>
                <span class="chip mt-1" data-slot="file-name" hidden></span>
                <input id="pdf-file" name="pdfFile" type="file" accept="application/pdf,.pdf" class="sr-only" required
                       data-max-bytes="{{ $maxMb * 1024 * 1024 }}">
            </label>

            <div class="mt-5 flex flex-wrap items-center gap-4">
                <button id="upload-button" type="submit" class="btn btn-primary" disabled>
                    <x-icon name="sparkles" /> Generar resumen
                </button>
                <p class="text-sm text-ink-soft">El proceso puede tardar hasta un par de minutos en artículos largos.</p>
            </div>

            <div class="mt-5" data-slot="progress" hidden>
                <div class="mb-2 flex justify-between text-sm font-semibold text-ink-soft">
                    <span data-slot="progress-label" role="status" aria-live="polite">Subiendo…</span>
                    <span data-slot="progress-value">0%</span>
                </div>
                <div class="progress" role="progressbar" aria-label="Progreso de subida" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                    <span class="w-0"></span>
                </div>
            </div>
        </form>

        <div id="upload-result" class="panel mt-6" aria-live="polite" hidden></div>
    </section>

    <template id="full-summary-template">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <strong>Resumen generado: <span data-slot="title"></span></strong>
            <span class="chip" data-slot="source"></span>
        </div>
        <p class="alert alert-warn mb-3 py-2" data-slot="warning" hidden></p>
        <div class="summary-text" data-slot="text"></div>
        <div class="mt-4 flex flex-wrap gap-2.5" data-slot="actions">
            <a class="btn btn-secondary" data-download="txt" download><x-icon name="download" /> Descargar TXT</a>
            <a class="btn btn-secondary" data-download="pdf" download><x-icon name="download" /> Descargar PDF</a>
            <a class="btn btn-secondary" data-download="word" download><x-icon name="download" /> Descargar Word</a>
            <a class="btn btn-primary" data-slot="chat"><x-icon name="message-square-text" /> Chatbot IA</a>
        </div>
    </template>

    <div hidden data-routes
         data-upload="{{ route('api.pdf-summary') }}"
         data-download="{{ route('summaries.download', ['__ID__', '__FMT__']) }}"
         data-chat="{{ route('articles.chat', '__ID__') }}"></div>
</x-layouts.app>
