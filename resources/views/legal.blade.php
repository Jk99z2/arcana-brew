{{-- Aviso de privacidad / Términos y condiciones (text edited in the admin: Sitio → Legal) --}}
@extends('layouts.app')

@section('title', $title.' · '.$cafe['name'])
@section('description', $title.' de '.$cafe['name'].', responsable: '.$cafe['legal_name'].'.')

@section('content')
@include('partials.site-header')

<main class="page">
    <div class="container">
        <h1>{{ $title }}</h1>
        {{ $content }}
    </div>
</main>

@include('partials.site-footer')
@endsection
