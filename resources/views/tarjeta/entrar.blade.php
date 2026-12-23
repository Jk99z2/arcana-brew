{{-- /tarjeta without a session: create the tarjeta de lealtad or log in (phone + NIP) --}}
@extends('layouts.app')

@section('title', 'Tu tarjeta · '.$cafe['name'])
@section('description', 'Junta sellos con cada compra en '.$cafe['name'].' y gana un café gratis.')
@section('robots', 'noindex')

@section('content')
@include('partials.site-header')

@php
    $reg = $errors->getBag('registro');
    $ent = $errors->getBag('entrar');
    $needed = \App\Support\Loyalty::stampsNeeded();
@endphp

<main class="page card-page">
    <div class="container">
        <h1>Tu tarjeta</h1>
        <p class="card-lead">Junta {{ $needed }} sellos y tu siguiente café es gratis. Además, te regalamos un café en tu cumpleaños.</p>

        <div class="card-tabs" role="tablist">
            <button type="button" role="tab" data-tab="registro" aria-selected="{{ $tab === 'registro' ? 'true' : 'false' }}">Crear mi tarjeta</button>
            <button type="button" role="tab" data-tab="entrar" aria-selected="{{ $tab === 'entrar' ? 'true' : 'false' }}">Ya tengo tarjeta</button>
        </div>

        <form method="POST" action="{{ route('card.register') }}" class="card-form" data-panel="registro" @if ($tab !== 'registro') hidden @endif novalidate>
            @csrf
            <input type="hidden" name="form" value="registro">

            <label>Nombre
                <input type="text" name="name" value="{{ old('form') === 'registro' ? old('name') : '' }}" maxlength="120" autocomplete="name" required>
            </label>
            @if ($reg->has('name')) <p class="card-error">{{ $reg->first('name') }}</p> @endif

            <label>Celular (10 dígitos)
                <input type="tel" name="phone" value="{{ old('form') === 'registro' ? old('phone') : '' }}" inputmode="numeric" autocomplete="tel-national" placeholder="314 123 4567" required>
            </label>
            @if ($reg->has('phone')) <p class="card-error">{{ $reg->first('phone') }}</p> @endif

            <fieldset class="card-birthday">
                <legend>Tu cumpleaños</legend>
                <select name="birth_day" aria-label="Día" required>
                    <option value="">Día</option>
                    @for ($d = 1; $d <= 31; $d++)
                        <option value="{{ $d }}" @selected((int) old('birth_day') === $d)>{{ $d }}</option>
                    @endfor
                </select>
                <select name="birth_month" aria-label="Mes" required>
                    <option value="">Mes</option>
                    @foreach (\App\Models\Customer::MONTHS as $m => $month)
                        <option value="{{ $m }}" @selected((int) old('birth_month') === $m)>{{ ucfirst($month) }}</option>
                    @endforeach
                </select>
            </fieldset>
            <p class="card-hint">Solo el día y el mes. Después ya no se puede cambiar desde aquí.</p>
            @foreach (['birth_day', 'birth_month'] as $f)
                @if ($reg->has($f)) <p class="card-error">{{ $reg->first($f) }}</p> @endif
            @endforeach

            <label>Crea un NIP de 6 números
                <input type="password" name="pin" inputmode="numeric" maxlength="6" autocomplete="new-password" required>
            </label>
            <label>Escríbelo otra vez
                <input type="password" name="pin_confirmation" inputmode="numeric" maxlength="6" autocomplete="new-password" required>
            </label>
            <p class="card-hint">Con tu celular y este NIP entras a tu tarjeta desde cualquier teléfono.</p>
            @if ($reg->has('pin')) <p class="card-error">{{ $reg->first('pin') }}</p> @endif

            <label class="card-check">
                <input type="checkbox" name="privacy" value="1" @checked(old('privacy')) required>
                <span>Leí el <a href="{{ route('privacy') }}" target="_blank">Aviso de privacidad</a> y acepto que guarden mis datos para mi tarjeta.</span>
            </label>
            @if ($reg->has('privacy')) <p class="card-error">{{ $reg->first('privacy') }}</p> @endif

            <button type="submit" class="btn">Crear mi tarjeta</button>
        </form>

        <form method="POST" action="{{ route('card.login') }}" class="card-form" data-panel="entrar" @if ($tab !== 'entrar') hidden @endif novalidate>
            @csrf
            <input type="hidden" name="form" value="entrar">

            <label>Celular
                <input type="tel" name="phone" value="{{ old('form') === 'entrar' ? old('phone') : '' }}" inputmode="numeric" autocomplete="tel-national" placeholder="314 123 4567" required>
            </label>
            @if ($ent->has('phone')) <p class="card-error">{{ $ent->first('phone') }}</p> @endif

            <label>NIP
                <input type="password" name="pin" inputmode="numeric" maxlength="6" autocomplete="current-password" required>
            </label>
            @if ($ent->has('pin')) <p class="card-error">{{ $ent->first('pin') }}</p> @endif

            <button type="submit" class="btn">Entrar</button>
            <p class="card-hint">¿Olvidaste tu NIP? Pide en el mostrador que lo borren y vuelve a crear tu tarjeta con el mismo celular: tus sellos se quedan.</p>
        </form>
    </div>
</main>

@include('partials.site-footer')
@endsection

@push('scripts')
<script>
    document.querySelectorAll('.card-tabs [data-tab]').forEach(function (tab) {
        tab.addEventListener('click', function () {
            document.querySelectorAll('.card-tabs [data-tab]').forEach(function (t) { t.setAttribute('aria-selected', t === tab ? 'true' : 'false'); });
            document.querySelectorAll('.card-form').forEach(function (f) { f.hidden = f.dataset.panel !== tab.dataset.tab; });
        });
    });
</script>
@endpush
