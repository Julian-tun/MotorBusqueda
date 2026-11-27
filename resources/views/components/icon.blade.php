@props(['name'])
<i data-lucide="{{ $name }}" {{ $attributes->merge(['class' => 'inline-block size-4 shrink-0']) }} aria-hidden="true"></i>
