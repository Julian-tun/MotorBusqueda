@props(['eyebrow', 'title', 'lead' => null, 'compact' => false])
<section {{ $attributes->merge(['class' => 'page-band']) }}>
    <div @class(['shell', 'py-8 sm:py-10' => $compact, 'py-10 sm:py-16' => ! $compact])>
        <div @class(['grid items-end gap-6', 'lg:grid-cols-[minmax(0,1fr)_auto]' => isset($aside)])>
            <div class="min-w-0">
                <span class="eyebrow">{{ $eyebrow }}</span>
                <h1 class="page-title">{{ $title }}</h1>
                @if ($lead)
                    <p class="page-lead">{{ $lead }}</p>
                @endif
            </div>
            @isset($aside)
                <div class="flex flex-wrap gap-3">{{ $aside }}</div>
            @endisset
        </div>
        {{ $slot }}
    </div>
</section>
