@props(['label', 'value', 'icon' => 'box', 'tone' => 'blue', 'sub' => null])
@php $t = ['blue' => 'bg-tint-2 text-navy-2', 'green' => 'bg-ok-bg text-ok', 'amber' => 'bg-warn-bg text-warn', 'red' => 'bg-bad-bg text-bad']; @endphp
<div {{ $attributes->class('card p-5') }}>
    <div class="flex items-start justify-between gap-3">
        <p class="text-[11px] font-bold uppercase leading-tight tracking-wider text-slate">{{ $label }}</p>
        <span class="grid size-9 shrink-0 place-items-center rounded-xl {{ $t[$tone] ?? $t['blue'] }}"><x-icon :name="$icon" class="size-[18px]" /></span>
    </div>
    <p class="mt-2 font-display text-3xl font-extrabold tracking-tight {{ $tone === 'red' ? 'text-bad' : 'text-navy' }}">{{ $value }}</p>
    @if ($sub)<div class="mt-2 text-xs font-medium text-slate">{{ $sub }}</div>@endif
</div>
