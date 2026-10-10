<x-filament-panels::page>
    @foreach ($releases as $release)
        <x-filament::section>
            <x-slot name="heading">
                Versión {{ $release['version'] }} · {{ $release['title'] }}
            </x-slot>
            <x-slot name="description">
                {{ \Illuminate\Support\Carbon::parse($release['date'])->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}
                @if ($loop->first)
                    · versión actual
                @endif
            </x-slot>

            <ul class="arcana-changelog">
                @foreach ($release['items'] as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        </x-filament::section>
    @endforeach

    <style>
        .arcana-changelog { list-style: disc; padding-left: 1.25rem; display: grid; gap: .35rem; }
    </style>
</x-filament-panels::page>
