<x-layouts.app title="Chatbot IA" page="chat" :back="route('library')"
    description="Profundiza por secciones en un artículo científico con el chatbot académico de Códice IA.">

    @if (! $summary)
        <section class="card flex flex-col items-center py-12 text-center">
            <span class="grid size-12 place-items-center rounded-2xl bg-primary-soft text-primary"><x-icon name="file-question" class="size-6" /></span>
            <h1 class="mt-4 text-xl font-bold">No se encontró el resumen.</h1>
            <p class="mt-2 text-ink-soft">Regresa a la biblioteca y abre un artículo guardado.</p>
            <a href="{{ route('library') }}" class="btn btn-primary mt-6">Ir a la biblioteca</a>
        </section>
    @else
        <div class="mb-5">
            <span class="eyebrow"><x-icon name="message-square-text" /> Chatbot académico <span class="badge-pro">IA PRO</span></span>
            <h1 class="mt-2 text-xl leading-snug font-bold tracking-tight text-midnight sm:text-2xl">{{ $summary->displayTitle() }}</h1>
        </div>

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="card" aria-label="Conversación">
                <div id="chat-messages" class="chat-messages" role="log" aria-live="polite" aria-label="Conversación">
                    <div class="chat-message is-bot">
                        <strong class="mb-1 block text-primary-strong">Códice IA</strong>
                        <p>Elige una pregunta y analizaré el artículo usando su texto guardado. Si una sección no aparece, te lo diré en lugar de inventarla.</p>
                    </div>
                </div>

                <p class="mt-4 mb-2 text-xs font-semibold tracking-wide text-ink-soft uppercase">Preguntas sugeridas</p>
                <div class="grid gap-2 sm:grid-cols-2" aria-label="Preguntas sugeridas">
                    @foreach ($prompts as $type => $prompt)
                        <button type="button" class="prompt-chip" data-chat-type="{{ $type }}" data-chat-prompt="{{ $prompt }}">
                            {{ $prompt }}
                        </button>
                    @endforeach
                </div>
            </section>

            <aside class="card lg:sticky lg:top-24">
                <h2 class="font-bold text-midnight">Sobre este artículo</h2>
                <p @class(['mt-3 flex gap-2 font-medium', 'alert alert-success' => $hasText, 'alert alert-warn' => ! $hasText])>
                    <x-icon :name="$hasText ? 'circle-check' : 'triangle-alert'" class="mt-0.5" />
                    {{ $hasText ? 'Texto completo disponible para respuestas detalladas.' : 'No hay texto completo guardado; se usará el resumen.' }}
                </p>

                <details class="group mt-3">
                    <summary class="text-sm font-semibold text-primary hover:underline">Ver resumen</summary>
                    <div class="summary-text panel-muted mt-3 max-h-80 overflow-y-auto text-sm">{{ $summary->summary }}</div>
                </details>

                <p class="mt-5 mb-2 text-xs font-semibold tracking-wide text-ink-soft uppercase">Descargar resumen</p>
                <x-download-actions :paper-id="$paperId" :chat="false" compact />
            </aside>
        </div>

        <div hidden data-routes data-chat-api="{{ route('api.articles.chat', $paperId) }}"></div>
    @endif
</x-layouts.app>
