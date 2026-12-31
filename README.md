# Arcana Brew

Página de menú de Arcana Brew con pedidos por WhatsApp y panel de administración.
Menu page for Arcana Brew with WhatsApp ordering and an admin panel.

- **Parte 1 – Guía del panel** (español): para quien administra el café.
- **Part 2 – Developer guide** (English): setup, architecture, operations.

Versión actual: ver `config/changelog.php` o **Novedades** en el panel.

---

# Parte 1 – Guía del panel

El panel está en **/admin**: en internet, la dirección del sitio + `/admin` (por ejemplo https://arcana.ejp-dev.com/admin); en este equipo, http://localhost:8080/admin. Entra con tu correo y contraseña.
Si no tienes usuario, pídeselo a quien instaló el sitio.

Al entrar ves el **Tablero**. En el menú lateral están estas secciones:

| Sección | Para qué sirve |
| --- | --- |
| **Tablero** | Ventas de hoy y de la semana, lo que deben los clientes, visitas a la página, lo cobrado hoy por cada socio y lo más vendido |
| **Avisos** | Los pedidos en línea al momento en que llegan, resaltados hasta que alguien los ve. Déjala abierta en el celular |
| **Pedidos** | Pedidos que llegan solos desde la página y los que registras tú (la caja); marcarlos listos, entregados o cancelados |
| **Lealtad** | Tarjeta de lealtad: escanear el QR del cliente o buscarlo por celular, sus sellos, canjear cupones y deshacer |
| **Clientes** | Compañeros y clientes que piden, con sus pedidos |
| **Cobros** | Todos los pagos recibidos, con filtros |
| **Promociones** | Descuentos, 2x1, precios especiales y cupones, con los días y horas en que aplican |
| **Reportes** | Ventas por día, producto, presentación y socio, cobros por forma de pago, promociones y visitas a la página, con descarga en CSV |
| **Sitio** | Datos del negocio, portada, colores, pedidos en línea, niveles de margen y código de pedido |
| **Menú** | Productos, presentaciones (botella, vaso…), precios, costos y fotos |
| **Recetas** | Recetas de cada presentación, en texto o en un archivo |
| **Historial** | Ver y deshacer cambios |
| **Novedades** | Qué hay de nuevo en cada versión del sitio |

## Vista previa

En **Sitio** y al crear o editar un producto, a la derecha aparece la **Vista previa**: la página tal como se verá, actualizada mientras escribes.

- **Escritorio / Teléfono** cambia el tamaño de la vista previa.
- Arriba dice «Vista previa · sin guardar»: **nada se publica hasta que presiones Guardar**. Si sales sin guardar, el sitio no cambia.
- En pantallas angostas la vista previa aparece debajo del formulario.

## Sitio

Tiene seis pestañas. Al terminar, presiona **Guardar cambios** (o Ctrl+S). **Ver sitio** abre la página pública en otra pestaña.

**Negocio**
- **Nombre del negocio**: aparece en el logo de texto y en el mensaje de WhatsApp.
- **Título de la página**: el texto de la pestaña del navegador y el que muestra Google.
- **WhatsApp para pedidos**: código de país y número, solo dígitos (ej. `523141234567`). Aquí llegan los pedidos.
- **Nosotros**, **Dirección**, **Lema**, **Símbolo de moneda**.
- **Instagram, Facebook, TikTok**: enlaces completos (`https://…`). Si dejas uno vacío, su ícono no aparece.
- **Logo**: PNG con fondo transparente. Se ajusta solo a 192 px de alto (máximo 768 px de ancho). Sin logo se muestra el nombre en letras.
- **Ícono del sitio (favicon)**: PNG, JPG o WebP de **al menos 512 × 512**, mejor cuadrado (si no, se centra con fondo transparente, sin recortar). Con una sola imagen se generan todos los tamaños: pestaña del navegador, resultados de Google, iPhone y Android. Sin ícono se usa el del perrito.
- **Horario**: una línea por renglón (ej. `Lunes a viernes: 7:00 – 20:00`). Aparece en el pie de página; si lo dejas vacío no se muestra.
- **Enlace de Google Maps**: en Google Maps, busca el café → Compartir → Copiar vínculo, y pégalo aquí. La dirección del pie de página abrirá el mapa.
- **Imagen para compartir**: la imagen que aparece cuando alguien manda el enlace del sitio por WhatsApp, Facebook o Instagram. Mejor horizontal (1200 × 630). Sin imagen se usa el perrito. Ojo: la vista previa del enlace solo funciona cuando el sitio ya está publicado en internet.

**Portada**
- **Descripción de la imagen**: una frase que describa la imagen de portada (la leen Google y los lectores de pantalla). Vacía = imagen decorativa.
- **Título**: cada salto de línea (Enter) es un salto de línea en la página.
- **Imagen de portada**: si la quitas, vuelve el perrito original. La imagen sale por el borde derecho de la pantalla, así que funciona mejor recortada (sin bordes vacíos) y con el sujeto mirando a la izquierda.

**Textos**
- **Encabezado del menú**: el texto pequeño, el título (cada Enter es un salto de línea) y el texto que aparecen arriba de los productos.
- **Franja**: las tres frases de la franja verde debajo del menú y el texto del sticker redondo. Si dejas una frase o el sticker vacíos, no se muestran.

**Legal**
- **Responsable** y **correo**: aparecen en el aviso de privacidad y en los términos.
- **Aviso de privacidad** y **Términos y condiciones**: el texto de las páginas `/aviso-de-privacidad` y `/terminos` (enlazadas en el pie de página). Vienen con una plantilla; revísala con tu asesor. Puedes escribir {empresa}, {correo}, {domicilio}, {nombre} y {sitio} y se reemplazan solos.

**Colores**
- 14 colores que usa toda la página. Haz clic en el círculo para elegir o escribe el código (ej. `#264429`).
- **Original** junto a cada color lo regresa al color de fábrica.

**Ventas**
- **Pedidos en línea** → **Recibir pedidos desde la página**: encendido, los clientes con **Puede pedir en línea** (en Clientes) hacen su pedido desde su liga (ver «Pedidos en línea» abajo). Apagado, nadie pide en línea y el carrito solo ofrece mandarlo por WhatsApp; úsalo cuando no estén atendiendo. Esta sección también dice si los avisos al celular están listos en el servidor.
- **Niveles de margen**: con qué colores se ve el margen de cada presentación en la tabla del Menú. Menos del margen bajo, rojo; desde el margen bueno, verde; entre los dos, ámbar. Vienen como en la hoja de costos: 30 % y 50 %.
- **Prefijo del código de pedido**: cada pedido recibe un código corto como `A-1220-7K` (prefijo, mes y día, y dos letras o números; los que mandan desde la página por WhatsApp traen tres, como `A-1220-7KM`). De 1 a 3 letras o números; viene con `A`.
- Los niveles de margen y el prefijo no aparecen en la página pública.

## Pedidos

Los pedidos llegan de tres formas: los clientes los hacen **desde la página** (llegan solos, ver «Pedidos en línea»), los mandan **por WhatsApp** (los pegas con **Pegar de WhatsApp**) o los capturas tú en la **caja**.

**Pedidos en línea**
- **Solo piden en línea los clientes que tú eliges.** En **Clientes**, enciende **Puede pedir en línea** a cada compañero que quieras. Al guardar se crea su **liga para pedir** (una dirección secreta, solo suya). Cópiala o tócala en **Liga para pedir** → **Mandar por WhatsApp** y mándasela.
- En la página pública (la que ve cualquiera) el carrito solo ofrece **Enviar pedido por WhatsApp**, como antes de los pedidos en línea.
- Con su liga, el cliente ve el mismo menú y en el carrito toca **Hacer mi pedido**. No escribe su nombre ni su celular: salen de Clientes («Pides como Ana López»). Paga al recoger, en efectivo o transferencia, como siempre. El botón de WhatsApp sigue ahí como segunda opción. Si tiene tarjeta de lealtad, también encuentra su liga en **Mi tarjeta** → **Hacer un pedido**.
- Conviene que la agregue a su pantalla de inicio desde su liga (los pasos están en **Instalar la app**): así se abre como una app, directo en su liga.
- **Apagar** la casilla (o apagar **Activo**) hace que su liga deje de funcionar; si la vuelves a encender, es la misma liga. Si alguien más tiene su liga, usa **Cambiar liga** al editar el cliente: la anterior deja de funcionar al momento y le mandas la nueva.
- El pedido aparece en **Pedidos** como **Nuevo**, con **En línea** y el celular debajo del nombre. La lista se actualiza sola cada 10 segundos; no hace falta recargar.
- Los precios salen del menú de ese momento, nunca de lo que mande el teléfono. Solo se puede pedir lo que está encendido en la página (los precios de termo no aparecen).
- El pedido queda a nombre del cliente: al entregarlo gana su sello y, si no paga, va a su cuenta.
- El cliente ve su pedido en vivo en su propia página (un enlace secreto): **Recibido**, **Listo para recoger**, **Entregado** o **Cancelado**, con los productos y el total. Cuando lo marcas **Listo**, lo editas o lo cancelas, su página cambia sola en unos segundos.
- Mientras está **Nuevo**, el cliente puede cancelarlo desde su página (queda con el motivo «El cliente lo canceló desde la página»). Ya en Listo, solo ustedes.
- Límites por pedido: hasta 20 productos distintos y 20 de cada uno, y hasta 3 pedidos abiertos por cliente.
- Al ver un pedido en línea, **Celular** abre un chat de WhatsApp con el cliente, y **Página del cliente** dice si tiene los avisos activados.
- Para pausar los pedidos en línea: **Sitio** → **Ventas** → **Recibir pedidos desde la página**.

**Avisos de pedidos** (sección **Avisos** del menú lateral)
- Muestra los pedidos en línea de los últimos 7 días, el más nuevo arriba: hora, cliente y celular, productos (con sus notas), total y estado. Se actualiza sola cada 5 segundos: déjala abierta en el celular.
- Un pedido que nadie ha visto sale **resaltado** con **Nuevo**, y el número junto a **Avisos** en el menú lateral (y en la pestaña del navegador) cuenta cuántos faltan por ver.
- **Visto** lo marca como visto para todo el equipo (dice quién y a qué hora). **Marcar todo como visto** hace lo mismo con todos. Abrir el pedido (tocar la fila, **Abrir**, o tocar el aviso que te llega al celular) también lo marca visto.
- Desde ahí mismo puedes marcarlo **Listo** o **Entregado**, igual que en Pedidos.
- **Sonido**: tócalo para que el celular suene y vibre cuando llegue un pedido mientras la página está abierta. Se queda encendido en ese teléfono. Si el celular está bloqueado o la página cerrada, te avisa la campana (abajo).

**Avisos al celular**
- **A ti**: en el panel, toca la **campana** (arriba, junto a tu usuario) y luego **Permitir**. Te llega un aviso de prueba y, desde entonces, uno con cada pedido nuevo de la página y cuando un cliente cancela. Se activa por teléfono: hazlo en cada celular donde quieras recibirlos. Tócala otra vez para apagarlos.
- **Al cliente**: en la página de su pedido toca **Avisarme cuando esté listo** y **Permitir**. Le llega un aviso cuando lo marcas **Listo**, si lo cancelas (con el motivo) o si cambias sus productos.
- **iPhone**: los avisos solo llegan si la página está agregada a la pantalla de inicio (iOS 16.4 o más nuevo) y se abre desde ese ícono. **Android**: funcionan desde Chrome, sin instalar nada.
- Los avisos necesitan las claves del servidor (las pone quien instaló el sitio; ver la Parte 2). Sin ellas, todo lo demás funciona igual y simplemente no se ofrecen avisos.

**Instalar como app**
- La página **/instalar** (enlace «Instalar la app» en el pie de página) explica paso a paso cómo agregar el sitio a la pantalla de inicio en Android y en iPhone. En Android aparece además un botón **Instalar ahora**.
- Para recibir avisos en tu iPhone: abre `/admin` en Safari, entra, toca **Compartir** → **Agregar a inicio**. Queda un ícono con el logo que abre directo el panel; ábrelo desde ahí y toca la campana. Si ya lo habías agregado y sale una letra en vez del logo, bórralo de la pantalla de inicio y agrégalo otra vez (el iPhone guarda el ícono del momento en que lo agregas).

**Pegar de WhatsApp**
- En WhatsApp, mantén presionado el mensaje del pedido y cópialo. En **Pedidos** (o en **Nuevo pedido**) toca **Pegar de WhatsApp**, pégalo y toca **Armar pedido**.
- La caja se llena sola: productos y presentaciones con el **precio de hoy** del menú, el nombre (si ya está en Clientes con ese nombre, queda elegido), las notas y **Cómo llegó: WhatsApp**. Lo que hubiera en la caja se reemplaza.
- Arriba del pedido aparecen los **avisos** para revisar antes de guardar: un precio del mensaje distinto al de hoy, un producto que ya no está en el menú (no se agrega), un producto apagado, un mensaje que no dice la presentación, o un **código que ya se usó** (probablemente el mismo pedido pegado dos veces).
- Revisa, cambia lo que haga falta y guarda con cualquiera de los tres botones, como en un pedido normal.
- **Código de pedido**: la página agrega al mensaje una línea como «Código de pedido: A-1220-7KM». El pedido se guarda con ese código, así lo pueden buscar. Si el código ya era de otro pedido, se guarda con uno nuevo.
- También lee mensajes viejos, de antes de las presentaciones y sin código («• 2 x Latte ($80)»), y mensajes copiados con la hora y el nombre de WhatsApp al inicio.

**Nuevo pedido (la caja)**
- A la izquierda está el menú: cada botón es una presentación con su precio (ej. «Botella fría $50»). Toca uno para agregarlo; tócalo otra vez para sumar uno más.
- A la derecha está el pedido: **−** y **+** cambian la cantidad, **×** quita el renglón.
- **Precio**: cada renglón trae el precio del menú y se puede cambiar a mano. Si queda distinto, dice «Precio cambiado a mano» y el botón **Usar precio del menú** lo regresa.
- **Ventas en termo**: agrega la bebida en botella (o en vaso si no tiene botella, como lattes, americanos y café con leche) y cambia el precio al del termo.
- **Mostrar apagados**: enseña también los productos y presentaciones apagados (por ejemplo, para vender algo que no está en la página).
- **Cliente**: búscalo en la lista o crea uno ahí mismo con **+**. Sin cliente es una venta de mostrador; puedes escribir solo un nombre. **Cómo llegó**: En persona o WhatsApp. **Notas**: lo que haga falta (sin azúcar, hora de entrega…).
- **Si ya pagó**: elige **Efectivo** o **Transferencia** (con referencia opcional). Solo se usa con el botón **Entregado y pagado**.
- **Entregado y pagado**: la venta de mostrador; queda entregada y cobrada en ese momento, a tu nombre. **Entregado, paga después**: queda entregado y pendiente de pago (fiado). **Por entregar**: queda como Nuevo para prepararlo y entregarlo después. En los tres casos la caja queda vacía para el siguiente pedido.
- Al elegir un cliente, abajo dice cuánto debe (o cuánto tiene a favor) y avisa si con este pedido pasa su límite de fiado. El aviso no impide guardar.

**Estados**

| Estado | Significa |
| --- | --- |
| **Nuevo** | Registrado, falta prepararlo o entregarlo |
| **Listo** | Preparado, esperando entrega |
| **Entregado** | Ya lo recibió el cliente. Cuenta como venta |
| **Cancelado** | No se entregó o se registró por error. Lleva motivo y no cuenta como venta |

- En la tabla, cada pedido tiene sus botones: **Listo**, **Entregado**, **Entregado y pagado**, **Cobrar** (los entregados que deben algo), **Editar cobro** (si ya tiene cobros), **Editar** y **Cancelar** (pide el motivo). Para entregar varios a la vez, márcalos y usa **Marcar entregados**; para cobrar varios, **Cobrar seleccionados**.
- **Pestañas**: **Hoy** (registrados hoy), **Por entregar** (Nuevo y Listo; el número junto a Pedidos en el menú lateral también los cuenta), **Por cobrar** (entregados que no están pagados completos), **Todos** y **Cancelados**. Arriba puedes buscar por código o cliente y filtrar por cliente o por cómo llegó.
- Haz clic en un pedido para verlo completo: productos, precios, quién lo registró, cuándo se entregó o por qué se canceló.
- **Editar**: abre la caja con sus productos. Se puede mientras está Nuevo, Listo o **Entregado**. Un pedido entregado se queda con su día de entrega (cuenta en las ventas de ese día); si cambia el total, lo que falta por cobrar y el saldo del cliente se recalculan solos. Si el nuevo total queda abajo de lo que ya se cobró, te avisa: con cliente, lo de más queda a su favor; sin cliente, usa **Editar cobro**.
- A un pedido entregado sin cliente le puedes poner el cliente al editarlo: gana su sello. Si ya le dio un sello a un cliente, ya no se le cambia el cliente (cancélalo y regístralo de nuevo).
- No se editan los pedidos **cancelados** ni los **canjes** de café gratis (esos se deshacen en Lealtad).
- **Los pedidos no se borran**: se cancelan, así las ventas no cambian sin dejar rastro.
- Cada renglón guarda el precio y el costo del momento: si mañana cambias un precio o un costo en el Menú, los pedidos de hoy no cambian. Borrar un producto del Menú tampoco borra sus ventas.

**Pago**

| Pago | Significa |
| --- | --- |
| **Pagado** | Ya se cobró completo |
| **Parcial** | Se cobró una parte; dice cuánto falta |
| **Pendiente** | No se ha cobrado nada (en rojo si ya se entregó) |

- El pago va aparte del estado: un pedido puede estar entregado y pendiente (fiado), o pagado por adelantado y todavía por entregar.
- **Cobrar** registra todo o una parte de lo que falta: monto, fecha, **Efectivo** o **Transferencia** y referencia opcional. Queda a nombre de quien tiene la sesión. Si el pedido tiene cliente y paga de más, lo que sobra queda a su favor. Sin cliente, el cobro no puede pasar de lo que falta.
- **Editar cobro**: para corregir cuánto pagó (por ejemplo, un pago parcial de $40 que en realidad fue de $50), la forma de pago, la referencia o la fecha. Si el pedido tiene varios cobros, eliges cuál. El cobro anterior no se borra: queda anulado en **Cobros** con lo que cambió («Corregido: $40 → $50») y quién lo hizo, y el nuevo sigue a nombre de quien recibió el dinero. Con cliente, si pagó de más, lo que sobra queda a su favor; sin cliente, los cobros no pueden pasar del total.
- Al ver un pedido, la sección **Cobros** dice con qué se pagó, cuándo y quién lo recibió.
- Si cancelas un pedido que ya tenía cobros, lo cobrado queda a favor del cliente y paga sus otros pedidos. Si no tiene cliente y devolviste el dinero, anula el cobro en **Cobros**.
- Mientras un pedido tenga cobros, no se le puede cambiar el cliente.
- Los pedidos entregados antes de la versión 1.11.0 aparecen como **Pendiente**: si ya se cobraron, márcalos en la pestaña **Por cobrar** y usa **Cobrar seleccionados**.

## Clientes

- **Nombre**, **Área u oficina**, **Teléfono o WhatsApp** y **Notas**. Se crean aquí o desde la caja.
- **Límite de fiado** (opcional): cuando un pedido lo pasa, la caja avisa. No bloquea: ustedes deciden.
- La tabla muestra el **saldo** de cada uno («Debe $120» en rojo, con la fecha desde que debe, o «$30 a favor»), cuántos pedidos entregados tiene, cuánto ha comprado y cuándo pidió por última vez.
- **Por cobrar**: pestaña con los clientes que deben, del que debe desde hace más tiempo al más reciente, y el total abajo. El número junto a Clientes en el menú lateral cuenta cuántos deben. Útil para cobrar en la quincena.
- **Registrar abono** (botón en la tabla y al editar un cliente): un pago a su cuenta. Paga sus pedidos del más viejo al más nuevo y, si sobra, queda a su favor para su siguiente pedido.
- Al editar un cliente, arriba dice su saldo y abajo están sus pedidos (con su pago) y sus cobros.
- **Activo**: apágalo cuando alguien ya no pida (por ejemplo, cambió de oficina). Ya no sale en la caja, su liga para pedir deja de funcionar y sus pedidos se quedan.
- **Puede pedir en línea**: solo los clientes con esta casilla pueden pedir desde la página, con su propia liga (ver «Pedidos en línea»). Se enciende al editarlo o en la columna **Pide en línea** de la tabla; el filtro **Pedidos en línea** muestra quiénes pueden. **Liga para pedir** (botón en la tabla y al editar) la muestra para copiarla o mandarla por WhatsApp; **Cambiar liga** hace una nueva.
- Un cliente con pedidos o cobros no se puede borrar, solo apagar. Si le cambias el nombre, sus pedidos anteriores conservan el nombre con el que se registraron.

## Lealtad

La tarjeta de lealtad de tus clientes: **1 sello por compra** y, con **10 sellos, un café gratis** (la bebida que elijan). Además, **un café en su cumpleaños**.

**Cómo la crea el cliente**

- Entra a la dirección del sitio + `/tarjeta` (por ejemplo https://arcana.ejp-dev.com/tarjeta). Para el mostrador, en Lealtad toca **QR para clientes**: descarga la imagen del código que abre esa página, lista para imprimir o mandar por WhatsApp.
- En «Crear mi tarjeta» escribe su nombre, su celular (10 dígitos), su cumpleaños (día y mes) y un **NIP de 6 números**, y acepta el Aviso de privacidad. Con su celular y su NIP entra en «Ya tengo tarjeta» desde cualquier teléfono.
- En **Mi tarjeta** ve sus sellos (de 10), sus cupones con la fecha en que vencen y su **código QR**. Puede descargar el código como imagen y guardarlo en Google Wallet (Android) o en Fotos (iPhone).
- **Mi tarjeta es su cuenta**: arriba ve cuántas compras le faltan para su café gratis, cuántas compras lleva y, si debe algo, cuánto. En **Mis compras** ve sus pedidos (10 por página): fecha, productos, total, estado, si ya está pagado y el sello que le dio. En **Promociones** ve las que marcaste para él (ver Promociones → Para tus clientes), con su código si es cupón. En **Avisos** toca «Activar avisos» para recibirlos en ese celular (en iPhone, desde la app agregada a la pantalla de inicio).
- **Avisos de su tarjeta** (1.22.0): con los avisos activados, el cliente recibe uno solo cuando registras una compra suya («Registramos tu compra»: código del pedido, total, sellos que ganó y cuántos le faltan) y cuando su café gratis está listo. Llegan solos, sin que toques nada:
  - La compra avisa al quedar **Entregado** (en la caja, un pedido en línea o un termo con precio a mano), una sola vez por pedido. Un pedido abierto o Listo todavía no avisa.
  - Si esa compra completa su tarjeta, le llega solo «¡Tu café gratis está listo!» (con la fecha en que vence), no dos avisos.
  - Lo que agregas en Lealtad (**Sellos por compras anteriores** o **Agregar sellos a mano**) manda **un solo aviso** por vez: «Sumamos 3 sellos a tu tarjeta».
  - **Cumpleaños** (1.23.0): el día de su cumpleaños le llega «¡Feliz cumpleaños!» con su café de cumpleaños. El cupón se da a las 00:05, pero el aviso sale a las **9:00**; si das a mano el cupón de un día pasado durante el día, sale en ese momento. Una sola vez por cupón, y no si ya lo usó.
  - No avisan: el canje de su café gratis, deshacer un sello o un canje ni cancelar un pedido.
  - En Avisos el cliente elige qué recibir: **Mis compras, mi café gratis y mi cumpleaños** y **Promociones** (las dos vienen encendidas). Si apaga Promociones, «Avisar a clientes» ya no le llega.
- **Privilegios**: un cliente con tarjeta ve sus sellos, compras y las promociones «Todos los clientes con tarjeta». Si además tiene **Puede pedir en línea** encendido en Clientes, es **socio**: ve la etiqueta «Socio», el botón **Hacer un pedido** (abre su liga), sus pedidos en curso, las promociones «Solo socios» y, en cada cupón, **Usar en mi pedido** (abre su liga con el cupón ya escrito).
- Su liga para pedir sigue funcionando sola, pero **nunca abre Mi tarjeta**: para ver sus compras siempre entra con su celular y su NIP. Desde la liga hay un enlace «Mis compras y promociones».
- Si su celular ya estaba en Clientes, la tarjeta se crea sobre ese cliente: conserva su nombre, su cumpleaños (si ustedes ya lo tenían) y sus pedidos.
- El cliente no puede cambiar su cumpleaños; ustedes sí, al editarlo en Clientes.

**En el mostrador (sección Lealtad)**

- **Escanear QR**: abre la cámara del celular y apunta al código del cliente. También puedes **buscar por nombre** (o parte de él) **o por celular** (completo o sus últimos 4 números).
- **Clientes con tarjeta**: antes de elegir a alguien, Lealtad lista a quienes se registraron, del más reciente al más antiguo, con sus sellos («3 de 10») y cupones. En **Clientes** está la columna **Tarjeta**, la pestaña **Con tarjeta** y el filtro «Tarjeta de lealtad».
- **Registrar venta**: abre la caja con el cliente ya elegido. El sello se agrega solo cuando el pedido queda como **Entregado** (en la caja o en Pedidos). Un pedido sin cliente no da sello.
- **Canjear** un cupón: eliges la bebida y se registra un pedido entregado con esa bebida a $0. Ese café no da sello.
- **Deshacer** un sello o un canje: pide el motivo y queda en la **Bitácora** con quién y cuándo. Si se deshace un sello de una tarjeta que ya se convirtió en café gratis sin usar, ese cupón se anula; si ya se usó, la siguiente tarjeta necesita ese sello de más.
- Si cancelas en Pedidos un pedido entregado, su sello se deshace solo; si era un canje, el cupón vuelve a estar disponible.
- **Compras de antes de la tarjeta**: los pedidos entregados antes de la versión 1.15.0 no dieron sello. En Lealtad, con el cliente abierto:
  - **Sellos de pedidos anteriores** (sale cuando tiene pedidos entregados sin sello): ya vienen todos marcados; quita los que no quieras y toca **Dar sellos**. Un pedido nunca da sello dos veces, y uno cuyo sello deshiciste no vuelve a salir.
  - **Agregar compras a mano**: para compras que no están en Pedidos (de antes de la app, de una libreta). Escribe cuántas, la fecha y una nota; cada una da 1 sello. Salen en Sellos recientes como «Compra a mano» y se deshacen igual.
- **Borrar NIP** (en Lealtad o al editar el cliente): cuando el cliente lo olvidó. Que vuelva a crear su tarjeta en /tarjeta con el mismo celular; sus sellos, cupones y su código QR se quedan.

**Reglas**

- Los sellos que pasan de 10 se quedan en la siguiente tarjeta.
- El **café gratis** vence a los 60 días. El **cupón de cumpleaños** llega solo la madrugada de su cumpleaños (a quien ya haya comprado al menos una vez), una vez al año, y dura 7 días. Quien cumple el 29 de febrero lo recibe el 28 cuando el año no es bisiesto.
- Estas reglas están en `config/cafe.php` › `loyalty`: sellos para el café (10), modo **por compra** o **por bebida**, días de cada cupón y el valor máximo del café gratis (sin límite). Cambiarlas lo hace quien instaló el sitio.

## Promociones

Descuentos que se aplican solos en la caja de **Pedidos** y en los pedidos en línea. **Nueva promoción**:

- **Tipo**:
  - **Porcentaje de descuento**: por ejemplo 10% en todo el menú.
  - **Monto de descuento por pedido**: por ejemplo $20 menos, una vez por pedido (nunca más de lo que cuestan sus productos).
  - **Precio especial**: cada bebida de la promoción cuesta eso, por ejemplo Americano a $25.
  - **2x1, 3x2…**: «Lleva» y «Paga» (2x1 = lleva 2, paga 1). En cada grupo, gratis va la bebida más barata. Puedes mezclar productos: con 2x1 en Latte vainilla y Latte caramelo, uno de cada uno cuenta como par.
- **Todo el menú** o, al apagarlo, los **Productos** que elijas (entran todas sus presentaciones).
- **Cuándo**: días de la semana (sin marcar ninguno = todos los días), **Desde** / **Hasta** (fechas) y **De la hora** / **A la hora**. Lo que dejes vacío no limita.
- **Código de cupón**: vacío = la promoción se aplica sola. Con código = solo cuando lo escriben en la caja o en el pedido en línea. No importan mayúsculas ni espacios.
- **Dónde aplica**: en el panel y en línea, solo en el panel o solo en línea. **Pedido mínimo** y **Máximo de usos** son opcionales (los pedidos cancelados no cuentan como uso).
- **Encendida**: apágala para pausarla. La lista dice si **Aplica ahora**, si es **Hoy, en otro horario**, si está **Programada**, si **Terminó**, si ya no tiene usos o si está **Apagada**, y cuántas veces se usó y cuánto descontó.
- Borrar una promoción no cambia los pedidos que ya la usaron: conservan su descuento y su nombre.
- **Para tus clientes** → **Quién la ve en «Mi tarjeta»**: *Solo socios* (lo que viene marcado en una nueva), *Todos los clientes con tarjeta* o *Nadie*. Las promociones creadas antes de la versión 1.21.0 quedan en *Nadie* hasta que lo cambies. Si es cupón, ellos ven el código. Esto no limita quién puede usarla: el cupón funciona para quien lo escriba.
- **Avisar a clientes** (en la lista, en las promociones que alguien ve y que no han terminado): manda un aviso al celular de quienes la ven, activaron los avisos en Mi tarjeta y dejaron encendido «Promociones». Antes de mandarlo te dice a cuántos clientes y teléfonos llega y el texto que verán. Nunca sale solo: crear o encender una promoción no avisa a nadie. La columna **La ven** dice quién la ve y cuándo mandaste el último aviso.

**Reglas**

- Una bebida recibe **una sola promoción**: si varias aplican, primero va la que más descuenta y las demás aplican a las bebidas que quedan.
- **Un cupón por pedido**. Si el cupón no aplica (no existe, no es su día, no alcanza el mínimo, ya no tiene usos o es para otros productos), la caja y la página lo dicen y el pedido no se guarda con ese código: bórralo o corrígelo.
- Las bebidas con **precio cambiado a mano** (termo) y los **cafés gratis** de la tarjeta no reciben promociones. Si quieres la promoción en una bebida con precio a mano, toca «Usar precio del menú».
- La fecha que cuenta es la del pedido: si editas mañana un pedido del lunes, sigue con la promoción del lunes.

**En la caja**: abajo de los productos ves «Hoy aplica: …», el **Subtotal**, cada promoción con su descuento y el **Total**. Escribe el **Cupón** si el cliente trae uno. **Sin promociones** guarda el pedido a precio de menú. Al ver un pedido, la sección Productos lista sus promociones; en la tabla de Pedidos el total dice «Promo −$40» cuando tuvo descuento. Los cobros y el fiado usan el total con descuento.

**En línea** (desde la liga para pedir de cada cliente): el carrito tiene el campo **Cupón (opcional)** y muestra el descuento antes de tocar «Hacer mi pedido». La página del pedido muestra cada promoción.

## Cobros

- Todos los pagos: fecha, quién pagó (cliente, o el pedido si fue venta de mostrador), monto, forma de pago, quién lo recibió y a qué pedidos se aplicó. Abajo está el total de lo que se ve.
- **Filtros**: fechas (desde, hasta), **Recibió** (cada socio), **Forma de pago** y **Estado** (vigentes o anulados). Sirve para cuadrar quién tiene el efectivo.
- **Registrar abono**: arriba a la derecha, elige el cliente y el monto.
- **Editar**: corrige el monto, la forma de pago, la referencia o la fecha de un cobro, también de un abono a la cuenta. El anterior queda anulado («Corregido: …») y se registra el correcto a nombre de quien lo recibió.
- **Anular**: para un cobro registrado por error o un dinero devuelto. Pide motivo. El cobro no se borra: queda como anulado y sus pedidos vuelven a quedar por cobrar.
- Los cobros no entran al Historial: cada uno guarda quién lo recibió y, si se anuló, quién y por qué.

## Tablero

Es la página de inicio del panel. Se actualiza sola cada minuto.

- **Ventas de hoy** y **Ventas de la semana** (de lunes a hoy), con el número de pedidos. Un toque abre el reporte de ese periodo.
- **Ticket promedio de la semana** (ventas entre pedidos) y su margen bruto.
- **Por cobrar**: lo que falta pagar de los pedidos entregados (fiado y ventas de mostrador sin cobrar). Un toque abre la pestaña Por cobrar de Pedidos.
- **Visitas a la página**: cuántas personas abrieron el menú hoy, en la semana y en el mes, con las vistas de la página, y cuántos pedidos por WhatsApp llegaron en la semana comparados con las visitas (ver «Visitas» abajo).
- **Recibido hoy por socio**: efectivo y transferencias que cobró cada uno hoy. Sirve para cuadrar quién tiene el efectivo.
- **Más vendidos de la semana**: los 5 productos que más vendieron desde el lunes.
- Botones **Nuevo pedido** y **Ver reportes** arriba.

## Reportes

- Arriba eliges el **periodo**: hoy, ayer, esta semana, semana pasada, este mes, mes pasado o **Elegir fechas** (desde, hasta). La semana empieza en lunes.
- Primero salen los totales: ventas, ticket promedio, margen bruto (ventas menos el costo de lo vendido, sin equipo ni gastos fijos), lo cobrado, lo que deben hoy y las visitas a la página.
- Luego seis tablas, cada una con su botón **Descargar CSV** para abrirla en Excel o Google Sheets:
  - **Por día**: pedidos, ventas, costo y margen de cada día.
  - **Por producto**: unidades, ventas, costo, margen y qué parte de las ventas fue de cada producto.
  - **Por presentación**: botellas y vasos, fríos o calientes. Cuántos salieron, para reponer.
  - **Por socio**: las ventas que registró cada uno y el dinero que recibió, en efectivo y por transferencia. El reparto entre socios lo hacen ustedes.
  - **Por forma de pago**: efectivo contra transferencia.
  - **Visitas a la página**: visitas, vistas de la página y pedidos por WhatsApp de cada día, y cuántos pedidos hubo por cada 100 visitas.
- **Qué cuenta**: una venta cuenta el día que se **entregó**; los pedidos cancelados o sin entregar no cuentan. Un cobro cuenta el día que se **recibió**; los anulados no cuentan. Por eso ventas y cobrado de un mismo periodo pueden ser distintos (fiado, abonos).
- Una venta en termo cuenta con el precio que le pusieron en el pedido. El costo es el que tenía la presentación cuando se registró el pedido; si alguna no tenía costo, el reporte avisa porque su margen se ve más alto.

### Visitas

- Se cuentan desde la versión 1.14.0, solo en la página del menú (no en las páginas legales).
- Una **visita** es una persona en un día: si abre la página tres veces el mismo día, es 1 visita y 3 vistas. Si vuelve otro día, es otra visita.
- No cuentan los robots (Google, vistas previas de enlaces de WhatsApp o Facebook, revisiones automáticas del servidor) ni el navegador de alguien que abrió el panel en ese teléfono o computadora.
- No se guarda quién visitó: ni IP, ni navegador, ni cookies. Solo los totales de cada día.
- Dos personas con el mismo modelo de teléfono en la misma red wifi (por ejemplo, la oficina) pueden contar como una sola visita, así que el número puede quedar un poco abajo.
- **Pedidos por WhatsApp** son los pedidos con origen WhatsApp registrados ese día (sin los cancelados). La comparación es aproximada: alguien puede ver el menú un día y pedir otro, o pedir por WhatsApp sin abrir la página.

## Menú

Cada **producto** es una bebida del menú (ej. Latte vainilla). Cada producto tiene una o varias **presentaciones**: la forma en que se vende, con su propio precio.

- **Crear producto**: nombre, categoría, descripción, color de tarjeta, foto y sus presentaciones.
- **Presentaciones**: en cada una eliges el **envase** (Botella, Vaso o Vaso de papel), la **temperatura** (Frío, Caliente o sin indicar), el **precio** y el **costo** (acepta centavos, ej. `20.32`). Debajo del costo se ve el margen: cuánto queda de cada venta.
  - **Encendida**: apágala cuando no haya de esa presentación (ej. sin botellas esta semana). Apagada no aparece en la página; el resto del producto sigue a la venta.
  - **Foto de la presentación** (opcional): por ejemplo, la botella. Sin foto, en la página se usa la del producto.
  - **Agregar presentación** suma otra; con las flechas se cambia el orden; el bote de basura la quita. No puede haber dos con el mismo envase y la misma temperatura.
  - Un producto sin presentaciones encendidas no aparece en la página (así el capuchino y lo caliente en vaso de papel esperan apagados hasta que los vendan).
- **Costo y margen**: el costo es lo que cuesta preparar una pieza (café, leche, envase, merma). Solo se ve en el panel, nunca en la página. Margen = (precio − costo) ÷ precio.
- **La tabla** muestra las presentaciones de cada producto con su precio y su margen, en rojo, ámbar o verde según los niveles de **Sitio › Ventas**. En gris: sin costo o apagada.
- **Disponible** (del producto): apágalo cuando se acabe. Sigue apareciendo en la página, pero con la etiqueta «Agotado» y sin botones para pedirlo. Se puede cambiar directo en la tabla, sin entrar al producto.
- **Categoría** (opcional): escribe o elige una (ej. Cold brew latte, Latte, Clásicos). En la página los productos se agrupan bajo ese título. El orden de las categorías sigue el orden de la tabla: la categoría del primer producto va primero.
- **Varios a la vez**: marca las casillas de varios productos y usa el menú de acciones para **Cambiar categoría**, **Marcar como agotados** o **Marcar como disponibles**.
- **Filtros**: arriba de la tabla puedes ver solo una categoría, o solo los agotados.
- **Editar / Borrar** en cada fila. Borrar un producto borra también sus presentaciones; se puede deshacer desde el Historial.
- **Cambiar el orden**: presiona el botón de flechas ↑↓ arriba de la tabla y arrastra los productos. El orden es el mismo en la página.
- Fotos: JPG, PNG o WebP, máximo 8 MB. Sin foto se muestra un ícono de taza.
- Puedes subir las fotos tal cual salen del teléfono: al guardar se reducen automáticamente (productos y presentaciones a 800 px, portada a 1600 px, logo a 600 px), se giran si el teléfono las guardó de lado y se convierten a WebP, que pesa mucho menos. Una foto de 4 MB queda en unos 30–100 KB.
- **En la página**, cada tarjeta muestra sus presentaciones con su precio y sus botones + y −. El pedido de WhatsApp dice cuál se eligió, por ejemplo «2 x Latte vainilla · Vaso frío ($80)».
- **Ventas en termo**: no son una presentación. En **Pedidos**, regístralas como la bebida en botella, o en vaso si no tiene botella, y cambia el precio a mano.

## Recetas

Empieza vacía: llénala cuando quieras. Las recetas no cambian precios ni costos y solo se ven en el panel.

- **Crear receta**: nombre, la presentación a la que pertenece (opcional), ingredientes, preparación y notas.
- **Archivo** (opcional): sube tu receta como PDF, imagen, Excel o Word (máximo 20 MB). **Descargar** en la tabla lo baja de nuevo.
- Los archivos no se publican en la página y entran en el respaldo diario.

## Historial

Cada vez que alguien guarda algo en Sitio o en el Menú (productos y presentaciones) queda un registro: **cuándo**, **quién**, **qué** y **qué campos** cambiaron. La lista se actualiza sola.

- **Ver** muestra el valor de antes y el de después (las fotos y colores se ven como imagen).
- **Deshacer** regresa los valores de antes de ese cambio. Deshacer también queda registrado, así que se puede deshacer a su vez.
  - Si deshaces la creación de un producto, se borra. Si deshaces un borrado, el producto vuelve en su lugar, con sus presentaciones.
  - Los cambios de una presentación (precio, costo, encendida…) aparecen con el nombre del producto y la presentación, ej. «Latte vainilla · Vaso frío», y se deshacen igual.
- El historial guarda los **300 cambios más recientes**.
- Cambiar el orden del menú no aparece en el historial.
- Los pedidos y los clientes no entran al historial (lo llenarían): cada pedido guarda quién lo registró y, si se canceló, quién y por qué.

## Respaldos

Cada noche (3:00 a.m.) se guarda automáticamente una copia de todo: menú, pedidos, clientes, configuración del sitio, historial, usuarios, fotos y archivos de recetas. Se conservan las de los últimos 14 días. Si algo sale mal y hay que regresar a un día anterior, pídeselo a quien administra el servidor (ver «Restore» y «Deploy on the VPS» en la Part 2).

## Novedades

La lista de versiones del sitio y lo que trajo cada una. El número de la versión actual está debajo del menú lateral.

---

# Part 2 – Developer guide

Laravel 13 + PHP 8.4 on Apache, MySQL 8.4, Filament 5 admin, all in Docker Compose. No Node/Vite build: the public page's CSS and JS are inline in the Blade views, and Filament ships prebuilt assets.

## First run

```bash
cp .env.example .env
# Set DB_PASSWORD and DB_ROOT_PASSWORD in .env (any long random strings), then:
docker compose build
docker compose run --rm --no-deps app php artisan key:generate --show
# Copy the printed "base64:..." value into APP_KEY in .env, then:
docker compose up -d
docker compose exec app php artisan make:filament-user   # needs a real terminal (it prompts)
```

Open http://localhost:8080 and http://localhost:8080/admin.

`make:filament-user` prompts interactively, so it fails without a TTY (CI, scripts, Claude Code's `!`). There, pass `--name`, `--email` and `--password`, and change the password afterwards from the profile menu.

## Everyday commands

```bash
docker compose up -d                    # start
docker compose down                     # stop and remove containers (data volumes stay)
docker compose logs -f app              # follow logs
docker compose restart app              # needed if a mounted file stops refreshing
docker compose exec app sh              # shell inside the container
docker compose exec app php artisan route:list
docker compose exec app php artisan view:clear
```

`exec` runs as root. Prefer `docker compose exec -u www-data -e HOME=/tmp app php artisan …` for commands that write files; the container also re-owns `storage/` to `www-data` on every start, so `docker compose restart app` fixes any permission errors.

## How it fits together

```
Public page  GET /  → MenuController → CafeSettings::all() → home.blade.php
                     └→ CountVisit::terminate() (after the response) → VisitCounter → visit_days + visit_seen
Admin        /admin → Filament panel (AdminPanelProvider)
               Tablero    Pages/Tablero (home)  → Widgets/*  ─┐
               Reportes   Pages/Reportes        → ────────────┴→ App\Support\Reports (read only)
               Pedidos    Resources/Orders      → OrderBook::save() (caja) → orders + order_items
Online order POST /pedido → OnlineOrderController → OrderBook::save() → OrderAlerts (Web Push to staff)
             GET  /pedido/{token}[/estado] → live order page, polled every 5 s
Service wkr  GET  /sw.js, /instalar → PwaController (pwa.sw, pwa.install)
               Clientes   Resources/Customers   → Customer (balance), Registrar abono → Ledger
               Cobros     Resources/Payments    → Ledger::record() / void() → payments + payment_allocations
               Sitio      Pages/ManageSite      → CafeSettings::save()  ─┐
               Menú       Resources/MenuItems   → MenuItem + MenuItemVariant events ─┼→ History (revisions table)
               Recetas    Resources/Recipes     → Recipe (files on the private "local" disk)
               Historial  Resources/Revisions   → History::undo()       ─┘
               Novedades  Pages/Novedades       ← config/changelog.php
Preview      GET /admin/preview → PreviewController: home.blade.php with the unsaved draft
```

- **`App\Support\CafeSettings`**: defaults from `config/cafe.php` merged with the `settings` table (key/value JSON). `all()` returns what the views need; `resolve()` does the same for any state, which is how the preview renders unsaved values. Colors are re-validated as hex before reaching the `<style>` block.
- **`menu_items`** table, `App\Models\MenuItem`: one drink/product (name, category, description, photo, available). Prices live in its presentaciones.
- **`menu_item_variants`** table, `App\Models\MenuItemVariant`: a presentación = container (`pet` Botella, `vaso` Vaso, `vaso_papel` Vaso de papel) × temperature (`frio`, `caliente` or none), unique per product, with `price`, `cost` (admin only, never sent to the public page), optional `image` and `available` (off = not on the page). `CafeSettings::resolve()` keeps only the ones turned on and drops products left without any; the cart is keyed by presentación id. Edited in Menú with a relationship Repeater; the table shows each one's margin, colored by `margin_low` / `margin_mid` (Sitio › Ventas).
- **Starting menu**: `config/cafe.php` `menu` (drinks with their presentaciones, prices and costs from the cost spreadsheet's MEDIA level) is inserted by the migration `2026_12_20_000001_seed_menu` only when `menu_items` is empty, i.e. on a fresh install. `php artisan arcana:cargar-menu` replaces an existing menu with it (asks first; `--force` skips the question). Each deleted product goes to the Historial with its presentaciones, so it can be undone. The migration `2026_12_20_000000` turns each product of an older install into one "Vaso" presentación with its old price and drops `menu_items.price`.
- **`recipes`** table, `App\Models\Recipe`: empty to start with; title, optional presentación, ingredients, steps, notes, and an optional file on the private `local` disk under `recetas/` (`storage/app/private/recetas`), downloaded through the admin only. Deleting or replacing the file deletes the old one.
- **Orders** (1.10.0). Taken in the admin only; the public page still has no forms and sets no cookies.
  - `customers` (`App\Models\Customer`): name, area, phone, notes, `active` (off = not offered in the caja). A customer with orders can't be deleted.
  - `orders` (`App\Models\Order`): unique `code`, optional `customer_id` plus `customer_name` copied at save time, `source` (`panel`, `whatsapp`), `status` (`nuevo` → `listo` → `entregado`, or `cancelado` with `cancel_reason`, `cancelled_at`, `cancelled_by`), `total`, `notes`, `created_by`, `delivered_at`. Never deleted (`OrderResource::canDelete()` is false); `nuevo`, `listo` and `entregado` orders can be edited (1.24.0; `OrderBook::lockedReason()` refuses `cancelado` orders and free coffee canjes, i.e. orders with a line in `rewards.order_item_id`). An edited delivered order keeps `delivered_at`; the `Order::saved` rebalance updates `paid` and the customer's balance; `OrderBook::save()` refuses to change the customer of a delivered order with live sellos and calls `Loyalty::orderEdited($order, $stampsBefore, $customerBefore)`, which stamps a counter sale that got a customer and otherwise applies only the difference of `stampsFor()` (drink mode), so a sello undone by hand stays undone. No aviso is sent for an edited delivered order. A sale counts on `delivered_at` (`Order::sold()` = `entregado`).
  - `order_items` (`App\Models\OrderItem`): copies of the product name, container and temperature, `list_price` (menu price when added), `unit_price` (editable: thermo sales are recorded as the bottle or cup item at the thermo price), `unit_cost`, `qty`, `line_total`. `menu_item_variant_id` is set to null if the presentación is deleted; the copies keep past sales intact.
  - `App\Support\OrderBook::save()` is the only writer: from the caja it takes only `qty` and `unit_price` per line and copies everything else from the menu server-side (new lines) or keeps the stored copies (existing lines). Validation errors use `lines`, `lines.{n}.qty`, `lines.{n}.unit_price`.
  - `App\Support\OrderTotals` does all the money math in whole centavos (`line()`, `total()`, `cost()`, `format()`); use it for reports too.
  - `App\Support\OrderCode` makes codes like `A-1220-7K`: prefix (`order_code_prefix`, Sitio › Ventas), month and day, 2 characters from an alphabet without 0/O/1/I/L (3 after repeated clashes).
  - The caja (`Resources/Orders/Pages/RegisterOrder`, view `resources/views/filament/orders/register.blade.php`) is a custom Filament page: product buttons and cart are plain Livewire with inline CSS; customer, source and notes are a Filament form. Orders and customers are not recorded in the Historial.
  - **Pegar de WhatsApp** (1.12.0): a header action on Nuevo pedido (`CreateOrder::applyPaste()`; the list's button opens `/admin/pedidos/nuevo?action=pasteWhatsApp`, Filament's default-action URL, which opens it on load). `App\Support\WhatsAppOrder::parse()` reads the message (bullet lines `qty x Product · Presentación ($line total)`, `*Total*`, `Código de pedido:`, `Nombre:`, `Notas:` to the end; strips WhatsApp's `[time] Sender:` copy prefix and direction marks; accepts messages from before 1.9.0 without presentación or code). `draft()` matches products by name (case and accents aside), the presentación by container/temperature words (or the first one on, with a warning), uses today's menu prices, matches one active customer by name, and returns warnings in Spanish (price differs, not in the menu, switched off, presentación missing or unknown, duplicate name, code already used, total differs). Nothing is saved until they press a save button; the code goes to `OrderBook::save()` as `data['code']` and is kept on a new order only when it's a valid code no other order has.
  - **Order code from the page**: the cart script makes `prefix-MMDD-XXX` (3 characters from `OrderCode::ALPHABET`, `crypto.getRandomValues`, month and day in `app.timezone`) on the first send and keeps it in memory while the page is open, so sending the same cart twice repeats the code and the paste warns. `CafeSettings::resolve()` passes `order_code_prefix` (re-validated) and `timezone` to the view. No cookies, storage or server writes.
- **Payments** (1.11.0, «Cobros y fiado»). `App\Support\Ledger` is the only writer of `payments`, `payment_allocations`, `orders.paid`, `customers.balance` and `customers.owing_since`.
  - `payments` (`App\Models\Payment`): `customer_id` (null for a counter sale), `order_id` (null for an abono to the account), `amount`, `method` (`efectivo`, `transferencia`), `reference`, `paid_at`, `received_by` (the logged-in user), and `voided_at` / `voided_by` / `void_reason`. Never changed in place or deleted; `Ledger::void()` annuls one. `Ledger::correct($payment, $data, $userId)` («Editar cobro», 1.24.0) annuls it with `void_reason` «Corregido: $40 → $50[, Efectivo → Transferencia, referencia, fecha][. note]» and records a new cobro for the same order (or account) with `received_by` of the original, through `record()` (same validation: a counter sale can't pass its total); same minute keeps the original `paid_at`; nothing changed returns the same cobro. A cobro of a cancelled order with a customer is re-recorded as that customer's money (`order_id` kept); a cancelled counter sale's cobro can only be annulled. A cobro for an order of a customer gets that `customer_id`; `OrderBook::save()` refuses to change the customer of an order that has cobros.
  - `payment_allocations` (`App\Models\PaymentAllocation`): how each cobro is spread over orders. Derived data: `Ledger::rebalanceCustomer()` rewrites all of a customer's allocations in centavos whenever an order's `total`, `status` or `customer_id` changes (`Order::saved` event) or a cobro is recorded or annulled. Order: a cobro goes first to its own order, then what's left of every cobro (oldest `paid_at` first) goes to delivered orders oldest first, then to open ones; cancelled orders take nothing; leftovers are money in the customer's favor. A counter sale only takes its own cobros, which can't exceed what's left of it.
  - `orders.paid` = sum of its allocations; `Order::paymentStatus()` is `pagado`, `parcial`, `pendiente` (or null when cancelled); `Order::toCollect()` = delivered with `paid < total`. `customers.balance` = owed on delivered orders minus leftover credit (> 0 debe, < 0 a favor); `owing_since` = `delivered_at` of the oldest unpaid one.
  - `customers.credit_limit` is optional: `Ledger::limitWarning()` compares it with balance + unpaid open orders + the order being taken and only warns.
  - `Ledger::deliverAndPay()` («Entregado y pagado»), `payRemaining()`, `record()` (validates amount > 0 with 2 decimals, method, no future date) and `exposure()`.
  - `php artisan arcana:recalcular-saldos` rebuilds every allocation, `orders.paid` and balance from the cobros (a check after a restore; the panel keeps them current on its own). The migration `2026_12_21_000000` starts existing customers with what they had delivered as owed, since there were no cobros before 1.11.0.
- **Reports** (1.13.0, «Tablero y reportes»). `App\Support\Reports` only reads. `Reports::forPreset($preset, $from, $until)` builds a range in `app.timezone` (`hoy`, `ayer`, `semana` and `semana_pasada` starting Monday, `mes`, `mes_pasado`, `rango`; swapped dates are put in order, ranges are cut at `MAX_DAYS` = 400). Sales are `Order::sold()` by `delivered_at`; cobros are `Payment::valid()` by `paid_at`; cost is each line's `unit_cost` × `qty` (a null cost counts 0 and is reported as `missing_cost`). Everything is summed in centavos in PHP, so SQLite and MySQL give the same figures. `summary()`, `owed()` (delivered orders' `total − paid`, independent of the range) and five tables (`byDay`: every day up to today; `byProduct`: by the line's copied name; `byPresentation`; `byPartner`: orders by `created_by` + cobros by `received_by`, every user plus «Sin usuario»; `byMethod`), each `['key', 'title', 'columns' => [key => [label, type]], 'rows', 'total']` with raw values. `display()` formats for the page; `raw()` / `csv()` for the download (UTF-8 BOM, comma separated, `1234.50`, percentages as `55.0`, text starting with `= + - @` prefixed with `'`).
  - `Pages/Tablero` extends Filament's `Dashboard` (route `/admin`, the panel's `homeUrl`); widgets in `app/Filament/Widgets` (`discoverWidgets`): `SalesStatsWidget` and `VisitsStatsWidget` (stats), `CashTodayWidget` and `TopProductsWidget` (view `filament.widgets.report-table`), polling every 60 s. `Pages/Reportes` (`/admin/reportes?periodo=…&desde=…&hasta=…`, Livewire `#[Url]` properties) renders `filament.pages.reportes`; table markup is shared in `filament.reports.table`. «Descargar CSV» calls `downloadCsv($table)`, a Livewire `streamDownload` (no route, no new package).
- **Visits** (1.14.0). `App\Support\VisitCounter`, called from the terminable middleware `App\Http\Middleware\CountVisit` on the `home` route only (GET `/`, status 200). `counts()` skips non-GET, empty or bot User-Agents (`VisitCounter::BOTS`: crawlers, link-preview fetchers such as `facebookexternalhit` and `WhatsApp/`, monitors, headless browsers, curl and other HTTP libraries, so `deploy/bin/health` and CI never count), requests whose `Accept` lacks `text/html`, prefetches (`Sec-Purpose`/`Purpose`), and requests carrying the admin's session cookie (`config('session.cookie')`; public routes have no session, so only its presence is checked). `terminate()` runs after the page has been sent, so the write never delays it; `record()` catches everything and `report()`s it.
  - `visit_days` (`day` primary key, `visitors`, `views`, `salt`): the day's first visit inserts the row with a random 32-byte `salt`. A visitor is `hash_hmac('sha256', ip."\n".userAgent, salt)` in `visit_seen` (`day`, `hash`, composite primary key); `insertOrIgnore` tells a new visitor from a repeat. The IP is `CF-Connecting-IP` when the direct peer (`REMOTE_ADDR`) is a private or loopback address (cloudflared on the Docker network), else `$request->ip()`.
  - `forgetBefore($day)` deletes `visit_seen` rows and clears `salt` for earlier days; it runs on the first visit of each day and from the schedule (`arcana:olvidar-visitantes`, 00:10, registered in `ArcanaServiceProvider`, run by the `schedule:run` cron that `deploy/bin/install` adds). After that only the daily counts remain.
  - `Reports::byVisits()` (table `visitas`) lists every day of the range with `visitors`, `views`, `whatsapp` (orders with `source = whatsapp`, not cancelled, by `created_at`) and `rate` = whatsapp / visitors; `visitSummary()` is its total row.
- **Loyalty** (1.15.0, «Tarjeta de lealtad»). `App\Support\Loyalty` is the only writer of `stamps`, `rewards` and `loyalty_log`.
  - `customers` gained `phone` unique (normalized to 10 digits by `Customer::normalizePhone()` on every save; the migration normalizes existing rows and stops with a message if two customers share a number), `birth_day`, `birth_month`, `qr_token` (64 random characters, unique, set on create and for existing rows by the migration, never changed: a future Google/Apple Wallet pass can carry it), `pin` (hashed), `remember_token`, `registered_at`. `Customer` is `Authenticatable` with the NIP as its password (`getAuthPasswordName()`), on the `customer` guard that `ArcanaServiceProvider::register()` adds to the skeleton's auth config.
  - `stamps`: `customer_id`, `order_id` (null for a purchase added by hand, 1.16.0), `seq`, `purchased_on`, `note`, `created_by`, `voided_at`/`voided_by`/`void_reason`; unique (`order_id`, `seq`). `Order::saved` calls `Loyalty::orderSaved()`: a change to `entregado` with a customer runs `stampOrder()` (1 sello per order in mode `purchase`, 1 per paid unit in `drink`; lines paid with a coupon count for nothing); a change to `cancelado` voids its sellos and releases any coupon redeemed on it. Progress is always counted from live rows (`Loyalty::progress()`), never stored.
  - `rewards`: `type` (`free_coffee`, `birthday`), `period` (card number or year; unique with `customer_id` and `type`), `expires_at`, `redeemed_at`/`redeemed_by`, `order_item_id` (unique: one coupon per line), `voided_at`/`void_reason`. `syncCoupons()` makes sure every full card (live sellos ÷ `stamps_needed`) has its coupon, reviving a voided one, and voids unused coupons of cards no longer full; a used one stays and `progress()['owed']` counts the sellos to win back. `redeem()` locks the coupon, saves an order through `OrderBook::save()` with one line at $0 (or price − `free_coffee_max`), links the line before delivering it (so it earns no sello), then a conditional update (`whereNull('redeemed_at')`) plus the unique key stop a double canje. `undoRedemption()` clears it and cancels that order.
  - Purchases from before the tarjeta (1.16.0): `unstampedOrders()` = the customer's `entregado` orders with no stamp row at all (a voided one counts, so an undone order isn't offered again) that would earn one; `stampPastOrders()` runs `stampOrder()` on the chosen ones (same unique key, only that customer's delivered orders) and logs `past_orders_stamped`. `addManualStamps($customer, $count, $day, $note, $userId)` (1 to `MAX_MANUAL` = 50, no future day) inserts stamps with `order_id` null, `purchased_on` and `note`, logs `manual_stamps` and runs `syncCoupons()`. Every stamp has `purchased_on` (an order's delivery day). Lealtad actions `pastOrders` and `manualStamps`.
  - Who has a card (1.17.0): `Customer::withCard()` / `withoutCard()` (`registered_at` and `pin` set), `withLoyalty()` adds `live_stamps`, `cards` and `coupons` counts for lists, `loyaltyLabel()` and `Loyalty::progressFromCounts()` turn them into «3 de 10 · 1 cupón». Clientes: column `Tarjeta` (links to Lealtad), tab `con_tarjeta`, filter `card`, phone searchable. Lealtad without a customer lists the newest 50 cardholders; `search()` takes a name (2+ letters, `LIKE %term%`) or a phone (4+ digits, no letters).
  - `birthdayCoupons($day)`: customers whose `birth_month`/`birth_day` is today (and 29 Feb on 28 Feb of a non-leap year) with at least one `entregado` order; one per year by the unique key; valid `birthday_days` days counting the birthday. Command `arcana:cupones-cumpleanos [--fecha=AAAA-MM-DD]`, scheduled daily at 00:05 in `app.timezone` in `ArcanaServiceProvider`.
  - `loyalty_log`: `stamp_voided`, `manual_stamps`, `past_orders_stamped`, `reward_voided`, `reward_redeemed`, `redemption_undone`, `birthday_changed` (staff edits, from `Customer::updated`), `pin_reset`, `card_linked`, with `user_id`.
  - Customer pages: `App\Http\Controllers\CardController` at `/tarjeta` (GET: sign-up + login without a session, «Mi tarjeta» with one), `POST /tarjeta/registro` (`throttle:tarjeta-registro`, 30/h per IP: an office shares one), `POST /tarjeta/entrar` (`throttle:tarjeta-entrar`, 5/min per phone + IP and 60/h per IP), `POST /tarjeta/salir`, `GET /tarjeta/qr.png` (the token only). These are the only public routes with the `web` session and CSRF. `App\Http\Middleware\CardSession`, prepended to the `web` group, renames the session cookie (`…_tarjeta`) and sets its path, and the cookie jar's, to `/tarjeta`, so `/` still never receives a cookie (and `VisitCounter` keeps counting customers). Views `resources/views/tarjeta/*`, styles in the layout's `<style>` block, `errors/419` and `errors/429` in Spanish. Login always uses «remember me».
  - Staff page: `App\Filament\Pages\Lealtad` (`/admin/lealtad?cliente=ID`). Camera scanning in `filament.pages.lealtad` uses the browser's `BarcodeDetector` or, when missing (iPhone Safari), `public/assets/js/jsQR.js` (jsQR 1.4.0, Apache-2.0, loaded on demand). `scanned()` and `search()` share a limit of 30 per minute per user. «QR para clientes» streams a PNG of `route('card')`, built from `APP_URL`. `CreateOrder` reads `?cliente=` to start the caja with that customer.
  - QR images: `App\Support\QrImage` (`chillerlan/php-qrcode` ^5, installed in `docker/Dockerfile`; PNG via GD, SVG inline).
  - Rules in `config/cafe.php` › `loyalty`: `stamps_needed` (`CAFE_LOYALTY_STAMPS`, 10), `stamp_mode` (`CAFE_LOYALTY_MODE`, `purchase` | `drink`), `free_coffee_days` (60, null = never expires), `birthday_days` (7), `free_coffee_max` (null = any drink).
  - The Aviso de privacidad default (`resources/legal/aviso-de-privacidad.md`) covers the tarjeta; `config/cafe.php` › `legal.name` is now Arcana Brew. The migration replaces a stored `privacy_text` only if it is exactly the 1.14.0 default, and a stored `legal_name` only if it is still «Ochoa Real Estate Services».
- **Online orders and avisos** (1.18.0; only for chosen customers since 1.19.0). There is still no session or cookie on any public route except `/tarjeta`.
  - «Mi tarjeta» as the customer's account (1.21.0): `CardController::show` adds their orders (`simplePaginate(10)`, fragment `#compras`, live stamps counted per order), delivered-order count, balance, open online orders (tracking links), `Promotion::shownTo($customer)` and promo avisos. Socio = `Customer::isPartner()` (= `canOrderOnline()`, the Clientes switch): the «Pedir» box links to their `/pedir/{key}` (with `?cupon=CODE` for a coupon; the cart script fills the coupon field from it), plus socio-only promotions. The ordering link never signs in (it stays cookie-free); `/pedir/{key}` links to `/tarjeta`. `promotions.audience` (`null` = hidden, `card`, `partners`; null for rows made before 1.21.0, form default `partners`) and `promotions.announced_at`. Promo avisos: `customer_push_subscription` pivot, `POST /tarjeta/avisos` and `/tarjeta/avisos/quitar` (JSON with the CSRF token, `throttle:pedido-avisos`, up to `PromoAlerts::MAX_PHONES` = 5 phones per customer); the page compares the browser's endpoint SHA-256 with `endpoint_hash` to show on/off. `App\Support\PromoAlerts` (recipients by audience, with card, active; message; `announce()` sends with `defer()` and TTL 1 day) behind the «Avisar a clientes» table action in Promociones (confirmation shows who it reaches). `OrderAlerts::prune()` keeps phones with promo avisos. Card avisos (1.22.0): `App\Support\CardAlerts`, called by `Loyalty` (the only writer of sellos/cupones). `Loyalty::orderSaved()` → `stamp()` (private; `stampOrder()` wraps it) returns the sellos added and the coupons `syncCoupons()` issued → `CardAlerts::purchase()`: «Registramos tu compra» (tag `compra-{code}`, TTL 12 h, `#compras`), or only «¡Tu café gratis está listo!» when the purchase completed a card (tag `cafe-gratis-{reward}`, TTL 3 days, `#cupones`). `stampPastOrders()` and `addManualStamps()` call `CardAlerts::stampsAdded()` once per batch. Nothing for canjes (0 sellos), undo or cancel. Birthday coupons (1.23.0): `CardAlerts::birthdays()` sends «¡Feliz cumpleaños, {nombre}!» (tag `cumple-{reward}`, TTL 12 h, `#cupones`) for birthday rewards issued in the last 2 days that are still available and have no `rewards.notified_at`; each is claimed with a conditional update before sending (once, phones or not). Scheduled `arcana:avisos-cumpleanos` at 09:00 app time zone (the coupons are issued at 00:05); `arcana:cupones-cumpleanos` also calls it when it issued coupons between 9:00 and 21:00 (`CardAlerts::daytime()`). Same switch as purchases (`alert_purchases`). Recipients: the customer's `customer_push_subscription` phones, only with a valid card, `active` and `customers.alert_purchases`. The message is built and sent inside `DB::afterCommit()` (a rolled-back sale sends nothing), then `defer()`. Each order's sellos are unique (`order_id` + `seq`), so an order never sends twice. `customers.alert_promos` filters `PromoAlerts::customers()`. Both columns default true; `POST /tarjeta/avisos/tipos` (`CardController::alertChoices`, JSON `purchases` / `promos` booleans) sets them from the checkboxes in Mi tarjeta › Avisos. Tests: `tests/Feature/CardAlertsTest.php`. `GET /tarjeta/app.webmanifest` (cookie-free) makes the home-screen app open on `/tarjeta`, which iPhone needs for avisos.
  - Who may order: `customers.online_ordering` (switch in Clientes, default off) and `customers.order_key` (40 random characters, unique, made by `Customer::saving` the first time the switch is on, kept while it's off, replaced by `renewOrderKey()` / «Cambiar liga»). `Customer::forOrderKey()` only finds a customer that is `online_ordering`, `active` and has that key. `GET /pedir/{key}` (`OnlineOrderController::partner`, `NoIndex`, `CountVisit`) renders `home` with `$partner`: the cart shows «Pides como …» and «Hacer mi pedido»; the page has `robots noindex`, no canonical, `og:url` = `/`, `<meta name="referrer" content="no-referrer">` and its own manifest, `GET /pedir/{key}/app.webmanifest` (`SeoController::manifest($settings, $startUrl)`: `id` and `start_url` = the link), so the installed app opens on the link. `/` shows WhatsApp only. «Mi tarjeta» links to the link when the customer can order.
  - `App\Http\Controllers\OnlineOrderController`, all in the cookie-free route group: `POST /pedido` (`throttle:pedido-nuevo`: 40/h per IP, 10/h per key) takes JSON only (`$request->isJson()`, 415 otherwise, so a form on another site can't post), a `website` honeypot, `key` (403 unless `Customer::forOrderKey()` finds the customer), `notes` and `lines[{id, qty}]` (presentación id). Prices come from `menu_item_variants.price`; the presentación and its product must be `available`. Limits in `config/cafe.php` › `online` (`max_lines`, `max_qty`, `max_open_per_customer`, `poll_seconds`, `alerts_poll_seconds`). The order is saved through `OrderBook::save()` with `source = web`, the customer's `customer_id` and name from Clientes, then gets `public_token` (40 random characters) and `customer_phone` (the customer's). Answers `201 {code, url, token}`.
  - `GET /pedido/{token}` (view `pedido/show`, `NoIndex`), `GET /pedido/{token}/estado` (JSON, `throttle:pedido-estado` 300/min per IP), `POST /pedido/{token}/cancelar` (only while `nuevo`; `cancel(..., null)`), `POST /pedido/{token}/avisos` and `/avisos/quitar` (`throttle:pedido-avisos`). The token in the address is the only key. The page polls `/estado` every `poll_seconds` while visible and the order is open, and also refreshes when the service worker relays a push. Real time is polling on purpose: no websocket server or extra process behind the Cloudflare tunnel.
  - `orders` gained `public_token` (unique), `customer_phone`, `ready_at` (set by `markReady()`). `Order::SOURCES` gained `web` («En línea»). The admin's Pedidos table polls every 10 s (`->poll('10s')`).
  - The cart (`home.blade.php`): on a customer's link with `online_orders` on (Sitio › Ventas, `CafeSettings` default true) it shows «Hacer mi pedido» above the WhatsApp button (kept as is) and sends `key`. Orders placed from the phone are kept in `localStorage` (`arcana.pedidos`) and feed the «Tu pedido va en curso» banner (12 h) on `/` and on the link.
  - **Avisos de pedidos** (`App\Filament\Pages\AvisosPedidos`, `/admin/avisos-de-pedidos`, view `filament.pages.avisos-pedidos`): a Filament table of `source = web` orders of the last `DAYS` (7) days, `->poll()` every `alerts_poll_seconds`, unseen rows with the class `arcana-unseen`, navigation badge = `Order::unseen()->count()`. `orders.seen_at` / `seen_by` (one «seen» for the whole team) are written by `Order::markSeen()` straight to the table (no model events, `updated_at` unchanged): «Visto», «Marcar todo como visto», «Abrir» / tapping the row, and `ViewOrder::mount()`. The page script watches `data-arcana-unseen` after each poll to put the count in the tab title and, when «Sonido» is on (`localStorage` `arcana.avisos.sonido`), beep with Web Audio and vibrate. The 1.19.0 migration marks earlier online orders as seen.
  - **Web Push** (`App\Support\WebPush`, no package): VAPID ES256 JWT signed with `openssl_sign` (DER → raw r|s), payload encrypted per RFC 8291 `aes128gcm` (ephemeral P-256 key, `openssl_pkey_derive`, `hash_hkdf`, AES-128-GCM, one 4096-byte record). Checked in `tests/Feature/WebPushTest.php` by decrypting as the phone does and verifying the signature with the public key; it was also cross-checked against the `http_ece` reference library during development. Keys in `config/cafe.php` › `push` (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, optional `VAPID_SUBJECT`, default `APP_URL`). `php artisan arcana:claves-avisos` prints a new pair. Without keys `WebPush::configured()` is false and nothing is offered or sent.
  - `push_subscriptions` (`App\Models\PushSubscription`): `endpoint` + `endpoint_hash` (unique), `public_key`, `auth_token`, `user_id` (staff), `device`. `fromBrowser()` only accepts endpoints on the known push services (`PUSH_HOSTS`: FCM, Apple, Mozilla, Windows), so the server never posts anywhere else. `order_push_subscription` links a phone to the orders it follows. 404/410 from the push service deletes the row.
  - `App\Support\OrderAlerts` (called from `Order::saved`, `OrderBook::save()` and the controller; sends with `defer()` after the response): new online order and customer cancel → every staff subscription (TTL 10 min, opens `/admin/pedidos/{id}`); `listo`, staff cancel and a change of products/total of an open online order → the order's subscriptions. Orders taken in the admin send nothing. `prune()` (schedule `arcana:limpiar-avisos`, 03:30) unlinks orders closed for 2 days and deletes customer phones that follow nothing.
  - Admin head: render hook `HEAD_END` → `filament.head-icons` (favicon, `apple-touch-icon`, `apple-mobile-web-app-title`, manifest `/admin/app.webmanifest` = `SeoController::adminManifest()`, start_url `/admin`, public and cookie-free like the other manifests). Without the `apple-touch-icon` iOS draws the title's first letter (T for Tablero) on the home screen (1.21.1).
  - Staff bell: render hook `USER_MENU_BEFORE` → `filament.push-bell`; routes in the panel's `authenticatedRoutes()`: `POST /admin/avisos` (saves `user_id`, sends a test aviso), `/admin/avisos/quitar`, `/admin/avisos/estado` → `App\Http\Controllers\AdminPushController`.
  - Shared browser code `public/assets/js/avisos.js` (register `/sw.js`, ask permission only on a tap, subscribe). `/sw.js` (`PwaController::worker`, view `pwa/sw`, `Service-Worker-Allowed: /`, `no-cache`) shows the notification, focuses or opens its URL (same origin only) and serves a small offline page for navigations; it caches nothing. `/instalar` (`pwa/install`) is the Android/iPhone install guide, with Chrome's `beforeinstallprompt` button. The manifest gained `id` and `scope`.
- **Promociones** (1.20.0). `promotions` (`App\Models\Promotion`): `type` `percent` | `fixed` | `price` | `bogo` (`buy_qty`/`pay_qty`), `value`, `all_items` or `menu_item_promotion`, `code` (cupón, stored upper-case without spaces, unique), `days` (ISO weekdays JSON, null = all), `starts_on`/`ends_on`, `time_from`/`time_until` (app time zone; a range past midnight wraps), `min_total` (order subtotal), `max_uses` (orders not cancelled), `channel` `all` | `panel` | `online`, `active`. Admin: `App\Filament\Resources\Promotions` (`/admin/promociones`).
  - `App\Support\Promotions::calculate($lines, $coupon, $at, $channel, $orderId)` is pure: automatic promos (no code) that run at `$at` plus the coupon, applied greedily: the one saving the most on the units still free goes first, each unit gets at most one promo. Units with a hand-edited price (`list_price` ≠ `unit_price`) or $0 are never eligible. `percent`/`fixed` are spread over the units by price (largest remainder, to the centavo); `bogo` sorts units by price and frees the cheapest of each full group. A coupon that can't be used or saves nothing returns `coupon_error`.
  - `OrderBook::save()` takes `coupon_code` and `promos_off` (left out on edit = kept) and calls `Promotions::applyTo($order)` before `OrderTotals::refresh()`: it writes `order_items.discount`, replaces `order_promotions` (name/code copy, `amount`) and sets `orders.discount`; a `coupon_error` is a `ValidationException` on `coupon`, which rolls the save back. `line_total = qty × unit_price − discount` and `orders.total` is net, so the Ledger, fiado, reports and the product tables all use the net figure; `Order::subtotal()` = total + discount, `OrderItem::gross()` = before promos. `$at` is the order's `created_at`, so edits keep the day's promos. `Loyalty::redeem()` saves with `promos_off`.
  - Caja (`RegisterOrder`): `$coupon`, `$promosOff`, `promoPreview()` (same calculation), view rows Subtotal / promos / Total and «Hoy aplica». Online (partner links only): `POST /pedido` takes `coupon`; `POST /pedido/cotizar` (`throttle:pedido-cotizar` 60/min per IP, JSON only, needs the partner's `key`, saves nothing) answers `{subtotal, discount, discounts[], total, coupon_error}` for the cart; `/pedido/{token}` and `/estado` add `discounts`. Reportes table `promocion` (delivered orders of the range, from `order_promotions`).
- **Time zone**: the skeleton's `config/app.php` fixes `UTC`. `App\Providers\ArcanaServiceProvider` sets `app.timezone` and PHP's default zone from `config('cafe.timezone')` (`APP_TIMEZONE`, default `America/Mexico_City`), so "Hoy", order codes and `delivered_at` use local time. Timestamps written before 1.10.0 (Historial, settings) were stored in UTC and now display 6 hours later than they happened.
- **History** (`App\Support\History`, `revisions` table): records `{field: [old, new]}` for every settings save and product or presentación create/update/delete (subjects `sitio`, `producto`, `presentacion`; sort-only updates are skipped). A product delete also stores its presentaciones (`variants`), so undo brings them back. `undo()` applies the old side and records itself as `restored`. Keeps the newest 300 revisions. Revisions from before 1.9.0 may hold a product `price`: it's shown but no longer undone.
- **Uploads** go to the `public` disk under `cafe/`. A file is deleted only when neither the live site nor any kept revision references it, so undoing a photo change brings the photo back.
- **Live preview** (`App\Filament\Concerns\HasLivePreview`): fields are `live(debounce: 600)`; on each change the page caches its draft per user (`arcana-preview:{id}`, 2 h) and dispatches `arcana-preview-refresh`, which reloads the iframe (`resources/views/filament/live-preview.blade.php`). Fresh uploads are previewed through Livewire's signed temporary URL.
- **Photo optimization** (`App\Support\ImageOptimizer`, PHP's GD + EXIF extensions): admin uploads are saved through `saveUploadedFileUsing()`, which applies the EXIF rotation, scales the longest side down (menu 800 px, hero 1600 px, logo 600 px) and re-encodes as WebP (quality 82, keeps transparency). Files GD can't handle, or above 50 MP (memory guard; `memory_limit=512M`), are stored unchanged. The favicon is never converted.
- **Spanish UI**: `APP_LOCALE=es` (Filament ships Spanish), plus `lang/es/validation.php` for Laravel's validation messages.

## Changing code

Not bind-mounted, so they need a rebuild: `app/Console/Commands` (1.9.0, `arcana:recalcular-saldos` in 1.11.0, `arcana:cupones-cumpleanos` in 1.15.0, `arcana:claves-avisos` in 1.18.0), `app/Providers/ArcanaServiceProvider.php` (1.10.0; the `pedido-cotizar` limit in 1.20.0) and the migrations (1.21.0 adds one: `promotions.audience`, `announced_at`, `customer_push_subscription`; 1.22.0 adds `customers.alert_purchases` and `alert_promos`; 1.23.0 adds `rewards.notified_at`). 1.15.0 also adds a composer package (`chillerlan/php-qrcode`), so it needs a rebuild.

Bind-mounted, so edits show on refresh: `tests/`, `phpunit.xml`, `phpunit.mysql.xml`, `phpunit.dusk.xml`, `resources/views`, `routes/web.php`, `config/cafe.php`, `config/changelog.php`, `lang/`, `public/img/`, `app/Filament`, `app/Models`, `app/Support`, `app/Providers/Filament`, and the controllers listed in `docker-compose.yml`.

Anything else needs a rebuild (new migrations, composer packages, `bootstrap/providers.php`, the Dockerfile):

```bash
docker compose up -d --build
```

Migrations run automatically on container start (`docker/entrypoint.sh`).

Laravel is pinned to `^13.0` in the Dockerfile so rebuilds can't jump to a major Filament doesn't support yet.

## SEO endpoints

All generated from the admin data (`App\Http\Controllers\SeoController`, `App\Support\StructuredData`), so they stay current without editing files:

| URL | What |
| --- | --- |
| `/robots.txt` | Allows everyone except `/admin` and `/livewire`; explicit groups for AI search/agents (OAI-SearchBot, ChatGPT-User, PerplexityBot, FirecrawlAgent, AndiBot, ExaBot), AI training (GPTBot, Google-Extended, CCBot, plus `Allow: /llms.txt`) and Googlebot/Bingbot; points to the sitemap. The skeleton's static `public/robots.txt` is deleted in the Dockerfile |
| `/sitemap_index.xml` → `/sitemap.xml` | Home, aviso de privacidad, términos, with `lastmod` from the settings/menu and the home page images (Google image sitemap) |
| `/llms.txt` | Markdown summary for AI assistants: description, menu with prices (and sold-out items), hours, address, WhatsApp, profiles |
| `/site.webmanifest` | Name, colors and the 192/512 icons |
| Home page | `<link rel="canonical">`, `lang="es-MX"`, JSON-LD `@graph` with `CafeOrCoffeeShop` (address, phone, map, profiles, price range, `hasMenu` with sections per category and MXN offers) and `WebSite` |
| `/aviso-de-privacidad`, `/terminos` | Markdown from the admin rendered with `Str::markdown` (HTML escaped, unsafe links dropped) |

Also: `/admin` sends `X-Robots-Tag: noindex, nofollow`; public pages set **no cookies** (session/CSRF middleware removed from those routes in `routes/web.php`); missing pages get a branded Spanish 404 with `noindex`; fonts are self-hosted (`public/assets/fonts`, OFL) and preloaded; Apache sends long cache headers for uploads and fonts (`docker/apache/000-default.conf`).

Placeholder social links (`https://instagram.com/`, `https://tiktok.com/@`) are left out of the structured data and `llms.txt`; set real profiles or empty them in Sitio → Negocio.

**Needs the live domain:** HTTPS and HTTP→HTTPS / www redirects, Search Console (domain property) and Bing Webmaster Tools with the sitemap, PageSpeed on the real URL, and any crawl/backlink tools.

## Tests and CI

```bash
docker compose exec -u www-data -e HOME=/tmp app php artisan test
```

Feature tests in `tests/Feature/` (public page, presentaciones and costs, settings, Historial/undo, photo optimizer, admin pages and forms via Livewire, Recetas, live preview, the starting menu, `arcana:cargar-menu`, the migration of older menus, `OrdersTest`: the caja, price and cost copies, editing, statuses and cancelling, codes, the "Hoy" tab in local time, money math and customers, `PaymentsTest`, `WhatsAppPasteTest`: reading pasted messages, the draft and its warnings, the code kept or replaced, and the paste action, and `ReportsTest`: each report's figures by delivery day in local time, ranges, CSV, the Reportes page and the Tablero widgets, `VisitsTest`: what counts as a visit, bots and admins left out, nothing personal stored, the tunnel's real IP, yesterday's hashes forgotten, a failing write not breaking the page, and the visits report, `LoyaltyTest`: reaching 10 sellos, carry-over, an order never stamped twice, a coupon never redeemed twice, the free coffee earning no sello, undoing sellos and canjes with the log, cancelled orders, the birthday coupon with 29 February and its schedule, staff-only access, the Lealtad page and the migration, and `CardPagesTest`: sign-up, linking an existing customer, login, rate limits, the cookie kept under `/tarjeta`, the QR holding only the token, and a NIP erased by the staff, `OnlineOrdersTest`: ordering from the page with menu prices, refused orders, the per-phone limit, the Sitio switch, linking a customer by phone, the live page following the staff, the customer's cancel, avisos to staff and customer decrypted as the phone would, the bell, clean-up, the service worker and the install guide, `PromotionsTest`: 2x1 with the cheapest free, percent, fixed and special price, days, dates, hours and minimum, one promo per drink, hand-edited prices, free coffees and «Sin promociones», edits keeping the order's day, coupons (codes, uses, channel, other products), the Promociones form, the caja and its net charge, the report, and online orders with the quote, and `WebPushTest`: key pairs, the aes128gcm payload, the VAPID signature, accepted push hosts, 410 handling and `arcana:claves-avisos`). They run in a few seconds against an in-memory SQLite database, never MySQL:

- `phpunit.xml` forces every test variable with both `<server force="true">` and `<env force="true">`. The container's real `DB_CONNECTION=mysql` lives in `$_SERVER`, which Laravel reads first; with `<env>` alone the tests would run against the live database and `RefreshDatabase` would wipe it.
- `tests/TestCase.php` checks the configuration Laravel actually booted with, before any trait touches the database, and stops the run unless it's `testing` + `sqlite :memory:`.

Keep both if you change the test setup.

### Feature tests on MySQL

Production runs MySQL 8.4, the default run uses SQLite. The same feature suite can run on a throwaway MySQL server:

```bash
docker compose --profile test-mysql up -d --wait mysql-test                                    # in-memory MySQL 8.4
docker compose exec -u www-data -e HOME=/tmp app vendor/bin/phpunit --configuration=phpunit.mysql.xml
docker compose --profile test-mysql down                                                       # data is gone
```

Call PHPUnit directly for this run: `php artisan test` always adds `--configuration=phpunit.xml` before yours, and PHPUnit 12 then ends with exit code 1 even when every test passes.

`phpunit.mysql.xml` points at host `mysql-test`, database `arcana_test` (fixed, non-secret test credentials) and sets `ARCANA_TEST_DB=mysql`. `tests/TestCase.php` accepts MySQL only with that marker **and** that exact host and database, so it can never run on the production `db` service; the default run still accepts sqlite `:memory:` only.

### Browser tests (Laravel Dusk)

16 tests in `tests/Browser/CartTest.php`: the public cart flow (+ and −, cart bar count and total, the order drawer, line subtotals, one line per presentación, the WhatsApp link and message with its order code, the message read back by «Pegar de WhatsApp», sold-out products), each at 375 px and 1280 px wide, checking that nothing overflows horizontally. `tests/Browser/OnlineOrderTest.php` (375 px): a wrong phone caught before sending, an order placed from the cart, its page turning «Listo para recoger» on its own when the staff mark it, the «pedido en curso» banner and remembered name, the customer's cancel, the order in the admin list, and the install guide. app-dusk has no VAPID keys, so push itself is only covered by the feature tests. They're not part of `php artisan test`.

```bash
docker compose --profile dusk up -d --wait                                   # app-dusk + selenium, until ready
docker compose exec -u www-data -e HOME=/tmp app-dusk php artisan dusk       # ~25 s
docker compose exec -u www-data -e HOME=/tmp app-dusk php artisan dusk --filter=whatsapp
docker compose --profile dusk down                                           # stop them again
```

- `app-dusk` is a second copy of the app on a throwaway SQLite file (`storage/dusk.sqlite`), with no MySQL credentials and no access to the real uploads; `tests/DuskTestCase.php` refuses to run on any other database. The browser (Chromium 152) runs in the `selenium` container, pinned by image digest.
- On failure, screenshots and console logs are in the container: `docker compose cp app-dusk:/var/www/app/storage/dusk ./dusk-artifacts`.
- The first `up` downloads the Selenium image (~1.5 GB).

**GitHub Actions** (`.github/workflows/ci.yml`) runs on every push to `main`, on pull requests and on demand. Four jobs run in parallel, and a fifth publishes the image:

- **mysql**: builds the image and runs the feature suite in it against a `mysql:8.4` service container named `mysql-test`.
- **test**: builds the real Docker image (layers cached between runs), starts the full stack with throwaway secrets, then runs the feature tests, a smoke test of `/` and `/admin`, and a backup → restore cycle.
- **browser**: builds the same image, starts only the `dusk` profile and runs the Dusk suite. On failure it uploads the screenshots and console logs as the `dusk-artifacts` artifact.
- **deploy-scripts**: `shellcheck` on `deploy/bin/` and `docker compose config` on `deploy/compose.yml`.
- **publish** (pushes to `main` only, after the four above pass): builds the image and pushes it to `ghcr.io/jk99z2/arcana-brew` for the VPS (see Deploy on the VPS).

On failure the test jobs print the container logs.

## Releasing a version

Add an entry at the top of `config/changelog.php` (version, date, title, items in Spanish). The first entry is the version shown in the admin; **Novedades** lists them all. Use semver: new features bump the minor version, fixes the patch.

## Data and backups

Two named volumes survive rebuilds and `docker compose down`; `docker compose down -v` deletes them:

- `db-data`: MySQL (menu, orders, customers, settings, history, admin users, daily visit counts)
- `cafe-storage`: uploaded photos, logo and favicon, and the files attached to Recetas

### Automatic backups

The `backup` service (`docker/backup/`, runs in the `mysql:8.4` image) makes one archive a day in `./backups/`:

```
backups/arcana-2026-10-11_030000.tar.gz
├── database.sql   full mysqldump (--single-transaction, no locking)
├── uploads/       storage/app/public (photos, logo, favicon)
├── recetas/       storage/app/private/recetas (files attached to Recetas)
└── info.txt       date, database size, number of files
```

Settings in `.env` (defaults shown):

| Variable | Default | |
| --- | --- | --- |
| `BACKUP_TIME` | `03:00` | daily run time |
| `BACKUP_TZ` | `America/Mexico_City` | timezone for `BACKUP_TIME` |
| `BACKUP_KEEP_DAYS` | `14` | older archives are deleted after each successful backup |
| `BACKUP_UID` / `BACKUP_GID` | `1000` | host user that owns the archives (`id -u`, `id -g`) |

```bash
docker compose logs backup                              # schedule, results, failures
docker compose exec backup sh /scripts/backup.sh        # back up now
docker compose exec backup sh /scripts/backup.sh antes-de-cambios   # with a label in the name
```

`./backups/` is on the same disk as the site. Copy archives somewhere else regularly (another disk, cloud storage) so a disk failure doesn't take both.

### Restore

Replaces the whole database and all uploads (and the Recetas files, when the archive has them; archives from before 1.9.0 don't, and then the current ones are kept) with the archive's contents. It first takes a `-pre-restore` backup of the current state, so a restore can itself be undone.

```bash
docker compose exec backup sh /scripts/restore.sh       # lists available backups
docker compose stop app
docker compose exec backup sh /scripts/restore.sh /backups/arcana-2026-10-11_030000.tar.gz --yes
docker compose start app                                # also applies newer migrations, fixes file ownership
```

Without `--yes` it only shows what the archive contains. Restoring brings back the admin users and their passwords as they were at backup time.

## Deploy on the VPS

Production runs from a published image, not from a checkout: every merge to `main` that passes all CI jobs builds the image and pushes it to `ghcr.io/jk99z2/arcana-brew` (`:latest`, `:<version>` from `config/changelog.php`, `:sha-<commit>`). The VPS pulls it. Same layout as the Sastrio and laundry apps:

```
~/arcana/
├── .env        settings and secrets (from deploy/arcana.env.example, chmod 600, never in git)
├── src/        sparse clone of this repo: deploy/ and docker/backup/ only, read-only deploy key
├── backups/    daily archives (database + uploads + Recetas), 14 days
├── state/      live and previous image digest (rollback), hold flag, lock
└── logs/       auto-update.log
```

`deploy/compose.yml` (project `arcana`): `arcana-app` on the shared `proxy` network with no published port, `arcana-db` (MySQL 8.4, only on the stack's own network) and `arcana-backup` (the same daily backup service as locally). The Cloudflare named tunnel (container `vps_tunnel` on `proxy`) reaches the app at `http://arcana-app:80`.

### Behind the tunnel

The tunnel speaks plain http to the container. With `TRUSTED_PROXIES=*` (set in production; empty locally), `App\Providers\ArcanaServiceProvider` trusts `X-Forwarded-For/Proto/Port` (not `X-Forwarded-Host`), so the request, session cookies (`SESSION_SECURE_COOKIE=true`) and links are https. With `CAFE_FORCE_URL=true`, every URL (links, canonical and `og:url`, sitemaps, JSON-LD, admin) is built from `APP_URL`, and `App\Http\Middleware\CanonicalHost` answers a GET/HEAD on any other host with a 301 to the same path on `APP_URL` (`/up` and non-GET requests excepted). Nothing else in the code names a host, so `APP_URL` is the only place the address lives. The WhatsApp cart link only uses the number. `tests/Feature/DeployUrlTest.php` covers both.

### First install

On the VPS (Ubuntu 24.04 with Docker, the `proxy` network and the tunnel already running):

```bash
# 1. Read-only deploy key; add the .pub in GitHub › arcana-brew › Settings › Deploy keys (no write access)
ssh-keygen -t ed25519 -f ~/.ssh/arcana_deploy -N "" -C arcana-vps && cat ~/.ssh/arcana_deploy.pub

# 2. Sparse clone of the scripts
git clone --filter=blob:none --no-checkout -c core.sshCommand="ssh -i ~/.ssh/arcana_deploy -o IdentitiesOnly=yes" \
    git@github.com:Jk99z2/arcana-brew.git ~/arcana/src
git -C ~/arcana/src sparse-checkout set deploy docker/backup && git -C ~/arcana/src checkout main

# 3. Install (creates ~/arcana/.env with generated secrets, pulls, starts, waits for health)
~/arcana/src/deploy/bin/install --check
~/arcana/src/deploy/bin/install --host arcana.ejp-dev.com
~/arcana/src/deploy/bin/artisan make:filament-user
~/arcana/src/deploy/bin/install --install-cron
```

If `install --check` can't pull the image, log in once with a GitHub token that has `read:packages`: `docker login ghcr.io -u Jk99z2`.

Then add the tunnel route (Cloudflare Zero Trust › Networks › Tunnels › `vps` › Public hostnames): `arcana.ejp-dev.com` → `HTTP` `arcana-app:80`, placed **above** the `*.ejp-dev.com` catch-all. If the tunnel uses a `config.yml` ingress list instead, add `- hostname: arcana.ejp-dev.com` / `service: http://arcana-app:80` before the wildcard rule. Check with `deploy/bin/health`.

To bring data from another machine, copy its backup archive into `~/arcana/backups/` and run `deploy/bin/restore <archive> --yes`.

### Scripts (`~/arcana/src/deploy/bin/`)

| Script | What it does |
| --- | --- |
| `install --check` / `--host <h>` / `--install-cron` | checks; first install; cron: `auto-update` every 5 min and `artisan schedule:run` every minute |
| `update [--force]` | pulls the newest scripts (`git pull`) and image; if the image changed: backup (`-pre-update`), restart, wait for health, and go back to the old image if the new one isn't healthy. `--force` restarts with the same image (after editing `.env`). Resumes auto-update after a rollback |
| `auto-update` | cron wrapper for `update --cron`; quiet unless something changed; log in `~/arcana/logs/auto-update.log` |
| `rollback` | back to the image that ran before the last update and pause auto-update until the next `update`. Migrations are not undone: restore the `-pre-update` backup for that |
| `backup [label]` / `backup --list` | backup now (the backup container also runs daily at `BACKUP_TIME`) |
| `restore [archive] [--yes]` | list, show, or restore (stops the app, takes a `-pre-restore` backup, restores, starts it) |
| `health` | containers, the menu page inside the app, the public address, last backup, disk, cron; exit 1 when something fails |
| `artisan …` | `php artisan` in the running app as `www-data` |

Releasing: merge to `main` → CI publishes → within 5 minutes `auto-update` pulls it, backs up and restarts. Bump `config/changelog.php` so the version tag and Novedades change.

### Avisos al celular (Web Push keys)

Ordering from the page works without this; avisos need one key pair, made once:

```bash
~/arcana/src/deploy/bin/artisan arcana:claves-avisos
# prints VAPID_PUBLIC_KEY=... and VAPID_PRIVATE_KEY=...; add both lines to ~/arcana/.env
nano ~/arcana/.env
~/arcana/src/deploy/bin/update --force
```

`deploy/compose.yml` passes `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` and `VAPID_SUBJECT` (optional, `mailto:` or `https:`, default `APP_URL`) to the app. The private key is a secret: keep it with your copy of `.env`. A new pair means every phone has to turn its avisos on again. Then open `/admin` on your phone (on iPhone, from the app added to the home screen) and tap the bell. The push services need https, which the tunnel already gives.

### Own domain later

1. Add the domain to Cloudflare and a tunnel route for it → `HTTP` `arcana-app:80` (keep the `arcana.ejp-dev.com` route).
2. In `~/arcana/.env`: `APP_URL=https://<new domain>`, then `deploy/bin/update --force`.
3. The old subdomain now answers with a 301 to the new domain (same path), so links already shared keep working, including a printed `/tarjeta` QR. Download a new «QR para clientes» in Lealtad for the counter. Customers sign in again once on the new domain (cookies belong to a domain); their QR codes don't change. Avisos and installed apps also belong to the old domain: phones turn avisos on again (the bell, or «Avisarme» on an order) and reinstall the app from the new address; the VAPID keys stay the same. Add the new domain in Google Search Console and submit `https://<new domain>/sitemap_index.xml`.

### Production checklist

- Every admin user has full access (`User::canAccessPanel()` returns true); only create accounts for people who should edit the site.
- Backups are on the same disk as the site: copy `~/arcana/backups` elsewhere now and then.
- Keep a copy of `~/arcana/.env` (APP_KEY and database passwords) outside the VPS.
- Running the local `docker-compose.yml` in production instead: set `APP_ENV=production`, `APP_DEBUG=false`, `TRUSTED_PROXIES=*`, `CAFE_FORCE_URL=true` and `APP_URL`, and remove the dev bind mounts.
