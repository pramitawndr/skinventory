@props(['tone' => 'gray', 'dot' => false, 'icon' => null])
@php
    $tones = [
        'green' => 'bg-ok-bg text-ok', 'amber' => 'bg-warn-bg text-warn', 'red' => 'bg-bad-bg text-bad',
        'blue' => 'bg-tint-3 text-navy-2', 'navy' => 'bg-navy text-white', 'gray' => 'bg-tint-2 text-slate', 'teal' => 'bg-teal/10 text-teal',
    ];
@endphp
<span {{ $attributes->class(['inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 text-[10.5px] font-bold uppercase tracking-wide', $tones[$tone] ?? $tones['gray']]) }}>
    @if ($dot)<span class="size-1.5 rounded-full bg-current"></span>@endif
    @if ($icon)<x-icon :name="$icon" class="size-3" />@endif
    {{ $slot }}
</span>
