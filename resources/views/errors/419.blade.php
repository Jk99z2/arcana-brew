{{-- A form left open too long (expired session or CSRF token), e.g. on /tarjeta --}}
@php
    $settings = app(\App\Support\CafeSettings::class);
    $cafe = rescue(fn () => $settings->all(), fn () => $settings->resolve($settings->defaults(), []), report: false);
@endphp
@extends('layouts.app')

@section('title', 'La página caducó · '.$cafe['name'])
@section('robots', 'noindex')

@section('content')
@include('partials.site-header')

<main class="page page--error">
    <div class="container">
        <h1>La página caducó</h1>
        <p>Pasó mucho tiempo desde que la abriste. Vuelve a intentarlo.</p>
        <p><a href="{{ request()->is('tarjeta', 'tarjeta/*') ? route('card') : url('/') }}" class="btn">Volver</a></p>
    </div>
</main>

@include('partials.site-footer')
@endsection
