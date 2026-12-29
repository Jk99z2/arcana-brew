<?php

// Novedades shown in the admin (/admin/novedades). Newest first; the first
// entry's version is the app version shown under the admin navigation.
// Add an entry here whenever a release adds or changes something visible.
return [
    [
        'version' => '1.23.0',
        'date'    => '2026-12-29',
        'title'   => 'Aviso de cumpleaños',
        'items'   => [
            'Los clientes con avisos activados en Mi tarjeta reciben «¡Feliz cumpleaños!» el día de su cumpleaños, con su café de cumpleaños y la fecha en que vence.',
            'El cupón se sigue dando a las 00:05, pero el aviso sale a las 9:00 para no sonar de madrugada. Si das un cupón de un día pasado a mano durante el día, el aviso sale en ese momento.',
            'Cada cupón avisa una sola vez, y no avisa si ya se usó. Lo apaga el mismo interruptor de Mi tarjeta, que ahora se llama «Mis compras, mi café gratis y mi cumpleaños».',
        ],
    ],
    [
        'version' => '1.22.0',
        'date'    => '2026-12-29',
        'title'   => 'Avisos de compras y café gratis',
        'items'   => [
            'Los clientes con avisos activados en Mi tarjeta reciben un aviso cuando registras una compra suya: el código del pedido, el total, el sello que ganó y cuántos le faltan para su café gratis.',
            'Cuando completan su tarjeta les llega «¡Tu café gratis está listo!» con la fecha en que vence, en lugar del aviso de la compra.',
            'La compra avisa al quedar Entregada, una sola vez por pedido: en la caja, en línea o un termo con precio a mano. Lo que agregas en Lealtad por compras anteriores manda un solo aviso por vez.',
            'No avisan: el canje del café gratis, deshacer un sello o un canje, cancelar un pedido ni el cupón de cumpleaños.',
            'En Mi tarjeta, la sección Avisos ahora dice qué les avisamos y el cliente elige: «Mis compras y mi café gratis» y «Promociones». Las dos vienen encendidas, también para quien ya tenía activados los avisos de promociones.',
        ],
    ],
    [
        'version' => '1.21.1',
        'date'    => '2026-12-24',
        'title'   => 'El panel en la pantalla de inicio',
        'items'   => [
            'Al agregar el panel (/admin) a la pantalla de inicio del iPhone ahora sale el logo y el nombre del café, no una letra T. Se abre directo en el panel, listo para la campana de avisos.',
            'Si ya lo habías agregado, bórralo de la pantalla de inicio y agrégalo otra vez desde Safari: el iPhone guarda el ícono del momento en que lo agregas.',
            'El panel también muestra el ícono del café en la pestaña del navegador.',
        ],
    ],
    [
        'version' => '1.21.0',
        'date'    => '2026-12-24',
        'title'   => 'Mi tarjeta: la cuenta de tus clientes',
        'items'   => [
            'Mi tarjeta ahora es la cuenta del cliente: entra con su celular y su NIP y ve cuántas compras le faltan para su café gratis, cuántas lleva y cuánto debe, si debe algo.',
            'Nueva sección Mis compras: sus pedidos con fecha, productos, total, estado, si ya está pagado y el sello que le dio.',
            'Privilegio de socio: quien tiene «Puede pedir en línea» en Clientes ve la etiqueta Socio, el botón «Hacer un pedido», sus pedidos en curso y las promociones solo para socios.',
            'Promociones → «Quién la ve en Mi tarjeta»: solo socios, todos los clientes con tarjeta o nadie. Si es cupón, ven el código y el socio lo usa en su pedido con un toque. Las promociones que ya tenías quedan ocultas hasta que lo cambies.',
            'Avisos de promociones: el cliente los activa en Mi tarjeta, y tú se los mandas desde la lista de Promociones con «Avisar a clientes». Antes de mandarlo ves a cuántos les llega. Nunca sale solo.',
            'La liga para pedir sigue igual y ahora lleva a «Mis compras y promociones». Para ver su cuenta, el cliente siempre entra con su NIP.',
        ],
    ],
    [
        'version' => '1.20.0',
        'date'    => '2026-12-24',
        'title'   => 'Promociones y cupones',
        'items'   => [
            'Nueva sección Promociones: porcentaje de descuento, un monto de descuento por pedido, precio especial, o 2x1, 3x2 y similares (gratis va la bebida más barata). Para todo el menú o para los productos que elijas.',
            'Cada promoción puede aplicar ciertos días de la semana, entre dos fechas y en un horario (por ejemplo, 2x1 en lattes los lunes de 8:00 a 10:00). Se enciende y se apaga sin borrarla.',
            'Cupones: ponle un código a una promoción y solo aplica cuando lo escriben. Puede pedir un pedido mínimo y tener un máximo de usos.',
            'En la caja de Pedidos las promociones del día se aplican solas: ves el subtotal, cada descuento y el total. Hay un campo Cupón y la casilla «Sin promociones».',
            'En los pedidos en línea las promociones también se aplican solas, el cliente puede escribir un cupón desde su liga para pedir y ve el descuento antes de pedir y en la página de su pedido.',
            'Una bebida recibe una sola promoción, la que más descuenta. Las bebidas con precio cambiado a mano (termo) y los cafés gratis de la tarjeta no reciben promociones.',
            'Reportes tiene la tabla Promociones: cuántos pedidos usaron cada una y cuánto descontó. Las ventas ya cuentan con el descuento.',
        ],
    ],
    [
        'version' => '1.19.0',
        'date'    => '2026-12-24',
        'title'   => 'Pedidos en línea solo para tus clientes, y Avisos',
        'items'   => [
            'Solo piden en línea los clientes que tú eliges: en Clientes, enciende «Puede pedir en línea». Cada uno recibe su propia liga para pedir; mándasela desde «Liga para pedir» (con botón para WhatsApp).',
            'La página pública ya no tiene «Hacer mi pedido»: cualquiera ve el menú y el carrito solo ofrece WhatsApp.',
            'Con su liga, el cliente pide sin escribir su nombre ni celular (salen de Clientes) y puede agregarla a su pantalla de inicio como app. Si tiene tarjeta de lealtad, también la encuentra en «Mi tarjeta».',
            'Apagar la casilla o el cliente hace que su liga deje de funcionar. «Cambiar liga» hace una nueva si alguien más la tiene.',
            'Nueva sección Avisos: los pedidos en línea llegan al momento, resaltados hasta que alguien los ve, con un número en el menú lateral. Desde ahí los marcas Visto, Listo o Entregado. Opcional: sonido y vibración mientras está abierta.',
            'Hasta 3 pedidos abiertos por cliente (antes, por celular).',
        ],
    ],
    [
        'version' => '1.18.0',
        'date'    => '2026-12-23',
        'title'   => 'Pedidos en línea y avisos al celular',
        'items'   => [
            'Los clientes hacen su pedido desde la página: escriben su nombre y celular y tocan «Hacer mi pedido». Pagan al recoger. El botón de WhatsApp sigue como segunda opción.',
            'Los pedidos de la página llegan solos a Pedidos como Nuevo, con «En línea» y el celular. La lista se actualiza cada 10 segundos.',
            'Cada cliente sigue su pedido en vivo en su propia página: Recibido, Listo para recoger, Entregado o Cancelado. Mientras está Nuevo, puede cancelarlo.',
            'Avisos al celular: toca la campana del panel para recibir un aviso con cada pedido nuevo. El cliente puede pedir que le avisemos cuando su pedido esté listo. En iPhone, desde la app agregada a la pantalla de inicio.',
            'Nueva página «Instalar la app» con los pasos para Android y iPhone (enlace en el pie de página).',
            'Sitio → Ventas → «Recibir pedidos desde la página» enciende o pausa los pedidos en línea.',
        ],
    ],
    [
        'version' => '1.17.0',
        'date'    => '2026-12-23',
        'title'   => 'Quién tiene tarjeta',
        'items'   => [
            'Lealtad muestra la lista de clientes con tarjeta, del más reciente al más antiguo, con cuántos sellos llevan y sus cupones. Toca uno para abrirlo.',
            'El buscador de Lealtad encuentra por nombre (o parte de él) además de por celular.',
            'En Clientes hay una columna Tarjeta («Con tarjeta» o «Sin tarjeta», con sus sellos), una pestaña «Con tarjeta» y un filtro. La tabla también busca por teléfono.',
        ],
    ],
    [
        'version' => '1.16.0',
        'date'    => '2026-12-23',
        'title'   => 'Compras anteriores en la tarjeta',
        'items'   => [
            'En Lealtad, «Sellos de pedidos anteriores» da sello a los pedidos entregados de un cliente que todavía no tienen (por ejemplo, los de antes de la tarjeta). Ya vienen marcados; quitas los que no quieras. Un pedido nunca da sello dos veces.',
            '«Agregar compras a mano» suma sellos por compras que no están en Pedidos (de antes de la app o de una libreta), con su fecha y una nota.',
            'Los sellos a mano cuentan para el café gratis, salen en Sellos recientes como «Compra a mano» y se deshacen igual que los demás. Todo queda en la bitácora con quién lo hizo.',
        ],
    ],
    [
        'version' => '1.15.0',
        'date'    => '2026-12-23',
        'title'   => 'Tarjeta de lealtad',
        'items'   => [
            'Tus clientes crean su tarjeta en /tarjeta con su nombre, celular, cumpleaños (día y mes) y un NIP de 6 números. Con el celular y el NIP entran desde cualquier teléfono.',
            'Cada pedido entregado de un cliente le da 1 sello. Con 10 sellos recibe un café gratis, la bebida que elija; los sellos que sobran pasan a su siguiente tarjeta.',
            'En su cumpleaños recibe un cupón de café que dura 7 días, si ya compró antes. El cupón se da solo cada noche.',
            'Nueva sección Lealtad: escanea el código QR del cliente con la cámara del celular o búscalo por su número, registra su venta, canjea sus cupones y deshaz un sello o un canje con el motivo. Todo queda en su bitácora.',
            '«QR para clientes» en Lealtad descarga la imagen del código que abre /tarjeta, para imprimirla en el mostrador.',
            'Si un cliente olvida su NIP, en Clientes o en Lealtad usa «Borrar NIP» y que vuelva a crear su tarjeta con el mismo celular: sus sellos se quedan.',
            'El Aviso de privacidad ahora dice que Arcana Brew es responsable y explica los datos de la tarjeta. Revísalo en Sitio → Legal.',
            'En Clientes, cada celular solo puede ser de un cliente y se guarda a 10 dígitos. También puedes poner su cumpleaños.',
        ],
    ],
    [
        'version' => '1.14.0',
        'date'    => '2026-12-21',
        'title'   => 'Visitas a la página',
        'items'   => [
            'El Tablero muestra cuántas personas abrieron el menú hoy, en la semana y en el mes, y cuántos pedidos por WhatsApp llegaron en la semana comparados con las visitas.',
            'En Reportes hay una tabla nueva, Visitas a la página: visitas, vistas y pedidos por WhatsApp de cada día, con su CSV.',
            'Una visita es una persona en un día, aunque abra la página varias veces. No cuentan los robots ni quien abrió el panel en ese teléfono o computadora.',
            'No se guarda quién visitó (ni IP ni cookies), solo los totales de cada día. Se cuenta desde esta versión.',
        ],
    ],
    [
        'version' => '1.13.0',
        'date'    => '2026-12-21',
        'title'   => 'Tablero y reportes',
        'items'   => [
            'El panel abre en el nuevo Tablero: ventas de hoy y de la semana, ticket promedio, lo que deben los clientes, lo cobrado hoy por cada socio y los más vendidos de la semana.',
            'Nueva sección Reportes: eliges el periodo (hoy, semana, mes, mes pasado o tus fechas) y ves ventas, margen bruto y lo cobrado.',
            'Tablas por día, por producto, por presentación (cuántas botellas y vasos salieron), por socio (quién vendió y quién tiene el dinero) y por forma de pago.',
            'Cada tabla tiene «Descargar CSV» para abrirla en Excel o Google Sheets.',
            'Una venta cuenta el día que se entregó y un cobro el día que se recibió. Los pedidos cancelados y los cobros anulados no cuentan.',
        ],
    ],
    [
        'version' => '1.12.0',
        'date'    => '2026-12-21',
        'title'   => 'Pegar de WhatsApp',
        'items'   => [
            'Nuevo botón «Pegar de WhatsApp» en Pedidos: pegas el mensaje de un pedido y la caja se llena con sus productos, el nombre y las notas, a los precios de hoy. Lo revisas y lo guardas como siempre.',
            'Antes de guardar, la caja avisa si un precio del mensaje no es el de hoy, si un producto ya no está en el menú o está apagado, o si el mensaje no dice la presentación.',
            'Los pedidos que mandan desde la página traen un código (ej. A-1221-7KM). El pedido pegado se guarda con ese código, y si alguien pega el mismo mensaje dos veces, la caja lo avisa.',
            'Si el cliente ya está en Clientes con el mismo nombre, queda elegido solo.',
        ],
    ],
    [
        'version' => '1.11.0',
        'date'    => '2026-12-21',
        'title'   => 'Cobros y fiado',
        'items'   => [
            'Cada pedido dice si está Pagado, Parcial o Pendiente. El pago va aparte del estado: un pedido puede estar entregado y pendiente de pago.',
            'Botón «Entregado y pagado» en la tabla de pedidos y en la caja: entrega y cobra en un paso, en efectivo o por transferencia (con referencia opcional).',
            '«Cobrar» registra todo o una parte de lo que falta. Cada cobro guarda quién lo recibió (quien tiene la sesión) y cuándo.',
            'Fiado: cada cliente tiene su saldo. «Registrar abono» (en Clientes o en Cobros) paga sus pedidos del más viejo al más nuevo; si sobra, queda a su favor.',
            'Límite de fiado opcional por cliente: la caja avisa cuando un pedido lo pasa, pero lo deja guardar.',
            'Pestañas «Por cobrar» en Pedidos y en Clientes (quién debe, cuánto y desde cuándo), y «Cobrar seleccionados» para cobrar varios pedidos a la vez.',
            'Nueva sección Cobros: todos los pagos con filtros por fecha, por quien recibió y por forma de pago, con el total. Un cobro equivocado se anula con motivo; no se borra.',
            'Los pedidos entregados antes de esta versión aparecen como Pendiente: si ya se cobraron, márcalos con «Cobrar seleccionados».',
        ],
    ],
    [
        'version' => '1.10.1',
        'date'    => '2026-12-20',
        'title'   => 'Listo para publicarse',
        'items'   => [
            'En internet, el sitio y el panel usan siempre su dirección con https: enlaces, mapa del sitio y la vista al compartir en redes.',
            'Si el sitio cambia de dirección (por ejemplo, a un dominio propio de Arcana), la dirección anterior lleva a la nueva.',
        ],
    ],
    [
        'version' => '1.10.0',
        'date'    => '2026-12-20',
        'title'   => 'Pedidos y clientes',
        'items'   => [
            'Nueva sección Pedidos con una caja: toca la presentación para agregarla, + y − para la cantidad y el precio se puede cambiar a mano (para las ventas en termo).',
            'Cada pedido pasa por Nuevo, Listo y Entregado, o se cancela con un motivo. Los pedidos no se borran, y una venta de mostrador se guarda ya entregada en un solo paso.',
            'Cada pedido guarda el precio y el costo del momento: si después cambias el menú, las ventas registradas no cambian.',
            'Pestañas Hoy, Por entregar, Todos y Cancelados, y un código corto por pedido (ej. A-1220-7K) con el prefijo de Sitio › Ventas.',
            'Nueva sección Clientes: nombre, área, teléfono y sus pedidos. Se pueden crear desde la caja.',
            'El panel usa la hora de Manzanillo (Ciudad de México) para «hoy» y para las horas de entrega.',
        ],
    ],
    [
        'version' => '1.9.0',
        'date'    => '2026-12-20',
        'title'   => 'Presentaciones, costos y recetas',
        'items'   => [
            'Cada producto tiene presentaciones: botella, vaso o vaso de papel, fría o caliente, cada una con su precio, su costo y su foto (opcional).',
            'En Menú se ve el margen de cada presentación, en rojo, ámbar o verde según los niveles de la nueva pestaña Sitio › Ventas.',
            'La página muestra el precio de cada presentación y el carrito deja elegir botella o vaso; el mensaje de WhatsApp dice cuál.',
            'Nueva sección Recetas, vacía para llenarla cuando quieran: texto o un archivo. Los archivos entran en el respaldo diario.',
            'El menú de arranque es el de Arcana (cold brew latte, latte y clásicos) con precios y costos de la hoja de costos. Lo caliente en vaso de papel y el capuchino vienen apagados.',
        ],
    ],
    [
        'version' => '1.8.0',
        'date'    => '2026-10-10',
        'title'   => 'SEO, ícono, logo y páginas legales',
        'items'   => [
            'Mapa del sitio (con imágenes), robots.txt y llms.txt para Google, Bing y asistentes de IA.',
            'Datos estructurados para que Google muestre el café, su menú y precios en los resultados.',
            'El ícono del sitio genera todos los tamaños (navegador, Google, iPhone, Android) desde una sola imagen; el logo se ajusta solo.',
            'Nueva pestaña Legal: aviso de privacidad y términos y condiciones, enlazados en el pie de página.',
            'Descripción de la imagen de portada, página de error en español y carga más rápida (fuentes propias, imagen WebP).',
            'El carrito dice «1 artículo» en singular.',
        ],
    ],
    [
        'version' => '1.7.0',
        'date'    => '2026-10-10',
        'title'   => 'Agotados, categorías, horario y vista previa al compartir',
        'items'   => [
            'Productos agotados: apaga «Disponible» y el producto se muestra como «Agotado», sin poder pedirse. Se cambia directo en la tabla del Menú.',
            'Categorías: agrupa el menú con títulos (Calientes, Fríos, Panadería...). Se pueden asignar a varios productos a la vez.',
            'Horario y enlace de Google Maps en el pie de página.',
            'Imagen, título y descripción que aparecen al compartir el enlace por WhatsApp o redes.',
        ],
    ],
    [
        'version' => '1.6.0',
        'date'    => '2026-10-10',
        'title'   => 'Más textos editables',
        'items'   => [
            'Nueva pestaña Textos en Sitio: el encabezado del menú (texto pequeño, título y texto).',
            'Las tres frases de la franja verde y el texto del sticker. Si dejas una vacía, no se muestra.',
        ],
    ],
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
