@props(['code', 'title', 'message', 'icon' => 'circle-alert'])
<x-layouts.app :title="$title" page="error">
    <section class="card mx-auto max-w-xl py-12 text-center">
        <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-primary-soft text-primary"><x-icon :name="$icon" class="size-7" /></span>
        <p class="eyebrow mt-5">Error {{ $code }}</p>
        <h1 class="mt-2 text-2xl font-bold text-midnight">{{ $title }}</h1>
        <p class="mt-3 text-ink-soft">{{ $message }}</p>
        <div class="mt-6 grid gap-2 sm:flex sm:justify-center">
            <a href="{{ url('/') }}" class="btn btn-primary">Ir al buscador</a>
            <a href="{{ url('/biblioteca') }}" class="btn btn-secondary">Biblioteca</a>
        </div>
    </section>
</x-layouts.app>
