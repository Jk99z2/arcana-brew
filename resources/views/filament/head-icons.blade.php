{{-- Admin <head>: the site's icons (layouts/app has the same links) and the admin's own manifest.
     iPhone takes the home-screen icon from apple-touch-icon; without it, it draws a letter. --}}
<link rel="icon" href="{{ asset($cafe['icons']['32']) }}" sizes="32x32" type="image/png">
<link rel="icon" href="{{ asset($cafe['icons']['96']) }}" sizes="96x96" type="image/png">
<link rel="apple-touch-icon" href="{{ asset($cafe['icons']['180']) }}">
<link rel="manifest" href="{{ route('admin.manifest') }}">
<meta name="apple-mobile-web-app-title" content="{{ $cafe['name'] }}">
<meta name="theme-color" content="{{ $cafe['colors']['verde'] }}">
