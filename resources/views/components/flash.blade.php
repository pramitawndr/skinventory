@php
    $styles = [
        'success' => ['border-ok/15 bg-ok-bg text-ok', 'circle-check'],
        'error' => ['border-bad/15 bg-bad-bg text-bad', 'circle-x'],
        'warning' => ['border-warn/15 bg-warn-bg text-warn', 'triangle-alert'],
    ];
@endphp
@foreach ($styles as $key => [$cls, $ic])
    @if (session($key))
        <div class="mb-5 flex items-start gap-3 rounded-xl border px-4 py-3 text-sm font-medium {{ $cls }}" role="alert">
            <x-icon :name="$ic" class="mt-0.5 size-4 shrink-0" /> <span>{{ session($key) }}</span>
        </div>
    @endif
@endforeach
@if ($errors->any() && ! $errors->has('email'))
    <div class="mb-5 flex items-start gap-3 rounded-xl border border-bad/15 bg-bad-bg px-4 py-3 text-sm font-medium text-bad" role="alert">
        <x-icon name="circle-x" class="mt-0.5 size-4 shrink-0" /> <span>Periksa kembali isian formulir di bawah.</span>
    </div>
@endif
