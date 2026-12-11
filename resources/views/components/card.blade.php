@props(['selected' => false, 'selectable' => true])

@php
    $classes = 'card';
    if ($selectable) $classes .= ' card-selectable';
    if ($selected) $classes .= ' card-selected';
@endphp

<div {{ $attributes->merge(['class' => $classes]) }} @if($selectable) role="button" tabindex="0" @endif>
    @if($selected)
        <span class="card-check" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M5 12.5l4.2 4.2L19 7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </span>
    @endif
    {{ $slot }}
</div>
