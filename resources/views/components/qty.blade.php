@props(['tx'])
<span class="font-mono text-sm font-semibold {{ $tx->isIncoming() ? 'text-ok' : 'text-bad' }}">{{ $tx->isIncoming() ? '+' : '−' }}{{ number_format($tx->quantity) }} <span class="text-[11px] font-medium text-slate">unit</span></span>
