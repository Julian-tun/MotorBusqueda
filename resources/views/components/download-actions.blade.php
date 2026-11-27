@props(['paperId', 'chat' => true, 'compact' => false])
<div {{ $attributes->merge(['class' => 'flex flex-wrap gap-2']) }}>
    <div class="grid w-full grid-cols-3 gap-2 sm:flex sm:w-auto">
        @foreach (['txt' => 'TXT', 'pdf' => 'PDF', 'word' => 'Word'] as $format => $label)
            <a class="btn btn-secondary btn-sm" href="{{ route('summaries.download', [$paperId, $format]) }}" download
               aria-label="Descargar resumen en {{ $label }}">
                <x-icon name="download" /> {{ $compact ? $label : "Descargar {$label}" }}
            </a>
        @endforeach
    </div>
    @if ($chat)
        <a class="btn btn-primary btn-sm" href="{{ route('articles.chat', $paperId) }}">
            <x-icon name="message-square-text" /> Chatbot IA
        </a>
    @endif
    {{ $slot }}
</div>
