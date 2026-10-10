<?php

// Novedades shown in the admin (/admin/novedades). Newest first; the first
// entry's version is the app version shown under the admin navigation.
// Add an entry here whenever a release adds or changes something visible.
return [
    [
        'version' => '1.5.0',
        'date'    => '2026-10-10',
        'title'   => 'Respaldos automáticos',
        'items'   => [
            'Cada noche se guarda una copia de todo el sitio: menú, configuración, historial, usuarios y fotos.',
            'Se conservan los respaldos de los últimos 14 días y se puede regresar a cualquiera de ellos.',
        ],
    ],
    [
        'version' => '1.4.0',
        'date'    => '2026-10-10',
        'title'   => 'Fotos más ligeras',
        'items'   => [
            'Las fotos que subes se reducen y se convierten a WebP automáticamente: la página carga mucho más rápido en el teléfono.',
            'Las fotos tomadas con el teléfono de lado se enderezan solas.',
            'Puedes subir las fotos directo del teléfono, sin reducirlas antes.',
        ],
    ],
    [
        'version' => '1.3.0',
        'date'    => '2026-10-10',
        'title'   => 'Historial, vista previa y novedades',
        'items'   => [
            'Historial: cada cambio en Sitio y en el Menú queda registrado (quién, cuándo, antes y después) y se puede deshacer.',
            'Vista previa en vivo: al editar Sitio o un producto, la página se actualiza mientras escribes, en escritorio o teléfono, antes de guardar.',
            'Esta página de Novedades y el número de versión en el menú lateral.',
        ],
    ],
    [
        'version' => '1.2.0',
        'date'    => '2026-10-10',
        'title'   => 'Panel de administración',
        'items'   => [
            'Nuevo panel en /admin con usuarios y contraseña.',
            'Sitio: nombre, título de la página, datos de contacto, redes sociales, logo, ícono de pestaña, portada y colores.',
            'Menú: agregar, editar, borrar y reordenar productos arrastrando, con fotos y precios con centavos.',
        ],
    ],
    [
        'version' => '1.1.0',
        'date'    => '2026-10-10',
        'title'   => 'Portada renovada',
        'items'   => [
            'El perrito de la portada se ve completo, más grande y entrando por el borde derecho.',
            'En teléfonos la imagen va arriba del texto.',
        ],
    ],
    [
        'version' => '1.0.0',
        'date'    => '2026-10-10',
        'title'   => 'Primera versión',
        'items'   => [
            'Menú de una página con carrito y pedidos por WhatsApp.',
        ],
    ],
];
