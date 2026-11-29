@props(['eyebrow' => null, 'title', 'desc' => null])
<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div class="max-w-2xl">
        @if ($eyebrow)<span class="eyebrow">{{ $eyebrow }}</span>@endif
        <h1 class="mt-2 font-display text-3xl font-extrabold tracking-tight text-navy sm:text-4xl">{{ $title }}</h1>
        @if ($desc)<p class="mt-2 text-sm leading-relaxed text-slate">{{ $desc }}</p>@endif
    </div>
    @if (! $slot->isEmpty())<div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</div>
