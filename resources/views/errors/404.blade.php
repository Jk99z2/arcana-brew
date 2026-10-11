{{-- Branded "page not found". Rendered by the exception handler, so it loads the settings itself. --}}
@php
    $settings = app(\App\Support\CafeSettings::class);
    // If the database is down, still render with the defaults rather than failing
    $cafe = rescue(fn () => $settings->all(), fn () => $settings->resolve($settings->defaults(), []), report: false);
@endphp
@extends('layouts.app')

@section('title', 'Página no encontrada · '.$cafe['name'])
@section('robots', 'noindex')

@section('content')
@include('partials.site-header')

<main class="page page--error">
    <div class="container">
        <p class="error-code" aria-hidden="true">404</p>
        <h1>Página no encontrada</h1>
        <p>La página que buscas no existe o cambió de dirección.</p>
        <p><a href="{{ url('/') }}" class="btn">Ir al menú</a></p>
    </div>
</main>

@include('partials.site-footer')
@endsection
