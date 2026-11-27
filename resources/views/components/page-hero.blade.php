@props(['eyebrow', 'title', 'lead' => null])
<section {{ $attributes->merge(['class' => 'grid grid-cols-1 items-stretch gap-6 py-8 sm:py-12 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,0.65fr)]']) }}>
    <div>
        <span class="eyebrow">{{ $eyebrow }}</span>
        <h1 class="hero-title">{{ $title }}</h1>
        @if ($lead)
            <p class="hero-lead">{{ $lead }}</p>
        @endif
        {{ $slot }}
    </div>
    @isset($aside)
        <aside class="glass grid content-start gap-4 p-5 sm:p-6">
            {{ $aside }}
        </aside>
    @endisset
</section>
