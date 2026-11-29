@props(['tx'])
@php
    $map = [
        'awal' => ['blue', 'layers'], 'masuk' => ['green', 'arrow-down-left'], 'keluar' => ['blue', 'arrow-up-right'],
        'penyesuaian_naik' => ['amber', 'sliders-horizontal'], 'penyesuaian_turun' => ['amber', 'sliders-horizontal'],
    ];
    [$tone, $icon] = $map[$tx->type] ?? ['gray', 'circle-dot'];
@endphp
<x-badge :tone="$tone" :icon="$icon">{{ $tx->label() }}</x-badge>
