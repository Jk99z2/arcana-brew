<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\ArcanaServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,

    // Browser tests only (app-dusk container). Never elsewhere: it registers /_dusk/login/{id}.
    ...(env('APP_ENV') === 'dusk' ? [Laravel\Dusk\DuskServiceProvider::class] : []),
];
