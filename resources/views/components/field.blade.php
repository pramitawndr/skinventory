@props(['label', 'name', 'hint' => null])
<div {{ $attributes }}>
    <label class="label" for="{{ $name }}">{{ $label }}</label>
    {{ $slot }}
    @error($name)<p class="mt-1.5 text-xs font-medium text-bad">{{ $message }}</p>@enderror
    @if ($hint && ! $errors->has($name))<p class="mt-1.5 text-xs text-slate">{{ $hint }}</p>@endif
</div>
