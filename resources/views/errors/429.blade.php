{{-- Too many tries (sign-up or login at /tarjeta) --}}
@php
    $settings = app(\App\Support\CafeSettings::class);
    $cafe = rescue(fn () => $settings->all(), fn () => $settings->resolve($settings->defaults(), []), report: false);
@endphp
@extends('layouts.app')

@section('title', 'Demasiados intentos · '.$cafe['name'])
@section('robots', 'noindex')

@section('content')
@include('partials.site-header')

<main class="page page--error">
    <div class="container">
        <h1>Demasiados intentos</h1>
        <p>Espera unos minutos y vuelve a intentarlo.</p>
        <p><a href="{{ url('/') }}" class="btn">Ir al menú</a></p>
    </div>
</main>

@include('partials.site-footer')
@endsection
