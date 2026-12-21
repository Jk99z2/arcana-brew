<x-filament-widgets::widget>
    <div wire:poll.60s>
        <x-filament::section :heading="$heading" :description="$description">
            @include('filament.reports.table', ['table' => $emptyWhen ? array_merge($table, ['rows' => []]) : $table, 'empty' => $empty])
        </x-filament::section>
    </div>
</x-filament-widgets::widget>
