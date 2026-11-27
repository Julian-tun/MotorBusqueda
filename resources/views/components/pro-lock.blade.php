@props(['feature'])
{{-- F19: funciones "PRO" que muestran el aviso de la versión Premium. --}}
<button type="button" {{ $attributes->merge(['class' => 'btn btn-ghost pro-lock']) }} data-pro-feature="{{ $feature }}">
    {{ $slot }}
</button>
