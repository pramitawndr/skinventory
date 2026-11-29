@props(['value' => null, 'head' => 8, 'tail' => 6, 'link' => true])
@if ($value)
    @php
        $short = strlen($value) > $head + $tail + 3 ? substr($value, 0, $head).'...'.substr($value, -$tail) : $value;
        $explorer = config('skinventory.network.explorer_url');
        $url = $link && $explorer && preg_match('/^0x[0-9a-f]{64}$/i', $value) ? rtrim($explorer, '/').'/tx/'.$value : null;
    @endphp
    <span class="inline-flex items-center gap-1.5 rounded-md bg-tint-2 px-2 py-1 font-mono text-[11px] text-navy-2" title="{{ $value }}">
        @if ($url)<a href="{{ $url }}" target="_blank" rel="noopener" class="hover:underline">{{ $short }}</a>@else<span>{{ $short }}</span>@endif
        <button type="button" data-copy="{{ $value }}" class="text-navy-2/60 hover:text-navy-2" aria-label="Salin"><x-icon name="copy" class="size-3" /></button>
    </span>
@else
    <span class="text-mute">—</span>
@endif
