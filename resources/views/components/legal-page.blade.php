@props(['title', 'lead', 'updated' => '27 de noviembre de 2026'])
<x-layouts.app :title="$title" :description="$lead" page="legal">
    <x-slot:hero>
        <x-page-hero eyebrow="Información" :title="$title" :lead="$lead" compact />
    </x-slot:hero>

    <div class="grid gap-6 lg:grid-cols-[14rem_minmax(0,1fr)]">
        <nav class="card h-fit p-2 sm:p-2 lg:sticky lg:top-24" aria-label="Páginas de información">
            @foreach ([['about', 'info', 'Acerca de'], ['privacy', 'shield-check', 'Privacidad'], ['terms', 'scale', 'Términos de uso']] as [$route, $icon, $label])
                <a href="{{ route($route) }}" @class([
                    'flex items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-semibold transition',
                    'bg-primary-soft text-primary-strong' => request()->routeIs($route),
                    'text-ink-soft hover:bg-paper hover:text-ink' => ! request()->routeIs($route),
                ]) @if (request()->routeIs($route)) aria-current="page" @endif>
                    <x-icon :name="$icon" /> {{ $label }}
                </a>
            @endforeach
        </nav>
        <article class="card legal-content">
            {{ $slot }}
            <p class="mt-8 border-t border-line pt-4 text-sm text-ink-soft">Última actualización: {{ $updated }}.</p>
        </article>
    </div>
</x-layouts.app>
