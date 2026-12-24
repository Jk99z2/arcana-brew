<?php

// Defaults. Anything saved under Sitio in the admin (/admin) overrides these.
return [
    'name'      => 'Arcana Brew',
    'tagline'   => 'Tu café, a otro nivel.',
    'about'     => 'En Arcana Brew creemos en el poder de una buena taza. Café de especialidad, preparado con pasión, para acompañarte en cada momento del día.',
    'currency'  => '$',

    // Time zone for the admin: orders "today", delivery times, reports by day.
    // The Laravel skeleton fixes UTC; App\Providers\ArcanaServiceProvider applies this one.
    'timezone'  => env('APP_TIMEZONE', 'America/Mexico_City'),

    // Production behind a proxy (the Cloudflare tunnel on the VPS, see deploy/ and README › Deploy).
    // Applied by App\Providers\ArcanaServiceProvider. Both are off for local development.
    // proxies:   "*" (or a comma list of IPs) = trust X-Forwarded-For/Proto/Port, so links are https.
    // force_url: every link, canonical tag and sitemap uses APP_URL, and a request on any other
    //            host is sent there with a 301 (moving to a new domain = change APP_URL).
    'proxies'   => env('TRUSTED_PROXIES', ''),
    'force_url' => (bool) env('CAFE_FORCE_URL', false),

    // Country code + number, no "+" and no spaces. Example: 52 + 314 123 4567
    'whatsapp'  => env('CAFE_WHATSAPP', '523141234567'),

    'address'   => 'Manzanillo, Col.',


    // Business responsible for the site: Aviso de privacidad and Términos y condiciones
    'legal' => [
        'name'  => 'Arcana Brew',
        'email' => 'inmobiliariaochoa@hotmail.com',
    ],
    // Tarjeta de lealtad (App\Support\Loyalty). Customers sign up at /tarjeta.
    'loyalty' => [
        // Sellos para un café gratis. Extra stamps carry over to the next card.
        'stamps_needed'     => (int) env('CAFE_LOYALTY_STAMPS', 10),
        // purchase = 1 sello por pedido entregado; drink = 1 sello por bebida pagada del pedido
        'stamp_mode'        => env('CAFE_LOYALTY_MODE', 'purchase'),
        // Days a coupon can be used: free coffee from the day it's earned (null = never expires),
        // birthday from the birthday itself
        'free_coffee_days'  => 60,
        'birthday_days'     => 7,
        // Most a free coffee covers, in pesos. null = any drink is free (Enrique, Dec 23).
        // With a value, a pricier drink is charged the difference.
        'free_coffee_max'   => null,
    ],

    // Pedidos en línea: customers switched on in Clientes order from their own link
    // (/pedir/{liga}) and follow it at /pedido/{código secreto}. Turned on and off in
    // Sitio › Ventas. Payment is at pickup, as always.
    'online' => [
        'max_lines'             => 20, // different products in one order
        'max_qty'               => 20, // of each product
        'max_open_per_customer' => 3,  // open orders (Nuevo or Listo) one customer can have at a time
        'poll_seconds'          => 5,  // how often an open order's page asks for news
        'alerts_poll_seconds'   => 5,  // how often Avisos de pedidos (admin) looks for new orders
    ],

    // Avisos al celular (Web Push, App\Support\WebPush). Without both keys the site works the same
    // and simply doesn't offer avisos. Make the pair once with `php artisan arcana:claves-avisos`
    // and put it in .env. subject: mailto: or https: contact for the push services (default APP_URL).
    'push' => [
        'public_key'  => env('VAPID_PUBLIC_KEY', ''),
        'private_key' => env('VAPID_PRIVATE_KEY', ''),
        'subject'     => env('VAPID_SUBJECT', ''),
    ],

    'socials'   => [
        'instagram' => 'https://instagram.com/',
        'facebook'  => 'https://facebook.com/',
        'tiktok'    => 'https://tiktok.com/@',
    ],

    // Starting menu. It only seeds the menu_items and menu_item_variants tables on a fresh install
    // (and `php artisan arcana:cargar-menu` loads it over an existing menu); edit it under Menú.
    // Prices and costs: "nivel MEDIA" of costos_cafe_oficina.xlsx (Dec 2026). Cost = "Costo total"
    // per piece, envase and 10 % merma included.
    // tone: crema | sage | tan | bronze (card background). Variants: temperature frio | caliente,
    // container pet | vaso | vaso_papel. available false = loaded but not shown on the page yet.
    'menu' => [
        ['name' => 'Cold brew latte natural', 'category' => 'Cold brew latte', 'tone' => 'tan', 'description' => 'Cold brew con leche fría.', 'variants' => [
            ['temperature' => 'frio', 'container' => 'pet', 'price' => 45, 'cost' => 20.32],
        ]],
        ['name' => 'Cold brew latte vainilla', 'category' => 'Cold brew latte', 'tone' => 'tan', 'description' => 'Cold brew con leche y jarabe de vainilla.', 'variants' => [
            ['temperature' => 'frio', 'container' => 'pet', 'price' => 45, 'cost' => 21.18],
        ]],
        ['name' => 'Cold brew latte caramelo', 'category' => 'Cold brew latte', 'tone' => 'tan', 'description' => 'Cold brew con leche y caramelo.', 'variants' => [
            ['temperature' => 'frio', 'container' => 'pet', 'price' => 50, 'cost' => 22.63],
        ]],
        ['name' => 'Latte natural', 'category' => 'Latte', 'tone' => 'sage', 'description' => 'Espresso con leche.', 'variants' => [
            ['temperature' => 'frio', 'container' => 'vaso', 'price' => 40, 'cost' => 19.07],
            ['temperature' => 'caliente', 'container' => 'vaso_papel', 'price' => 40, 'cost' => 19.75, 'available' => false],
        ]],
        ['name' => 'Latte vainilla', 'category' => 'Latte', 'tone' => 'sage', 'description' => 'Espresso, leche y jarabe de vainilla.', 'variants' => [
            ['temperature' => 'frio', 'container' => 'vaso', 'price' => 40, 'cost' => 19.93],
            ['temperature' => 'caliente', 'container' => 'vaso_papel', 'price' => 45, 'cost' => 20.60, 'available' => false],
        ]],
        ['name' => 'Latte caramelo', 'category' => 'Latte', 'tone' => 'sage', 'description' => 'Espresso, leche y caramelo.', 'variants' => [
            ['temperature' => 'frio', 'container' => 'vaso', 'price' => 45, 'cost' => 21.38],
            ['temperature' => 'caliente', 'container' => 'vaso_papel', 'price' => 45, 'cost' => 22.06, 'available' => false],
        ]],
        ['name' => 'Americano', 'category' => 'Clásicos', 'tone' => 'crema', 'description' => 'Espresso y agua.', 'variants' => [
            ['temperature' => 'frio', 'container' => 'vaso', 'price' => 30, 'cost' => 12.91],
            ['temperature' => 'caliente', 'container' => 'vaso_papel', 'price' => 25, 'cost' => 12.05, 'available' => false],
        ]],
        ['name' => 'Americano pintado', 'category' => 'Clásicos', 'tone' => 'crema', 'description' => 'Americano con un toque de leche.', 'variants' => [
            ['temperature' => 'frio', 'container' => 'vaso', 'price' => 30, 'cost' => 13.90],
            ['temperature' => 'caliente', 'container' => 'vaso_papel', 'price' => 30, 'cost' => 13.04, 'available' => false],
        ]],
        ['name' => 'Café con leche', 'category' => 'Clásicos', 'tone' => 'crema', 'description' => 'Espresso, agua caliente y leche.', 'variants' => [
            ['temperature' => 'caliente', 'container' => 'vaso_papel', 'price' => 35, 'cost' => 16.71, 'available' => false],
        ]],
        ['name' => 'Capuchino', 'category' => 'Clásicos', 'tone' => 'crema', 'description' => 'Espresso con leche vaporizada y espuma.', 'variants' => [
            ['temperature' => 'caliente', 'container' => 'vaso_papel', 'price' => 35, 'cost' => 17.44, 'available' => false],
        ]],
    ],
];
