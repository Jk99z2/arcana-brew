<?php

// Defaults. Anything saved under Sitio in the admin (/admin) overrides these.
// The menu below only seeds the menu_items table on the first migration; edit it under Menú.
return [
    'name'      => 'Arcana Brew',
    'tagline'   => 'Tu café, a otro nivel.',
    'about'     => 'En Arcana Brew creemos en el poder de una buena taza. Café de especialidad, preparado con pasión, para acompañarte en cada momento del día.',
    'currency'  => '$',

    // Country code + number, no "+" and no spaces. Example: 52 + 314 123 4567
    'whatsapp'  => env('CAFE_WHATSAPP', '523141234567'),

    'address'   => 'Manzanillo, Col.',


    // Business responsible for the site: Aviso de privacidad and Términos y condiciones
    'legal' => [
        'name'  => 'Ochoa Real Estate Services',
        'email' => 'inmobiliariaochoa@hotmail.com',
    ],
    'socials'   => [
        'instagram' => 'https://instagram.com/',
        'facebook'  => 'https://facebook.com/',
        'tiktok'    => 'https://tiktok.com/@',
    ],

    // tone: crema | sage | tan | bronze   (controls card background, like the mockup)
    // image: set photos in the admin. Without one, a generic cup icon is shown.
    'menu' => [
        ['id' => 'espresso',   'name' => 'Espresso',       'description' => 'Intenso, puro, clásico.',               'price' => 35,  'tone' => 'crema',  'image' => null],
        ['id' => 'americano',  'name' => 'Americano',      'description' => 'Café y agua, equilibrio perfecto.',     'price' => 40,  'tone' => 'sage',   'image' => null],
        ['id' => 'latte',      'name' => 'Latte',          'description' => 'Espresso + leche vaporizada.',          'price' => 55,  'tone' => 'tan',    'image' => null],
        ['id' => 'capuccino',  'name' => 'Cappuccino',     'description' => 'Espresso, leche y espuma.',             'price' => 55,  'tone' => 'sage',   'image' => null],
        ['id' => 'cold-brew',  'name' => 'Cold Brew',      'description' => 'Suave, refrescante, lleno de sabor.',   'price' => 50,  'tone' => 'crema',  'image' => null],
        ['id' => 'cafe-leche', 'name' => 'Café con leche', 'description' => 'Café suave con leche caliente o fría.', 'price' => 45,  'tone' => 'tan',    'image' => null],
        ['id' => 'matcha',     'name' => 'Matcha Latte',   'description' => 'Té matcha + leche.',                    'price' => 50,  'tone' => 'sage',   'image' => null],
        ['id' => 'grano',      'name' => 'Café en grano',  'description' => 'Lleva la experiencia a casa.',          'price' => 220, 'tone' => 'bronze', 'image' => null],
    ],
];
