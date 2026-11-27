@props(['paperId', 'chat' => true, 'compact' => false])
<div {{ $attributes->merge(['class' => 'flex flex-wrap gap-2.5']) }}>
    @foreach (['txt' => 'TXT', 'pdf' => 'PDF', 'word' => 'Word'] as $format => $label)
        <a class="btn btn-secondary" href="{{ route('summaries.download', [$paperId, $format]) }}" download>
            <x-icon name="download" /> {{ $compact ? $label : "Descargar {$label}" }}
        </a>
    @endforeach
    @if ($chat)
        <a class="btn btn-primary" href="{{ route('articles.chat', $paperId) }}">
            <x-icon name="message-square-text" /> Chatbot IA
        </a>
    @endif
    {{ $slot }}
</div>
