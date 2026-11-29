@props(['status'])
@switch($status)
    @case('confirmed') <x-badge tone="green" icon="circle-check">Tercatat di Blockchain</x-badge> @break
    @case('simulated') <x-badge tone="amber" icon="triangle-alert">Simulasi</x-badge> @break
    @default <x-badge tone="gray" icon="clock">Belum on-chain</x-badge>
@endswitch
