<x-layouts.app title="Chatbot IA" page="chat" :back="route('library')"
    description="Profundiza por secciones en un artículo científico con el chatbot académico de Códice IA.">

    @if (! $summary)
        <section class="card mt-6 text-center">
            <x-icon name="file-question" class="mx-auto size-10 text-ink-soft" />
            <h1 class="mt-3 text-2xl font-extrabold">No se encontró el resumen.</h1>
            <p class="mt-2 text-ink-soft">Regresa a la biblioteca y abre un artículo guardado.</p>
            <a href="{{ route('library') }}" class="btn btn-primary mt-5">Ir a la biblioteca</a>
        </section>
    @else
        <h1 class="sr-only">Chatbot académico: {{ $summary->displayTitle() }}</h1>
        <section class="mt-4 grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,0.75fr)_minmax(0,1.25fr)]">
            <aside class="card">
                <span class="eyebrow text-violet">Artículo activo</span>
                <h2 class="mt-2 text-xl font-extrabold tracking-tight">{{ $summary->displayTitle() }}</h2>
                <p class="mt-1 mb-4 font-mono text-xs break-all text-ink-soft">ID: {{ $paperId }}</p>
                <p class="panel-muted leading-7 text-[#2f3b4d]">{{ \Illuminate\Support\Str::limit($summary->summary, 240) }}</p>

                <p @class(['mt-4 flex gap-2 font-semibold', 'alert alert-success' => $hasText, 'alert alert-warn' => ! $hasText])>
                    <x-icon :name="$hasText ? 'circle-check' : 'triangle-alert'" class="mt-0.5" />
                    {{ $hasText ? 'Texto completo disponible para respuestas detalladas.' : 'No hay texto completo guardado; se usará el resumen.' }}
                </p>

                <x-download-actions :paper-id="$paperId" :chat="false" compact class="mt-5" />
            </aside>

            <section class="card">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <span class="eyebrow text-violet">Chatbot académico</span>
                        <h2 class="mt-1.5 text-2xl font-extrabold">Profundiza por secciones</h2>
                    </div>
                    <span class="badge-pro">IA PRO</span>
                </div>

                <div id="chat-messages" class="chat-messages" role="log" aria-live="polite" aria-label="Conversación">
                    <div class="chat-message is-bot">
                        <strong class="mb-1 block">Códice IA</strong>
                        <p>Elige una frase y analizaré el artículo usando el texto legible guardado. No inventaré datos si la sección no aparece.</p>
                    </div>
                </div>

                <div class="mt-4 grid gap-2.5 sm:grid-cols-2" aria-label="Preguntas sugeridas">
                    @foreach ($prompts as $type => $prompt)
                        <button type="button" class="btn justify-start rounded-2xl border border-[#cfe4f8] bg-gradient-to-br from-[#f8fbff] to-[#eef7ff] text-left text-[#102033] hover:border-primary"
                                data-chat-type="{{ $type }}" data-chat-prompt="{{ $prompt }}">
                            {{ $prompt }}
                        </button>
                    @endforeach
                </div>
            </section>
        </section>

        <div hidden data-routes data-chat-api="{{ route('api.articles.chat', $paperId) }}"></div>
    @endif
</x-layouts.app>
