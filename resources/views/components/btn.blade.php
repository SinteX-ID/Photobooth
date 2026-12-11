@props(['variant' => 'primary', 'type' => 'button'])

@php
    $variantClass = match ($variant) {
        'secondary' => 'btn-secondary',
        'ghost' => 'btn-ghost',
        default => 'btn-primary',
    };
@endphp

<button type="{{ $type }}" {{ $attributes->merge(['class' => 'btn ' . $variantClass]) }}>
    {{ $slot }}
</button>
