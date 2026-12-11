@props(['current' => 1, 'total' => 4])

<div class="step-dots" aria-label="Langkah {{ $current }} dari {{ $total }}">
    @for ($step = 1; $step <= $total; $step++)
        <span class="step-dot {{ $step < $current ? 'is-done' : '' }} {{ $step === $current ? 'is-active' : '' }}"></span>
    @endfor
</div>
