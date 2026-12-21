<x-filament-widgets::widget>
    <x-filament::section :heading="$heading" :description="$description">
        @include('filament.reports.table', ['table' => $emptyWhen ? array_merge($table, ['rows' => []]) : $table, 'empty' => $empty])
    </x-filament::section>
</x-filament-widgets::widget>
