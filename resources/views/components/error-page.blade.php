@props(['code', 'title', 'message', 'icon' => 'circle-alert'])
<x-layouts.app :title="$title" page="error">
    <section class="card mx-auto mt-8 max-w-xl text-center">
        <x-icon :name="$icon" class="mx-auto size-12 text-violet" />
        <p class="eyebrow mt-4 text-violet">Error {{ $code }}</p>
        <h1 class="mt-2 text-2xl font-extrabold">{{ $title }}</h1>
        <p class="mt-3 text-ink-soft">{{ $message }}</p>
        <div class="mt-6 flex justify-center gap-3">
            <a href="{{ url('/') }}" class="btn btn-primary">Ir al buscador</a>
            <a href="{{ url('/biblioteca') }}" class="btn btn-secondary">Biblioteca</a>
        </div>
    </section>
</x-layouts.app>
