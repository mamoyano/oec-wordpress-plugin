# OEC WordPress Plugin — contexto del proyecto

Este archivo lo lee Claude Code automáticamente al trabajar en esta carpeta.
Resume las decisiones y convenciones que se establecieron trabajando este
plugin, para que el trabajo continúe entre sesiones sin perder contexto.

## Qué es esto

Plugin de WordPress (`oec-wordpress-plugin`) que expone shortcodes propios
para Online Education Center / G-SE:

- `[oec-content]` — la ficha completa de una formación (hero, columna
  izquierda de contenido, columna derecha de precios/inscripción, sticky
  nav de secciones).
- `[oec-list]` — unas pocas formaciones (hasta 24) en grilla o en tira
  horizontal, en una sola línea de shortcode (ver sección propia más abajo).

Todo lo demás (listado completo con filtros, landings de temática, docentes,
opiniones…) lo hace el tema `oec-wp-theme`, que SIEMPRE tiene el plugin
instalado. El plugin, en cambio, se instala en sitios con cualquier tema
(Divi, Hello/Elementor, Avada…), así que no puede asumir nada del tema.

La ficha es un **componente portátil**: el mismo HTML+CSS+Twig+JS
se pega dentro de un bloque de "HTML personalizado"/Código en el editor de
WordPress de cada sitio donde se usa (son varios — algunos son comunidades
propias de OEC, otros son sitios de socios que no administramos, ver más
abajo). **Nunca pegar el contenido Twig crudo en el editor visual/de texto
enriquecido** — WordPress (wpautop / el parser HTML del editor) lo
destroza, convirtiendo `{% if x %}` en atributos HTML falsos. Si algo se ve
con errores raros de Twig después de subir un archivo, sospechar primero de
esto antes de asumir que el código está mal.

Sitio de desarrollo local (Local by Flywheel):
`/Users/marioagustinmoyano/Local Sites/oec-test/app/public/wp-content/plugins/oec-wordpress-plugin`
Se prueba en `http://oec-test.local/formacion/...` y
`http://oec-test.local/formaciones`.

## Archivos clave

**Aprendizaje de proceso — editar el archivo NO alcanza, hay que
sincronizarlo a la base de datos**: WordPress sirve lo que está en
`wp_posts.post_content`, no el archivo `-testing.html` en sí — el archivo
es la copia de trabajo, pero un cambio ahí es invisible en el sitio hasta
que se pega a mano en el editor de WordPress (proceso normal de Mario) O
se sincroniza por script. Pasó en esta sesión: se hizo todo un blindaje de
IDs + JS sobre `data/page-formacion-testing.html` y se dio por terminado
sin repegar/sincronizar — quedó probado solo "en el archivo", no en el
sitio real, hasta que un pedido de verificación en vivo (agregar el
nombre de la formación a la sticky nav) lo dejó en evidencia: el HTML que
devolvía `oec-test.local` todavía tenía los ids VIEJOS sin prefijar. Se
sincronizó con un script chico de `mysqli` directo a `wp_posts` (mismo
patrón que ya existía en el scratchpad de una sesión anterior,
`update_page.php`) — revisar SIEMPRE, antes de dar por resuelto un cambio
sobre `-testing.html`, si hace falta repetir este paso (`check_live_content.php`,
también en scratchpad de sesiones previas, sirve para comparar el largo
del contenido en la base contra el archivo local antes de pisarlo, por si
Mario hizo un cambio manual mientras tanto).

**Ficha de formación (`[oec-content]`):**
- `data/page-formacion-testing.html` — **copia de trabajo activa** de la
  plantilla Twig. Se edita y se prueba en local (pegada a mano en la
  página "Formación" de WordPress, ID 65). Ya NO tiene todo el CSS/JS
  inline — ver externalización más abajo. Lo único que queda inline es lo
  que depende de datos de la formación puntual: la isla de datos
  `window.OEC_TRAINING_DATA`/`OEC_CONFIG`/`OEC_AJAX_NONCE`, y un puñado de
  variables CSS (`--oec-brand`, `--oec-dominant`, etc.) en un `:root` chico.
- `data/page-formacion.txt` — la plantilla "de producción", **usada como
  guía al instalar el plugin en un sitio nuevo**. Se sincronizó por
  última vez con `page-formacion-testing.html` el 2026-09-17 (copia
  byte a byte, a pedido explícito de Mario — antes de eso llevaba varias
  sesiones atrasada). A partir de ahora, cada vez que se dé por
  terminado un cambio real en `page-formacion-testing.html`, hay que
  volver a copiarlo acá (`cp page-formacion-testing.html
  page-formacion.txt`) — no asumir que Mario lo va a portar a mano como
  antes, eso ya no es el flujo vigente. Si en algún momento Mario vuelve
  a pedir "no tocar este archivo", retomar el criterio viejo.

**Listado de formaciones (`[oec-list]`):**
- Sin plantilla pegada: el HTML lo arma `class-oec-shortcodes.php`
  (`list_html()`/`card_html()`); estilos y JS en `css/oec-formaciones.css` /
  `js/oec-formaciones.js` (también los usa el tema para sus tarjetas).
- `data/page-formaciones.txt` — contenido con el que el plugin crea la página
  "Formaciones" al instalarse en un sitio nuevo (una línea de `[oec-list]`).
  Ya no hay `page-formaciones-testing.html` ni la landing de nutrición
  deportiva de prueba (borradas el 2026-09-26: usaban lo eliminado).

**CSS/JS externalizados (ficha de formación):**
- `css/oec-formacion.css` — todo el CSS estático de la ficha (no tiene
  nada de Twig — el color de marca se resuelve con variables CSS
  `var(--oec-brand)` etc., definidas en el `:root` inline mencionado
  arriba).
- `js/oec-formacion.js` — toda la lógica JS de la ficha que no depende de
  Twig (precios, countdown, acordeones, carrusel, selector de región,
  créditos, etc. — ~800 líneas). Lee `window.OEC_TRAINING_DATA`/`OEC_CONFIG`
  que el `<script>` inline del Twig define ANTES (mismo truco de orden que
  ya usaba `oec-frontend.js`: el bloque inline corre síncrono en el body,
  los archivos encolados con `footer=true` corren después).
- Ambos se encolan en `class-oec-shortcodes.php` **solo** en
  `is_page('formacion')`, con la versión calculada vía `filemtime()` (no
  un número fijo tipo "1.0") — así cada edición del archivo invalida sola
  el caché del navegador sin tener que acordarse de bumpear nada a mano.
- `js/oec-frontend.js` — **MUY RECORTADO A PROPÓSITO**. Solo tiene el
  toggle del sticky nav al hacer scroll y el drag del carrusel de
  reviews/mini-bullets. Todo lo demás se sacó de acá porque duplicaba —y
  pisaba, por orden de carga (`defer` + `in_footer`, corre después)— la
  misma lógica que ya vive en `js/oec-formacion.js`. **No volver a agregar
  nada de eso acá.**
- `jQuery` (WordPress core) solo se encola en `is_page('formacion')` — es
  el único lugar del plugin que lo usa (`js/oec-formacion.js`). No cargarlo
  sitio-wide de nuevo.

**PHP:**
- `oec-main.php` — bootstrap del plugin. Acá viven `OEC_CREDITS_ALLOWED_DOMAINS`
  y `OEC_CREDITS_API_KEY_DEFAULT` (ver "Sistema de créditos" abajo), la
  metadata SEO (`wp_head`), los JSON-LD de `BreadcrumbList`/`Organization`/
  `WebSite`, el filtro de `robots_txt` y el endpoint virtual de `llms.txt`
  (ver "SEO / AEO" abajo), y el sistema de debug de performance
  (`?oec_debug=1`).
- `includes/class-oec-shortcodes.php` — registra `[oec-content]` (arma el
  `$extra`/`$data` que recibe su Twig, calcula `dominant_color_css`) y
  `[oec-list]` (HTML propio en PHP), y encola el CSS/JS de cada uno.
- `includes/class-oec-api.php` — wrapper de la API con caché vía
  `wp_options` (`OEC_Api::call()`, cachea 1h para listados/varios, 24h para
  una formación puntual por ID). `OEC_Api::call_paginated()` es la que usa
  `[oec-list]` (6h), y `fetch_many()` pide varios listados en paralelo.
- `includes/class-oec-ajax.php` — manejadores `wp_ajax_*` para todo lo que
  necesita tocar una API key del lado del servidor (formulario de "más
  información", sistema de créditos/cupones). Todos los endpoints públicos
  de este archivo requieren nonce (`check_nonce()`).
- `includes/class-oec-admin.php` — página de ajustes del plugin en
  wp-admin (token, color de marca, API key de créditos, URL de página de
  confirmación de canje, botón de "Actualizar caché").

## `[oec-list]` — vidriera simple de pocas formaciones (rehecho 2026-09-26)

**Desde la 1.5.46 vuelve a tener filtros, pero solo con `filtros="…"`** (pedido de Mario, 2026-12-02, para
socios con muchas formaciones): ver "Listado con filtros" al final. Sin ese atributo, todo lo de esta
sección sigue igual.

Decisión de Mario (2026-09-26): el plugin hace solo dos cosas — la ficha (`[oec-content]`) y
listados CHICOS de formaciones. Todo lo demás (listado completo con filtros, landings de temática,
docentes, opiniones, videos, blog) lo arma el tema `oec-wp-theme` con sus propios shortcodes
(`[oec-tira]`, `[oec-docentes]`, `[oec-opiniones]`, `[oec-cierres]`…). Se eliminaron del plugin:
`filters="yes"` (sidebar, combo de orden, `?oec_*`), el paginador (`?oec_pg`), el SEO propio del
listado (`oec_list_seo_metadata()`/`oec_list_robots()`/`ItemList`), y los shortcodes
`[oec-teachers]`, `[oec-reviews]`, `[oec-video]`, `[oec-articles]` y `[oec-url]` (este último se
MUDÓ al tema, `inc/urls.php`, porque lo usan sus landings). La versión anterior completa quedó en
el historial (y en el backup `plugin-backup-antes.tgz` del scratchpad de esa sesión).

**Uso — una sola línea, sin cuerpo Twig:**
```
[oec-list layout="grid" limit="6" subject-id="nutricion-deportiva" enrollment="opened"]
[oec-list layout="scroll" limit="10" order="enrollment_end" title="Últimos días para inscribirte" more-url="/formaciones" countdown="yes"]
```
- `layout`: `grid` (todas visibles, default) o `scroll` (tira horizontal con flechas; en mobile
  sin flechas, con el "peek" de la tarjeta siguiente).
- `limit`: 1 a 24 (`OEC_Shortcodes::LIST_MAX`); default 6 en grid, 10 en scroll.
  `trainings-per-page` (el nombre viejo) se sigue aceptando como alias.
- `title` (`<h2 class="oec-list-title">`), `more-url` (grid: botón "Ver todas las formaciones";
  scroll: anillo punteado con flecha al final). `more-url` pasa por `resolve_site_url()`
  (una ruta `/x` se ancla al subsitio del multisite, sin duplicar `/es`).
- `countdown="yes"`: cuenta regresiva del cierre en cada tarjeta abierta y no asincrónica; el JS
  la muestra recién con ≤15 días.
- Filtros → API, sin validar valores (`LIST_FILTER_MAP`): `type`, `enrollment`, `subject-id`
  (varias por coma = AND), `from-date`/`to-date` (fecha o `this-month`/`next-month`/
  `month-after-next`, `resolve_relative_dates()`), `search`, `order`, `synchronicity`, `modality`.
- Sin resultados: la tira no imprime nada; la grilla muestra "No hay formaciones disponibles…".

**Por qué el markup pasó a PHP (`list_html()`/`card_html()` en `class-oec-shortcodes.php`)**:
antes cada sitio pegaba ~300 líneas de Twig dentro del shortcode — frágil (Gutenberg/wpautop lo
rompían), cada sitio con su propia copia desactualizada de la tarjeta, y sin forma de blindarlo.
Ahora hay una sola tarjeta, todo el texto de la API sale como texto plano escapado (`plain()` +
`esc_html`/`esc_attr` — el Twig viejo imprimía sin escapar, `autoescape=false`). Un
`[oec-list]…Twig…[/oec-list]` viejo sigue funcionando: el cuerpo se ignora y sale la tarjeta nueva
(`filters`/`pagination` se ignoran). Por eso `oec_post_uses_shortcodes()` ahora solo mira
`[oec-content]` (editor clásico forzado + sin wpautop solo donde hay Twig de verdad; forzarlo para
`[oec-list]` le cambiaba el editor a cualquier página de un socio). Mismas clases de tarjeta que
`oec_formacion_card()` del tema (`inc/tiras.php`). Copy: "Comienza cuando quieras" (antes
"Comience cuando quiera", usted).

**Blindaje**: la salida va envuelta en `<div class="oec-scope" style="--oec-brand:#…">` (`scope()`)
— el color de marca va en línea en el propio elemento, no depende de un `<style>` en el head. La
capa de aislamiento de `css/oec-formaciones.css` cuelga de `.oec-scope`. Grilla con
`minmax(min(330px, 100%), 1fr)` (con 330px fijos desbordaba en celulares angostos). Verificado con
`tests/hostile-audit.js` (grid + scroll, 1366px y 375px, tira scrolleada): **0 diferencias de
estilo y 0 de tamaño** en 565 elementos — ojo al repetirlo: sin fijar el ancho de `.oec-scope`
salen cientos de "sizeDiffs" porque el CSS hostil cambia el ancho del contenedor DEL TEMA (347→371px
en mobile) y las tarjetas se adaptan; eso es externo al plugin. Fijar el ancho durante la auditoría
(`.oec-scope{width:Npx!important}`) para medir solo lo del plugin.

**CSS/JS** (`css/oec-formaciones.css` ~165 líneas, `js/oec-formaciones.js` ~70): capa de
aislamiento, contenedor, tira, countdown, grilla y tarjeta. JS: flechas de las tiras + countdown,
sin dependencias. Se encolan con `has_shortcode()` en `wp_enqueue_scripts` y, como red para page
builders (Elementor/Divi guardan el shortcode fuera de `post_content`), también desde `scope()` al
renderizar. **`oec-wp-theme` usa estos dos archivos para SUS tarjetas y tiras** (sin `.oec-scope`):
no renombrar `.oec-card`, `.fecha-*`, `.oec-scroll-*`, `.oec-countdown`/`.oec-cd-*`,
`.oec-empty-title` sin tocar el tema. El paginador (`.oec-pager-*`) ya NO está en el plugin: el
tema tiene sus propios estilos completos (verificado en `/es/formaciones/`, igual que antes).
`.oec-scope .oec-card:hover`/`.oec-badge-item`/`.oec-scroll-arrow:hover` llevan un selector más
específico para que el tema (que los pinta con su acento) no le gane al color de marca del plugin.

**Varios `[oec-list]` en una página**: `prefetch_page()` (hook `template_redirect`) lee el
`post_content`, calcula el endpoint de cada uno con el MISMO `prepare_list()` y los pide en paralelo
(`OEC_Api::fetch_many()`, solo si son 2 o más). Medido: 5 listados → un lote de ~2,1s en frío.

**Gotcha de WordPress — no mezclar la forma vieja con la nueva en una misma página**: si una página
tiene un `[oec-list …]` sin cerrar y MÁS ABAJO un `[oec-list]…[/oec-list]` (forma vieja), el regex
de shortcodes de WordPress toma el primero como si abriera hasta ese `[/oec-list]` y se "come" todo
lo del medio (pasó probando: solo se renderizó la primera tira). Con todos sin cerrar (lo normal
ahora) no pasa. Si hace falta convivir, cerrar el nuevo como `[oec-list … /]`.

**Performance — `inc-reviews=1`**: sigue siendo lo más caro de cada listado (la API tarda 2-3x más
con ese flag: ~830ms sin, ~2000-2200ms con 12 resultados; el tamaño de respuesta casi no cambia —
es procesamiento del lado de la API). Hace falta para las estrellas. `call_paginated()` cachea 6h.
En local el caché está SIEMPRE apagado (`OEC_CACHE_ENABLED = OEC_ENV === 'production'`), así que
cada recarga paga el costo completo — no alarmarse. Alternativas (pedir a la API que lo optimice, o
resumir reviews por afuera) quedan a criterio de Mario.

**Aprendizajes de la versión vieja que siguen valiendo**:
- Ancho relativo en mobile: `calc(100% - Xpx)`, nunca `vw` (el `vw` ignora el padding del tema; con
  82vw no había "peek" en un celular real).
- `overflow-x: auto` fuerza `overflow-y` a `auto`: el track de la tira necesita padding vertical
  para que el hover (`translateY(-8px)` + sombra) no se recorte.
- Nunca escribir `{% … %}` ni la sintaxis real de un shortcode dentro de un comentario (Twig y
  `do_shortcode()` los interpretan igual).

## SEO / AEO

Ya implementado (`oec-main.php`):
- Meta tags clásicos (title, description, canonical, Open Graph,
  `twitter:title`/`description`, `og:locale`) vía `oec_seo_and_stars_metadata()`.
- JSON-LD `Course` (desde v1.4.2 en PHP, `oec_course_jsonld()` — ver su sección) + `FAQPage` (en el propio Twig de la ficha),
  `BreadcrumbList` y `Organization`/`WebSite` (en `oec-main.php`, todas las
  páginas). El `Course` declara `offers` con `availability: OutOfStock`
  cuando la formación tiene inscripción cerrada, en vez de omitir `offers`
  directamente — así Google entiende "temporalmente sin cupo", no "nunca
  hay oferta".
- `robots.txt`: filtro `robots_txt` que agrega `Allow: /` explícito para
  GPTBot, ClaudeBot, PerplexityBot, Google-Extended, etc. — funciona sin
  archivo físico, en cualquier sitio donde se instale el plugin.
- `llms.txt`: endpoint virtual (rewrite rule + `template_redirect`) en la
  raíz del sitio, con descripción básica + link al listado de formaciones.

## Formación con inscripción cerrada — comportamiento especial

Cuando `not openEnrollment` (Twig, en la ficha de formación):
- Se ocultan: la fila de tips del hero, los 4 anillos del hero, el sticky
  de inscripción de la columna derecha (`.oec-rc-sticky`, se saca del DOM
  entero, no solo con CSS), y la mobile bar fija de abajo
  (`#oec-mobile-bar`, ídem). Motivo: son elementos de "urgencia para
  inscribirte ya", sin sentido con el cupo cerrado.
- Se **mantienen** intactos: docentes, presentación, contenidos, "¿Por qué
  elegir esta formación?", "Más información", reviews — es el contenido
  indexable/citable por buscadores y agentes de IA, y además es la fuente
  del `FAQPage` JSON-LD (ocultarlo generaría structured data sin contenido
  visible correspondiente).
- La columna derecha muestra hasta 10 "formaciones alternativas" con
  inscripción abierta y misma temática (`data.wpgroup`), vía
  `OEC_Shortcodes::get_similar_open_trainings()` — el subject-id real se
  extrae salteando tokens de `wpgroup` que tengan un dígito (los tags de
  campaña tipo `mundial2026`, `hot-gse2026` siempre traen año/número
  pegado; la temática real nunca).
- La sección de contacto pasa a "Avísame cuando abra inscripciones" con
  formulario de espera (nombre/apellido/email) — la foto/nombre de la
  Customer Success Manager se muestra igual en ambos casos (antes solo se
  mostraba con inscripción abierta).
- CSS: cuando no hay mobile bar, `.oec-cols--no-mobile-bar` y
  `.oec-float-wa--no-mobile-bar` (clases condicionales del Twig) le sacan
  el padding/posición extra que esos elementos necesitaban para no tapar
  contenido — si no, queda un hueco vacío abajo en mobile.

## Convenciones establecidas

- **Nunca exponer API keys sensibles en el JS del navegador.** Todo lo que
  pueda restar créditos, mandar emails, o pegarle a una API con clave
  privada pasa por un endpoint `wp_ajax_*` en `class-oec-ajax.php`.
- **Endpoints AJAX públicos**: todos requieren nonce (`check_nonce()`,
  acción `oec_ajax`, generado en `class-oec-shortcodes.php` y expuesto al
  JS como `OEC_AJAX_NONCE`). El que manda un email real
  (`oec_request_redeem`) además tiene throttle de 2 min por email
  (`throttle()`) para que no se pueda usar para bombardear de emails a
  otra persona. Esto frena bots/scrapers genéricos, no a un atacante
  dirigido que primero cargue la página real para sacar un nonce válido —
  es la protección estándar de WordPress para este caso.
- **Colores del checkout externo** (`--checkout-blue` / `--checkout-blue-hover`
  en `:root`, usados por el botón "Iniciar inscripción"): **no es
  responsabilidad nuestra** — el checkout lo desarrolla otro equipo. Los
  hex actuales son un placeholder y así se quedan; no hay que perseguir
  esto como pendiente.
- **Tuteo formal en todo el copy visible** ("puedes", "necesitas",
  "Canjea"...) — nunca voseo ("podés", "necesitás") ni "usted". Barrido
  completo hecho sobre el Twig y todo el PHP (`class-oec-ajax.php`,
  `class-oec-admin.php`); si se agrega texto nuevo de cara al usuario,
  mantener el mismo criterio.
- El selector de país/moneda (`#reg_config`) mueve sus paneles a
  `document.body` por JS al iniciar, para escapar de cualquier ancestro
  con `transform` que rompa `position:fixed`. Aprendizaje caro: un
  elemento con el atributo `hidden` deja de esconderse si alguna regla
  CSS le pone `display: flex/grid/block` — siempre agregar
  `.selector[hidden] { display: none !important; }` como salvavidas
  cuando se combine `hidden` con `display` propio. El sticky nav
  (`#menu-sticky`) se mueve al `<body>` por el mismo motivo (headers
  "sticky" del tema que se achican al hacer scroll son la causa típica de
  un ancestro con `transform`). Si en el
  futuro aparece OTRO elemento `position:fixed` en el plugin que se vea
  con bordes raros o cortado, sospechar primero de esto antes de tocar
  sus valores de `top`/`left`/`inset`.
- El bloque sticky de la columna derecha (`.oec-rc-sticky`) usa
  `position: sticky` puro (sin JS de scroll para la posición) — la
  columna derecha necesita `align-items: stretch` en `.oec-cols` para
  darle alto de sobra donde "deslizarse". Un `IntersectionObserver` chico
  solo decide *cuándo* mostrarlo (recién cuando `.oec-rc`, el bloque fijo
  original, ya no se ve), para no mostrar dos botones de inscripción a la
  vez.
- **Link de matriculación (`enrollmentLink`)**: NUNCA se arma a mano
  (`https://{subdomain}.onlineeducation.center/es/checkoutv2/enrollment/{id}`
  era la versión vieja, incorrecta) — hay que usar los campos que ya trae
  `data` desde la API de formación: `data.register_url` si estamos viendo
  la formación en el sitio de su propia comunidad (`data.community in
  extra.current_url`), o `data.register` si no. Mismo criterio en
  `class-oec-ajax.php` (`oec_confirm_redeem_shortcode`) para el link de
  inscripción que se manda en el email/página de confirmación de canje —
  ahí sí hace falta pedirle el training completo a `OEC_Api::call()`
  porque el transient del canje solo guarda id/nombre, no el resto de
  `data`.
- **Sticky nav de secciones** (tabs "Inicio / Fechas y precios /
  Presentación / Docentes / Contenidos / Opiniones / Por qué elegir / Más
  información / Contáctanos"): al hacer click, el link se marca activo al
  instante y se levanta `window.OEC_STICKY_SUSPEND = true` — el detector
  automático de sección activa (en `oec-frontend.js`) se ignora mientras
  esa bandera esté en `true`. **Importante**: esa bandera se libera
  SOLO ante un gesto real de scroll del usuario (`wheel`/`touchmove`/tecla
  de scroll en `oec-frontend.js`), nunca por un timer ligado a la
  animación del click — liberarla desde el callback `complete` de
  `.animate()` compite con el último scroll-event que esa misma animación
  dispara, y podía terminar pisando el tab recién clickeado (más
  probable con secciones cortas y pegadas, como "Contenidos" con un solo
  módulo). Presentación/Docentes cambian de orden en el DOM según los
  datos (`docentes_primero`) — por eso el cálculo de sección activa elige
  la de mayor `offsetTop` por debajo del scroll actual, no la última de un
  array en orden fijo.
- **Nombre de la formación en la sticky nav**: `.oec-sticky-inner` pasó de
  una sola fila (los tabs) a `flex-direction: column` con dos filas —
  arriba `<a class="oec-sticky-title scroll-link" where="oec-hero">{{ data.name }}</a>`
  (el nombre completo de la formación, truncado con `text-overflow:
  ellipsis` si no entra en una línea), abajo la fila de tabs de siempre.
  Reutiliza el MISMO mecanismo genérico de click de `.scroll-link`
  (`oec-formacion.js`) que ya usan los tabs y los rings del hero — no hizo
  falta JS nuevo. Apunta a `where="oec-hero"` (no a `where="oec-top"`,
  que es el wrapper `.oec-page` que empieza DESPUÉS del hero) a propósito:
  así el click lleva al usuario al principio de TODO (arriba del hero),
  no a mitad del hero.
  - El primer tab de `.oec-sticky-links` lleva `padding-left: 0
    !important` (`:first-child`) para que su texto arranque exactamente
    debajo de la primera letra del nombre de la formación — sin esto,
    el padding horizontal normal de los tabs (necesario para separarlos
    entre sí) lo corría 14px a la derecha respecto del título de arriba.
  - Alto de los tabs bajado de `padding: 14px` a `padding: 9px` (más
    compacto, a pedido, ahora que la barra ya tiene dos filas y no hace
    falta que cada una sea tan alta).
  - **El offset de scroll pasó de un número fijo (100px) a uno calculado
    en el momento del click** (`stickyEl.offsetHeight + 24`) — con dos
    filas el alto de la barra ya no es una constante que convenga
    hardcodear, y así queda a salvo de que vuelva a cambiar de nuevo.
  - **Bug real encontrado y arreglado — el click en un tab casi no
    scrolleaba (o scrolleaba a un lugar random) con el tema `oec-wp-theme`
    puesto**: la causa es que ese tema le agrega `scroll-behavior: smooth`
    a `<html>` (`style.css`, sección RESET) — con eso activo, el navegador
    intenta "suavizar" código él mismo CADA asignación de `scrollTop` que
    hacía `$('html,body').animate({scrollTop:...})` de jQuery en cada
    frame de SU PROPIA animación manual — dos animaciones de scroll
    peleando entre sí, el resultado final quedaba en cualquier posición
    intermedia en vez del destino real. Se reemplazó por scroll nativo
    (`window.scrollTo({top, behavior:'smooth'})`), que es la misma API
    que usa `scroll-behavior: smooth` por debajo — no compite consigo
    misma, y funciona igual de bien exista o no esa propiedad CSS en el
    tema. **Antes de volver a usar `$.animate({scrollTop:...})` en
    cualquier parte de este plugin, tener en cuenta este conflicto.**
  - `.oec-rc-sticky` (el sticky de precios/inscripción de la columna
    derecha) usaba `top: 76px` a mano, calculado para el alto de la barra
    de UNA sola fila — con la segunda fila ya no alcanzaba. Se resolvió
    con una variable CSS medida en JS en vez de otro número fijo:
    `oec-frontend.js` mide el alto REAL de `#oec-menu-sticky` (oculto,
    con `visibility:hidden` un instante, para no hacerlo parpadear) apenas
    lo mueve a `<body>`, y lo expone como `--oec-sticky-h` en `:root`;
    `.oec-rc-sticky { top: calc(var(--oec-sticky-h, 76px) + 8px); }` en el
    CSS. Si la barra sticky vuelve a cambiar de alto en el futuro (más
    texto, otra tipografía), este valor se recalcula solo — no hace falta
    volver a medir a mano.
  - **Gap real encontrado en el blindaje de la sesión anterior**: el
    subrayado del tab activo (`.oec-sticky-links a.active { border-bottom-color:
    var(--oec-brand); }`) había desaparecido — la pasada de `!important`
    de la sesión anterior blindó el shorthand `border-bottom` de la fila
    base, pero el ALLOWLIST de propiedades a blindar no incluía las
    variantes "longhand" de un solo lado (`border-bottom-color`,
    `border-top-color`, etc.) — con el shorthand de la base ya
    `!important` y el override puntual del estado activo SIN
    `!important`, el shorthand le ganaba al override sin importar la
    especificidad (una declaración `!important` le gana a cualquier no-
    `!important`, siempre, sea cual sea su especificidad). Se revisó TODO
    el plugin buscando el mismo patrón (`border-*-color/width/style` sin
    `!important` conviviendo con un `border`/`border-*` shorthand con
    `!important` en una regla más general) — este era el único caso. Si
    se agrega un override de estado (`.algo.active`, `.algo:hover`, etc.)
    sobre una propiedad longhand de borde en el futuro, acordarse de
    blindarlo con `!important` también, no solo el shorthand de la base.
- **Bug real (preexistente, no de esta sesión) en `.oec-collapsible`**:
  el bloque "Opiniones" mostraba "Cargar más opiniones" ya visible
  mientras la lista de opiniones seguía colapsada (con el "+" todavía
  ahí) — quedaba un salto de espacio raro y un link sin contexto entre
  medio. Causa: el manejador de `.oec-collapsible` (`oec-formacion.js`,
  "COLLAPSIBLE (presentación, reviews)") corre GENÉRICO para TODOS los
  bloques colapsables de la página (bio de cada docente, presentación,
  contenidos, opiniones), y su `expand()` — sin chequear de cuál bloque
  se trataba — siempre buscaba `#oec-more_reviews_2` y lo mostraba. Como
  varios de esos bloques se auto-expanden solos si su contenido entra en
  menos de 280px (ej. una bio corta de docente), CUALQUIERA de ellos
  expandiéndose disparaba el botón de opiniones aunque la sección de
  opiniones en sí siguiera colapsada. Fix: cada wrapper ahora chequea una
  sola vez si es el de opiniones (`wrapper.querySelector('.oec-reviews-full-list')`)
  y solo en ese caso toca `#oec-more_reviews_2` dentro de su propio
  `expand()`. Si se agrega otro bloque colapsable "especial" con su
  propio efecto secundario al expandirse, seguir este mismo patrón
  (chequear de cuál wrapper se trata ANTES de tocar algo fuera de él) en
  vez de asumir que el handler genérico solo se aplica a un bloque.
- **Colisión nueva encontrada con `oec-wp-theme` — `<section>` con 64px de
  padding de más, arriba Y abajo, en TODAS las tarjetas de la ficha**:
  después de arreglar lo de arriba, Mario seguía viendo un espacio
  enorme debajo de "Cargar más opiniones". La causa real no tenía nada
  que ver con el collapsible — el tema le pone `section { padding-block:
  4rem; }` (64px; hay una variante de 3rem en un media query para mobile)
  a CUALQUIER `<section>` de la página, y varias tarjetas de la ficha son
  literalmente `<section class="oec-card">` (Docentes, Presentación,
  Contenidos, Opiniones, Por qué elegir, Más información, Contacto — 7 en
  total). `.oec-card` nunca declaraba su propio `padding`, así que el
  `padding-block: 4rem` del tema quedaba sin competencia y se sumaba
  ENTERO, arriba y abajo, encima del padding propio de `.oec-card-pad`
  (24px) — el mismo patrón exacto que ya rompió `.post-content` con los
  enlaces/viñetas/H1, pero esta vez con un selector de elemento suelto
  distinto (`section` en vez de `.post-content X`). Fix: `.oec-card {
  padding-block: 0 !important; }` — mismo tratamiento en
  `oec-formaciones.css` para `.oec-scroll-section` (las landings de
  temática TAMBIÉN usan `<section>` para cada tira horizontal, mismo
  riesgo). Verificado en vivo: las 7 `<section class="oec-card">` de la
  ficha pasaron de 64-88px de padding-bottom real a 0-24px (el 24px que
  queda es el de `.oec-card-pad`, correcto e intencional).
  **Aprendizaje para la próxima vez que "aparece espacio de la nada"**:
  antes de sospechar del propio HTML/JS del plugin, revisar primero si el
  elemento en cuestión es un tag HTML semántico genérico (`section`,
  `article`, `aside`, `nav`, `ul`, `ol`, `p`, `a`...) sin una clase propia
  que ya le fije esa propiedad — esos son exactamente los que un tema
  puede resetear globalmente sin que el plugin se entere. Ya van tres
  veces con `oec-wp-theme` (`.post-content` en `page.php`, `line-height`
  del `body`, y ahora `section { padding-block }`) — vale la pena, la
  próxima vez que aparezca un espacio/tamaño raro, chequear ESTOS TRES
  primero (specificidad de clase genérica, line-height heredado, padding
  de un tag semántico) antes de buscar en cualquier otro lado.
- **Iconos de "Se puede pagar con" (`.oec-pay-tile`/`.oec-pay-grid`)**:
  se había revisado el CSS (`width:100%; height:100%; object-fit:
  contain` en el `<img>`, caja de 26px de alto) y no se encontró ningún
  bug — la imagen de origen que devuelve `imgrsize.oe-img.center` para
  estos íconos es cuadrada (120×120), así que `object-fit:contain` la
  deja chica y centrada dentro de una caja ancha, con aire a los
  costados. A pedido de Mario se ajustó igual el contenedor para que se
  vea mejor con ese asset cuadrado: `.oec-pay-tile` pasó de `height:26px;
  padding:3px` a `height:36px; padding:6px 2px` (más aire arriba/abajo,
  menos a los costados, caja más alta → el `object-fit:contain` deja
  crecer más el logo verticalmente antes de tocar el borde). No se tocó
  el asset de origen.
- **Chip de fecha ("calendario", `.oec-cal-chip`)**: se veía más alto de
  lo esperado ("no parece un calendario"). La causa real NO era el
  padding — era que `.oec-cal-chip-month`/`.oec-cal-chip-day` nunca
  declaraban su propio `line-height`, heredando el `line-height: 1.7`
  que `oec-wp-theme` le pone al `body` (pensado para párrafos de
  prosa, no para un número grande de 2 dígitos en una etiqueta chica) —
  con fuente de 20px, eso son 34px de alto de línea, casi el doble de lo
  necesario. Mismo mecanismo exacto que ya rompió el subrayado del tab
  activo y el "peek" de tarjetas en sesiones anteriores: un elemento del
  plugin que nunca fijó una propiedad explícita queda a merced de lo que
  sea que el tema activo defina para esa propiedad de forma global. Fix:
  `line-height: 1.2 !important` en ambas líneas del chip (y en
  `.oec-cal-label`/`.oec-cal-date`, mismo problema), más `width: 46px →
  54px` y padding vertical `3px → 2px` para además compensar la
  proporción (antes 46×58 aprox., ahora 54×44 — más ancho que alto,
  como un calendario real).
  - **Barrido preventivo sobre el resto de las píldoras/badges chicos de
    la ficha** (mismo síntoma, mismo diagnóstico, encontrado ANTES de
    que Mario lo reportara uno por uno): se les agregó `line-height:
    1.2 !important` a todos los que declaraban `font-size` pero no
    `line-height` propio y cuyo alto depende directamente del texto (no
    de un contenedor con tamaño fijo) — `.oec-tip`/`.oec-tip.destacado`
    (pastillas "8 ediciones", "81 alumnos"..., medido: 27px → 21px de
    alto), `.oec-mini-bullet` (34px → 26px), `.oec-hero-cert-badge`,
    `.oec-live-label`, `.oec-region-label`/`.oec-region-sublabel`,
    `.oec-cal-timer`, `.oec-addcal-btn`/`.oec-addcal-opt`,
    `.oec-pay-label`, `.oec-cd-prefix`, `.oec-hero-ring-score`,
    `.oec-rating-ring-score`. `.oec-hero-ring-label` ya tenía su propio
    `line-height: 1.3` de antes — no le hacía falta. **Si en el futuro
    se agrega un badge/pill/label chico nuevo, declararle SIEMPRE su
    propio `line-height` explícito** (no asumir que el default del
    navegador o de ningún tema en particular es razonable) — este es
    ya el tercer síntoma distinto de la misma causa raíz (el primero fue
    la fuente del hero, el segundo el chip de fecha) en esta misma
    sesión de blindaje.
- **Promedio numérico junto a las estrellas del hero** (debajo del `<h1>`):
  ya existía el promedio en el ring 1 de la derecha del hero, pero la fila
  de estrellas sola (`.oec-sprite`) quedaba incompleta — se le agregó al
  lado `<a class="oec-hero-rating-avg scroll-link" where="oec-opiniones">{{ reviews.summary.average|number_format(1,',','') }}</a>`
  (mismo filtro/formato "decimal con coma" que ya usa el ring, mismo
  `scroll-link` a Opiniones que ya tenían las estrellas). No repite la
  cantidad de opiniones acá (esa se lee en el ring) — solo el número, para
  no duplicar toda la info en dos lugares de la misma pantalla. Color
  `#fbbf24` (dorado, a juego con las estrellas del sprite — el sprite es
  una imagen, no hay una variable CSS de "color de estrella" en el
  plugin para reusar, así que quedó hardcodeado acá). Centrado real: las
  dos `<a>` (sprite + número) se envolvieron en
  `.oec-hero-rating-row { display: inline-flex; align-items: center;
  gap: 8px; }` — antes el número estaba con `vertical-align: middle`
  suelto, que con las distintas métricas de fuente de cada elemento no
  centraba bien (quedaba corrido hacia abajo); flex con `align-items:
  center` sí centra por altura real de caja, sin depender de baseline.
- **Espacio entre las dos líneas de `.oec-teacher-org`** (afiliación +
  especialidad de un docente, en la sección Docentes de la ficha —
  `docente.origin` y `docente.background` se imprimen como dos
  `<div class="oec-teacher-org">` seguidos): la regla base pasó a
  `margin: 4px 0 0` (antes `margin: 0`) — a pedido, en las DOS, no solo
  en la segunda vía hermano adyacente (que fue el primer intento). Ojo
  con el resultado real: como estos divs son hijos de un `<div>` sin
  flex/grid (colapso de márgenes normal de bloque), el margin-top de 4px
  de cada uno colapsa con el margin-bottom del anterior (0 en
  `.oec-teacher-name`, 0 en el propio `.oec-teacher-org`) — el resultado
  visual entre las dos líneas de org termina siendo exactamente 4px (no
  8px), verificado en vivo con `getBoundingClientRect()`.
- **Tarjeta de docente en mobile angosto — imagen arriba, texto abajo**
  (`.oec-teacher-row`, `@media max-width:600px`): con afiliaciones
  largas ("Universidad Nacional de La Plata; Universidad Nacional de
  José C. Paz...") el layout de imagen+texto lado a lado (el de
  escritorio) dejaba el texto partido en muchas líneas cortas,
  apretadas contra el ícono "+" de expandir — se veía peor cuanto más
  angosta la pantalla. Se apila (`flex-direction:column`, todo
  centrado) en vez de forzar la fila — el texto pasa a tener todo el
  ancho de la tarjeta para acomodarse, no solo lo que le queda al lado
  de la imagen. Se aplica a las dos variantes (`.oec-teacher-row`
  normal Y `.oec-ac--teachers-lg .oec-teacher-row`, la de pocos
  docentes/imagen más grande) — la "lg" además se achica un toque
  (76px → 64px de imagen) ya apilada, para no quedar excesiva. El "+"
  de expandir queda afuera de `.oec-teacher-row` (es hermano suyo
  dentro de `.oec-ac-btn`), así que apilar el contenido de adentro no
  le afecta su posición.
- **Anillos animados del hero** (`.oec-hero-ring-fill`, los 4 círculos de
  la derecha del hero: días para inscribirte, rating, % en vivo,
  descuento): el trazo pasó de `1.4s` a `2.5s` de transición (se pedía
  más lenta, "no se pueden apreciar"). El NÚMERO de cada anillo
  (`.oec-hero-ring-score`) ahora también cuenta animado, arrancando en el
  mismo instante que el trazo (mismo IntersectionObserver, misma
  duración 2.5s — si se cambia una, cambiar la otra en
  `js/oec-formacion.js`/`css/oec-formacion.css` para que no se
  desincronicen). Reutiliza la MISMA función que ya animaba las píldoras
  "X ediciones"/"X alumnos" del hero (antes vivía inline adentro del
  bloque de tips, ahora es una función compartida,
  `oecAnimateNumberText(el, duration)`, al principio de `oec-formacion.js`) —
  se le sumó soporte para el formato "decimal con coma" (`"4,9"`, el
  rating promedio) además del que ya tenía (entero + sufijo libre, sirve
  tanto para "16 días" como para "67%"). Verificado con la función aislada
  (no depende del Browser pane, que esta sesión tuvo problemas de
  paint/rAF con la pestaña oculta): los 3 formatos reales (entero,
  decimal con coma, porcentaje) cuentan de 0 al valor final correcto en
  el tiempo esperado.
  - **Círculos apretados en mobile** (`@media max-width:960px`): el
    número tocaba casi el borde del círculo, sobre todo en los anillos
    de porcentaje ("66%", "100%"). Se agrandó el círculo `44px → 50px`
    y se subió el número de `11px → 12px` con `letter-spacing: -.6px`
    (antes `-.4px`) — una combinación de "círculo más grande" +
    "número un poco más compacto" en vez de solo una de las dos cosas
    (Mario preguntó cuál convenía; esta mezcla da más aire sin achicar
    el número, que hubiera perdido legibilidad). Verificado con
    `canvas.measureText()` contra el ancho real disponible (diámetro
    interior del anillo, `círculo × 29/40` — la proporción real del
    aro según su `viewBox`): el caso más ajustado ("66%"/"20%") pasó de
    ~1px de aire a 7px.
  - **Bug real encontrado en el mismo chequeo — DOS overrides de mobile
    completamente ignorados desde el blindaje `!important` de una
    sesión anterior**: `.oec-hero-ring-label { font-size: 8.5px; }` y
    `.oec-hero-subtitle { font-size: 14px; }` (ambos dentro de
    `@media max-width:960px`) nunca tenían efecto — sus reglas de
    escritorio (`.oec-hero-ring-label`/`.oec-hero-subtitle`) ya tenían
    `font-size` con `!important` desde el blindaje, y una declaración
    `!important` le gana a cualquier no-`!important` sin importar el
    origen (media query o no) — el texto se seguía viendo al tamaño de
    escritorio en mobile, sin ningún error visible. Se detectó con un
    script que compara, selector por selector, cada propiedad
    sobreescrita dentro de un `@media` contra la misma propiedad en la
    regla base — si la base tiene `!important` y el override de mobile
    no, es un bug silencioso. Se corrió sobre LOS DOS archivos CSS del
    plugin completos (no solo esta zona) y no aparecieron más casos
    después de arreglar estos dos. **Aprendizaje importante para
    cualquier cambio de CSS de acá en más**: si se agrega o edita un
    override dentro de un `@media` para una propiedad que la regla base
    ya blinda con `!important` (la gran mayoría desde el blindaje —
    `color`, fuentes, `margin`/`padding`, bordes, `list-style`,
    `text-decoration`...), el override TAMBIÉN necesita `!important`, o
    se ignora en silencio. El script de verificación no quedó guardado
    como archivo del proyecto (fue ad-hoc, un-liner de una sesión) —
    si hace falta repetir esta auditoría, rehacerlo es sencillo: parsear
    el CSS (con los comentarios `/* */` primero reemplazados por
    espacios en blanco, preservando saltos de línea — si no, un
    comentario que cite código con llaves literales, como el de
    ".oec-card" más arriba en este mismo archivo, desincroniza el
    conteo de llaves y da falsos negativos), agrupar declaraciones por
    selector exacto, y comparar propiedades dentro de `@media` sin
    `!important` contra la misma propiedad en la regla base con
    `!important`.
- **Redes sociales del docente — el botón ahora muestra el texto, no
  solo el ícono** (`initTeacherSocialLinks()`, `oec-formacion.js`, la
  función que detecta un `<ul><li><a>` de puro-links al final de la bio
  y lo reemplaza por botones circulares): el texto original del link
  ("Seguir en Instagram") antes solo quedaba en `title`/`aria-label` — a
  pedido, ahora también se ve, como `<span class="oec-social-btn-label">`
  al lado del ícono. Se arma con `.text()` (no `.html()` con interpolación
  de string) para no reinterpretar el label como HTML si el texto de
  origen trajera algún caracter raro. El botón pasó de círculo (34×34,
  solo ícono) a píldora (`border-radius:20px`, padding asimétrico,
  `display:inline-flex` con `gap`) para hacerle lugar al texto.
- **Fecha de las reviews — pasó de abajo del nombre/estrellas a abajo
  del comentario** (`.oec-rf-date`, dentro de `.oec-review-full`): antes
  vivía en `.oec-rf-meta` (columna izquierda, junto al nombre y las
  estrellas); ahora vive en un wrapper nuevo, `.oec-rf-body` (columna
  derecha, junto con `.oec-rf-text`), como el último elemento — abajo
  del texto de la reseña, no al costado. Tocar DOS lugares si se cambia
  esto de nuevo: el Twig (`data/page-formacion-testing.html`, dentro del
  `{% for review in reviews.all %}`) Y el JS
  (`oec-formacion.js`, `oec_get_reviews()` — arma el mismo HTML a mano
  con template literals para las reviews de "cargar más opiniones",
  página 2 en adelante). El layout mobile (`@media max-width:960px`,
  antes ponía `.oec-rf-text` a `flex: 0 0 100%` para que saltara a su
  propia fila) ahora apunta a `.oec-rf-body` en su lugar, para que
  arrastre la fecha con el texto a esa misma fila de abajo.
- **"¿Por qué elegir esta formación?" — aparición escalonada**: cada
  `.oec-bullet` arranca en `opacity:0; transform:translateY(14px)` y
  se le agrega la clase `.is-visible` (fade + leve subida, `.5s`) con un
  delay creciente de 70ms por ítem cuando el contenedor `.oec-bullets`
  entra en viewport — un solo `IntersectionObserver` sobre el
  contenedor completo (no uno por ítem), el escalonado se logra con
  `setTimeout(..., i * 70)` en el JS, no con CSS `nth-child`. Respeta
  `prefers-reduced-motion: reduce` (se muestran directamente, sin
  animación). Mismo patrón ya establecido en este archivo para los
  anillos del hero y las píldoras de tips — `IntersectionObserver` +
  clase `.is-visible`, nada de librerías externas de animación.
- **Altura del hero** (`#oec-hero`/`.oec-hero-content`): usa `min-height` +
  `box-sizing: border-box` — sin `border-box`, el `min-height` no incluye
  el padding y la altura real termina siendo min-height + padding-top +
  padding-bottom, mucho más alta de lo que dice el número (nos pasó: un
  `min-height` "bajado" no achicaba nada porque faltaba este box-sizing).
  El piso está pensado para que la mayoría de las formaciones (título de
  1-2 líneas + tips + anillos) caigan siempre en la misma altura fija —
  solo los títulos excepcionalmente largos lo superan y crecen un poco
  más, a propósito (para no cortar contenido).
- **Caché de CSS/JS en el navegador**: los assets se encolan con versión
  `filemtime()`, no un número fijo — con un número fijo, el navegador
  puede seguir sirviendo una versión vieja después de editar el archivo,
  indefinidamente, sin ningún aviso. Nos comió bastante tiempo de debugging
  esta sesión hasta que lo arreglamos. Si se agrega un enqueue nuevo,
  seguir el mismo patrón.
- **Debug de performance**: `oec_debug_time()`/panel en pantalla, se activa
  con `?oec_debug=1` en la URL (cualquier sitio). Antes se prendía solo
  con estar en local (`OEC_ENV === 'local'`) — se sacó ese auto-encendido
  porque quedaba de fondo mientras se probaban otras cosas, sin que hiciera
  falta.
- Formato de moneda: `Number.prototype.toLocaleString('es-AR', {...})` en
  vez de un formateador a mano — ya da punto de miles / coma decimal
  correctos.
- La sección de contacto ("¿Alguna duda?") vive **dentro** de
  `.oec-col-left`, como su último bloque, antes del selector de
  país/moneda (que es el verdadero último elemento de la columna). No es
  un diálogo modal (se sacó el `#oec-overlay` viejo por completo).

## Sección de Contacto — 3 canales (Email / chat anónimo Botmaker / WhatsApp)

Rediseño completo de la sección `#oec-contacto` (antes: solo una tarjeta
del CSM + formulario, en 2 columnas parejas). Ahora son 2 columnas con 3
bloques — `.oec-contact-grid`:
- **Columna izquierda — `.oec-contact-block--email`, "Por Email"**: lo
  mismo que había antes (foto/nombre/rol del CSM, texto, formulario
  Nombre/Apellido/[Teléfono]/Email), pero apilado en una sola columna
  interna en vez de foto+texto de un lado y formulario del otro.
- **Columna derecha — `.oec-contact-col-alt`**, dos bloques apilados:
  - **"Por chat anónimo"** (`.oec-contact-block--chat`) — **actualizado
    2026-09-17**: ya NO depende de un ID configurado en wp-admin (ese
    campo se sacó por completo) — el ID de Botmaker está hardcodeado en
    el plugin (`OEC_BOTMAKER_PROJECT_ID`, `oec-main.php`) y el bloque
    aparece o no según `showChatAnonimo` (equipo de ventas de OEC +
    monto de la formación) — ver la sección "Sección de Contacto — chat
    anónimo hardcodeado + reglas por precio" más abajo para la tabla de
    verdad completa. El botón "Iniciar chat anónimo" NO es el link
    genérico que da Botmaker (esa "pelotita" flotante default se
    esconde) — abre el widget con nuestro propio botón y le manda el
    MISMO texto predeterminado que ya usa WhatsApp (ver `chat_message`
    más abajo).
  - **"Por WhatsApp"** (`.oec-contact-block--whatsapp`) — mismo `wa_link`
    que ya usaba el botón flotante (`#oec-float-wa`), sin duplicar
    lógica. **Actualizado 2026-09-17**: también condicional ahora
    (`showWhatsappBlock`), ver misma sección de abajo.

**`chat_message`** (`data/page-formacion-testing.html`, junto a
`wa_number`/`wa_link`, cerca del principio del archivo): un solo lugar
que arma "Info sobre {canonical} por favor." — lo usan TANTO el link de
WhatsApp (con `|url_encode`, reemplazando el `%20` a mano que había
antes) COMO el `data-msg` del botón de Botmaker. Si el texto predeterminado
cambia algún día, tocarlo ahí una sola vez.

**Botmaker — API sin documentación pública, confirmada probándola en
vivo contra su CDN real** (no inventada/adivinada): el script oficial
(`go.botmaker.com/rest/webchat/p/{ID}/init.js`) expone en `window`:
`bmHide()`, `bmShow()`, `bmMaximize()`, `bmSendMessage(texto)` — se
confirmó cargando el script real en una página de prueba y viendo el
mensaje aparecer de verdad en la transcripción del chat (inspeccionando
el iframe, que resultó ser same-origin-accesible). Ningún método de
estos está en la ayuda pública de Botmaker (se buscó, incluida la URL
que pasó Mario — tampoco documenta un evento de "se cerró la
conversación" ni una forma de desactivar la pelotita flotante desde el
arranque). Uso en `js/oec-formacion.js` (`initBotmakerChat()`):
- El iframe del widget se identifica por `iframe[name="Botmaker"]`
  (atributo real, verificado en vivo) — nunca `document.querySelector('iframe')`
  a secas, para no confundirlo con OTRO iframe que pueda haber en la
  página (ej. un video de Vimeo incrustado en "Presentación").
- **Vigía continuo (`setInterval`, cada 400ms), no un solo `bmHide()`
  al cargar** — reemplaza el enfoque anterior de "reintentar bmHide()
  unas pocas veces con delays crecientes" (no alcanzaba). Mientras una
  bandera propia `userWantsOpen` esté en `false`, cualquier tamaño >0
  del iframe (medido con `getBoundingClientRect()`) dispara `bmHide()`
  de nuevo. Cubre DOS casos con el mismo mecanismo:
  1. La carrera de la primera carga (que `window.bmHide` ya exista como
     función no significa que el widget terminó de montarse del todo —
     un solo llamado apenas aparece la función a veces quedaba pisado
     por la propia inicialización de Botmaker).
  2. **Bug real encontrado probando el flujo completo**: cuando el
     usuario cierra la conversación desde el botón propio de Botmaker
     ("Cerrar chat", adentro del widget), `bmHide()` NO se dispara
     solo — el widget cae en su estado "minimizado" propio (la
     pelotita flotante con el globito de pregunta, tapando "INICIAR
     INSCRIPCIÓN" en mobile), no en escondido de verdad. Medido en
     vivo: escondido da 0×0, abierto da pantalla completa en mobile /
     ~450×647 en desktop, y esa pelotita intermedia da ~330×110 —
     bastante más chica que "abierto" pero `!=0`, la señal que usa el
     vigía para saber que hay que volver a esconderlo.
- Además del vigía, se engancha directamente al botón "Cerrar chat"
  DENTRO del iframe (`.wc-header-right`, mismo-origen confirmado) para
  reaccionar al toque (`userWantsOpen = false`) en vez de esperar hasta
  el próximo tick — el listener se reintenta re-adjuntar en cada tick
  porque Botmaker reescribe su propio documento interno
  (`document.write`) al cambiar de estado, así que un listener puesto
  una sola vez se puede perder. Envuelto en `try/catch` (por si Botmaker
  alguna vez sirve el iframe desde otro origen — hoy no es el caso,
  verificado) para que un error acá nunca tire abajo el vigía de tamaño,
  que es el que realmente importa.
- Al clickear el botón propio: `userWantsOpen = true`, `bmShow()` +
  `bmMaximize()`, y 500ms después `bmSendMessage(msg)` (el widget
  necesita ese respiro para poder recibir un mensaje recién abierto).
- Si Botmaker cambiara su script y estos nombres dejaran de existir, el
  polling (`whenReady()`, hasta 10s) simplemente nunca arranca el
  vigía — no rompe la página, pero el botón deja de abrir el chat en
  silencio; revisar esto primero si algún día "Iniciar chat anónimo"
  deja de funcionar.

**Bug real encontrado después — la carrera de la primera carga NO
estaba resuelta del todo, solo en redes rápidas (el vigía JS depende de
que Botmaker termine de cargar su script async)**: en desktop, con red
más lenta que en las pruebas locales, el widget se llegaba a ver un
instante al cargar la página antes de que `bmHide()` pudiera correr —
el vigía de JS por sí solo no alcanza porque DEPENDE de que
`window.bmHide` ya exista, y eso tarda lo que tarde en cargar el script
de Botmaker (fuera de nuestro control). **Fix real: esconder por CSS
puro, no por JS** (`css/oec-formacion.css`):
```css
iframe[name="Botmaker"] { display: none !important; }
body.oec-bm-chat-open iframe[name="Botmaker"] { display: flex !important; }
```
El CSS aplica apenas existe el `<iframe name="Botmaker">` en el DOM,
sin depender de NINGÚN timing de JS — verificado en vivo con muestreo
cada 30ms desde el instante de la navegación: `display:none` ya en la
primera muestra, siempre, sin importar la velocidad de red. `initBotmakerChat()`
ahora tiene una función `setOpen(bool)` que sincroniza `userWantsOpen`
CON la clase `oec-bm-chat-open` en `<body>` (se agrega al abrir con el
botón propio, se saca al detectar el cierre) — el vigía de JS y
`bmHide()`/`bmShow()` siguen existiendo (mantienen el ESTADO INTERNO de
Botmaker sincronizado, para que sus propias animaciones/lógica no se
confundan), pero la VISIBILIDAD real ya no depende de ellos.

**Segundo bug real encontrado en el mismo arreglo — el botón "Cerrar
chat" tiene una clase CSS distinta según el tamaño de pantalla**: en
mobile es `.wc-header-right`; en desktop es `.wc-button.wc-button-regular`
— mismo `aria-label="Cerrar chat"` en los dos casos. El selector para
detectar el cierre desde adentro del iframe se cambió de la clase
(frágil, ya demostró variar) a `[aria-label="Cerrar chat"]`, que
funciona en ambas variantes. Si Botmaker vuelve a cambiar su markup,
revisar este atributo primero.

**Tercer bug real, encontrado por Mario inspeccionando a mano con
devtools — esconder el `<iframe>` NO alcanza, hay que esconder su
ENVOLTORIO**: Botmaker no inyecta el iframe suelto directo en `<body>`
— lo envuelve en un `<div>` propio, también hijo directo de `<body>`,
sin ninguna clase/id propios (solo estilo inline:
`position:fixed; width:450px; height:100%; left:0%; z-index:10000;
display:flex`). El CSS `iframe[name="Botmaker"] { display:none
!important }` escondía el iframe en sí, pero ese `<div>` contenedor
seguía existiendo con sus dimensiones completas (450px de ancho × TODA
la altura de la pantalla), `pointer-events` normal (no `none`) y
`z-index:10000` — invisible a los ojos (adentro no había nada
renderizado) pero seguía recibiendo clicks de cualquier link/botón que
tuviera la mala suerte de caer en esa franja izquierda de 450px de
ancho, a lo alto de toda la página. Confirmado con
`document.elementFromPoint()`: con el bug, un click a mitad del hero
caía sobre este `<div>` fantasma en vez del `<h1>` real. Fix: en vez de
esconder el iframe, se esconde el ENVOLTORIO completo, con un selector
`:has()` (soporte ya universal en navegadores evergreen a esta fecha):
```css
body div:has(> iframe[name="Botmaker"]) { display: none !important; }
body.oec-bm-chat-open div:has(> iframe[name="Botmaker"]) { display: flex !important; }
```
Como el iframe vive DENTRO de ese div, esconder el padre ya alcanza
(un hijo de un ancestro `display:none` tampoco recibe clicks) — se
dejó la regla vieja del iframe solo como red de seguridad adicional,
no hace falta borrarla. Verificado en vivo con
`getComputedStyle()`/`elementFromPoint()`: por default el `<h1>` vuelve
a ser el elemento real debajo del punto (antes tapado por el div
fantasma), y el ciclo completo (abrir con nuestro botón → cerrar con
"Cerrar chat" de Botmaker) sigue funcionando igual, con el envoltorio
apareciendo/desapareciendo junto con el iframe en los dos casos. **Si
Botmaker cambia de nuevo su markup**, revisar primero si sigue
envolviendo el iframe en un div propio — si algún día deja de hacerlo
(o lo anida distinto), este selector `:has()` deja de matchear y el
problema puede reaparecer en silencio.

**Ancho de las 2 columnas — ojo con esto la próxima vez que se toque**:
el ancho real disponible para `.oec-contact-grid` es el de
`.oec-col-left` (la columna IZQUIERDA de TODA la ficha, ~578-620px en
desktop normal — el resto se lo lleva `.oec-col-right`, la sidebar de
precios, 400px fija), **NO el viewport completo**. La primera versión
usó `flex-basis` calculado contra el viewport (320px + 280px + 32px de
gap ≈ 632px) y terminaba apilando las 2 columnas en una sola en
CUALQUIER pantalla de escritorio normal, porque nunca entraban en los
~578-620px reales disponibles — se corrigió a 260px + 220px + 24px de
gap (≈504px), verificado en vivo que entran cómodas en la columna real.
Si se vuelve a rediseñar esta sección, medir el ancho de
`.oec-col-left` primero, no asumir el ancho de la ventana.

**Botones "apagados hasta hover" — para no competirle a "INICIAR
INSCRIPCIÓN"**: los 3 CTA de esta sección (`.oec-form button` "Enviar
mis datos", `.oec-contact-cta--chat` "Iniciar chat anónimo",
`.oec-contact-cta--whatsapp` "Escribir por WhatsApp") pasaron de
rellenos de color a estilo outline (`background: transparent; border:
1.5px solid currentColor`) por default, a ancho completo
(`display:flex; width:100%`). Se rellenan de color recién al hacer
hover — y no solo al hacer hover del botón en sí: para
"Iniciar chat anónimo"/"Escribir por WhatsApp", el hover del CUADRO
entero (`.oec-contact-block--chat`/`--whatsapp`, no solo el botón)
también los activa (`.oec-contact-block--chat:hover .oec-contact-cta--chat`),
a pedido explícito ("apagados hasta que hago mouseover en el cuadro
correspondiente") — verificado con hover real (no simulado) en varios
puntos del cuadro, no solo sobre el botón. El verde de WhatsApp en
outline usa un tono más oscuro (`#1da851`) que el sólido (`#25d366`) —
el verde de marca original se leía pálido/bajo contraste como texto
sobre fondo claro; al hacer hover sigue rellenando con el verde sólido
de siempre. El formulario (`.oec-contact-form-wrap`) perdió el
`max-width` que tenía — a pedido, ocupa todo el ancho real disponible
de su columna.

**Mensaje de éxito del formulario — el texto con "usted" NO estaba en
este repo** (`class-oec-ajax.php`, `enviar_a_api_oec()`): el mensaje que
se mostraba ("Solicitud recibida, nos pondremos en contacto con usted a
la brevedad...") no era un string hardcodeado acá — se tomaba
directamente de `$data['success']['message']`, la respuesta de la API
EXTERNA de OEC (`oas-api.onlineeducation.center/api-oas/v1/more-info`,
fuera de este repo). Se cambió para IGNORAR ese texto externo y usar
siempre un mensaje propio (mismo en las dos rutas posibles del
formulario — `enviar_a_api_oec()` y `enviar_email_propio()`, antes
tenían redacciones distintas): *"¡Listo! Ya recibimos tu consulta — te
vamos a contactar a la brevedad."* — tuteo correcto, un solo lugar para
tocar el texto de acá en más sin depender de lo que devuelva un sistema
externo (que además puede cambiar su copy sin avisarnos). De paso,
`.oec-success`/`.oec-error` (`css/oec-formacion.css`) pasaron de texto
de color suelto a una tarjeta con fondo/borde suave + ícono, más acorde
al resto del sistema de diseño de la ficha.

**Bug real en mobile — "Opiniones de alumnos" se desbordaba del
cuadro** (`.oec-reviews-summary`): en pantallas angostas, el anillo
(84px fijo) + las estrellas (`.oec-sprite`, 110px fijo, no se puede
achicar) + el texto "N opiniones verificadas" en una sola fila no
entraban en el ancho real disponible — el texto quedaba 10px afuera del
borde derecho del cuadro (medido con `getBoundingClientRect()`, no a
ojo). Se arregló en el `@media (max-width: 600px)` existente: el
anillo se achica un poco (84px → 68px) y `.oec-reviews-summary-right`
pasa de fila a columna (estrellas arriba, texto abajo, en vez de
forzarlos en una sola línea) — mismo criterio de "apilar en vez de
forzar" que ya se usó para `.oec-review-full` en mobile.

**Fecha corta de módulo en mobile muy angosto** (lista de "Fechas y
precios", `#oec-precios`): cada fila de módulo mostraba la fecha larga
entre paréntesis ("Módulo 1 (06 de Agosto de 2026)") — en una pantalla
muy chica no entraba en una sola línea junto al nombre del módulo y el
precio, forzando un salto de línea feo. En vez de recortar con CSS
(`text-overflow`, que hubiera cortado la fecha a la mitad de forma
ilegible), se generan las DOS versiones desde el propio Twig y se
alterna cuál se ve por CSS:
- Filtro nuevo `format_date_short` (`class-oec-shortcodes.php`, al lado
  de `format_date`) — mismo timestamp, formato `"06 de Ago."` (mes
  abreviado a 3 letras + punto, sin año). `format_date` original queda
  intacto, sigue usándose en todos los demás lugares de la ficha.
- El Twig (`data/page-formacion-testing.html`, dentro del `{% for
  modulo in data.modules.data %}` de `#oec-precios`) imprime las dos
  versiones siempre, envueltas en spans hermanos:
  `.oec-price-date-long` (la de `format_date`) y `.oec-price-date-short`
  (la de `format_date_short`), ambas dentro de un `.oec-price-date`
  (que reemplazó el `style="font-size:11px;color:#9ca3af"` inline que
  tenía antes esa fecha, ahora como clase).
- CSS (`oec-formacion.css`): por default (desktop) `.oec-price-date-long`
  visible y `.oec-price-date-short` oculta; dentro del `@media
  (max-width: 600px)` existente se invierten. Mismo patrón de "las dos
  variantes conviven en el HTML, el CSS decide cuál se ve" que ya usa
  el resto del plugin para mobile vs desktop — no hace falta JS ni
  media query dentro del propio filtro Twig (Twig no sabe en qué
  viewport está el visitante, así que la decisión tiene que vivir en
  CSS, no en PHP).

## Sistema de créditos por descuentos

Flujo completo ya implementado en `class-oec-ajax.php` (balance, cupones
vigentes, token de un solo uso por email, dos emails, resta de créditos) y
conectado en el frontend (`oec_check_credits`, `oec_list_coupons`,
`oec_request_redeem`).

**Decisión clave**: este sistema solo existe en las comunidades propias de
OEC (las que administramos nosotros) — en un sitio de socio queda
completamente inactivo, sin que haga falta configurar nada.

- `OEC_CREDITS_ALLOWED_DOMAINS` (en `oec-main.php`): lista hardcodeada de
  dominios habilitados. **Pendiente: Mario tiene que completarla** con los
  dominios reales de sus comunidades.
- `OEC_CREDITS_API_KEY_DEFAULT` (en `oec-main.php`): key real de la API de
  créditos, hardcodeada — pero solo tiene efecto si el dominio actual está
  en la lista de arriba (`oec_credits_system_enabled()`). **Pendiente:
  Mario tiene que completarla** con el valor real.
- Ojo: el string de la key igual queda dentro del archivo del plugin que
  se distribuye a TODOS los sitios (propios y de socios) — el gate de
  dominio solo controla si se *usa*, no evita que alguien con acceso al
  hosting de un sitio de socio pueda leer el archivo y ver el valor. Fue
  una decisión consciente de Mario (prioriza cero fricción para las
  comunidades propias); si en algún momento esto preocupa, la alternativa
  sin ese riesgo es cargar la key solo vía wp-admin (`oec_credits_api_key`)
  en cada comunidad propia, en vez de hardcodearla acá.
- El bloque de UI de créditos en el Twig está envuelto en
  `{% if extra.credits_enabled %}` — en un sitio no habilitado ni siquiera
  se renderiza (y `initCreditsBox()` ya no-opea solo porque el elemento no
  existe).
- `log_canje_a_sheets()` (la función vieja que registraba cada canje en
  una hoja de cálculo, "para chusmear") — **se descartó, no se va a
  portar.** No hace falta retomarlo.

## Protección contra corrupción de contenido por parte de WordPress

WordPress puede destrozar el Twig crudo pegado en el editor por **dos
mecanismos totalmente independientes** — los dos están neutralizados a
nivel de plugin (`oec-main.php`, sección "3e. PROTECCIÓN CONTRA
CORRUPCIÓN DE GUTENBERG"), sin depender de que cada sitio/usuario haga
nada especial:

1. **Corrupción al editar (Gutenberg block-validation)** — con el editor
   de bloques, simplemente **abrir** para editar una página con un bloque
   "HTML personalizado" dispara la validación de bloques de Gutenberg,
   que re-parsea el HTML guardado con el tokenizer del propio navegador
   para compararlo contra lo esperado. Ese tokenizer no entiende Twig:
   `<option {% if opt.selected %} selected{% endif %}>` se transforma en
   atributos HTML falsos (`{%="" if="" opt.selected="" %}=""...`). Pasa
   con solo abrir el editor (no hace falta ni tocar nada ni guardar para
   que se corrompa en memoria; un guardado posterior sí lo persiste) — y
   es independiente de que el bloque ya sea "texto plano" (lo es). Fix:
   `oec_post_uses_shortcodes()` detecta si un post usa `[oec-content]`
   (vía `has_shortcode()`; desde 2026-09-26 ya no mira `[oec-list]`, que
   no lleva Twig), y tres filtros nativos de
   WordPress actúan en consecuencia — `use_block_editor_for_post` fuerza
   el editor clásico para esas páginas (sin plugin externo tipo "Disable
   Gutenberg"), `user_can_richedit` saca directamente la pestaña
   Visual/TinyMCE (otra vía de corrupción si alguien la usa), y
   `wp_insert_post_data` es una red de seguridad: si detecta la firma
   típica de esta corrupción (`{%=""`/`%}=""`) en un guardado, lo bloquea
   y mantiene la versión anterior en vez de persistir la rota (avisa por
   `admin_notices`).
2. **Corrupción al mostrar (`wpautop`)** — WordPress le aplica `wpautop()`
   al contenido en el filtro `the_content` (prioridad 10): envuelve en
   `<p>` cada salto de línea en blanco. Con 800 líneas de CSS/JS/Twig
   crudo, esto revienta todo visualmente (esto NO se guarda en la base —
   es puramente al renderizar, el `post_content` real queda intacto).
   WordPress normalmente evita esto solo (`do_blocks()` detecta un
   comentario `<!-- wp:... -->` en el contenido y saca `wpautop` al
   vuelo) — pero es frágil: si el comentario no está (o alguien lo borra
   sin saber para qué sirve — nos pasó a nosotros mismos), `wpautop`
   vuelve a actuar. Fix: un filtro propio en `the_content`, prioridad 8
   (antes que `wpautop`), que saca `wpautop` **de forma incondicional**
   para cualquier página con nuestros shortcodes, sin depender de ningún
   comentario de bloque. Mismo patrón de "filtro que se autoelimina" que
   usa `do_blocks()` internamente.

**Conclusión práctica**: al pegar el shortcode en un bloque de WordPress,
**no hace falta** envolverlo en `<!-- wp:html -->...<!-- /wp:html -->` —
ambos problemas ya están cubiertos por el plugin. Si algo se ve corrompido
de una de estas dos formas después de editar a mano, sospechar primero de
esto antes de asumir que el Twig está mal escrito.

## Cacheo en Cloudflare — qué se puede desactualizar, y el webhook de refresco

Mario va a poner estas páginas detrás de Cloudflare con caché de página
(24h de TTL). Análisis completo de qué se rompe/desactualiza con eso:

- **El número del countdown en sí — SEGURO**: `updateCountdowns()`
  calcula contra `Date.now()` real del visitante en su navegador, no
  contra el momento en que se generó el HTML cacheado — nunca muestra
  un número mal, sin importar cuánto tiempo lleve cacheada la página.
- **Lo que SÍ queda "congelado" hasta por 24h** (todo lo que se decide
  con Twig/PHP al momento de generar el HTML, comparando contra "now"
  de ESE momento, no del visitante):
  - `enrollment_closed`/`fecha_tipo` en cada tarjeta de `[oec-list]`
    (badges, si existe el countdown, el `enrollment=opened` que ya
    filtró la API al pedir la lista) — una formación que cierra
    inscripción durante la ventana de caché sigue mostrándose como
    abierta, con countdown tickeando, hasta que expire el caché.
    Afecta más a una tira de "últimos días para inscribirte", justamente
    por ser la más urgente.
  - `from-date="next-month"`/`"this-month"` — mal exactamente en el
    límite de mes (si el caché se llena el último día del mes y sigue
    sirviéndose al día siguiente).
  - **`openEnrollment`/`force_contact` en la FICHA de formación**
    (`page-formacion-testing.html:17`) — el de mayor impacto de negocio:
    si una formación cierra inscripción durante la ventana de caché, la
    página sigue mostrando el botón de compra y el JSON-LD con
    `offers.availability: InStock`. Si ABRE durante la ventana (pasa de
    cerrada a abierta), sigue mostrando el formulario de "avísame
    cuando abra" en vez del botón de compra — venta perdida.
  - Nonces AJAX (`OEC_AJAX_NONCE`, formularios de contacto/créditos/canje)
    — quedan fijos en el HTML cacheado; si el nonce vence antes que el
    caché, esos formularios fallan con "Sesión inválida, recarga la
    página e intenta de nuevo" (visible, no silencioso, pero sí fricción).

**Webhook de refresco — ELIMINADO (2026-09-28)**: existió un `POST /wp-json/oec/v1/purge-cache`
(`includes/class-oec-webhook.php`) que limpiaba el caché del plugin y purgaba URLs en Cloudflare, con
Zone ID/API Token/"URLs a purgar" en wp-admin. Decisión de Mario: el plugin puede o no estar detrás
de Cloudflare, así que no se mete con eso. En wp-admin → OEC → Configuración queda SOLO una caja
"Caché del plugin" con el botón **"Actualizar caché"** (`oec_clear_cache` → `OEC_Api::clear_cache()`);
el botón duplicado "Limpiar caché" del encabezado de "Configuración de Conexión" se sacó. Copia del
archivo borrado en el scratchpad de esa sesión. Las opciones viejas (`oec_webhook_secret`,
`oec_cloudflare_*`, `oec_cache_purge_extra_urls`) pueden quedar en la base de sitios donde se abrió
esa pantalla; no las lee nadie.

**`OEC_Api::clear_cache()` y la caché de objetos**: borra con un `DELETE` directo, que no pasa por
`delete_option()`. Por eso después invalida a mano `wp_cache` (cada opción borrada + `alloptions` +
`notoptions`). Sin eso, en un sitio con Redis/Memcached el botón no tenía efecto (se detectó al
probarlo: `get_option()` seguía devolviendo el valor borrado).

## Colisión de CSS con el tema `oec-wp-theme` ("Lightweight WordPress company theme")

Mario tiene un segundo proyecto relacionado, un tema de WordPress liviano
para el sitio de la empresa (`wp-content/themes/oec-wp-theme`, repo propio).
Al activarlo en `oec-test.local`, rompió visualmente la ficha de formación
(`[oec-content]`): enlaces subrayados donde no debían (incluido el botón
"INICIAR INSCRIPCIÓN", que además cambió de color), viñetas dobles en la
sección "Contenidos", espacios de más en el acordeón "Más información", y
tipografía distinta en el hero.

**Causa raíz encontrada y confirmada por código (no solo visualmente)**:
`page.php` del tema le pone la clase `post-content` a la `<article>` de
**cualquier** página (`page.php:19`, `post_class('post-content')`) — pero
el bloque de tipografía `.post-content h2/h3/h4/p/ul/ol/li/a/blockquote/
code/pre` en `style.css` (sección con encabezado "SINGLE POST" en el propio
archivo) está pensado únicamente para el cuerpo de una entrada de blog:
`single.php` es la ÚNICA plantilla que además le agrega la clase
`entry-content` (`single.php:40`, `class="post-content entry-content"`).
Como esas reglas usan selectores de una sola clase (especificidad 0,1,1) y
el CSS del plugin en varios lugares usaba selectores de elemento sueltos
(`a { text-decoration: none }`) o de una sola clase sin `!important`
(`.oec-btn-enroll`, `.oec-ac-btn h3`, `.oec-prose ul`...), y como WordPress
carga los `wp_enqueue_scripts` de los plugins antes que los del tema (el
CSS del tema queda más abajo en el `<head>`, así que gana los empates de
especificidad), el tema terminaba pisando el diseño del plugin en
cualquier página — no solo en esta, en cualquier sitio que use este tema
con cualquier plugin que renderice su propio HTML dentro de una página.

**Arreglo aplicado (en el repo del TEMA, no en este)**: se scopearon esas
~9 reglas de `.post-content` a `.post-content.entry-content` en
`style.css` — así solo se aplican cuando la página es realmente un post de
blog (que sí trae ambas clases), nunca a una página común que puede tener
un shortcode/plugin con su propio diseño completo adentro. Si en algún
momento una página SIN shortcode necesita esta misma tipografía de
artículo, la forma correcta es agregarle también la clase `entry-content`
en su propio template, no aflojar el selector de nuevo.

**Arreglo aplicado acá (en el plugin)**: `#oec-hero` y `#oec-mobile-bar`
(`css/oec-formacion.css`) son los dos únicos bloques de la ficha que viven
FUERA de `.oec-page` (que sí declaraba su propia `font-family`) — no
tenían su propia declaración de fuente y por eso heredaban lo que sea que
el `body` del tema activo definiera. Se les agregó la misma pila de
fuentes del sistema explícitamente, para que no dependan de que el tema
active no toque `body { font-family }` — importante porque el plugin se
instala en sitios que no administramos, donde no hay forma de controlar
qué define el tema de esa comunidad en `body`.

**Hallazgo relacionado, sin resolver todavía (a criterio de Mario)**:
`page.php` del tema también imprime SIEMPRE su propio
`<h1><?php the_title(); ?></h1>` + breadcrumb genérico dentro de
`.page-hero`, antes del `<article>` — confirmado leyendo el código, no
solo intuido. En una página como "Formación", que ya trae su propio
`<h1 class="oec-h1">` con el título real de la formación (y su propio
`BreadcrumbList` vía JSON-LD, ver sección de SEO más arriba), esto
reintroduce el mismo problema de doble-H1 que ya se había encontrado y
corregido una vez en la landing de nutrición deportiva (ver "Single-H1-
per-page SEO best practice" en el historial del proyecto) — pero ahora a
nivel de TEMA, afectando a cualquier página que use un shortcode con su
propio hero/breadcrumb. No se tocó todavía porque es una decisión de
arquitectura del tema (¿todas las páginas quieren ese hero genérico, o
hace falta una plantilla/bandera para que las páginas "aplicación"
—las que solo contienen un shortcode— lo salteen?), no algo para resolver
sin consultarlo.

**Decisión tomada después (Mario, 2026-09-12): blindar TODO, no solo este
caso puntual.** Motivo textual: "el tema se tiene que adaptar al plugin,
ya que el tema nos sirve para 5 o 6 implementaciones nuestras nomás, el
plugin nos tiene que servir para infinitas implementaciones en infinitos
temas". Se hizo un blindaje completo de estilos Y funciones — ver sección
siguiente.

## Blindaje del plugin contra CUALQUIER tema/plugin host (CSS + JS + PHP)

Filosofía general, para toda esta sección: **el plugin nunca debe asumir
nada sobre lo que hace el tema o los demás plugins del sitio donde se
instala** (puede ser cualquiera de infinitos sitios de socios que no
administramos) — cualquier estilo, ID, nombre de función/clase, o variable
global del plugin puede chocar con algo genérico del entorno, y en ese
choque el plugin tiene que ganar siempre. Se atacaron tres frentes:

### 1. CSS — `!important` selectivo, no ciego

`css/oec-formacion.css` y `css/oec-formaciones.css` tenían gran parte de
sus reglas sin `!important` (selectores de una sola clase o de elemento
suelto, especificidad baja) — cualquier hoja de estilos "genérica de
página" de un tema (como pasó con `oec-wp-theme`, ver sección anterior)
puede pisarlas. Se agregó `!important` a TODA declaración de estas
propiedades, en ambos archivos: `color`, `background`/`background-color`,
`font-family`/`font-weight`/`font-style`/`font-size`, `line-height`,
`text-decoration`/`text-align`/`text-transform`/`text-shadow`,
`letter-spacing`, `list-style`/`list-style-type`/`list-style-position`,
`margin*`, `padding*`, `border*`/`border-radius`, `box-shadow`, `outline`,
`white-space`.

**Por qué NO se tocaron TODAS las propiedades (nada de `display`,
`cursor`, `user-select`, `flex`, `width`, `height`, `position`, `opacity`,
`transform`, `transition`, `animation`, `overflow`, `box-sizing`, layout
de flex/grid, `scroll-behavior`)**: esas SÍ se manipulan en caliente desde
JS vía `elemento.style.propiedad = ...` en varios lugares (acordeones,
dropdowns, drag-to-scroll de carruseles, la píldora animada del hero,
paneles de país/moneda, etc. — ver `js/oec-formacion.js`,
`js/oec-frontend.js`, `js/oec-formaciones.js`). Un `!important` en la hoja
de estilos GANA incluso a un estilo inline puesto por JS — si se le
hubiera puesto `!important` a `display`, por ejemplo, ningún acordeón,
dropdown ni carrusel del sitio volvería a abrir/cerrar nunca más. Antes de
tocar una propiedad nueva con `!important` en el futuro, buscar primero
`.style.esaPropiedad` en los 3 archivos JS — si aparece, no ponerle
`!important` en el CSS.

Dentro de las propiedades SÍ blindadas, la jerarquía interna del propio
plugin se mantiene intacta a propósito: cuando dos reglas propias
compiten por la misma propiedad (ej. `p` de base vs `.oec-prose p` más
específico), ambas quedaron con `!important` — entre reglas todas
`!important`, la especificidad normal se sigue respetando, así que la más
específica de las DOS sigue ganando iguales que antes. Lo único que
cambió es que las dos ahora también le ganan a cualquier regla externa NO
`!important`, sea cual sea su especificidad u orden de carga.

`@keyframes` se dejó completamente intacto (el `!important` ahí no tiene
efecto real, y las animaciones no compiten con un tema por especificidad
de todos modos).

### 2. IDs de HTML — todos con prefijo `oec-` o `oec_`

`data/page-formacion-testing.html` tenía ~28 ids SIN prefijar,
compartidos por su nombre genérico con lo que cualquier tema/plugin
podría usar en la misma página — un ID duplicado en una página HTML rompe
`getElementById`, `querySelector('#id')` y CSS `#id` de forma
impredecible (gana el que sea, según orden del DOM). Los más riesgosos
eran literalmente `id="top"` (el wrapper principal de toda la ficha,
`.oec-page`) y `id="precios"`/`id="contacto"`/`id="right-column"` —
nombres que CUALQUIER tema podría reutilizar sin pensarlo dos veces.
Todos se renombraron con el prefijo `oec-` (o `oec_` cuando el id original
ya usaba guion bajo, para tocar lo mínimo posible), consistente en HTML +
CSS + JS:

`fechas`, `presentacion`, `docentes`, `contenidos`, `opiniones`,
`bullets`, `masinformacion`, `contacto` (las 8 secciones del sticky nav,
más el array `navSections` en `oec-frontend.js`), `menu-sticky`,
`bullet-pay`, `disc-early-payment`, `countries_select`,
`currencies_select`, `organization-description`, `pierdealgo`,
`po_bullet`, `po_div`, `po_span`, `precios`, `r-column`, `reg_config`,
`regional_change`, `right-column`, `sticky-open`, `sticky-close`, `top`,
`training-title`, y el patrón dinámico `more_reviews_${next}` (el botón
"cargar más opiniones" que se regenera con un número creciente cada vez
que se hace click).

**Ojo con `page-formacion.txt`** (producción, stale — ver "Archivos
clave"): tiene ESTOS MISMOS ids sin prefijar (`precios`, `right-column`,
`training-title`, `organization-description`...). No se tocó, siguiendo
la regla de siempre de no editarlo — pero significa que la producción
actual (mientras no se porte `-testing.html`) sigue con este riesgo
latente. Al portar la plantilla de testing a producción (pendiente #1),
este blindaje de IDs viaja solo con el resto de los cambios.

**Convención para código nuevo**: cualquier `id="..."` nuevo que se
agregue a una plantilla del plugin (ficha, listado, o una futura landing)
tiene que empezar con `oec-` (o `oec_` si el resto usa guion bajo) — sin
excepción, aunque el nombre "obviamente" no vaya a chocar con nada.

### 3. Funciones y clases PHP/JS — inmunes a colisión de nombre, no solo a pisarse el diseño

Este es el riesgo más grave de los tres: una colisión de CSS rompe el
diseño, pero una colisión de **nombre de función o clase PHP** (dos
`function oec_debug_time()` o dos `class OEC_Shortcodes`) es un **fatal
error de PHP que tira abajo el sitio entero**, no solo esta página. Se
confirmó que el tema `oec-wp-theme` usa el MISMO prefijo `oec_` para sus
propias funciones (misma autoría, mismo criterio de nombres) — hoy no hay
ningún nombre exacto repetido entre plugin y tema, pero nada lo impide a
futuro, y el plugin además se instala en sitios de terceros con sus
propios temas/plugins fuera de nuestro control.

**Arreglo**: las 19 funciones sueltas de `oec-main.php` (`oec_debug_time`,
`oec_get_page_bundle`, `oec_seo_and_stars_metadata`, etc.) y las 5 clases
del plugin (`OEC_Admin`, `OEC_Ajax`, `OEC_Api`, `OEC_Shortcodes`,
`OEC_Webhook`) quedaron envueltas en guards:

```php
if (!function_exists('oec_debug_time')) {
    function oec_debug_time(...) { ... }
}
```
```php
if (!class_exists('OEC_Shortcodes')) {
    class OEC_Shortcodes { ... }
}
```

**Por qué esto y no un refactor a namespace/clase única**: un namespace
de verdad es más "correcto" en teoría, pero hay que tocar cada
`add_action`/`add_filter` con callback en string (`'oec_xxx'` pasa a
necesitar `__NAMESPACE__ . '\\oec_xxx'` o un array callback) en varios
archivos, con riesgo real de romper un hook por un descuido de sintaxis.
El guard `function_exists`/`class_exists` da la MISMA garantía (cero
fatal error por colisión) sin tocar ni un solo call site — y como
WordPress carga los plugins ANTES que el tema, si alguna vez hay una
colisión real, la definición del PLUGIN gana siempre (se carga primero),
y la del tema/otro plugin simplemente no se redeclara — exactamente el
comportamiento que hace falta ("el tema se adapta al plugin, no al
revés"), gratis, con este patrón. Ya existía un precedente parcial de
esta misma idea en el código (`class-oec-ajax.php`/`class-oec-admin.php`/
`class-oec-shortcodes.php` ya llamaban a `oec_credits_system_enabled()`
protegido con `function_exists()` en el call site) — esto extiende el
mismo criterio a la DEFINICIÓN, de forma consistente.

**Convención para código nuevo**: toda función/clase global nueva que se
agregue en `oec-main.php` o `includes/*.php` tiene que ir envuelta en su
propio guard `function_exists`/`class_exists`, igual que las que ya
están. Si se agrega una función DENTRO de una clase (método), no hace
falta — un método no puede colisionar con nada fuera de esa clase.

**JS — mismo criterio, dos funciones renombradas**: `js/oec-formacion.js`
exponía dos funciones a `window` sin prefijo — `metaAddToCart` (llamada
desde `onclick="..."` en los botones de inscripción del Twig) y
`get_reviews` (desde un link "cargar más opiniones"). Nombres así de
genéricos son un blanco fácil para chocar con un snippet de tracking de
terceros (Meta Pixel, GTM) o con JS de cualquier tema/plugin del sitio —
se renombraron a `oec_metaAddToCart`/`oec_get_reviews`, actualizando los 4
call sites `onclick="..."`/`href="javascript:..."` en
`page-formacion-testing.html` y la auto-referencia interna del propio
`get_reviews` (arma el link de "cargar más" de la página siguiente). El
resto de las funciones JS del plugin (`activateFrame`, `flash`,
`fallbackCopy`, `replaceWA`, y todas las de `oec-formacion.js`/
`oec-frontend.js`/`oec-formaciones.js`) ya vivían dentro de IIFEs
`(function(){...})()` — sin fuga a `window`, ningún riesgo de colisión;
se verificó cada una específicamente, no se tocaron.
**CORRECCIÓN (2026-09-25, "Blindaje v2")**: lo de arriba era FALSO para `oec-formacion.js` —
declaraba ~40 funciones globales (`debounce`, `throttle`, `qsp`, `setExp`, `getExp`…). Ahora todo
el archivo vive en una IIFE; ver sección "Blindaje v2".

**Convención para código nuevo**: cualquier función JS que necesite
exponerse a `window` (para un `onclick`/`href="javascript:"` inline, por
ejemplo) tiene que llamarse `oec_algo`, nunca un nombre genérico. Todo lo
demás va dentro de una IIFE.

### Verificación hecha

`php -l` sobre los 6 archivos PHP tocados (sin errores), balance de
llaves/paréntesis en ambos CSS (428/428 y 169/169, sin desbalances),
`node -c` sobre los 2 archivos JS de la ficha (sin errores), y una prueba
real en vivo contra `oec-test.local`: `/formaciones`, la landing de
nutrición deportiva, una ficha real con `?oec_debug=1` (panel de debug
funcionando, sin fatal/parse errors, sin warnings/notices en el HTML), y
el webhook (`POST /wp-json/oec/v1/purge-cache` sigue devolviendo 401 sin
secreto, como corresponde) — las 5 clases envueltas en `class_exists`
siguen instanciándose y funcionando exactamente igual que antes.

## Compatibilidad con WordPress Multisite

Mario pidió (2026-09-17) confirmar que el plugin esté preparado para
instalarse en una red multisite. Auditoría hecha buscando los patrones
típicos que rompen en multisite (`grep` sobre TODO el plugin, sin
`vendor/`):

- **Nada de tablas/prefijos hardcodeados**: la única query directa a
  `$wpdb` (`OEC_Api::clear_cache()`, borra las opciones `oec_cache_*`)
  usa `$wpdb->options` — WordPress resuelve solo esa propiedad a la
  tabla de opciones del sitio ACTUAL (`wp_options`, `wp_2_options`,
  `wp_3_options`...) según el blog activo, así que ya es multisite-safe
  sin tocar nada.
- **Todo el estado del plugin vive en `wp_options`** (`get_option`/
  `update_option`/`delete_option`, más algún `set_transient`) — color de
  marca, token de la API, ID de Botmaker, secreto del webhook, caché de
  `OEC_Api`, todo. Como `wp_options` es una tabla POR SITIO en
  multisite, cada sitio de la red configura y cachea de forma
  completamente independiente sin que haga falta ningún código especial
  — es exactamente el comportamiento que ya quiere la arquitectura del
  plugin ("mismo componente, pegado en sitios distintos con branding/
  configuración propia").
- **Sin `wp_cache_*` (caché de objetos)**: si el plugin usara la Object
  Cache API de WordPress con un backend persistente compartido en toda
  la red (Redis/Memcached, común en instalaciones grandes) y sin
  especificar `group` correctamente, ahí sí podría haber fuga de datos
  entre sitios — no es el caso, el caché se guarda como filas de
  `wp_options` directamente (`oec_cache_*`), que ya está aislado por
  sitio como se explicó arriba.
- **Rutas de assets con `plugin_dir_url()`/`plugin_dir_path()`**, nunca
  una URL armada a mano — correctas en cualquier sitio de la red, ya
  que apuntan al directorio real y compartido del plugin
  (`wp-content/plugins/oec-wordpress-plugin/`), no a algo específico de
  un sitio.
- **Sin `is_multisite()`/`switch_to_blog()`/`get_sites()` en ningún
  lado** — y no hace falta: el plugin nunca necesita leer/escribir datos
  de OTRO sitio de la red desde el contexto de uno solo (cada shortcode
  solo le habla a la API externa de OEC y a las opciones del sitio
  actual), así que no hay ningún caso de uso que requeriría esas
  funciones.
- **Menú de ajustes** (`OEC_Admin::add_menus()`) registrado en
  `admin_menu` (no `network_admin_menu`) — a propósito: en un network
  activado, cada sitio sigue viendo y configurando SU PROPIO wp-admin →
  OEC → Configuración (branding, tokens, secreto del webhook, ID de
  Botmaker...) de forma independiente, que es el comportamiento
  correcto para este plugin (no un ajuste único para toda la red).
- **`register_rest_route()`/`add_rewrite_rule()`** — ambos se registran
  en hooks estándar (`rest_api_init`/`init`) que corren una vez por
  request de CADA sitio; WordPress ya resuelve el namespace REST y las
  reglas de reescritura por sitio sin intervención del plugin.

**Único ajuste hecho, defensivo más que correctivo**:
`OEC_CREDITS_ALLOWED_DOMAINS`/`OEC_CREDITS_API_KEY_DEFAULT`/
`OEC_REDEEM_CONFIRM_SLUG` (`oec-main.php`) se definían con `define()`
SIN el guard `if (!defined(...))` que ya usaban `OEC_ENV`/
`OEC_CACHE_ENABLED` un poco más arriba en el mismo archivo — inconsistente
con el resto. Si por cualquier motivo este archivo llegara a incluirse
dos veces en el mismo request (un MU-plugin raro, un `sunrise.php`
custom, un entorno de testing que hace `include` manual), un `define()`
duplicado tira un warning de PHP ("Constant already defined") en vez de
fallar silencioso — no es un escenario exclusivo de multisite, pero es
justamente en redes grandes/complejas donde aparecen más `sunrise.php`/
mu-plugins raros, así que se guardó igual que las otras dos constantes,
por consistencia. `php -l` corrido después, sin errores.

**Conclusión**: no se encontró ningún bloqueante real para multisite —
la arquitectura ya usaba las APIs correctas de WordPress
(`get_option`/`update_option`/`plugin_dir_url()`) desde antes, que son
multisite-safe por diseño. Lo único pendiente, y esto es igual en
single-site, es que la regla de reescritura de `/formacion/...`
necesita un "guardar cambios" en Ajustes → Enlaces permanentes la
primera vez que se activa en un sitio nuevo (no hay
`register_activation_hook` que dispare `flush_rewrite_rules()`
automático) — si al instalar en un sitio nuevo de la red las URLs de
`/formacion/...-t-XXXXXXXXXXXXXX/` dan 404, revisar esto primero.

**Actualización 2026-09-17 — `oec-test.local` YA es multisite, cambió
el flujo de pruebas en local**: en la siguiente sesión de trabajo se
descubrió (probando en vivo, no algo que se haya tocado desde este
repo) que Mario ya convirtió el sitio local a una red multisite por
subdirectorio, con al menos:
- `blog_id=1`: `oec-test.local/` (sitio raíz — redirige con 302 a
  `/es/`, no parece servir contenido propio).
- `blog_id=2`: `oec-test.local/es/` — **este es el sitio real donde se
  prueba todo ahora**. Tablas propias (`wp_2_posts`, `wp_2_options`,
  etc.) — las opciones del plugin (`oec_equipo_ventas`,
  `oec_brand_color`, `oec_token`...) viven en `wp_2_options`, NO en
  `wp_options` a secas.
- `blog_id=3`: `oec-test.local/en/` — sin confirmar contenido.

**Las páginas "Formación"/"Formaciones" tienen OTROS IDs acá**: dentro
de `wp_2_posts`, "Formación" es el post **ID 8** (no 65) y
"Formaciones" es el post **ID 7** (no 64). Cualquier script de sync
tipo `mysqli` (ver "Aprendizaje de proceso" al principio de este
archivo) tiene que apuntar a `wp_2_posts` con estos IDs nuevos —
escribir a `wp_posts`/ID 65/64 (el patrón viejo, de antes de
multisite) actualiza el sitio RAÍZ, que no es el que se sirve en
`/es/...` y por lo tanto no tiene ningún efecto visible. **Antes de
sincronizar de nuevo, confirmar que estos IDs/tabla siguen siendo los
correctos** — corrieron esto una sola vez, no está garantizado que
seguirán siendo así para siempre (Mario podría reestructurar la red de
nuevo).
- URLs de prueba actualizadas: `http://oec-test.local/es/formaciones/`
  y `http://oec-test.local/es/formacion/{slug}-t-{id}/` (con el
  prefijo `/es/`, antes no hacía falta).

## Sección de Contacto — chat anónimo hardcodeado + reglas por precio (2026-09-17)

A pedido de Mario, la sección "¿Alguna duda?" y los íconos flotantes de
contacto se rediseñaron para depender de **quién atiende** (equipo de
ventas de OEC o no, `extra.equipo_oec`) y, si atiende OEC, de **cuánto
cuesta la formación** (`data.prices.total`, el mismo campo que ya
llega en la respuesta principal de la API de formación — no hace falta
pedir nada nuevo).

**Botmaker dejó de ser configurable por sitio — ahora está hardcodeado
en el plugin**: el campo "Botmaker — ID de proyecto (chat anónimo)"
que existía en wp-admin → OEC → Configuración se sacó por completo
(input, guardado, y la variable `$botmaker_id` que lo leía). En su
lugar, `oec-main.php` define `OEC_BOTMAKER_PROJECT_ID` (valor
`6EJESDV1VQ`, el mismo que ya estaba cargado para pruebas) con el
mismo patrón `if (!defined(...))` que el resto de las constantes del
plugin. Motivo (explicado por Mario): el chat anónimo SIEMPRE es el
proyecto de Botmaker de OEC — no tiene sentido que cada sitio de socio
lo configure, ya que solo se ofrece cuando el equipo de OEC atiende el
contacto (ver abajo). `class-oec-shortcodes.php` arma
`extra.botmaker_id` a partir de esa constante
(`defined('OEC_BOTMAKER_PROJECT_ID') ? OEC_BOTMAKER_PROJECT_ID : ''`),
no de `get_option()` — el Twig sigue leyendo `extra.botmaker_id` igual
que antes, así que no hizo falta tocar su nombre en ningún lado.

**Tabla de verdad completa** (calculada en el Twig,
`data/page-formacion-testing.html`, justo debajo de `wa_link`/
`chat_message`, en 4 variables: `showChatAnonimo`, `showWhatsappBlock`,
`showFloatWhatsapp`, `showFloatBotmaker`) — **actualizada 2026-09-18**
para sumar el estado de inscripción (`openEnrollment`, ya calculado
arriba en el mismo archivo) como segunda condición, ver sección propia
más abajo ("Chat anónimo también con inscripción cerrada"):

| ¿Atiende OEC? | Precio (`data.prices.total`) | ¿Inscripción abierta? | Bloque "Por chat anónimo" | Bloque "Por WhatsApp" | Ícono flotante |
|---|---|---|---|---|---|
| NO | (no aplica) | (no aplica) | ❌ | ✅ | WhatsApp |
| SÍ | < 200 | (no aplica) | ✅ | ❌ | Botmaker |
| SÍ | ≥ 200 | Cerrada | ✅ | ❌ | Botmaker |
| SÍ | ≥ 200 | Abierta | ❌ | ✅ | WhatsApp |

**Desde v1.4.21 (2026-10-08) es un OR estricto**: o WhatsApp, o chat directo, nunca los dos (antes la
última fila mostraba los dos bloques en Contacto). Ver la sección de v1.4.21.

Nunca los dos íconos flotantes a la vez — son mutuamente excluyentes
por diseño (mismo lugar en pantalla, mismo tamaño, código de color
distinto). El bloque "Por chat anónimo" en Contacto, cuando aparece,
es indiferente al monto Y al estado de inscripción (siempre se ofrece
si atiende OEC) — el monto y la inscripción SOLO deciden cuál ícono
flota y si además se suma "Por WhatsApp" en Contacto.

**Nuevo ícono flotante `#oec-float-botmaker`**: mismo lugar/tamaño/
comportamiento que `#oec-float-wa` (ya existía) —
`css/oec-formacion.css` unificó ambas reglas bajo un selector
compartido (`.oec-float-wa, .oec-float-botmaker`) para no duplicar
posición/sombra/transición, y cada uno solo difiere en color de fondo
(`#25D366` fijo para WhatsApp, `var(--oec-brand)` para Botmaker — este
último no tiene un color de marca propio como WhatsApp). Abre el
mismo widget de Botmaker que el botón de la sección Contacto.

**JS (`js/oec-formacion.js`, `initBotmakerChat()`) generalizado a
MÚLTIPLES disparadores**: antes buscaba un solo botón por `id`
(`#oec-botmaker-cta`); ahora usa
`document.querySelectorAll('.oec-botmaker-trigger')` y engancha el
mismo handler a todos los que haya — hoy son dos (el botón de Contacto
y el ícono flotante nuevo), cada uno con su propio `data-msg` (mismo
`chat_message` del Twig en los dos). El resto del mecanismo (vigía de
tamaño del iframe, `bmHide`/`bmShow`/`bmMaximize`/`bmSendMessage`,
detección de cierre desde adentro del widget) no cambió — ver la
sección "Sección de Contacto — 3 canales" más abajo para el detalle
completo de todo eso.

**Bug real encontrado probando en vivo — el ícono flotante podía
quedar fuera de la pantalla, mucho más abajo del viewport**: en una
formación puntual (un webinar con el banner "EN VIVO" activo), el
`getBoundingClientRect()` de `#oec-float-botmaker` daba `y≈3400` con
un viewport de 768px de alto — invisible en la práctica, había que
scrollear miles de píxeles para encontrarlo. Causa: un `<div>` sin
clase, ancestro directo del ícono, tenía
`transform: matrix(1,0,0,1,-512,0)` puesto por ALGO ajeno a este
plugin (**CORRECCIÓN 2026-09-25: SÍ era del propio plugin** — el `transform: translateX(-50%)`
de `#oec-bleed-wrapper` en `full_bleed_wrap()`; ya no existe, ver "Blindaje v2"; no se identificó el origen exacto en ese momento — no es del propio plugin,
se revisó `oec-formacion.js`/`oec-frontend.js` completos buscando
`appendTo`/`insertBefore` y no hay nada que mueva estos elementos ahí)
— con `position:fixed`, un ancestro con `transform` se vuelve el marco
de referencia en vez del viewport, exactamente el mismo mecanismo ya
documentado en este archivo para `#oec-region-panel`/`#menu-sticky`/
`.oec-buscando-overlay`. Confirmado que NO es un bug general del sitio
(en otra formación sin el banner "EN VIVO", `#oec-float-wa` se
posicionaba perfecto, sin ancestro con transform) — algo puntual de
esa página en particular. Fix (mismo patrón ya establecido, aplicado
preventivamente en vez de perseguir el origen exacto del transform):
`$('#oec-float-wa, #oec-float-botmaker').appendTo(document.body);` al
principio del `jQuery(document).ready(...)` de `oec-formacion.js` — los
mueve a `<body>` apenas carga la página, inmunes a cualquier ancestro
con transform que aparezca en el árbol, venga de donde venga. Verificado
en vivo: mismo `getBoundingClientRect()` después del fix da `y≈692`,
dentro del viewport, botón visible y funcional (probado: click real
abre el widget de Botmaker con el mensaje predeterminado).

**Verificado en vivo, los 3 casos de la tabla completos** (en
`oec-test.local/es/`, toggleando `oec_equipo_ventas` en `wp_2_options`
para forzar cada escenario y restaurando el valor original al
terminar): caso "NO atiende OEC" (WA flotante + bloque WhatsApp, sin
rastro de Botmaker en el HTML), caso "SÍ atiende OEC + precio < 200"
(training real con `data.prices.total = 0`: flota Botmaker, bloque
chat sí/WhatsApp no), caso "SÍ atiende OEC + precio ≥ 200" (training
real con `data.prices.total = 516`: flota WhatsApp, los dos bloques de
Contacto). `php -l` en los 3 archivos PHP tocados, `node -c` en el JS,
balance de llaves del CSS — todo sin errores.

**Bug real encontrado por Mario al día siguiente — la "pelotita" de
Botmaker volvía a aparecer, pero SOLO en la SEGUNDA apertura del chat
en la misma carga de página**: con dos disparadores ahora en la misma
pantalla (la burbuja flotante y el botón de la sección Contacto,
ambos con la clase `.oec-botmaker-trigger`), Mario reportó: abrir con
la burbuja flotante y cerrar andaba perfecto, pero abrir DESPUÉS con
el botón de Contacto (mismo page load) y cerrar dejaba la pelotita
flotante de Botmaker con su mensaje predeterminado pegada en pantalla
(exactamente el bug "minimizado" que ya se había resuelto para el
PRIMER open/close, ver más arriba). Reproducido en vivo de forma
determinística: 1er ciclo (abrir+cerrar) siempre OK, 2do ciclo (abrir
con cualquier disparador+cerrar, en la misma carga de página) siempre
roto — no importaba cuál disparador se usara para el 2do ciclo.

Causa raíz (confirmada inspeccionando `closeBtn.dataset.oecBound`
antes/después de cada click, no adivinada): el listener de "Cerrar
chat" se pone con `{ once: true }` — se autoelimina solo después de
dispararse una vez. El vigía (`setInterval`, cada 400ms) evita poner
un segundo listener mientras `closeBtn.dataset.oecBound === '1'`,
asumiendo que Botmaker SIEMPRE recrea el botón (`document.write`) en
cada cambio de estado — pero en una REAPERTURA (no un cambio de estado
dentro de la misma sesión de chat, sino abrir de nuevo después de
haber cerrado antes), Botmaker a veces REUSA el mismo nodo `<button>`
de la vez anterior en vez de crear uno nuevo. Ese nodo reusado todavía
tenía `dataset.oecBound = '1'` de la primera apertura — pero el
listener `{once:true}` que puso ese flag ya se había disparado y
autoeliminado al primer cierre. Resultado: el vigía veía `oecBound`
en `'1'` y NUNCA volvía a enganchar un listener nuevo — clickear
"Cerrar chat" la segunda vez no hacía absolutamente nada,
`userWantsOpen` se quedaba en `true` para siempre, y el widget quedaba
visible en su estado "minimizado" (330×110, pelotita con la pregunta
default de Botmaker) sin que nada lo volviera a esconder.

Fix (`js/oec-formacion.js`, `initBotmakerChat()`): el propio handler
del click, cuando se dispara, ahora también limpia el flag
(`delete closeBtn.dataset.oecBound;`) ANTES de llamar a `setOpen(false)`
— así, si el mismo nodo sobrevive y se reusa en una futura apertura, el
vigía lo vuelve a ver "libre" y le engancha un listener fresco, sin
importar si Botmaker reconstruyó el DOM o reusó el nodo viejo.
Verificado en vivo con la MISMA secuencia que reportó Mario, 3 ciclos
seguidos en la misma carga de página (flotante → Contacto → flotante
de nuevo), inspeccionando `body.classList.contains('oec-bm-chat-open')`
y el `display` real del iframe antes/después de cada cierre — los 3
ciclos cerraron perfecto, sin ningún rastro de la pelotita. **Si este
bug vuelve a aparecer**, sospechar primero de este mismo mecanismo
(`dataset.oecBound` desincronizado del ciclo de vida real del
listener `{once:true}`) antes de perseguir otra causa.

## Estilo de "bloques" de la ficha — calcado del checkout real (2026-09-18)

A pedido de Mario, se alinearon bordes/fondo/radios/sombras de los
bloques grandes de la ficha (`.oec-card`, `.oec-rc`, `.oec-rc-sticky`,
`.oec-ac-item`) con el aspecto visual del checkout real
(`https://{comunidad}.onlineeducation.center/checkout3/{slug}`, un
front-end en React/Tailwind, ajeno a este repo). **No se adivinaron
los valores** — se inspeccionó el checkout en vivo (`getComputedStyle()`
sobre la tarjeta principal y las filas de opción de módulos) para
sacar los números exactos:
- Tarjeta principal del checkout: clases Tailwind `bg-white rounded-2xl
  border border-slate-200 shadow-sm` → computado:
  `border-radius: 16px`, `border: 1px solid #e2e8f0`,
  `box-shadow: 0 1px 3px 0 rgba(0,0,0,.1), 0 1px 2px -1px rgba(0,0,0,.1)`.
- Fila de opción de módulo: `rounded-xl border-2 border-slate-200` →
  `border-radius: 12px`, color de borde igual (`#e2e8f0`).

Aplicado en `css/oec-formacion.css`: `.oec-card` (todas las secciones:
Docentes, Presentación, Contenidos, Opiniones, Por qué elegir, Más
información, Contacto) y `.oec-rc`/`.oec-rc-header` (caja de precios no
sticky) con los mismos valores; `.oec-ac-item` (filas de acordeón — cada
docente, cada módulo) al mismo color de borde y `border-radius: 12px`
(antes 10px).

**Corrección posterior — `.oec-rc-sticky` (la versión que sigue al
scroll) NO debía tener una sombra distinta**: el primer intento le
puso a propósito una sombra más fuerte (`0 4px 16px`), asumiendo que
"flotar" pegado en el scroll necesita más elevación visual que un
bloque estático — supuesto propio, sin verificarlo contra la
referencia real. Mario lo marcó ("lo que no ha quedado bien... es
nuestro bloque sticky"); inspeccionando el checkout de nuevo, esta vez
su PROPIO "Resumen de compra" (también `position:sticky`,
`div.sticky.top-[135px]` envolviendo `bg-white rounded-2xl border
border-slate-200 shadow-sm`) — usa la MISMA sombra suave que cualquier
tarjeta normal, sin tratamiento especial por ser sticky. Se corrigió
`.oec-rc-sticky` al mismo `box-shadow` que `.oec-card`/`.oec-rc`
(`0 1px 3px 0 rgba(0,0,0,.1), 0 1px 2px -1px rgba(0,0,0,.1)`) — ya no
"inventar" un estilo de sticky que la referencia real no tiene.
**Aprendizaje**: al calcar el estilo de una referencia externa, si hay
una versión sticky/flotante de algo en la referencia, inspeccionar
ESA versión puntual también — no asumir que "sticky" implica
automáticamente una elevación visual distinta solo porque suena lógico.

**Bug de colisión encontrado de paso — borde AMARILLO al pasar el mouse
por CUALQUIER sección de la ficha**: `oec-wp-theme/style.css` tiene
`.oec-card:hover { border-color: var(--color-accent) !important; }`
(sección "Armonizar colores del plugin con el tema", ya documentada
varias veces en este archivo) — pensada para las tarjetas CLICKEABLES
del listado (`/formaciones`, donde `.oec-card` es un `<a>` y tiene
sentido un highlight de hover). El problema: en la FICHA, `.oec-card`
es la MISMA clase pero en un `<section>` no clickeable (Docentes,
Contenidos, Opiniones...) — la regla del tema no distingue entre los
dos contextos, solo por nombre de clase. Cuando el `--color-accent` del
tema cambió a amarillo (`#ffde59`, antes era naranja `#e8952a` — cambio
hecho por Mario en el tema, no en esta sesión), el efecto pasó de
"discreto" a "borde amarillo brillante en cualquier sección al pasar el
mouse", lo cual disparó el reclamo. Fix EN EL PLUGIN (no en el tema esta
vez, porque acá el problema es que dos contextos MUY distintos comparten
sin querer el mismo nombre de clase — no hay nada que "arreglar" del
lado del tema sin romper el hover útil del listado):
`#oec-top .oec-card:hover { border-color: #e2e8f0 !important; }` — el
selector con el id del wrapper de la ficha (`#oec-top`) le agrega
especificidad (id + clase + pseudo-clase) por encima de la regla del
tema (clase + pseudo-clase sola), así que gana siempre, sin importar el
orden de carga — un `!important` con MÁS especificidad le gana a otro
`!important` de menor especificidad, la regla de desempate por orden de
carga solo aplica cuando la especificidad es IGUAL. Verificado en vivo
con hover real (`getComputedStyle()` sobre la sección bajo el cursor):
`border-color` da `rgb(226, 232, 240)` (`#e2e8f0`, el gris del checkout)
en vez de amarillo.

**Más "aire" pedido en dos lugares — ambos eran valores fijos chicos,
subidos a mano**:
- `.oec-rc-sticky { top: calc(var(--oec-sticky-h, 76px) + 8px); }` →
  `+ 24px`. Antes casi no había separación visible entre la barra
  sticky del encabezado y la tarjeta sticky de precios/inscripción de
  la columna derecha al hacer scroll; verificado en vivo (con la
  pantalla ancha de sobra para que NO se dispare el JS que reubica
  `.oec-rc` a la columna izquierda en mobile — ver "Ojo con probar esto"
  más abajo): el hueco real entre las dos pasó de ~8px a ~24px.
- El offset de aterrizaje al clickear un link del menú sticky
  (`js/oec-formacion.js`, el handler de `.scroll-link`) pasó de
  `$t.offset().top - stickyH - 24` a `... - 40` — quedaba "pegado" justo
  debajo de la barra sticky del encabezado, sin margen de lectura.
  Verificado en vivo (`getBoundingClientRect()` del target vs. la barra
  sticky después de un click real): el hueco pasó de ~24px a ~40px.

**Ojo con probar esto en el Browser pane**: el ancho por default de la
pestaña del pane es angosto (~592-800px), por DEBAJO del breakpoint de
960px que usa `oec-frontend.js` para reubicar `.oec-rc` (la caja de
precios) de la columna derecha a un slot dentro de la columna
izquierda (comportamiento mobile intencional) — con el pane en su
ancho default, `.oec-rc-sticky` NUNCA se activa (el
`IntersectionObserver` que la muestra observa específicamente
`#oec-r-column .oec-rc`, que en mobile ya no existe ahí). Para probar
cualquier cosa de la columna derecha/sticky, forzar un viewport ancho
de verdad primero (`resize_window` con `width` > 960).

## Chat anónimo también con inscripción cerrada (2026-09-18)

Mario se acordó de un caso que faltaba en la lógica de contacto por
precio (ver "Sección de Contacto — chat anónimo hardcodeado + reglas
por precio" arriba): con inscripción CERRADA, WhatsApp (de ventas de
OEC) también tiene que esconderse a favor del chat anónimo, sin
importar el precio — motivo textual: "que nos cobra mucho por cada
conversación" y no tiene sentido pagar ese costo por una formación a
la que ya nadie se puede inscribir. Fórmula que dio Mario: "SI PRECIO
< 200 OR InscripcionesCerradas THEN Chat anónimo SÍ, WhatsApp NO".

**Importante — esto SOLO aplica dentro de la rama "SÍ atiende OEC"**:
cuando `extra.equipo_oec` es `false` (sitio de socio), WhatsApp usa el
número DEL SOCIO (`extra.ventas_whatsapp`), no el de OEC — ese costo
por conversación no es nuestro, así que esa rama no cambia (WhatsApp
sigue siendo la única opción ahí, con o sin inscripción abierta; nunca
hay chat anónimo en esa rama, Botmaker es exclusivamente el proyecto
de OEC). Tampoco tendría sentido "dejar el chat anónimo" en esa rama:
no existe ahí.

Cambio en `data/page-formacion-testing.html`, mismo bloque de 4
variables de siempre (usa `openEnrollment`, ya calculado más arriba en
el archivo — no hizo falta pedir ni calcular nada nuevo):
```twig
{% set showWhatsappBlock = not extra.equipo_oec or (data.prices.total >= 200 and openEnrollment) %}
{% set showFloatWhatsapp = showWhatsappBlock %}
{% set showFloatBotmaker = extra.equipo_oec and extra.botmaker_id and (data.prices.total < 200 or not openEnrollment) %}
```
(`showChatAnonimo` no cambió — ya era indiferente al precio, y ahora
sigue siendo indiferente al estado de inscripción también, por la
misma razón: se ofrece siempre que atienda OEC).

Verificado en vivo con una formación real con inscripción CERRADA y
precio exactamente en el límite (`data.prices.total = 200`, que ANTES
de este cambio hubiera mostrado WhatsApp por no ser `< 200`): con el
fix, flota Botmaker (no WhatsApp), bloque "Por chat anónimo" sí,
bloque "Por WhatsApp" no — confirma que el `OR inscripción cerrada`
gana aunque el precio por sí solo no lo hubiera activado. Re-verificado
también el caso sin cambios (inscripción abierta, precio 516): sigue
mostrando WhatsApp normal, sin regresión.

**Sincronizado**: `wp_2_posts` ID 8 (multisite) y `data/page-formacion.txt`.

## Link "incluida en" sin `/es/` + countdown viejo eliminado (2026-09-18)

**1. Link de "Esta formación está incluida en" daba 404 en multisite**:
el Twig armaba `<a href="/formacion/{{ p.slug }}">` — ruta absoluta sin el
prefijo del subsitio (`/es/`, `/en/`), que apunta a la raíz de la red. Fix:
`{{ extra.detail_url }}{{ p.slug }}` (`detail_url` ya es
`get_site_url() . '/formacion/'`, multisite-aware, y ya lo usaban el listado
y "formaciones alternativas"). Verificado en vivo: los links ahora salen como
`http://oec-test.local/es/formacion/...`. Los demás `/formacion/` en PHP usan
`home_url()`/`get_site_url()` (bien); el de `class-oec-admin.php` es solo
código de ejemplo dentro de un `<pre>` de la pantalla de docs.
**Pendiente detectado**: la landing vieja del plugin tenía el mismo problema en sus
`more-url` — resuelto (hoy `more-url` pasa por `resolve_site_url()`).

**2. Countdown viejo de la caja de "descuento por pago anticipado"
reemplazado por el componente nuevo, y el viejo eliminado por completo**:
la caja usaba `<div class="timer oec-disc-timer" date=".." startphrase=..
endphrase=..>` con texto plano ("Quedan 7 Días, 5 Hs., 56 Min., 00 Seg. para
aprovechar.") armado por `makeTimer()`. Ahora usa el mismo
`.oec-countdown` + `.oec-cd-unit/-num/-label` (misma animación de "tic",
mismo `updateCountdowns()`) que el resto de la ficha, con la variante
`.oec-countdown--disc` (rojo de urgencia como el texto viejo, prefijo
"Quedan", `flex-wrap` para pantallas angostas). Eliminado: `makeTimer()` y sus
llamadas (`oec-formacion.js`; el `setInterval` ahora llama solo a
`updateCountdowns`), y en `oec-formacion.css` las reglas `.timer`,
`.oec-disc-timer` y `.oec-cal-timer` (esta última ya estaba muerta, sin uso en
Twig/JS). Ya no queda ningún `.timer` en JS/CSS/Twig. Misma regla de
visibilidad de siempre: el countdown aparece solo con 15 días o menos.
Verificado en vivo con una formación real con parent + descuento anticipado
(la del listado local: `diseno-mesociclos-hipertrofia-...`): `typeof
makeTimer` es `undefined`, cero elementos `.timer`, y con la fecha ajustada a
7 días se ve "Quedan 07 Días 05 Hs 55 Min 51 Seg" tickeando dentro de la caja.
Sincronizado a `wp_2_posts` ID 8 y `data/page-formacion.txt`.
**Aprendizaje**: para buscar formaciones de prueba con una característica
puntual, escanear las URLs del listado con `curl -sL` — SIN `-L`, las URLs de
ficha sin barra final devuelven un 301 vacío y el escaneo "no encuentra nada".

## `og:image`/`twitter:image` sin pasar por imgrsize (2026-09-22)

Mario detectó (imagen del `<head>` en Safari) que la ficha de formación mandaba `og:image`/
`og:image:secure_url`/`twitter:image` con la URL CRUDA que manda la API
(`https://static1.onlineeducation.center/uploads/campus/...`, el archivo original) en vez de
pasar por `imgrsize.oe-img.center` (sistema propio de resize/caché) como el resto de la ficha
(hero, JSON-LD `Course`, thumbnails de tarjeta...). Causa: `oec_seo_and_stars_metadata()`
(`oec-main.php`) usaba `$data['image']` tal cual — el único lugar del plugin que no pasaba una
imagen de la API por `imgrsize`.

Fix: `oec_build_display_image_url($image, $width=1200, $quality=89)` (`oec-main.php`, al lado de
`oec_build_color_thumb_url()`, mismo patrón — extrae el filename de la URL de la API con
`explode('/')`/`end()` y arma la URL de `imgrsize.oe-img.center/campus/capacitacion/imagen/...`)
con `&format=webp`, igual que ya usa el JSON-LD `Course`/el hero en
`data/page-formacion-testing.html`. **No se reusó `oec_build_color_thumb_url()` tal cual** —
esa función sirve para el análisis de color dominante
(`OEC_Api::compute_dominant_color_from_bytes()`) y no lleva `format=webp` a propósito. `$img` en
`oec_seo_and_stars_metadata()` ahora sale de `oec_build_display_image_url($data['image'])`.

Verificado en vivo: las 3 meta tags de una ficha real ya no traen `static1.onlineeducation.center`
en ningún lado del HTML, la URL de `imgrsize` devuelve 200 (jpg o webp según el `Accept` del
pedido — comportamiento normal de ese CDN, no algo nuevo). `php -l` sin errores.

**El error de consola de Safari en la misma captura (`SyntaxError: Can't create duplicate
variable: 'SafariAppExtensionPage'`) NO es del plugin** — ese string no aparece en ningún archivo
del repo, y el plugin no usa `document.write()` en ningún JS propio (las únicas menciones son
comentarios sobre el comportamiento INTERNO de Botmaker). Es el identificador de un content
script que inyecta una extensión de Safari del propio Mario (bloqueador de anuncios, gestor de
contraseñas, etc.) — se reinyecta y choca consigo misma, ajeno a esta página. No se tocó nada al
respecto.

## Ficha: "Chat directo", Botmaker diferido, íconos, barra de compartir (2026-09-24)

- **"Chat anónimo" → "Chat directo"** en todo el copy visible (título "Por chat directo", botón
  "Iniciar chat", `aria-label` del ícono flotante "Chatear con nosotros"). Variable Twig
  renombrada `showChatAnonimo` → `showChatDirecto` (Twig + comentario del JS). De paso se corrigió
  voseo que había quedado en esos dos bloques ("podés", "Arrancás" → "puedes", "Empiezas").
- **Botmaker se carga recién ante intención del usuario** (`initBotmakerChat()`, `loadBotmaker()`):
  el Twig ya no inyecta el `init.js`, solo expone `window.OEC_BOTMAKER_SRC`. El script se inyecta
  en el primer `pointerenter`/`focus`/`touchstart` sobre un `.oec-botmaker-trigger` (precalienta) o
  en el click. Motivo: el widget es una app React de ~206 KB comprimidos + 4 familias de Google
  Fonts + polyfill, y antes se descargaba en CADA visita a la ficha. El vigía de tamaño arranca
  recién al inyectar (`startHideWatcher()`), con 75 intentos (15 s). Mientras carga, el disparador
  lleva `.oec-bm-loading` (cursor de espera + opacidad). El CSS que esconde el envoltorio del iframe
  no cambió. Verificado en vivo: 0 pedidos a Botmaker al cargar; click en frío → chat abierto con
  el mensaje predeterminado en ~1,3 s; cerrar/reabrir/cerrar sin que quede la pelotita.
- **`bootstrap-icons` se encola desde el plugin** en la ficha (`wp_enqueue_style('bootstrap-icons', ...)`,
  mismo handle que `oec-wp-theme` → WordPress lo carga una sola vez; en un tema que no lo trae,
  llega igual en el `<head>`). Se sacaron los `<link rel=preload>`/`<noscript>` de las primeras
  líneas de `page-formacion-testing.html` (quedaban en el `<body>`, descubiertos tarde y
  duplicados). El listado y la landing todavía tienen sus propios `<link>` en el Twig (inofensivo,
  misma URL).
- **Sticky de inscripción (`.oec-rc-sticky`)**: el `IntersectionObserver` observaba
  `#oec-r-column .oec-rc`; si la página cargaba por debajo de 960px (el JS muda `.oec-rc` a la
  columna izquierda) y después se agrandaba la ventana, no se enganchaba nunca → columna derecha
  vacía al scrollear. Ahora observa `.oec-rc` a secas.
- **Barra de compartir en el hero** (`.oec-share`, debajo de las estrellas): WhatsApp / LinkedIn /
  X / Facebook / copiar enlace + "Más" (share nativo, solo mobile y si existe `navigator.share`).
  Misma lógica que `oec-wp-theme/assets/js/share.js` pero con clases propias `oec-share-*`
  (`initShareBar()`, `oec-formacion.js`; estilos para fondo oscuro al final de `oec-formacion.css`).
  Comparte `extra.current_url` (la URL de ESTE sitio, no el canonical) y empuja el evento `share`
  a `dataLayer` (`content_type: course`, `item_id: data.id`).
- **Performance medida (local)**: servidor ~1,1 s en frío, todo espera de la API (4 pedidos en
  paralelo en `oec_get_page_bundle()`); con caché ~26 ms de Twig. Navegador: 38 pedidos, CLS 0,
  40 de 42 imágenes lazy. Los pedidos del navegador a `api.onlineeducation.center` (precios y
  medios de pago por país) y `api.g-se.com/initialPreferences` son por visitante y tienen que
  quedarse client-side (la página va cacheada en Cloudflare). Lo más pesado que queda: la fuente
  de `bootstrap-icons` (~130 KB woff2 para ~40 íconos) — un subset/SVG inline ahorraría ~120 KB en
  sitios cuyo tema no la use; no hecho.
- **Hallazgo de conversión (no tocado, propuesto a Mario)**: en 1366×768 el precio final
  (y≈955) y el botón "Iniciar inscripción" (y≈1078) de la columna derecha quedan debajo del
  pliegue — la caja arranca con fechas/calendario/lista de módulos antes del precio y el CTA.

**Sincronizado**: `wp_2_posts` ID 8 (la base coincidía byte a byte con el `.txt` anterior, sin
cambios manuales) y `data/page-formacion.txt`.

## Ficha: CTA en el hero, urgencia, "Más información" con íconos, citas (2026-09-24)

Pedido de Mario (de una lista de 6 propuestas eligió estas 4; **el hero NO se puede achicar** —
ediciones/alumnos/docentes/horas/certificados/avales se quedan todos):
- **Botón "INICIAR INSCRIPCIÓN" en el hero** (`.oec-hero-cta`, dentro de `.oec-hero-right`, debajo de
  los anillos, `align-self: stretch` → mismo ancho que la fila de anillos, `min-width: 280px`). Motivo:
  en 1366×768 el botón de la columna derecha quedaba ~300 px debajo del pliegue. Mismo link
  (`enrollmentLink`) y `oec_metaAddToCart()` que los demás. Debajo, una línea de precio que completa
  `getRegPrices()` por país reusando las MISMAS clases que la barra mobile: "Desde
  `.price-module-N` por módulo · X% off pagando todo" (multi-módulo), `.total-price` + "X% off"
  (un módulo con descuento), `.just-price` (sin descuento) o "Gratis" (`data.prices.total <= 0`). El %
  sale de `early_payment` si está vigente, si no de `full_payment`. No se muestra con
  `force_contact`, y como vive dentro de `.oec-hero-right` tampoco con inscripción cerrada. Oculto en
  ≤960px (ahí ya está `#oec-mobile-bar`). No agrandó el hero: la columna derecha tenía aire de sobra.
- **Anillo del countdown en modo urgente** (`.oec-hero-ring--urgent`, cuando `cd_daysLeft <= 7`):
  trazo ámbar `#f59e0b`, etiqueta `#fcd34d` en negrita y un pulso. El pulso va en
  `.oec-hero-ring-circle::after` porque el `box-shadow` del círculo tiene `!important` (blindaje) y un
  `!important` le gana a cualquier `@keyframes` — animar el `box-shadow` del propio círculo no hacía
  nada. Respeta `prefers-reduced-motion` (anillo fijo, sin pulso).
- **"Más información"**: ícono por ítem (`.oec-ac-ico`, cuadrado 36px con tinte de `--oec-brand`, se
  rellena en hover/abierto): Organizador `bi-building`, Destinado a `bi-people-fill`, Descripción
  completa `bi-file-earmark-text`, Certificados `bi-award-fill`, Avales `bi-patch-check-fill`,
  Requisitos `bi-list-check`, Metodología `bi-clock-history`. **"Destinado a" arranca abierto**
  (`is-active` + `aria-expanded="true"` en el Twig; el acordeón hace toggle, así que cerrarlo anda
  igual). Título pasó de "Destinado a:" a "Destinado a". El FAQ JSON-LD no cambió.
- **Citas dentro del texto de la API** (Presentación y cuerpos de acordeón, `.oec-prose`): el editor de
  OEC marca las citas como `<p style="margin-left:40px"><em>…</em></p>` (ej. la de Rugby) — se veía
  como un bloque en cursiva corrido a la derecha. Ahora `.oec-prose p[style*="margin-left"]` y
  `.oec-prose blockquote` se muestran como "cita destacada" (borde izquierdo de marca, fondo con
  tinte 6%, texto `#1f2937` 16,5px). El `!important` del `margin` le gana al `style` inline del editor.
- De paso: "Estudie a su ritmo" (usted) → "Estudia a tu ritmo" en Metodología.

Verificado en vivo (Holway y Rugby, 1366×768 y 375px): CTA con precio real por país, anillo urgente en
ámbar ("6 días"/"2 días"), "Destinado a" abierto y el toggle funcionando, la cita sin desbordar en
mobile, CTA oculto en mobile, sin scroll horizontal. Sincronizado a `wp_2_posts` ID 8 y
`page-formacion.txt`.

## Ficha: ajustes al CTA del hero + flecha en todos los botones de inscripción (2026-09-24)

- **Texto del precio del hero**: "Desde X por módulo" era engañoso (los módulos pueden tener precios
  distintos) → **"ARS X el 1er módulo"** (`.price-module-N` del primer módulo). Si el 1er módulo es
  gratis → **"El 1er módulo es gratis"**, decidido en el Twig con el precio BASE de la API
  (`data.prices.data[N].amount <= 0` — un módulo que vale 0 vale 0 en cualquier país, no hace falta
  esperar a los precios por país del navegador). Ejemplo real: `especialista-hipertrofia-basada-evidencia-t-j6a95eeec9dd17`.
- **Nombre del descuento**: el anticipado (`early_payment`, vigente) es **"X% off pagando ahora"**; el de
  pago completo (`full_payment`, solo con más de un módulo) es **"X% off pagando todo"**. Antes los dos
  decían "pagando todo". Variables `heroDiscPct`/`heroDiscText` en el Twig.
- **Ancho fijo del botón del hero**: 400px siempre (= 4 anillos = ancho de la columna de precios; queda
  alineado con ella), sin depender de cuántos anillos haya. En desktop `.oec-hero-right` pasó a
  `align-items: center` → con 2-3 anillos, los anillos se centran sobre el botón.
- **Flecha + hover en TODOS los botones "INICIAR INSCRIPCIÓN"** (caja de precios, sticky, barra mobile y
  el del hero): clase compartida `.oec-enroll-arrow` + `<i class="bi bi-arrow-right">`. Hover: sube 1px,
  sombra azul (`color-mix` de `--checkout-blue`), la flecha se corre 3px. Respeta
  `prefers-reduced-motion`. Verificado que la barra mobile no salta de línea ni en 320px.
- **Bug encontrado de paso (introducido con el CTA del hero)**: el JS que agrega `affcod` (código de
  afiliado) a los links de inscripción solo miraba `.oec-btn-enroll/.oec-mb-enroll/.oec-sticky-enroll`
  → una inscripción desde el botón del hero perdía la atribución al afiliado. Se sumó
  `a.oec-hero-cta-btn` al selector. **Si se agrega otro botón de inscripción, sumarlo ahí también.**
- **`getRegPrices()`**: un módulo que vale 0 ahora se muestra como "GRATIS" (antes "ARS 0") en todos
  lados que usan `.price-module-N` (lista de módulos, sticky, barra mobile).

Sincronizado a `wp_2_posts` ID 8 y `page-formacion.txt`.

## Blindaje v2 — el plugin a prueba de CUALQUIER tema (2026-09-25)

Pedido de Mario: el plugin se instala en sitios con Divi, Avada, Hello/Elementor, Astra… que no
manejamos; la ficha (`[oec-content]`) y los listados (`[oec-list]` y compañía) tienen que verse y
funcionar igual en todos. (Con `oec-wp-theme` los listados y las landings los arma el TEMA con sus
propios shortcodes — `[oec-tira]`, `[oec-docentes]`, `[oec-cierres]`… en `oec-wp-theme/inc/` — pero
reutilizando clases y CSS del plugin: `.oec-card`, `.oec-scroll-section`, `.fecha-*`. Ojo al tocar
esas clases.) El blindaje v1 (más arriba) había puesto `!important` solo en lo que el plugin YA
declaraba; todo lo que nunca fijó quedaba a merced del tema.

**Método (repetible): `tests/hostile-theme.css` + `tests/hostile-audit.js`** (no se encolan nunca).
El CSS imita reglas típicas de temas sobre etiquetas sueltas, con especificidad de ID
(`:is(body,#x) h2`), `html{font-size:62.5%}`, `*{box-sizing:content-box}`, `li::before` con
flechitas, botones/inputs/img/section estilados… El JS, pegado en la consola (o vía
`fetch` + `eval` en el Browser pane), inyecta esa hoja y compara el estilo calculado de CADA
elemento del plugin con la hoja activada vs. desactivada, sobre el mismo DOM:
`await oecHostileAudit()` → `{diffs, sizeDiffs, byProp, samples}`. También trae
`oecSnapshot()` / `oecCompareSnapshots(a,b)` / `oecReloadPluginCss()` para verificar que un
cambio de CSS no altere el look actual (recarga solo el CSS, sin recargar la página).
Ojo: no usa `requestAnimationFrame` (no corre con el panel oculto).
**Resultado**: ficha 11.283 diferencias → **0** (desktop y 375 px, con acordeones y "leer más"
abiertos, 1.400-2.060 elementos); listado 3.301 → **0**; tamaños que cambiaban 711 → 0.

**1. Capa de aislamiento al principio de cada CSS** (`oec-formacion.css`, raíces = `#oec-bleed-wrapper`
+ lo que el JS muda a `<body>`; `oec-formaciones.css`, raíz = `.oec-scope`):
- Todo dentro de `:where(...)` (especificidad 0: cualquier regla propia del plugin le gana) y con
  `!important` (le gana a cualquier regla NORMAL del tema, tenga la especificidad que tenga).
- Solo propiedades que el JS no toca (nunca display/visibility/opacity/width/position/flex/max-height).
- Las raíces fijan lo que antes se heredaba del `<body>` del tema (fuente del sistema, 16px,
  interlineado 1.7, color `#1e2d3d` — los valores exactos que tenía `oec-wp-theme`, así el look no
  cambió) + margin/padding/borde/fondo en 0 (la barra sticky es un `<nav>` raíz: un tema que estila
  `nav` le metía 80px de padding).
- Heredables → `inherit` (no un valor fijo) para no cortar la herencia del propio diseño.
- Etiquetas típicas de tema (h1-h6, p, ul, li, a, button, input, img, section, span…) → margin/padding/
  borde/fondo/sombra/decoración en 0; `a` → `--oec-brand`; `hr` visible; inputs fondo blanco;
  botones/inputs con `line-height: normal` (heredar el 1.7 los agrandaba 7-8px); `min-width/min-height`
  → `auto` (no 0: rompía cómo se achican ítems flex).
- Pseudo-elementos de tema (`li::before{content:'→'}`, comillas, adornos) → `content:none` en esas
  etiquetas. Los `content` propios del plugin pasaron a `!important` (si no, esta capa los mataba).
- **Estilos en línea**: un `!important` del CSS le gana a un `style="…"` normal. Dos casos:
  (a) el Twig — los ~15 `style` que chocaban llevan ahora su propio `!important` en línea (le gana a
  todo); (b) el HTML de la API (`.oec-prose`, `.oec-subject`, `.oec-teacher-org`, `.oec-methodol`: el
  editor de OEC pone cosas como `<p style="font-size:1.5em;font-weight:bold">`) queda FUERA de la capa
  con `!important` y tiene su propia capa SIN `!important` pero con doble ID (`#oec-bleed-wrapper#oec-bleed-wrapper`,
  especificidad 2,1,0): le gana a las reglas de tema típicas y el estilo en línea del editor le sigue
  ganando a ella. Verificado: el titular de Holway sigue en 22,5px negrita.
- **Pasada de `!important` repetida** (reglas agregadas después del blindaje v1 lo habían perdido, ej.
  `margin-left:auto`) + sumadas `min-width`/`min-height`/`vertical-align`/`background-image` (el JS no
  las toca). Si se agrega una regla nueva con estas propiedades, va con `!important`.
- **Ojo con `max-width` en imágenes**: la capa fija `img, svg, video, iframe { max-width: 100% !important }`,
  así que una regla propia de tamaño máximo de imagen SIN `!important` pierde en silencio. Pasó con
  `.oec-cert img { max-width: 120px }` (miniatura de certificado): las imágenes pasaron a ocupar ~310 px
  (lo vio Mario, 2026-09-26). Ahora lleva `!important`; un chequeo en vivo de todas las reglas del
  plugin (`max-width`/`max-height`/`width`/`height` sin `!important` sobre img/svg/video/iframe) no
  encontró otro caso. Una regla nueva de ese tipo va con `!important`.
- **Ojo con las animaciones**: un `!important` le gana a cualquier `@keyframes`. La capa fija
  `box-shadow: none !important` en los `<span>`, y eso apagó en silencio el pulso de las píldoras
  destacadas del hero (`.oec-tip.destacado`, `oec-tip-pulse`) — lo detectó Mario, la auditoría no
  (desactiva animaciones para medir). Se pasó el pulso a un `::after` propio (mismo arreglo que el
  anillo urgente). Si se agrega una animación, animarla sobre una propiedad/elemento que la capa no
  fije (opacity, transform, o un pseudo-elemento propio).
- Excepciones medidas y aceptadas vs. el look anterior: botones con la fuente del plugin (antes Arial
  13,3px del navegador, porque el tema no normaliza botones), `strong` 700 (el tema forzaba 900),
  márgenes en línea del Twig que el viejo `p{…!important}` global pisaba sin querer ahora se respetan.

**2. Fugas del plugin HACIA el tema, eliminadas**: `a{text-decoration:none!important}` y
`p{margin:0 0 8px!important}` globales (le sacaban el subrayado a TODOS los links del sitio y le
forzaban márgenes a todos sus párrafos en la ficha), `.hidden{display:none}` (sin uso),
`#oec-bleed-wrapper ~ *` (no matcheaba nada). En `oec-formaciones.css`, los selectores con nombres
genéricos quedaron acotados (los de filtros ya no existen desde 2026-09-26);
`.fecha-*` y `.enrollment-closed` → `.oec-card …` (**no**
`.oec-scope`: el tema los usa en sus propias tarjetas — verificado, 47 fechas en la landing).

**3. `.oec-scope`**: PHP envuelve la salida de `[oec-list]` en `<div class="oec-scope">`
(`scope()`, en el `add_shortcode`), con el color de marca en línea (`--oec-brand`). Da una raíz
única para la capa de aislamiento.

**4. Ancho completo de la ficha (`full_bleed_wrap()`) rehecho**: antes `width:100vw; left:50%;
transform:translateX(-50%)` + `html,body{overflow-x:visible!important}`. Tres problemas: (a) ese
`transform` era el que rompía todo lo `position:fixed` de adentro (la "causa ajena" que nunca se
había encontrado); (b) `100vw` incluye la barra de scroll → scroll horizontal en Windows; (c)
`overflow-x:visible` destapaba desbordes del TEMA (menús fuera de pantalla → scroll horizontal en
todo el sitio). Ahora: un `<script>` en línea que corre antes de pintar mide la posición real del
contenedor del tema y `documentElement.clientWidth` → `--oec-bleed-ml`/`--oec-bleed-w` (funciona
con sidebar/contenedor no centrado; sin JS cae a `calc(50% - 50vw)`), sin `transform`, y
`html,body{overflow-x:clip}` (recorta igual que hidden pero no rompe `position:sticky`).

**5. JS**:
- `oec-formacion.js` entero en una IIFE; solo expone `oec_get_reviews`/`oec_metaAddToCart` (los usa el
  Twig). Arranca con el DOM listo; si `OEC_TRAINING_DATA`/`OEC_CONFIG` todavía no existen (un
  optimizador tipo WP Rocket/Autoptimize demoró el `<script>` en línea) reintenta en `load` y si no,
  no hace nada en vez de tirar errores. Las inicializaciones del `ready` van con `oecSafe()`
  (try/catch): una falla ya no corta las siguientes (precios, región, afiliados…).
- **Bug de multisite arreglado**: el formulario "Más información" y créditos posteaban a
  `/wp-admin/admin-ajax.php` fijo → en `/es/` caía en el sitio RAÍZ de la red, con su configuración
  (token, equipo de ventas). Ahora `window.OEC_AJAX_URL = admin_url('admin-ajax.php')` vía
  `wp_add_inline_script('oec-formacion', …, 'before')` y `oecAjaxUrl()` lo usa.
- **Sticky del tema**: `position:sticky` (caja de precios) no funciona si un ancestro tiene
  `overflow:hidden` (Divi y otros lo ponen en sus envoltorios). `unblockStickyAncestors()` pasa esos
  ancestros a `overflow:clip` (+ `display:flow-root` si eran block, para no perder el contexto de
  formato que daba hidden). Solo `hidden`, nunca `auto/scroll` (podría ser el que scrollea la página).
  Verificado simulando `main{overflow:hidden}`: sin el arreglo el sticky se iba (−533 → −1033px), con él
  queda fijo.
- **Header fijo del tema / barra de admin de WP**: `oec-frontend.js` mide en cada scroll qué hay pegado al
  borde superior que NO sea del plugin (fixed/sticky, y≤1, <40% de la pantalla) →
  `--oec-top-offset`; lo usan el `top` de la barra sticky, el de la caja de precios y el scroll de los
  tabs. Dinámico: si el header del tema se achica/esconde al bajar, la barra lo sigue. Verificado con
  un header simulado de 80px.
- **Encolado tardío**: con page builders (Elementor) el shortcode no está en `post_content` y
  `has_shortcode()` no lo ve → el listado quedaba sin CSS/JS. `scope()` llama a
  `enqueue_list_assets()` al renderizar (idempotente). Incluye `bootstrap-icons` (mismo handle que el
  tema). Verificado con un shortcode "alias" que genera `[oec-list]` desde un mu-plugin temporal.

**Estado de la landing en la base**: `wp_2_posts` ID 317 ya NO es la landing del plugin — Mario la
rehízo con los shortcodes del tema (33.379 bytes). El archivo de referencia del formato viejo se
borró el 2026-09-26.

**Sincronizado**: ficha → `wp_2_posts` ID 8 + `page-formacion.txt`; listado → ID 7 + `page-formaciones.txt`
(la página 7 igual la renderiza el tema). Páginas de prueba temporales (IDs 454/455) y mu-plugins de
prueba borrados.

## Ficha: "Más información" en preguntas + FAQPage fiel + breadcrumb visible (2026-09-25)

Origen: una auditoría SEO (hecha desde el proyecto del tema) marcó que la ficha declaraba un
`FAQPage` con preguntas que no se veían y un `BreadcrumbList` sin breadcrumb visible — Google pide
que lo marcado sea visible y coincida con la página. Resultó cierto a medias: 6 de las 8 preguntas sí
estaban (dentro del acordeón, que para Google cuenta como visible), pero `objetives` ("¿Qué vas a
aprender?") y `graduate_profile` ("¿Qué vas a poder hacer al terminar?") iban SOLO en el JSON-LD.

- **Una sola fuente para las preguntas** (`data/page-formacion-testing.html`, antes de la sección):
  `faq_q` (texto de cada pregunta) y `faq_has` (¿el dato viene con contenido real?). El título visible
  de cada ítem del acordeón (`<h3>{{ faq_q.x }}</h3>`) y el `name` del JSON-LD salen de la misma
  variable, con la misma condición → no pueden quedar distintos.
- **`faq_has` trata como vacío** `null`, texto en blanco y HTML sin texto (`<p></p>`, `&nbsp;`) —
  `objetives`/`graduate_profile`/`requirements`/`target_audience` son opcionales para el organizador
  (medido en 30 formaciones abiertas: `objetives` en 19, `graduate_profile` en 12). Sin dato: no hay ni
  ítem ni pregunta.
- **Ítems nuevos**: "¿Qué vas a aprender?" (`bi-lightbulb-fill`) y "¿Qué vas a poder hacer al
  terminar?" (`bi-mortarboard-fill`), después de "¿A quién está dirigida…?" (que sigue abierto por
  defecto). Cuerpo `.oec-ac-body.oec-prose` (región de HTML de la API para la capa de aislamiento).
- **Títulos** (tuteo, "esta formación" porque hay cursos, diplomados, webinars, certificaciones…):
  ¿Quién organiza esta formación? · ¿A quién está dirigida esta formación? · ¿Qué vas a aprender? ·
  ¿Qué vas a poder hacer al terminar? · ¿En qué consiste esta formación? · ¿Qué certificado vas a
  recibir? · ¿Qué avales científicos tiene esta formación? · ¿Qué requisitos necesitas para
  inscribirte? · ¿Cómo son los horarios y la metodología?. "¿Quién organiza…?" se sumó también al
  JSON-LD (antes era visible y no estaba marcado). La sección sigue titulada "Más información".
- **Contexto honesto para decidir cosas acá**: desde 2023 Google solo muestra resultados enriquecidos
  de FAQ para sitios de gobierno/salud, así que esto no trae "desplegables" en Google; el valor es AEO
  (ChatGPT/Perplexity/AI Overviews buscan pares pregunta-respuesta), escaneo del usuario y no tener
  marcado que no coincida con lo visible.
- **Breadcrumb visible** en el hero, primer elemento de `.oec-hero-left` (se ve también con
  inscripción cerrada): `<nav class="oec-breadcrumb">`, ítems de `extra.breadcrumb`.
  `oec_training_breadcrumb_items($data)` (`oec-main.php`) es la ÚNICA fuente para el visible y para el
  `BreadcrumbList` JSON-LD (`oec_breadcrumb_jsonld()`). Cambios de paso: "Formaciones" solo aparece si
  el sitio tiene una página publicada con slug `formaciones` (con su título real; antes se armaba igual
  `/formaciones`, 404 en un sitio sin esa página), y el último ítem va sin URL (Google lo permite; antes
  apuntaba al canonical, que puede ser OTRA comunidad).
- **Gotcha de CSS encontrado**: en mobile `.oec-hero-left` toma el ancho de su contenido, y el
  breadcrumb en una sola línea (sin cortes) la ensanchaba a 475px en un celular de 375 → título y
  píldoras cortados. `contain: inline-size` en `.oec-breadcrumb` hace que su ancho no cuente para el
  de la columna; ahora ocupa lo disponible y el último tramo se corta con "…". Tenerlo en cuenta para
  cualquier otro elemento `white-space: nowrap` que se agregue a esa columna.

Verificado en 4 formaciones reales (con objetivos y perfil / solo objetivos / solo perfil / ninguno):
preguntas del JSON-LD idénticas a los títulos visibles, ninguna respuesta vacía, JSON válido,
breadcrumb visible = JSON-LD, 0 errores; tema hostil 0 diferencias (desktop y mobile). Sincronizado a
`wp_2_posts` ID 8 y `page-formacion.txt`.

## Mobile: certificados apilados + tarjetas de docente más prolijas (2026-09-26)

- **Certificados** (`@media max-width:600px`): `.oec-cert` en columna — miniatura arriba a 150px
  (NO a ancho completo, a pedido: las imágenes de certificado no son lindas) y el texto abajo a todo
  el ancho (antes quedaba en una columna de ~137px). En escritorio siguen al lado, a 120px
  (`max-width: 120px !important`, ver "Ojo con `max-width` en imágenes" en Blindaje v2).
- **Tarjeta de docente en mobile**: el "+" / "−" sale del flujo (`position:absolute`, esquina superior
  derecha, vía `.oec-ac-btn:has(> .oec-teacher-row)`) — antes le comía ancho a la fila y la foto y el
  texto quedaban corridos a la izquierda, con el ícono flotando a media altura. Ahora quedan centrados
  en toda la tarjeta (medido: 0px de desvío). Foto 64px en las dos variantes, nombre 16px (la "lg"
  llegaba a 18px), afiliación 13px, padding 18px/40px.
- **Sección Docentes plegada**: el `.oec-collapsible` genérico pliega a 280px; en mobile 2 docentes ya
  miden ~320px, así que la 2da tarjeta quedaba cortada al medio con dos "+" juntos. Para el bloque de
  docentes (el wrapper que contiene `.oec-teacher-row`) el umbral ahora es 440px
  (`js/oec-formacion.js`, COLLAPSIBLE); el resto de los bloques sigue en 280px.

Verificado en mobile (375px) en la de Fisiología (2 docentes, bio abierta/cerrada) y en Holway
(certificados), sin scroll horizontal; tema hostil 0 diferencias. Solo CSS/JS, sin sync a la base.

## v1.3.2 — padding mobile 18px + barra de inscripción que se va al llegar al footer (2026-09-29)

- `@media (max-width: 600px)`: `.oec-container` y `.oec-hero-content` pasaron de 14px a **18px** de
  padding lateral.
- `#oec-mobile-bar` se desvanece y baja (`.oec-mobile-bar--away`: opacity 0 + `translateY(100%)` +
  `visibility:hidden` con demora + `pointer-events:none`) cuando el final de `#oec-bleed-wrapper`
  sube por encima del borde inferior de la pantalla, es decir, cuando empieza a verse lo que el tema
  pone debajo (footer). Vuelve al subir. JS al final de `js/oec-frontend.js` (listener de scroll +
  resize, sin rAF). Si la ficha es lo último de la página, la barra nunca se va. Verificado en 375px:
  "Términos de uso" del footer quedaba tapado por la barra y ahora recibe el click.
- **Cómo se publica una versión** (Plugin Update Checker con `enableReleaseAssets()`): subir
  `Version:` en `oec-main.php`, commit + push a `main`, y un release de GitHub con tag `vX.Y.Z` y el
  asset `oec-wordpress-plugin.zip` — carpeta `oec-wordpress-plugin/` con los archivos versionados en
  git MENOS `CLAUDE.md`, `tests/`, `tools/`, `server/` y `.gitignore` (mismo contenido que el zip de v1.3.1). Los sitios lo
  ven en Plugins → "Hay una nueva versión".

## v1.3.3 — el plugin aguanta una caída de la API de OEC (2026-09-29)

Incidente: justo después de publicar v1.3.2, nuevo.g-se.com se puso muy lento. No era la
actualización: `oas-api.onlineeducation.center` y `api.onlineeducation.center` dejaron de responder
(los pedidos quedaban colgados, ni la raíz contestaba; `onlineeducation.center` y `api.g-se.com`
andaban). El servidor esperaba 20s por pedido y, como un fallo no se guardaba, CADA visita volvía a
esperar: medido 20,4s en una ficha cuyo resumen de opiniones no estaba en caché
(`?oec_debug=1` → "Batch en paralelo (summary) 20000 ms").

Arreglo (`OEC_Api`, usado por `call()`, `call_paginated()`, `fetch_many()` y
`oec_get_page_bundle()`):
- timeout `OEC_Api::TIMEOUT` = 8s (antes 20; `connect_timeout` 4 en los lotes);
- un pedido que falla (timeout/sin respuesta/5xx, `OEC_Api::failed()`) se marca con un transient
  `oec_down_<md5(clave de caché)>` por `DOWN_TTL` = 5 min: en ese lapso nadie vuelve a salir a la red
  por él;
- mientras tanto se usa `OEC_Api::stale()`: el último dato bueno guardado, aunque esté vencido.
Medido en local con la API caída: 1ra visita 8,1s, siguientes 0,1s. Con la API sana no cambia nada.
Una ficha que NUNCA se cacheó igual sale vacía si la API está caída (no hay de dónde sacar datos).

Del lado del navegador, lo que depende de `api.onlineeducation.center` (precios por país, medios de
pago) queda sin completar mientras la API no responda; no traba el resto del JS (son pedidos async).

**`?ver=` de los assets**: `oec-wp-theme/inc/performance.php` (`oec_remove_query_strings()`) le sacaba
el `?ver=` a todo CSS/JS que no fuera del tema, incluido el plugin — y el plugin depende de ese
`?ver=filemtime()` para que el navegador baje los archivos nuevos al actualizar. Se excluyó
`/plugins/oec-wordpress-plugin/` en el TEMA (repo aparte). Ojo: otros temas/plugins de
"performance" en sitios de socios pueden hacer lo mismo.

## wp-admin → Estadísticas: embudo y contactos desde Zoho (2026-09-29)

Todo en `includes/class-oec-stats.php` (`OEC_Stats`; `OEC_Admin::page_stats()` solo delega).
**Decisión de Mario: NO usar `sales-analytics`** (datos internos de OEC) — los números y los contactos
salen de Zoho, que replica las etapas. Etapas (sin "Leads"): `Cold Prospects`, `More Info Request`,
`Hot Prospects`, `Orders Not Finished`, `Students - Won`. **Sub-etapas** (2026-10-29): ventas crea
etapas propias para ir moviendo los negocios (`HP - Teléfono`, `HP -  Enviado` —con doble espacio—,
`HP - Contactado 1/2`, `ONF - Sent`); cuentan como la base vía `STAGE_PREFIXES` en
`partner-contacts.php` (`(Stage:equals:X)or(Stage:starts_with:HP -)`; Zoho acepta `starts_with` en
Stage, probado). Una familia nueva con otro prefijo = una línea ahí; el plugin no cambia. `Lost` y
**Perdidos** (`Lost` + `Cancelled`, sumados por `STAGE_ALSO` en el endpoint, 2026-10-29): sexta celda, separada con
borde punteado y gris, con tooltip "Descartados por el equipo de ventas de OEC: pueden seguir siendo
una oportunidad para ti" — perdidos para OEC, no necesariamente para el socio. Clickeable/CSV igual que
las demás. Si el endpoint de SiteGround todavía es el viejo (no trae `Lost`), la celda muestra "–" en
vez de un 0 falso: subir el endpoint ANTES de publicar la versión del plugin. El usuario, al pedir info, consiente que
OEC comparta sus datos con el socio educativo.

**Arquitectura** — las claves de Zoho NUNCA van en el plugin (se instala en sitios de socios):
- `server/zoho/partner-contacts.php` (en este repo, NO va en el zip del plugin) se sube a
  `onlineeducation.center/connections/zoho/` con un `zoho-config.php` al lado (plantilla
  `zoho-config.example.php`; el real está en `.gitignore`). Mario no tiene ese sitio en git: lo sube
  a SiteGround a mano.
- El plugin le pega desde el SERVIDOR con `X-API-TOKEN` = token de OEC del socio
  (`OEC_ZOHO_CONTACTS_ENDPOINT` en `oec-main.php`, filtro `oec_zoho_contacts_endpoint`).
  El endpoint solo responde por formaciones que la API de OEC le lista a ese token (token de socio ≈
  12 formaciones, 1 pedido; el de oec-test es MAESTRO: ve las 2.216, ~20 s la primera vez, cacheado
  1 h por token en `data/owners_<sha256>.json`; un uid desconocido no re-escanea si la lista tiene
  <5 min). Valida `t-[A-Za-z0-9]{14}` / `te-[A-Za-z0-9]{14}` / etapa en lista cerrada (el uid va
  dentro del `criteria` de Zoho: sin validar, se inyecta).
- Zoho: conteos con `Deals/actions/count?criteria=` (5 en paralelo, ~1 s; caché 15 min en el
  endpoint y 15 min en el plugin); contactos con `Deals/search` (200 por página, tope 2.000) +
  `Contacts?ids=` de a 100. El refresh token actual tiene scope `ZohoCRM.modules.ALL` (sin COQL, sin
  settings). Al rotar: `ZohoCRM.modules.deals.READ,ZohoCRM.modules.contacts.READ` alcanza.
- **Por edición**: el Deal tiene `Edition_UID` (`te-…`) = `edition_uid` del DETALLE de la formación en
  la API de OEC (el listado no lo trae → `OEC_Api::call('trainings/{id}')`, caché 24 h). Sin filtrar,
  Holway daba 825 alumnos (todas las ediciones); con la edición, 353 (= sales-analytics).
- Pantalla: formaciones con inscripción abierta o todas (`?ver=todas`), buscador, paginación de la
  API (30). Números por AJAX de a 4 (`oec_stats_counts`). Cada número >0 abre un `<dialog>` con los
  contactos (`oec_stats_contacts`; datos insertados con `textContent`), "Copiar emails" y "Descargar
  CSV" (`admin-post.php?action=oec_stats_csv`, BOM, encabezados `First Name/Last Name/Email/Phone/
  Country/Stage/Created` para Google Sheets→GMass o Google Contacts; celdas `= + - @` neutralizadas
  salvo teléfonos). Todo con nonce `oec_stats` + `manage_options`. Meta de alumnos =
  `Students - Won` / `enrollments_goal` de la API de OEC.
- Días a cierre/inicio: día calendario de la fecha de la API tal cual (`days_until()`); pasarlo a hora
  de Argentina corría `…T00:00:00+00:00` al día anterior.
- **`list-deals.php` (RESUELTO 2026-10-30)**: el Thickbox viejo de "Hot Prospects" (lo usaban las versiones
  ≤ 1.3.3) respondía SIN autenticación, inyectaba el `training_uid` en el `criteria` y tenía XSS. Mario lo
  reemplazó por un aviso que responde **410** ("actualiza el plugin") y rotó las claves de Zoho. Ojo con
  el **caché dinámico de SiteGround** en onlineeducation.center (`x-proxy-cache`): cachea las respuestas
  200 de `connections/` que no manden `Cache-Control: no-store` — la página vieja con datos siguió
  saliendo del caché hasta vaciarlo. `partner-contacts.php` y `google/callback.php` mandan `no-store`
  (verificado: siempre MISS); todo endpoint nuevo ahí tiene que mandarlo también.
- Probar sin loguearse al navegador: el endpoint se levanta con `php -S` + `zoho-config.php` de prueba,
  y un mu-plugin temporal con el filtro `oec_zoho_contacts_endpoint`. **Ojo**: `download_csv()` hace
  `exit` → si se llama desde un script, vuelca el CSV (con datos personales) a la salida; probar
  `OEC_Stats::write_csv()` sobre `php://memory` y contar filas.

**"Conectar con Google" (v1.5.5, 2026-10-30) — la forma vigente de enviar emails**:
- App de Google Cloud "OEC Plugin Wordpress" (organización onlineeducation.center, público Externo, permiso
  `gmail.send` + `openid email`). **Verificada por Google el 2026-11-03**: cualquier cuenta se conecta sin
  aviso de "app no verificada" ni tope de usuarios, y el permiso no vence. Tocar la pantalla de
  consentimiento (nombre, logo, dominios) o pedir otro permiso obliga a pedir la verificación de nuevo.
- **Intermediario** `server/google/callback.php` (+ `google-config.php` con client_id/secret, en .gitignore;
  NO va en el zip) → `onlineeducation.center/connections/google/callback.php` (es la URI autorizada en la
  consola). Único lugar con el secreto. `?action=start` → Google (`access_type=offline`,
  `prompt=consent select_account`, `state` firmado con HMAC del secreto, vence a los 15 min, solo vuelve a
  un `…/wp-admin/admin-post.php` https o .local/.test). Vuelta de Google → canjea el código, verifica que
  se otorgó `gmail.send`, guarda {email, refresh_token} 5 min bajo un código de un solo uso (`data/`) y
  vuelve al sitio con ese código (nunca el token en la URL). POST `exchange` (una vez) y POST `refresh`
  (token de acceso de 1 h). No guarda tokens ni envía emails.
- **Plugin** (`OEC_Mailer`): Configuración → caja "Enviar emails desde tu Gmail" con "Conectar con Google"
  (`admin-post` `oec_google_connect` / `_return` / `_disconnect` / `_settings`), nombre del remitente y tope
  diario. Refresh token cifrado (AES-GCM, `wp_salt('auth')`) en `oec_google_refresh`; token de acceso en un
  transient. Envío: PHPMailer solo ARMA el MIME y lo manda la API de Gmail (`users/me/messages/send`).
  Ojo: las cabeceras propias (List-Unsubscribe) se agregan crudas al MIME: con `addCustomHeader()` PHPMailer
  las codifica (`=?us-ascii?Q?…`) si pasan de 76 caracteres y Gmail no reconoce la baja.
  `invalid_grant` o 403 sin permiso → `oec_google_broken` (la cola espera la reconexión); 429/límite →
  sigue mañana; dirección inválida → `failed` sin frenar al resto. Filtro `oec_google_broker` / constante
  `OEC_GOOGLE_BROKER` para apuntar a otro intermediario.
- **Estadísticas**: con Google conectado, "Enviar desde tu Gmail (N)" (cola automática, progreso, prueba) y
  "Abrir uno por uno" como alternativa; sin Google, solo uno por uno (lo de abajo).

**Envío de email desde el correo del socio, uno por uno (v1.5.4, 2026-10-30)** — sigue existiendo como alternativa: Google NO
acepta contraseñas de aplicación desde servidores (probado: SiteGround y Cloudways dan `535 5.7.8` con una
contraseña que desde la Mac de Mario funciona; el chequeo directo por socket confirmó que responde Google).
Mario descartó enviar por Elastic Email/OEC (cuida la reputación) y por SMTP (los socios no son técnicos).
Ahora: el socio redacta (plantillas, variables, vista previa) y toca "Empezar (N)" → una tarjeta por persona
con "Abrir email para X en Gmail" (`mail.google.com/mail/?view=cm&fs=1&to=&su=&body=&authuser=`), Outlook
(`outlook.office.com/mail/deeplink/compose`) o `mailto:` (preferencia y cuenta en `localStorage`). Cada clic
se registra como evento `mail` de `OEC_Contacts` (columna "Último contacto", estado "Contactado"). Sin
envío automático, sin caja de Gmail en Configuración; `OEC_Mailer` quedó con plantillas, historial y bajas.
La migración (`oec_mail_db_version` 1 → 2) borra la contraseña guardada, el cron y marca lo encolado como
`skipped`. (v1.5.5 volvió a sumar el envío automático, ahora con "Conectar con Google".)

**(Historia) Enviar email a los contactos** (v1.5.0, 2026-10-29): `includes/class-oec-mailer.php`
(`OEC_Mailer`, se inicia también fuera de wp-admin: cron y link de baja).
- **Gmail integrado** (OEC → Configuración, caja "Enviar desde tu Gmail", `#oec-gmail`): email +
  contraseña de aplicación (cifrada AES-256-GCM con `wp_salt('auth')`; si cambian las salts hay que
  volver a cargarla) + nombre del remitente + tope diario (default 400). Solo se aplica a los mails del
  plugin (`OEC_Mailer::send()`, bandera `$sending` en `phpmailer_init` prioridad 99): envíos a contactos
  y la consulta de la ficha que va al email del socio. Sin Gmail, sale por `wp_mail()` tal cual (el
  plugin de SMTP del sitio, o el Elastic Email de `oec-wp-theme/inc/mail.php`). Filtro `oec_gmail_smtp`
  (host/port/secure/auth) para probar contra Mailpit.
- **Errores de SMTP**: el texto de PHPMailer viene TRADUCIDO al idioma del sitio y el código real (535)
  lo pisa el QUIT posterior → se captura el primer `SERVER -> CLIENT: 4xx/5xx` con `Debugoutput` (solo
  respuestas del servidor; nunca loguear lo del cliente, lleva la contraseña). No volver a clasificar
  errores buscando palabras en inglés.
- **Diagnóstico (v1.5.1)**: en producción (biokinetics.site, SiteGround) la prueba fallaba con el
  mensaje genérico y no había forma de saber por qué. Ahora: (1) al guardar, una contraseña que no sea
  16 letras se rechaza (el caso típico: el navegador o 1Password completa el campo con la contraseña
  normal de Google); (2) `inspect_phpmailer()` (`phpmailer_init` en `PHP_INT_MAX`) anota con qué
  servidor/usuario se envía de verdad → si otro plugin pisa la config, la prueba lo dice; (3) se guarda
  el saludo `220` del servidor: si no es de Google (hosting que intercepta el 587), la prueba reintenta
  por el 465/SSL y, si anda, lo deja en `oec_gmail_port`; (4) el error muestra la respuesta de Google
  (`535 5.7.8`, `534 5.7.9` = pide contraseña de aplicación, `534 5.7.14` = Google bloqueó el acceso
  desde ese servidor). Guardar una contraseña nueva vuelve al puerto 587.
- **v1.5.2**: "Enviarme un email de prueba" prueba lo que está ESCRITO en el formulario (email,
  contraseña, nombre) y, si funciona, lo guarda (`$trial`, que `gmail()` devuelve mientras dura ese
  pedido). Antes probaba siempre lo guardado: una contraseña recién pegada sin tocar "Guardar" nunca se
  probaba, y con la vieja revocada en Google daba 535 una y otra vez (le pasó a Mario en BioKinetics).
  Con el campo vacío prueba la guardada y dice de cuándo es (`oec_gmail_pass_at`). Se aceptan los
  espacios no separables (U+00A0/U+202F) que se copian de la pantalla de Google.
- **v1.5.3 — chequeo directo**: si Gmail responde 534/535, la prueba se conecta ella misma con
  smtp.gmail.com (`direct_auth_check()`: socket + STARTTLS + `AUTH PLAIN`, sin PHPMailer ni `wp_mail`,
  corta antes de enviar) con el usuario y la contraseña guardados. Si ahí Google acepta → algo del sitio
  cambia los datos al enviar (plugins como WP Mail SMTP aplican sus credenciales DESPUÉS de
  `phpmailer_init`, donde `inspect_phpmailer()` no llega) y lista lo enganchado al correo
  (`mail_hooks()`: `phpmailer_init`, `pre_wp_mail`, `wp_mail()` reemplazada). Si también rechaza → es
  entre Google y ese servidor. Muestra la primera y la última letra de la contraseña probada.
- **Tablas** (por sitio): `oec_mail_campaigns`, `oec_mail_queue` (cola + registro: queued/sending/sent/
  failed/skipped) y `oec_mail_unsubs`. `maybe_install()` en `init` según `oec_mail_db_version`.
- **Envío**: el navegador manda solo los emails elegidos; `ajax_send` vuelve a pedir la etapa a Zoho
  (`OEC_Stats::contacts_for()`) y encola solo los que están ahí (no se le puede escribir a otro). Despacho:
  WP-Cron `oec_mail_tick` (15 por pasada, cada 60 s) + `oec_mail_progress` mientras la ventana está
  abierta (3 por pedido). Cada fila se toma con un UPDATE condicional (dos procesos no mandan el mismo
  mail). Tope diario: lo que sobra sale mañana. Email inválido → `failed` sin frenar al resto; cualquier
  otro error (contraseña, conexión, límite) devuelve la fila a la cola, corta la pasada y reintenta en
  1 h (reintentar cada minuto puede hacer que Google bloquee la cuenta). Fila "sending" de más de 10 min
  → `failed` ("Se interrumpió"), no se reenvía.
- **Bajas**: link al pie + `List-Unsubscribe` / `List-Unsubscribe-Post` (un clic), por
  `admin-post.php?action=oec_unsub` (wp-admin no se cachea en Cloudflare), firmado con HMAC
  (`wp_salt('nonce')`). Se aplica a todas las formaciones del sitio.
- **Pantalla** (ventana de contactos de Estadísticas): casillas (por defecto todos los que pueden recibir,
  menos a quienes ya se les escribió por esa formación), columna "Email enviado" (fecha y cantidad / En cola
  / Se dio de baja), "Enviar email (N)" → redactar: plantillas (`oec_mail_templates`, con una de ejemplo),
  responder-a, asunto, mensaje en texto con variables `{nombre} {apellido} {email} {telefono} {pais}
  {formacion} {link}`, vista previa por persona, "Enviarme una prueba", progreso. Nombres en MAYÚSCULAS
  se pasan a "Nombre Propio". `.button` de WordPress le gana al atributo `hidden`: usar `style.display`.
- **Cómo se probó** (sin sesión de wp-admin en el navegador): PHP de Local por CLI con
  `-d mysqli.default_socket=…/run/<id>/mysql/mysqld.sock`, SMTP a Mailpit (puerto 10001, API en 10000),
  Gmail real con una cuenta inventada para el error 535, endpoint de Zoho falso con `php -S`, y la
  página de Estadísticas generada por CLI + `fetch` simulado en el navegador.

**Seguimiento de contactos: WhatsApp, llamar, estado y nota** (v1.5.0, 2026-10-29):
`includes/class-oec-contacts.php` (`OEC_Contacts`, solo en wp-admin). Todo es POR FORMACIÓN; la clave de
cada persona es su email en minúsculas o, sin email, `tel:<dígitos>`.
- **Teléfonos** (`normalize_phone($phone, $country)`): en Zoho vienen casi siempre como dígitos con código
  de país (`5491150084412`); se reparan los que no lo traen con el `Country_Code` ISO del contacto (mapa
  `DIAL`), ceros adelante, `+`/espacios/guiones, y el 9 de los celulares argentinos. Con letras
  (`CO.2261…`) o sin país y corto → no se usa (se muestra gris con aviso). El CSV sale con `+` y código.
  Ojo: la mayoría de las "Compra sin terminar" no tiene teléfono en Zoho; los Hot Prospects casi todos.
- **Por fila**: botones WhatsApp (`wa.me` con el mensaje armado, uno por sitio, `oec_wa_message`, mismas
  variables que el email), Llamar (`tel:`) y Copiar; cada clic en WhatsApp/Llamar queda registrado
  (`oec_contact_events`). Columna "Último contacto" = lo más reciente entre email, WhatsApp y llamada.
  Estado (`oec_contact_state`: Sin contactar / Contactado / No responde / Interesado / Se inscribió / No le
  interesa) y nota corta. Sin estado guardado pero con algún contacto → se muestra "Contactado". "Se
  inscribió" y "No le interesa" no se eligen solos para el email. Filtro por estado arriba.
- En celular (≤700 px) la tabla pasa a tarjetas, para que los botones de llamar/WhatsApp queden a la vista.
- NO se muestran las sub-etapas de Zoho (`HP - Teléfono`…) al socio: decisión de Mario.
- **WhatsApp en serie** (2026-10-30, botón junto a "Enviar email"): toma la lista que se está viendo
  (filtro "Mostrar"), solo con teléfono usable, sin "Se inscribió"/"No le interesa" y, por defecto, sin
  quienes ya tienen un WhatsApp anotado. Pantalla previa con el mensaje de la primera persona y "Abrir
  en": WhatsApp Web (`web.whatsapp.com/send`, siempre en la misma pestaña, `target="oec_wa"`) o la app
  (`whatsapp://send`; default en pantallas táctiles, preferencia en `localStorage` `oec_st_wa_how`).
  Después, una tarjeta por persona (mismo patrón que el email uno por uno): cada clic anota un evento `wa`.
  Ojo: `logEvent()` solo redibuja la lista si se está viendo la lista (`curView`); antes la respuesta
  pisaba la tarjeta de la serie (afectaba también al email uno por uno).

**v1.4.0** (2026-09-29): Estadísticas desde Zoho + íconos alineados en wp-admin → Contáctenos. Gotcha de
wp-admin: un `.dashicons` dentro de `.button` hereda el `line-height` del botón (34 px) y el glifo se
dibuja ~8 px más abajo que su caja de 18 px; fijarle `line-height` igual a su alto. **Desde 2026-10-30**: WordPress
(`buttons.css`) pone `.wp-core-ui .button .dashicons { line-height: 1.9 }` (2.3 en `.button-hero`) y los
botones miden 32 o 40 px según versión/pantalla, así que los `margin-top: 4px` a mano dejaban el ícono
corrido. Ahora `OEC_Admin::button_icon_css()` (admin_head, solo pantallas `oec-`) hace los botones con ícono
`inline-flex` centrados y fuerza `line-height: 1 !important` en el ícono: no volver a poner márgenes a
mano en íconos de botones. Ojo también: la ventana de contactos (`<dialog>`) va FUERA de `.oec-st`, así que
las variables CSS definidas en `.oec-st` (`--oec-st-brand`) hay que definirlas también en `.oec-st-dlg`
(la barra de progreso salía sin color por eso).

## v1.4.1 — "¿estamos en la comunidad?" compara solo el dominio (2026-09-30)

`inCommunity` (Twig de la ficha) decide: link de inscripción `data.register_url` (propia comunidad)
vs `data.register`, "Organiza: …" debajo del título, y el ítem "¿Quién organiza esta formación?"
(este además necesita `organization.short_description`). Antes era
`data.community in extra.current_url`: buscar la URL de la comunidad como TEXTO dentro de la URL de
la página → en `nuevo.g-se.com` daba falso (no contiene `https://g-se.com`), igual con `www.` o
barra final. Ahora:
- `oec_is_community_site($community_url)` (`oec-main.php`): compara solo el host de `data.community`
  con el de `home_url()`, sin `www.`/protocolo/puerto/ruta, aceptando subdominios (`nuevo.g-se.com`
  = `g-se.com`; `notg-se.com` y `g-se.com.ar` NO). Probado con 10 casos.
- La ficha recibe `extra.in_community`; el Twig usa
  `extra.in_community is defined ? extra.in_community : (…comparación vieja…)`.
- **Compatibilidad con plantillas ya pegadas**: `render_content()` reemplaza al vuelo
  `data.community in extra.current_url` por `extra.in_community` antes de renderizar → los sitios
  quedan bien con solo actualizar el plugin, sin volver a pegar la plantilla. Probado con la
  plantilla vieja y la nueva en la base local.
- Mismo criterio en el email/página de confirmación de canje (`class-oec-ajax.php`, antes
  `str_contains(home_url(), community)`) y en el ejemplo de wp-admin.
- **Link a la organización** (`extra.org_url`, `organization_url()` en `class-oec-shortcodes.php`):
  `{página "organizacion"}?slug={data.organization.data.slug}` — la landing que arma `oec-wp-theme`
  (`page-organizacion.php`; 404 si el slug no existe). Solo si el sitio tiene PUBLICADA una página con
  slug `organizacion`; si no, `""` y "Organiza:" usa el link de antes (`{community}/es/socio/{facebook_app_id}`,
  nueva pestaña). Con org_url: "Organiza:" enlaza ahí (misma pestaña) y "¿Quién organiza esta
  formación?" suma un botón discreto `.oec-org-more` "Conocer más sobre {org}" (`display:flex` +
  `fit-content`: la descripción de la API a veces termina en texto suelto y el botón quedaba pegado a
  la última palabra). OJO: esto SÍ requiere volver a pegar la plantilla — el reemplazo al vuelo solo
  cubre la condición de comunidad, no el link ni el botón. Tema hostil: 0/0 en 1.577 elementos.
- Para probar en local como si el sitio fuera la comunidad: mu-plugin temporal con
  `add_filter('pre_option_home', fn() => 'https://nuevo.g-se.com/es')` + `remove_action('template_redirect',
  'redirect_canonical')` activado por un query param; borrarlo al terminar.

## v1.4.2 — `Course` en PHP, completo para Google y para IA (2026-09-30)

Origen: auditoría de performance/SEO hecha desde el tema antes de pasar nuevo.g-se.com a g-se.com.
El `Course` que armaba el Twig a mano era JSON válido, pero le faltaban dos campos que Google pide
para "Course info": `offers.category` y, en `hasCourseInstance`, `courseWorkload` (o `courseSchedule`).

- **Ahora sale del `<head>`**: `oec_course_jsonld($data, $summary)` en `oec-main.php`, llamado desde
  `oec_seo_and_stars_metadata()` después del breadcrumb, con `wp_json_encode` (+ `JSON_HEX_TAG`, así un
  `</script>` en un texto de la API no puede cortar el bloque). Ayudante `oec_jsonld_text()`: HTML de
  la API → texto plano (espacio en los cierres de bloque, como la meta description), cortado en palabra.
- **Plantillas ya pegadas**: `render_content()` saca del HTML renderizado el bloque `Course` viejo del
  Twig (regex sobre `"@type": "Course"`), así no hay dos `Course` en la página y alcanza con actualizar
  el plugin, sin volver a pegar la plantilla en cada sitio. `page-formacion-testing.html` y
  `page-formacion.txt` ya no lo traen (quedó un comentario Twig).
- **Campos nuevos**: `@id` (`{canonical}#course`), `offers.category` (Paid/Free según `prices.total`),
  `courseWorkload` (`PT{lecture_hours}H`: son las "horas cátedra" que muestra la ficha, tal cual),
  `educationalCredentialAwarded` (certificados, con `recognizedBy` = organización que lo otorga),
  `syllabusSections` (un `Syllabus` por módulo: asignaturas + horas), `teaches` (`objetives`),
  `coursePrerequisites` (`requirements`), `totalHistoricalEnrollment` (`total_students`). Todo se ve
  en la ficha (contenidos, "Más información"), como pide Google.
- **Se mantiene** la lógica de antes: `force_contact` → sin `offers`; inscripción cerrada → `OutOfStock`
  con la URL de la propia ficha; abierta → `InStock` + `validThrough` + link de inscripción
  (`register_url` si `oec_is_community_site()`, si no `register`); fechas de inicio/fin solo si es
  sincrónica/mixta. Las fechas se toman como día de calendario (`AAAA-MM-DD` del valor de la API).
- Verificado en local con 8 formaciones abiertas y 3 cerradas: un solo `Course` por página, JSON
  válido, `BreadcrumbList` + `Course` + `FAQPage`.

## v1.4.3 — force_contact completo, bajada desde `headline`, video desde `video_url` (2026-10-05)

- **`force_contact: true`** = no se vende online: nunca "INICIAR INSCRIPCIÓN", se invita a contactar.
  Revisado lugar por lugar (simulado: ninguna formación abierta lo tenía): hero, caja fija de la
  columna derecha, sticky, barra mobile, formulario de Contacto (pide teléfono, botón "SOLICITAR
  INFORMACIÓN") y JSON-LD (`oec_course_jsonld()` omite `offers`). Había dos huecos: el hero quedaba
  sin llamado a la acción y la caja fija `.oec-rc` quedaba VACÍA con inscripción abierta (sus ramas
  eran "abierta y sin force_contact" / "cerrada"). Ahora los dos muestran "SOLICITAR INFORMACIÓN"
  (`scroll-link` a `#oec-contacto`); la caja suma `.oec-rc-contact-text`.
- **Bajada del título**: sale de `data.headline` (viene con `<p>`: se le sacan las etiquetas, sin tope de
  largo); si viene vacío, de `description_oa` como antes (solo si tiene ≤200 caracteres).
- **Video de "Presentación"**: la API manda el texto en `short_description` y el video aparte en
  `video_url`. `split_vimeo_intro(video_url)` arma el iframe con `OEC_Shortcodes::video_embed_iframe()`
  (mismo `<iframe loading="lazy" src=…>` que venía pegado + `allow`/`allowfullscreen`/`title`; acepta
  Vimeo y YouTube, cualquier otra URL no se embebe). Sin `video_url` sigue buscando el iframe pegado al
  principio del texto (datos viejos); con los dos, no lo duplica.
- **`upgrade_template()`** (`class-oec-shortcodes.php`) junta los reemplazos "al vuelo" para plantillas
  ya pegadas con versiones viejas (comunidad por dominio de 1.4.1 + bajada y video de 1.4.3): cada sitio
  queda bien con solo actualizar el plugin. Lo de force_contact (hero y caja) SÍ está en la plantilla:
  para eso hay que volver a pegarla.

**v1.4.4** (2026-10-05): con `force_contact` tampoco se muestran las formas de pago ("Se puede pagar
con"). La caja sticky (`#oec-sticky-pay-wrap`) las traía ocultas y `getRegPrices()` las hacía visibles
igual: ahora el Twig no genera ese bloque con `force_contact` y el JS no muestra ni llena ninguna caja
de pago si `OEC_CONFIG.force_contact` (cubre plantillas ya pegadas sin volver a pegarlas). La caja fija,
la barra mobile y el bullet de pago ya estaban condicionados. Probado con la plantilla de 1.4.3 y la
nueva (force_contact simulado en ND2, que tiene 3 medios de pago) y sin force_contact (siguen apareciendo).
También se saca el link "¿O necesitas más información?" (`.oec-sticky-more`) de la caja sticky: con
force_contact el botón ya es "SOLICITAR INFORMACIÓN" y llevaba al mismo lugar (Twig + `remove()` en el JS
para plantillas ya pegadas).

## v1.4.7 — LCP de la ficha y enlaces rastreables (2026-10-06)

Auditoría post-lanzamiento en g-se.com (Lighthouse móvil de la ficha: 72, LCP 6,5 s; SEO 92).
- **Preload del hero en el `<head>`**: `oec_hero_preload()` (`oec-main.php`, `wp_head` prioridad 1), dos
  `<link rel="preload" as="image" fetchpriority="high">` con `media` (`max-width: 600px` → `w=700&q=82`,
  `min-width: 601px` → `w=1400&q=89`): las MISMAS URLs que `--oec-hero-bg-url(-mobile)` en
  `css/oec-formacion.css` (corte en 600px). El del Twig usaba `imagesrcset`+`imagesizes`: en un celular
  de pantalla densa elegía la de 1400, el CSS pintaba la de 700 y se bajaban las dos.
- **jQuery al pie** en la ficha (`wp_script_add_data(… 'group', 1)`): era el único JS en el `<head>`.
- **Enlaces rastreables** (Lighthouse "Links are not crawlable" + `aria-prohibited-attr`): los
  `.oec-botmaker-trigger` pasan de `href="javascript:void(0)"` a `href="#chat" role="button"`, y los
  `<a class="… scroll-link" where="X">` sin href reciben `href="#X"`. Los dos handlers ya hacían
  `preventDefault`, así que no cambia el comportamiento.
- **Plantillas ya pegadas**: `render_content()` aplica todo eso al HTML renderizado (saca el preload
  viejo, el preconnect a jsdelivr si los íconos no salen de ahí, y corrige los enlaces): no hace falta
  volver a pegarlas. `page-formacion-testing.html` / `.txt` ya vienen corregidas (siguen idénticas).
- A/B en local (ficha móvil): SEO 92 → 100, accesibilidad 91 → 95, 3 → 2 recursos bloqueantes, una
  sola descarga de la imagen del hero. Sin errores de consola; scroll-links y chat probados.

## v1.4.8 — el carrusel de opiniones ya no anima fuera de pantalla (2026-10-06)

PageSpeed de una ficha (móvil) marcaba TBT 830 ms y 5,2 s de hilo principal; `oec-frontend.js` sumaba
~1,2 s de trabajo con solo ~140 ms de JS propio. Causa: el auto-scroll de `#oec-rev-carousel` era un
`requestAnimationFrame` infinito que escribía `scrollLeft` cada 3 cuadros durante toda la visita
(forzando maquetado/pintado), aunque el carrusel estuviera fuera de pantalla o ya al final.
- Ahora corre solo mientras el carrusel está visible (`IntersectionObserver`), se corta al llegar al
  final (si ya se movió, o si no hay nada que desplazar) y respeta `prefers-reduced-motion`.
- `OEC_STOP_REVIEWS_AUTOSCROLL` (la pone `initLiveSessionsMarquee` mientras resuelve si hay sesiones en
  vivo, y la deja en `true` si las hay): mientras esté en `true` se re-chequea cada 500 ms con
  `setTimeout`, sin mover nada; cuando pasa a `false`, arranca. Hover/touch siguen pausando igual.
- Probado en Chrome headless (412 px): fuera de pantalla 0 llamadas a rAF; en pantalla avanza; al
  salir, 0 de nuevo; sin errores de consola.

## v1.4.9 — la barra fija de celular ya no crece al cargar (2026-10-06)

Lighthouse móvil marcaba CLS ~0,054 en las fichas con inscripción abierta, siempre en `#oec-mobile-bar`
(es `position: fixed; bottom: 0`: si gana alto, su borde de arriba sube y cuenta como salto).
Medido con un PerformanceObserver de layout-shift en Chrome headless (412 px): la barra pasaba de 121
a 143 px porque `.oec-mb-price-line` arranca con "···" y, cuando el JS trae los precios de la región
("ARS 172.000"), el texto con dos precios ("Inicia con el módulo 1 (…) o los 3 con 20% off (…)") pasa a
dos renglones. Los precios dependen de la región del visitante: no se pueden poner del lado del servidor.
- CSS: `@media (max-width: 480px) { .oec-mb-price-line:has(.total-price) { min-height: 2lh } }`.
- Además, `render_content()` deja visibles de entrada (`style="display:flex"`) las `.oec-countdown`
  a las que les faltan ≤ 15 días (el mismo criterio que `updateCountdowns()`), para que tampoco salten
  al aparecer. Con HTML cacheado que cruza los 15 días, el JS las muestra igual que antes.
- Resultado: la barra no cambia de alto (143 px en 412; 153 en 360); queda ~0,01 de reacomodo del texto
  del precio a lo ancho.

## v1.4.10 — `provider` del Course con la organización, no la comunidad (2026-10-06)

Revisión de schema del sitio: `provider.url` del `Course` era `data.community` (p. ej. https://g-se.com) con
el nombre de la organización que dicta (una universidad) → dato contradictorio. Ahora `provider` lleva
`url` y `@id` de la landing de la organización en el sitio (`oec_organizacion_url($slug)` de oec-wp-theme,
`@id` = `{url}#organization`, el mismo que imprime esa landing), solo si la organización está en el catálogo
(`OEC_AI_Catalog::get_organization`); si no (o en otro tema), `provider` queda solo con el nombre.

## v1.4.11 — opiniones dentro del Course y sin microdatos sueltos (2026-10-06)

El Rich Results Test marcaba 20 "Fragmentos de reseñas" inválidos por ficha: la plantilla tenía
microdatos (`itemscope`/`itemtype`/`itemprop`) sueltos — cada opinión era un `Review` sin
`itemReviewed` (crítico) y con `author` sin tipo; también había `ImageObject` en el hero (con el título
como nombre), `Person` de docentes, `Syllabus` y `educationalCredentialAwarded` fuera de cualquier Course.
- **Opiniones en el JSON-LD**: `oec_course_jsonld($data, $summary, $reviews)` suma `review` con las
  opiniones de la primera página de la API (`oec_get_page_bundle()['reviews']['reviews']`, la misma lista
  que muestra la ficha como `reviews.all`): autor `Person` (prefijo + nombre + apellido), `reviewRating`
  (1–5), `reviewBody` y `datePublished`. Se saltean las que no tienen nombre, texto o puntaje.
- **Sin microdatos**: `render_content()` quita todos los `itemscope`/`itemtype`/`itemprop` del HTML
  renderizado (sirve para plantillas ya pegadas); `page-formacion-testing.html` / `.txt` ya no los traen
  (siguen idénticas). Ningún CSS/JS los usaba. El JSON-LD del Course es la única fuente.
- **Cómo lo muestra Google** (para no confundirse al revisar): en "Fragmentos de reseñas" lista el
  elemento reseñado (el Course, con todos sus datos) una vez por cada opinión, más uno por el
  `aggregateRating`; la opinión aparece anidada en `review`, después de `syllabusSections`. Ej.: ficha
  con 3 opiniones → 4 elementos válidos, todos titulados con el nombre del curso.

## v1.4.12 — detector de país/moneda (2026-10-06)

Mario lo probó con VPN desde varios países y no andaba bien. Probado desde NL (la API
`api.g-se.com/v2/initialPreferences` detecta bien: `{"country":"NL","currency":"USD"}`, sin caché de
CDN). Tres problemas, todos en `js/oec-formacion.js` (no hace falta volver a pegar la plantilla):
- **País detectado fuera de los 16 fijos** del `<select>` oculto (`#oec-countries_select`): el select
  quedaba vacío y la etiqueta decía "Argentina" (los precios sí se pedían con NL). Ahora
  `oecEnsureCountryOption()` agrega la opción con el nombre de `Intl.DisplayNames('es')`.
- **País elegido a mano fuera de esos 16**: el panel mandaba `XX` ("Otros Países") al "Aplicar" →
  la API cotiza XX distinto (ND2: USD 600 vs 674,64 de NL/ES) y SIN medios de pago. Ahora "Todos los
  países" se arma desde los códigos ISO (`OEC_ALL_COUNTRY_CODES`, nombre con `Intl.DisplayNames`) y
  manda siempre el código real. `OEC_ALL_COUNTRIES_ES` (lista de nombres sin código) se eliminó.
- **`cache:'force-cache'`** en `initialPreferences` y en `/prices`: el navegador reusaba lo guardado
  sin preguntar → al cambiar de red/VPN seguía el país viejo, y los precios podían quedar viejos (la
  API manda `max-age=0, must-revalidate`). Ahora `no-store` para la detección y default para precios.
- La API de precios solo cotiza las 6 monedas del selector (EUR, USD, ARS, MXN, COP, CLP); con otra
  (BRL, PEN, UYU, GBP) responde 400. Si la detección/URL trae otra moneda, se usa USD.
- Probado en local: NL → "Países Bajos · USD" + precio y medios de pago de la zona; Alemania elegida a
  mano → `?country=DE` (no XX); AR/ARS igual que antes; `?currency=BRL` → USD. Sin errores de consola.

## v1.4.13 — ficha incrustada (`/formacion-incrustada/`) para iframes de socios (2026-10-07)

Socios cuyo sitio no es WordPress muestran la ficha en un `<iframe>` apuntando a
`{sitio}/es/formacion-incrustada/{slug}-t-XXXXXXXXXXXXXX` (ej. akd.org.ar/curso-anual.aspx, con un
iframe de `height: calc(100vh - 170px)` que scrollea por dentro). Hasta 1.4.12 esa URL andaba "de
casualidad": no existía y WordPress la redirigía (301, adivinanza de 404) a `/formacion/…` completa,
con encabezado y pie del tema.
- **No es una página aparte**: regla de reescritura `^formacion-incrustada/…(t-…)` →
  `pagename=formacion&oec_embed=1`. Misma página "Formación" y misma plantilla Twig → nada nuevo que
  pegar ni que mantener dos veces. `oec_is_embed()` (`oec-main.php`). Todo lo que mira
  `is_page('formacion')` (assets, preload, canonical, título) sigue andando solo.
- Las reglas se regeneran solas cuando cambia `OEC_REWRITE_VERSION` (opción `oec_rewrite_version`,
  por sitio): ya no hace falta "guardar" Enlaces permanentes al actualizar.
- `templates/oec-embed.php` (vía `template_include`): HTML mínimo con `wp_head()`/`the_content()`/
  `wp_footer()`, sin `get_header()`/`get_footer()` → sin encabezado ni pie, con cualquier tema.
  Body sin margen/padding y fondo blanco; sin barra de admin.
- En `render_content()`, con `$embed`: `in_community` = false (→ `enrollmentLink = data.register`, el
  checkout del socio; además no sale "Organiza:" ni "¿Quién organiza…?"), `breadcrumb` vacío,
  `credits_enabled` = false, `detail_url` → `/formacion-incrustada/` (las fichas enlazadas, ej.
  alternativas o "incluida en", siguen dentro del iframe), y `extra.embedded` = true.
- Cabeceras: se quita `X-Frame-Options` y se manda `Content-Security-Policy: frame-ancestors *`.
  `noindex, follow` (wp_robots + Yoast + Rank Math); el canonical sigue siendo el de la ficha real.
- JS (`oec-frontend.js`, solo con `window.OEC_EMBED`): todo enlace que sale de la ficha (inscripción,
  WhatsApp, organización…) abre en otra pestaña (`target=_blank`, decidido al click, delegado);
  anclas `#…` y otras fichas incrustadas quedan adentro. La barra de compartir se oculta
  (`body.oec-embed .oec-share`): la URL que vería el visitante es la del socio, que no conocemos.
- Probado en local dentro de un iframe como el de AKD (1366 y 375 px): sin header/footer/breadcrumb,
  links de inscripción = `register` con `target=_blank`, sticky de secciones y de precios andando
  dentro del iframe, barra mobile al pie del iframe, sin scroll horizontal, sin errores de consola.

## v1.4.14 — formaciones alternativas solo en comunidades propias (2026-10-07)

Con inscripción cerrada, las "formaciones alternativas" (`get_similar_open_trainings()`) solo se
piden y muestran en una comunidad propia de OEC (dominio en `OEC_CREDITS_ALLOWED_DOMAINS`, misma
lista que créditos, `oec_credits_system_enabled()`) y nunca en la ficha incrustada: en el sitio de un
socio no se le ofrecen formaciones de otros organizadores. Sin alternativas, el texto pasó de
"Contáctanos para conocer alternativas disponibles" a "Contáctanos y te avisamos apenas se reabra
esta formación" (plantilla + `upgrade_template()` para las ya pegadas). Probado en local: comunidad
→ 10 alternativas; incrustada y dominio de socio simulado → ninguna.

## v1.4.15 — puntos del plugin de la auditoría PageSpeed (2026-10-07)

PageSpeed móvil de una ficha (g-se.com, Planifica tus intervalos): 75 / 95 / 100 / 100; los datos
reales (CrUX) aprueban las 3 métricas. El TBT (660 ms) es sobre todo de terceros (Facebook Pixel,
GTM, Clarity): eso se maneja en GTM, no en el plugin. Lo nuestro, corregido:
- **Copy**: "COMIENCE CUANDO QUIERA" (caja de precios, formación asincrónica) → "COMIENZA CUANDO QUIERAS".
- **Contraste**: `.oec-rc-note` y `.oec-pay-label` de `#9ca3af` a `#6b7280` (4,8:1 sobre blanco).
- **Orden de títulos**: los ítems de "¿Por qué elegir esta formación?" pasaron de `<h4>` a `<h3>`
  (estaban directo bajo un `<h2>`); CSS `.oec-bullet-text :is(h3, h4)`, mismo aspecto.
- **Imágenes**: `width`/`height` en avatares de opiniones (36/40), fotos de docentes en Contenidos (18),
  miniatura de certificado (300×212, `height:auto` en CSS → al cargar manda la proporción real) y foto
  del asesor (52). Avatares pedidos a 80 px en webp (antes 100/200 px en jpg); también en las opiniones
  que arma `oec_get_reviews()`.
- **Reprocesamiento forzado** (`oec-frontend.js`): la medición inicial de la barra de secciones
  (`--oec-sticky-h`, `measureTopOffset()`, sección activa) ya no corre apenas carga el script (diseño
  "sucio" → recálculo de toda la página) sino con `requestIdleCallback` (Safari: `setTimeout` 300 ms).
  El scroll la sigue disparando como antes.
- Plantillas ya pegadas: `upgrade_template()` aplica todo lo del Twig al vuelo (probado: la plantilla de
  1.4.14 procesada queda idéntica a la nueva procesada). No hace falta volver a pegarla.
- Lighthouse CLI no corre en la Mac de Mario (Node x64 + Chrome arm64): se verificó con mediciones en el
  Browser pane (estilos calculados, orden de títulos, barra sticky y tabs, sin errores de consola).

## v1.4.16 — sombra abajo a la izquierda en el hero (2026-10-07)

`.oec-hero-overlay` pasó a tres capas (la primera queda arriba): 1) fundido al `--oec-dominant` en el
último 18% (empalma con la página), 2) `radial-gradient(ellipse 65% 75% at 0% 72%, rgba(0,0,0,.7) →
.45 → transparent 85%)`: sombra donde están píldoras, título, "Organiza" y compartir, que se apaga hacia
arriba y a la derecha, 3) el oscurecido vertical de siempre. El fundido va arriba de la sombra para que
la mancha no rompa el borde inferior. Comparado antes/después con Chrome headless (mu-plugin temporal
`?oldhero=1`, ya borrado). Ojo: Chrome headless no achica la ventana por debajo de ~500 px, así que una
captura con `--window-size=390` sale cortada (parece desborde y no lo es).

## v1.4.17 — la barra de celular ya no fuerza el cálculo de toda la página (2026-10-07)

PageSpeed después de 1.4.15 bajó de 75 a 62. Parte fue ruido de la corrida (el FCP, que no depende de
nuestro JS, también empeoró), pero apareció una tarea larga nuestra: `oec-frontend.js` (fade de
`#oec-mobile-bar` al llegar al pie, v1.3.2) hacía `wrap.getBoundingClientRect()` apenas cargaba →
"reprocesamiento forzado" de 403 ms, tarea de 245 ms. Antes de 1.4.15 ese primer cálculo completo lo
pagaba `updateSticky()` (~80 ms); al pasarlo a tiempo ocioso, el costo se corrió a esta línea.
**Aprendizaje**: el primer script que lee el diseño (`getBoundingClientRect`, `offsetHeight`,
`scrollHeight`…) mientras la página carga paga el cálculo de TODA la página; sacar una lectura puede
correr el costo a la siguiente. Al revisar, buscar todas las lecturas que corren al cargar, no solo la
que marca Lighthouse.
Ahora la barra usa `IntersectionObserver` sobre un marcador de 1 px al final de `#oec-bleed-wrapper`:
avisa cuando entra en pantalla sin leer posiciones a mano (`rootBounds` es null en un iframe de otro
dominio → `window.innerHeight`). En `oec-formacion.js` no queda ninguna lectura de diseño al cargar
(las demás corren con las fuentes cargadas, en `requestAnimationFrame` o al hacer click).

## v1.4.18 — imágenes más livianas + rastreadores del tema (2026-10-07)

PageSpeed con `?trackers=false` (el interruptor del tema que no carga GTM/Pixel/Clarity): **95**, TBT
20 ms. Con rastreadores, 74: GTM + Pixel sumaban ~1,2 s de tareas largas porque desde oec-wp-theme
1.0.70 (2026-09-30) cargaban apenas terminaba el load. En oec-wp-theme 1.0.102 volvieron a "primera
interacción o 4 s después del load" (decisión de Mario: no le importan las visitas cortas; se mantiene
el freno del click al checkout de 1.0.70). Esa es la causa de "antes pasábamos los 90".
Imágenes (plugin): fondo del hero en celular `w=700&q=75` (antes 82; la misma URL en el Twig y en
`oec_hero_preload()`, si no se baja dos veces), avatares de opiniones `q=70` (antes 85, la mitad del
peso), logo de SportDiscus `w=180&q=80` con `width="89" height="28"` (su proporción real, 200×63).
**Ojo — el carrusel de opiniones "interactuaba" por el usuario**: con 1.0.102 los rastreadores seguían
cargando a los ~2 s. El tema escucha `scroll` en captura sobre `window` como señal de "primera
interacción", y en captura también llegan los `scroll` de elementos internos: el auto-scroll de
`#oec-rev-carousel` (v1.4.8) disparaba GTM/Pixel/Clarity en el mismo milisegundo (medido con Chrome
headless + puppeteer-core conectado por `--remote-debugging-port`; lanzarlo desde Node x64 no anda).
Arreglado en oec-wp-theme 1.0.103 (solo cuenta `e.target === document`). Si el plugin agrega otro
elemento que scrollee solo, no afecta a los rastreadores.
Plantillas ya pegadas: `upgrade_template()`. Los logos de medios de pago (`statics/checkout/*.png`) NO
se pueden achicar: `imgrsize` no redimensiona `statics/` (siempre devuelve el PNG de 120×120).

## v1.4.19 — medios de pago en paralelo con los precios (2026-10-07)

Con tema 1.0.103, PageSpeed 79 (TBT 770 → 300 ms), pero GTM/Pixel seguían dentro de la medición:
Lighthouse corta cuando la red queda quieta, y después del load la ficha encadenaba país
(`initialPreferences`) → precios → medios de pago → logos (~2 s en una corrida rápida, más de 4 s con la
red simulada de PageSpeed). `checkPayOpts()` (medios de pago) solo depende del país: ahora
`getRegPrices()` lo dispara al mismo tiempo que el pedido de precios (no con force_contact ni con
total ≤ 0, igual que antes). Las cajas siguen mostrándose recién con los precios. Probado en local
(Chrome headless): precios y medios de pago salen en el mismo milisegundo, 3 logos en las 3 cajas.

## v1.4.20 — CSS de la ficha minificado (2026-10-07)

`css/oec-formacion.css` (99 KB, la mitad son comentarios) se servía tal cual: ~21,5 KB comprimido y
bloqueante. Ahora se sirve `css/oec-formacion.min.css` (72 KB, ~11,4 KB comprimido), generado con
**`python3 tools/build-css.py`** — correrlo después de CADA cambio en `oec-formacion.css` y commitear
los dos archivos. El minificador es propio a propósito: solo saca comentarios y espacios (respeta
comillas y nunca toca espacios junto a ":" o ",", que en un selector son combinadores). csso se probó
y se descartó: reescribía `background: none` → `0 0` y `outline: none` → `0` (mismo aspecto, distinto
estilo calculado). Verificado con Chrome headless: estilo calculado de los ~2.250 elementos y
pseudo-elementos de la ficha, original vs. minificado, **0 diferencias** en 1366 y 412 px.
**Seguro**: el enqueue usa el `.min` solo si su `filemtime` es >= al del original; si alguien edita el
original y no regenera, se sirve el original (nunca CSS viejo). En el zip (git archive, orden
alfabético) el `.min` va después del original, así que al descomprimir queda igual o más nuevo.
`oec-formaciones.css` (listado) sigue sin minificar.

## v1.4.21 — WhatsApp O chat directo, nunca los dos (2026-10-08)

Decisión de Mario: un OR estricto, sin excepciones, en la sección Contacto y en el ícono flotante.
- Chat directo (Botmaker) = atiende OEC (`extra.equipo_oec`) y hay `botmaker_id` y (precio < 200 o
  inscripción cerrada). WhatsApp = todo lo demás (`showWhatsappBlock = not showChatDirecto`; flotantes
  iguales a sus bloques). Antes, con OEC atendiendo, el bloque de chat salía siempre y WhatsApp se
  sumaba con precio ≥ 200 e inscripción abierta. De paso: si atiende OEC pero no hay `botmaker_id`,
  ahora sale WhatsApp (antes, con precio < 200, no salía ningún canal además del email).
- Plantillas ya pegadas: `upgrade_template()` reescribe las 4 líneas `{% set … %}` (acepta el nombre
  viejo `showChatAnonimo`). No hace falta volver a pegarla. Verificado: la plantilla de la base local
  (vieja, de antes de 1.4.7) y la nueva, procesadas, solo difieren en comentarios.
- Verificado en local con 60 fichas abiertas + cerradas: 42 solo WhatsApp, 18 solo chat (las de < 200),
  cerradas solo chat, 0 con los dos; con `oec_equipo_ventas = 0`, todas solo WhatsApp.
- **Ojo**: la página "Formación" de la base local (`wp_2_posts` ID 8) tiene una plantilla VIEJA (antes
  de 1.4.7): desde entonces las versiones se probaron vía `upgrade_template()`. Sirve como prueba real
  del camino "plantilla ya pegada"; no pisarla sin pensarlo.

## v1.4.23 — una formación que no existe responde 404 (2026-10-12)

Search Console (informe de páginas del 12/10): miles de URLs de ficha "duplicadas sin canónica" / soft 404.
Causa: `/formacion/{slug}-t-XXXXXXXXXXXXXX` con un ID que la API no conoce renderizaba la ficha VACÍA con
200 (sin título ni canonical, "Gratis", "0 días para inscribirte"), y Cloudflare la cacheaba. Lo mismo
`/formacion` a secas.
- `oec_get_page_bundle()` devuelve `not_found => true` cuando el pedido de la formación trae **404
  explícito** de la API (`{"error":{"code":404,"message":"Training ID not found"}}`) y no hay copia
  guardada. Se recuerda un día (`oec_nf_<md5(id en minúsculas)>`, transient) para no volver a consultar.
- `oec_training_not_found_404()` (`template_redirect`, prioridad 0): con `not_found` → `set_404()` +
  `status_header(404)` + `Cache-Control: public, max-age=60` (carga la plantilla 404 del tema; el shortcode
  y los metadatos de la ficha no corren). `/formacion` sin ID → 301 a la página `formaciones` si existe
  (salvo para quien puede editar páginas); si no, 404.
- **No es lo mismo que una caída**: timeout/5xx siguen el camino de v1.3.3 (`mark_down` + `stale`). Un ID
  con otra capitalización (`t-k5a…`) NO es 404: la API lo resuelve y la ficha sale con su canonical.
- Probado en local: ID inexistente 404 (dos veces, la segunda sin llamar a la API), `/formacion` 301,
  ficha real y variante en minúsculas 200 con sus 3 JSON-LD.

## v1.5.8 — WhatsApp de OEC solo en horario de ventas, en las comunidades (2026-11-05)

**Reemplazado en la 1.5.16 (siempre chat con IA en las comunidades); queda como historia.**
Regla de Mario: en una comunidad, con inscripción abierta y USD 300 o más, WhatsApp de OEC solo de lunes a
viernes de 8:00 a 16:59 de Argentina, sin feriados nacionales (puentes incluidos) ni días extra; fuera de
eso, chat con IA. El resto de la tabla de v1.4.31 no cambia (cerrada o < 300 → chat; socio/incrustada →
igual que antes; sin chat con IA en el sitio → siempre WhatsApp).
- **Decide el navegador, no PHP** (la ficha va cacheada hasta 24 h en Cloudflare): en esa rama
  `oec_contact_channels()` devuelve `chat = true` + `whatsapp` de OEC + `hours` (`oec_sales_hours()`, filtro
  `oec_sales_hours`), así la plantilla (nueva o ya pegada, sin tocarla) imprime los dos bloques y los dos
  flotantes. `render_content()` agrega `oec-c-hours` al wrapper y antepone
  `OEC_Shortcodes::sales_hours_script()`: script en línea que calcula la hora con `Intl` en
  `America/Argentina/Buenos_Aires` y pone `body.oec-c-chat-now` fuera de horario; revisa cada minuto y al
  volver a la pestaña. CSS en `oec-formacion.css` (`body:has(.oec-c-hours)…`). Sin JS o si `Intl` falla:
  WhatsApp. Expone `window.OEC_SALES_HOURS` y `window.oecSalesHoursOpen()` (para probar).
- **Feriados**: `oec_ar_holidays_refresh()` pide `api.argentinadatos.com/v1/feriados/{año}` (año actual y
  siguiente, timeout 2 s) SOLO desde WP-Cron: evento mensual `oec_refresh_ar_holidays` (intervalo propio
  `oec_monthly`, 30 días; se agenda en `init` solo en comunidades y se borra al desactivar el plugin). Ninguna
  visita espera a la API. `oec_ar_holidays()` solo lee la opción `oec_ar_holidays` (la última lista buena);
  si falta el año actual (sitio nuevo, cambio de año) agenda un pedido inmediato en segundo plano
  (`oec_refresh_ar_holidays_once`, como mucho cada 6 h por el transient `oec_ar_holidays_try`). "Actualizar
  caché" y guardar la configuración también agendan ese pedido. Sin ninguna lista, ningún día es feriado
  (peor caso: WhatsApp un feriado). Las fechas viajan en la página, así que la caché no las rompe.
- **Días extra**: wp-admin → OEC → Configuración, "Días sin WhatsApp" (solo visible en comunidades; opción
  POR SITIO `oec_sales_closed_extra`): `24/12` (todos los años), `15/01/2027` o `2027-01-15`, uno por línea
  (`oec_parse_closed_days()`). Hay que cargarlo en cada comunidad.
- Probado en local: 12 fichas (≥ 300 → los dos canales + script; 160 → solo chat; incrustada → solo
  WhatsApp, sin script); en el navegador, 7:59 no / 8:00 sí / 16:59 sí / 17:00 no / sábado, 9/11 y puente
  7/12 no; con el día de hoy en `closed`, se ven chat y su flotante y se ocultan los de WhatsApp. Sin
  errores de consola.

## v1.5.9 — hasta cuándo hay acceso al campus (2026-11-05)

Regla de Mario: SYNC / MIXED → acceso hasta un año después del fin del último módulo (fecha exacta; un
29/02 pasa al 28/02); ASYNC / ASYNC-F → un año desde la inscripción de cada alumno. Con LMS externo
(`mkp_only`) no se muestra nada (es el campus del socio).
- **Una sola fuente**: `OEC_Shortcodes::access_info($data)` → `extra.access` (`until`, `html`, `text`,
  `short`). Si `data.methodology` (texto de la coordinación, el recuadro azul) trae texto, se suma "salvo que
  la coordinación indique otra fecha más arriba" ("…otra fecha" a secas en el FAQPage); si viene vacío, no.
  Fin del último módulo = el `end` más tardío de `modules.data` y `data.end` (en la API coinciden; vienen
  como `T03:00:00+00:00`, medianoche de Argentina → día del sitio).
- Se muestra en tres lugares: `<p class="oec-access-note">` al pie de "¿Cómo son los horarios y la
  metodología?", la respuesta de esa pregunta en el FAQPage (`faq_answer`) y el bullet "Acceso extendido"
  (`access_text` = `extra.access.short`; antes decía "UN AÑO MÁS" desde `data.end`, y en asincrónicas
  "luego de que finalice", que contradecía la regla).
- Plantillas ya pegadas: `upgrade_template()` (si no traen `extra.access.`) inserta `ACCESS_NOTE` después del
  párrafo "Todo el material está grabado…", y reescribe `faq_answer` y el `access_text`.
- Probado en local con la plantilla vieja de la base y con la nueva (puesta un rato en `wp_2_posts` ID 8 y
  restaurada byte a byte): SYNC con y sin metodología, ASYNC y mkp_only (sin nota ni bullet); 1366 y 375 px.

## v1.5.10 — brochure de la formación para el chat con IA (2026-11-13)

Reemplaza el brochure viejo de AWS (`brochure.onlineeducation.center/{slug}`: página Divi de onlineeducation.center
impresa una sola vez como una única hoja de 768 × 5904 pt, con `checkoutv2` y trato de "usted"). Propuesta y
decisiones de Mario en `~/Claude/Projects/Lead Journey/docs/brochure-propuesta.md`.
- **Etapa 1 (esto)**: `{ficha}/brochure/[?pais=XX]`, servido por el plugin. **Etapa 2 (pendiente, en el Worker
  journey.oe.center)**: la imprime en PDF con Browser Rendering (`/brochure/{dominio}/{pais}/{slug}.pdf`, en R2,
  se vuelve a imprimir solo si cambia el hash del HTML). El email del chat cambia recién con la etapa 2.
- **Exclusivo del chat**: no se enlaza desde la ficha ni desde ningún lado. `X-Robots-Tag: noindex, nofollow`,
  `Link: rel=canonical` a la ficha y `X-OEC-Brochure: 1` (para que el Worker sepa que es un brochure).
- Regla `^formacion/.*(t-…)/brochure/?$` → `oec_brochure={id}` (`OEC_REWRITE_VERSION` 3). **No usa la página
  "Formación"**: `OEC_Brochure::maybe_render()` (`template_redirect`, prioridad 0) arma un HTML autónomo y hace
  `exit` — sin `wp_head`, tema, GTM ni scripts. Funciona en un sitio sin esa página (probado en la raíz de
  oec-test, Twenty Twenty-Five). Formación inexistente → 404; API caída sin copia → 503.
- Datos: `oec_get_page_bundle()` (misma caché que la ficha). Plantilla Twig **dentro del plugin**
  (`templates/brochure.twig`, con su propio `Twig\Environment` y `autoescape` html — no la de la ficha, que no
  escapa) + `css/oec-brochure.css` inline. HTML de la API pasa por `OEC_Brochure::rich()` (wp_kses de texto).
- **Determinista**: sin precios, cuentas regresivas, nonces ni "faltan X días" — dos pedidos dan el mismo HTML
  (verificado con md5). Lo único que depende de la fecha es si la inscripción está abierta.
- Marca: con el tema OEC, `oec_nl_colors()`/`OEC_NL_LOGO`/`OEC_NL_BRAND` (lo mismo que `/wp-json/oec/v1/brand`,
  encabezado oscuro). Sin el tema (socio): logo del sitio (`custom_logo`/`site_logo`), o el de la organización si
  `organization.domain` es este sitio, o el nombre; color `oec_brand_color`; encabezado claro. Filtro
  `oec_brochure_brand`.
- Inscripción como la ficha (`register_url` en la comunidad dueña, `register` en otro sitio) + `utm_source=brochure
  &utm_medium=pdf`. Cerrada → "Inscripción cerrada" y enlace a la ficha; `force_contact` → "¿Te interesa?" sin
  medios de pago.
- Medios de pago (`OEC_Brochure::payments()`, API `payment-methods-locale`, logos por imgrsize como `checkPayOpts()`
  de la ficha; caché 24 h `oec_cache_…`):
  - Con `?pais=XX`: los de ese país, con nombre y logo. El nombre del país sale de `Locale::getDisplayRegion` (intl).
  - Sin país (pedido de Mario, 13/11): grilla de logos con todos los de `ALL_COUNTRIES` (AR CO CL MX EC BO PE US ES UY
    SA), pedidos en paralelo, **uno por logo** y con un nombre corto debajo ("Tarjetas de crédito y débito",
    "Transferencia bancaria", lo que va entre paréntesis: "PSE", "PagoTic"). Se calcula por formación, no una lista
    global, porque dependen de quién cobra (G-SE, OEC, un socio). Si falla algún país, se usa la última lista completa.
  - Sin datos (API caída y sin copia): texto genérico.
- Contacto: WhatsApp solo si el canal no depende del horario de ventas (`contact.hours`); email del socio si
  `form = partner`; si no, "responde el email… o pregúntale al asistente" (el asistente, solo con `oec_chat_ia_available`).
- A4 con `@page` (pie con título · dominio y "N de M"; Chrome ≥ 131). Muestras en
  `~/Claude/Projects/Lead Journey/docs/brochure-muestras/`. Fuente Inter de Google Fonts (`display=block`).
- Contenido (13/11, a pedido de Mario: todo lo que haya). Mismas preguntas que "Más información" de la ficha, cada
  una solo si trae texto real: ¿En qué consiste? (si `introduction` ≠ `short_description`), ¿A quién está dirigida?,
  ¿Qué vas a aprender?, ¿Qué vas a poder hacer al terminar?, Contenidos, Docentes (bio hasta ~1600 letras),
  ¿Cómo son los horarios y la metodología? (`methodology` + "no pierdes nada" + `access_info()`), ¿Cómo se evalúa?
  (`exams_description`), certificados, avales con logo, requisitos, ¿Quién organiza? (`organization.short_description`)
  y "Lo que dicen los alumnos" (hasta 3 opiniones de 4-5 estrellas con 60+ letras; promedio solo con 5+ opiniones y
  4+ de promedio, también en la portada). Bajada del título: `headline` o `description_oa` corta, como el hero.
- **Logos de organizaciones**: son claros (van sobre su `color_header`). En "¿Quién organiza?" se pintan sobre ese
  color; si el encabezado de un socio usa el logo de la organización, pasa a oscuro con ese color.
- Probado en local: AR/MX/ES/sin país/ZZ/basura, comunidad (/es) y socio (raíz), asincrónica, y por `render()`:
  cerrada, force_contact, mkp_only, sin módulos.

## v1.5.11 — video de "Presentación": Bunny y otras plataformas (2026-11-13)

OEC pasó de Vimeo a Bunny Stream y los `video_url` de Bunny no se mostraban: `video_embed_iframe()` solo
aceptaba Vimeo y YouTube (lista cerrada a propósito: no se embebe cualquier página que llegue por la API).
Ahora `OEC_Shortcodes::video_source($url)` reconoce, y `video_facade()` arma la miniatura con play:
- **Bunny Stream**: `iframe.mediadelivery.net` / `player.mediadelivery.net`, `/embed/` o `/play/{librería}/{video}`
  → iframe `/embed/` (conserva `token`/`expires`), autoplay con `autoplay=true` (no `=1`). Miniatura: la
  página del reproductor trae la URL de `vz-….b-cdn.net/{video}/thumbnail_….jpg` (no se deduce del ID de
  librería), cacheada 7 días (`oec_vthumb_b_…`), con Referer del sitio y de la comunidad como Vimeo.
  Un `.mp4` de `vz-….b-cdn.net` → `<video>` con `thumbnail.jpg` al lado. Un `.m3u8` NO (Chrome no lo reproduce).
- YouTube (suma `/live/`), Instagram (`/p/`, `/reel/`, `/tv/` → `/embed/`, sin miniatura), TikTok
  (`/player/v1/`, miniatura por su oEmbed público), Facebook (`plugins/video.php`, sin miniatura) y un
  archivo directo `.mp4/.webm/.mov/.m4v` (`data-oec-video-kind="file"` → el click crea un `<video>`).
- Un `<iframe>` pegado al principio de `short_description` también se reconoce con cualquiera de estas
  plataformas (antes solo Vimeo). Cualquier otra URL sigue sin mostrarse.
- La caja es vertical (9:16, 220/240 px): un video horizontal queda con franjas, y el embed de Instagram
  trae su encabezado y pie, así que el video se ve más chico.
- Probado: 18 URLs (incluidas inválidas y con comillas), el filtro de Twig, y en el navegador con el video
  de demo real de Bunny (miniatura + reproducción). NO se probó en una ficha real: la API de OEC no respondía.

## v1.5.12 — el sitio se registra solo en journey.oe.center (2026-11-13)

Para que el Worker sepa qué sitios puede imprimir como brochure en PDF sin cargarlos a mano en
`brochure_sites` (pedido de Mario). `includes/class-oec-site-registry.php` (`OEC_Site_Registry`):
- WP-Cron `oec_journey_register` diario, y uno inmediato (`oec_journey_register_once`, en segundo plano) cuando
  cambia `home_url()` o la versión del plugin. Al desactivar el plugin, aviso de baja (`active: false`, sin esperar).
- `POST {OEC_JOURNEY_URL}/v1/sites` (filtro `oec_journey_url`, el mismo que usa el tema para el chat), cabecera
  `X-OEC-Token: <oec_token>` y cuerpo `{ site, domain, prefix, locale, active, plugin_version, features: ["brochure"] }`.
  `prefix` es la ruta de `home_url()` (`/es` en las comunidades, `""` en joselareta.site); `locale` porque en un
  multisitio por carpetas (`/es`, `/en`) varios sitios comparten dominio.
- Sin token, no avisa. En local (`OEC_ENV = local`) tampoco, salvo que el filtro apunte a otra URL (así se probó, con
  un receptor en 127.0.0.1). Resultado del último aviso en la opción `oec_journey_site` (`at`, `code`, `sent`).
- Del lado del Worker: `POST /v1/sites` en `worker/src/sites.js` (prueba el token contra oas-api, guarda solo su hash) y
  migración 0007 (`brochure_sites` por dominio + prefijo). Un sitio registrado vale para el PDF si está activo, tiene
  plugin ≥ 1.5.10 y avisó en los últimos 7 días. Se publican juntos (Worker + plugin 1.5.12).

## v1.5.14 — créditos: vuelve el recuadro de la 1.5.12 (2026-11-13)

Mario pidió volver atrás la 1.5.13: la API de créditos (`contable/api/points/{email}`) deja leer el saldo de
cualquier email sin clave y por ahora no la van a cerrar, así que pedir un código en la ficha solo sumaba un paso
sin proteger nada. `class-oec-ajax.php`, `class-oec-shortcodes.php` y `js/oec-formacion.js` (+ `.min.js`) quedaron
idénticos a la 1.5.12 (`git checkout a74d842 -- …`): `oec_check_credits` devuelve el saldo del email escrito,
`oec_request_redeem` toma el email del navegador y no se imprime `OEC_JOURNEY_URL`. El registro de sitios de la
1.5.12 sigue igual.
- **El código de la verificación está guardado en la rama `creditos-verificacion-codigo`** (commit f1ca00a, la
  1.5.13). Para volver a usarlo el día que la API pida clave para leer: traer esos 4 archivos de esa rama (o
  `git revert` del commit de la 1.5.14 en esos archivos). Las rutas `/v1/verify/*` y `/v1/me` del Worker siguen
  publicadas (las usa el chat del tema).
- La sección de abajo (1.5.13) describe esa versión, que ya no está activa.

## v1.5.13 (revertida en 1.5.14) — créditos: el saldo se ve solo con el email verificado por código (2026-11-13)

Antes, el recuadro "Canjea créditos por descuentos" mostraba el saldo de CUALQUIER email que se escribiera
(`oec_check_credits` → API de créditos, sin probar que el email fuera de quien preguntaba), y el canje respondía
"No tienes créditos suficientes" para cualquier email (también dejaba tantear saldos). Pedido de Mario, contrato de
la sesión del Lead Journey (Worker `src/identity.js`):
- `js/oec-formacion.js`: "¿Cuántos créditos tengo?" → email → `POST {OEC_JOURNEY_URL}/v1/verify/start`
  `{ email, site: location.hostname }` (manda un código de 6 números) → campo del código → `/v1/verify/confirm`
  `{ email, code }` → token guardado en `localStorage['oec_identity'] = { email, token, expires }` (segundos; la
  MISMA clave que usa el tema, así verificarse en el chat o en la ficha vale para todo el sitio) → `/v1/me { token }`
  → `{ email, balance }`. Con token vigente al cargar, va directo a `/v1/me`; 401 → se olvida el token. Mensajes para
  `invalid_email`, `too_many`, `wrong_code` (con `attempts_left`), `expired`, `too_many_attempts`, y saldo `null`
  ("No pudimos consultar tu saldo…": pasa hasta que el Worker tenga `CREDITS_API_KEY`).
- **El campo del código y sus enlaces ("Pedir otro código", "Usar otro email") los crea el JS**: no hay que volver a
  pegar la plantilla en ningún sitio. `window.OEC_JOURNEY_URL` lo imprime `class-oec-shortcodes.php` (filtro
  `oec_journey_url`). `userEmail` (localStorage) NO se borra: lo usan el chat y el newsletter del tema; solo deja de
  alcanzar para ver el saldo.
- `class-oec-ajax.php`: `oec_check_credits` ya no consulta nada (responde "Recarga la página…", para páginas viejas en
  caché). `oec_request_redeem` toma el email del token (`verified_email()` → `POST /v1/me` del lado del servidor), no
  del navegador.
- No se llama a `/v1/credits/welcome`: los 50 de bienvenida los da el bloque de créditos del tema, no la ficha.
- Saldo `null` ya casi no pasa: desde el Worker 5a983dfd, `/v1/me` lee el saldo sin `CREDITS_API_KEY`.
- **Agujero de fondo, fuera del plugin**: la API de créditos (`api.onlineeducation.center/contable/api/points/{email}`
  y `/details`) responde el saldo de CUALQUIER email sin clave (verificado el 13/11: 200 `{"balance":0}`). La
  verificación de la ficha cierra la pantalla, pero quien llame a la API directo sigue viendo saldos. El arreglo de
  raíz es que la API pida clave para leer (y que el Worker la use).
- Probado en local: pantalla en el navegador con respuestas simuladas (paso 1, código corto, código incorrecto,
  éxito, guardado del token, saldo, "Cambiar email"); contrato real contra el Worker local (`wrangler dev`, dry_run):
  código → token → `/v1/me` (saldo null), token inválido 401; canje con token válido/falso/vacío.

## v1.5.15 — "Avísame cuando abra" también va a Lead Journey (2026-11-19)

El formulario de la sección Contacto (`oec_more_info_ajax()`, el mismo en fichas abiertas y cerradas)
iba solo a la CRM. Ahora, si la formación está CERRADA (misma regla que la ficha: `enrollment_end` contra
`current_time('Y-m-d')`, con los datos de la API, no del navegador), la ruta es la CRM y la CRM respondió
bien, además hace `POST {OEC_JOURNEY_URL}/v1/notify` (`OEC_Ajax::notify_journey()`) con
`{ email, training_uid, source: "ficha", country }` y `Authorization: Bearer <token>`. Journey guarda el
pedido y le escribe a la persona cuando la formación vuelve a abrir.
- **Token**: constante `OEC_JOURNEY_TOKEN` (wp-config) → opción del plugin `oec_journey_token` (OEC →
  Configuración, campo "Token de Lead Journey", tipo password, vacío = no cambia, casilla "Borrar") → la del
  tema (`oec_get_options()['oec_journey_token']`, Tema OEC → Chat IA). Es el mismo token del brochure del
  chat. Nunca va al navegador. Sin token no se avisa (el formulario sigue igual).
- `country`: el que manda el formulario (`data-country`, lo completa la detección de región); se omite si no
  es un código de 2 letras o es `XX`.
- Timeout 3 s. Cualquier fallo (401, 400, caída) solo va al `error_log` ("OEC journey: notify …"); la
  respuesta al visitante es la de la CRM.
- Ruta `partner` (formulario al email del socio): no se avisa a journey (los datos no son de OEC).
- De paso, `enviar_a_api_oec()` pasó de `curl_*` a `wp_remote_post()` (mismo pedido) y devuelve true/false;
  el JSON de respuesta lo arma `oec_more_info_ajax()`. Así se puede simular con `pre_http_request`.
- **Probado en local** (CLI, CRM simulada con `pre_http_request` sobre `/api-oas/v1/more-info` — ojo: el
  detalle de la formación sale del mismo host `oas-api`, no simular todo el host): cerrada + token inválido →
  journey 401 y formulario OK; journey inalcanzable → timeout a los 3 s y formulario OK; `XX` → sin
  `country`; abierta → no avisa; sin token → no avisa. oec-test.local no tiene token: el caso `ok` con el
  token real queda por probar cuando Mario lo cargue.

## v1.5.16 — comunidades: siempre el chat con IA (2026-11-19)

Decisión de Mario: en una comunidad atiende siempre el chat con IA (bloque de Contacto + ícono flotante), sin
importar precio, inscripción ni horario. El chat deriva a WhatsApp por Lead Journey (`/wa/chat?cid=…&f=…`, tema
≥ 1.0.228), así la IA sigue en WhatsApp con la conversación de la web. Si el sitio no ofrece el chat
(`oec_chat_ia_available` en false), WhatsApp de OEC como antes. Socios e incrustada: sin cambios (decisión de
Mario: "solo comunidades"; ahí no hay chat del tema).
- **Se sacó el horario de ventas de la 1.5.8**: `oec_sales_hours()`, feriados de ArgentinaDatos y su cron mensual,
  "Días sin WhatsApp" en wp-admin y `sales_hours_script()`. Un `init` borra el cron y las opciones
  (`oec_ar_holidays`, `oec_sales_closed_extra`) en los sitios que los tenían. Las reglas CSS de `.oec-c-hours`
  quedan solo para fichas en caché con HTML de 1.5.8–1.5.15; se pueden borrar más adelante.
- Probado en local: fichas de comunidad de 81 a 750 → solo chat; incrustada → WhatsApp de OEC; sin chat en el
  sitio → WhatsApp de OEC; cron y opciones borrados.

## v1.5.17 — ícono flotante del chat: globo de charla y más grande (2026-11-20)

Pedido de Mario, en el plugin y en el tema a la vez: `#oec-float-chat` pasa de `bi-stars` a
`bi-chat-dots-fill` y de 56 a 64 px (30 px de ícono); en celular, de 48 a 56 px (26 px). El de WhatsApp
(`.oec-float-wa`) no cambia. Plantillas ya pegadas: `upgrade_template()` cambia el ícono dentro del flotante.
El tema 1.0.230 hace lo mismo con `.oec-chat-bubble` (home, landings y listado). Probado en local en la ficha
(plantilla vieja de la base): 64 px en 1366, 56 px en 700, sin tapar la barra de inscripción. El tema no se pudo
ver en local: oec-test usa una copia vieja (1.0.225).

## v1.5.18 — el chat con IA usa el globo de charla en todos lados (2026-11-20)

Pedido de Mario ("cambiar el ícono de estrellas en todos lados"): en la ficha, el título "Con nuestro asistente con
IA" y el botón "Chatear ahora" pasan de `bi-stars` a `bi-chat-dots-fill` (el flotante ya lo tenía desde 1.5.17).
Plantillas ya pegadas: `upgrade_template()` reemplaza todo `<i class="bi bi-stars"></i>` (en la ficha las
estrellas solo marcaban el chat). Tema 1.0.231: header (campo del asistente y botón de celular), botones de
campaña, "Pregúntanos" y el botón "¿Qué quieres aprender?" de la home (que además ahora arranca con el saludo de la
página, `cfg.launch`: en la home "Hola, ¿qué es lo mejor que tiene hoy {sitio}?", igual que el globo flotante).
La estrella de "Novedades / Recién llegadas" del tema quedó: no es del chat. `chat-dots-fill` ya estaba en el
recorte de íconos del tema (`build-subset.py`).

## Pendientes abiertos (a retomar)

1. ~~`page-formacion.txt` y `page-formaciones.txt` atrasadas~~ — **resuelto
   2026-09-17**: se sincronizaron byte a byte con sus respectivas
   `-testing.html`, a pedido explícito de Mario, para que sirvan de guía
   al instalar el plugin. Ver "Archivos clave" arriba para el nuevo
   criterio (repetir la copia después de cada cambio real, no esperar a
   que Mario lo porte a mano).
2. `OEC_CREDITS_ALLOWED_DOMAINS` y `OEC_CREDITS_API_KEY_DEFAULT` en
   `oec-main.php` siguen con placeholders — Mario tiene que completarlos
   con los valores reales (ver "Sistema de créditos" arriba).
3. `[oec-list]` rehecho como vidriera simple (2026-09-26) — ver su sección.
   El costo de `inc-reviews=1` sigue anotado ahí como decisión A CRITERIO
   DE MARIO. En el tema quedaron reglas CSS de "armonización" para clases
   del listado viejo (`.filtro-enlace`, `.filtros-header`,
   `.btn-filtros-movil`, `.resultados-info`… en `oec-wp-theme/style.css`)
   que ya no matchean nada — limpieza opcional del lado del tema.
4. ~~Webhook de refresco de caché~~ — eliminado 2026-09-28, queda solo el
   botón "Actualizar caché" en wp-admin (ver "Cacheo en Cloudflare").
5. Colisión de CSS con `oec-wp-theme` diagnosticada y arreglada en la raíz
   (scopeo de `.post-content` a `.post-content.entry-content` en el tema +
   fuente explícita en `#oec-hero`/`#oec-mobile-bar` en el plugin), y
   además se hizo un blindaje COMPLETO del plugin (CSS con `!important`
   selectivo, IDs con prefijo `oec-`, funciones/clases PHP con guards
   `function_exists`/`class_exists`, JS sin fugas a `window` sin
   prefijo) — ver sección "Blindaje del plugin contra CUALQUIER tema/
   plugin host" más arriba. **Resuelto también** (2026-09-12) el
   duplicado de `<h1>`/breadcrumb del lado del TEMA: `page.php` de
   `oec-wp-theme` ahora detecta con
   `function_exists('oec_post_uses_shortcodes') && oec_post_uses_shortcodes($post->post_content)`
   si la página es una "página aplicación" (trae uno de nuestros
   shortcodes) y, si es así, se saltea por completo el `.page-hero`
   genérico (h1 + breadcrumb) Y el `<section><div class="container">`
   que envolvía el `<article>` — el shortcode ya trae su propio hero full-
   bleed, así que además de evitar el doble-h1 se evita que quede metido
   adentro de un contenedor centrado con padding pensado para prosa
   simple. Con `function_exists()` de por medio, el tema no rompe si
   algún día se usa sin este plugin activo (la condición da `false` y se
   muestra el hero genérico de siempre, comportamiento previo intacto).
6. Sección de Contacto rediseñada en 3 canales (Email / chat anónimo
   Botmaker / WhatsApp) — ver "Sección de Contacto" arriba, probada de
   punta a punta (incluido el flujo real de abrir el chat y mandar el
   mensaje, contra el CDN real de Botmaker). **Actualizado
   2026-09-17**: el ID de Botmaker ya no es una opción de wp-admin —
   está hardcodeado (`OEC_BOTMAKER_PROJECT_ID`, `oec-main.php`) y el
   chat anónimo/WhatsApp ahora aparecen según reglas de negocio (equipo
   de ventas de OEC + monto de la formación) — ver "Sección de Contacto
   — chat anónimo hardcodeado + reglas por precio" para el detalle
   completo y la tabla de verdad.
7. ~~Estadísticas desde Zoho: subir el endpoint, sacar `list-deals.php`, rotar las claves~~ — resuelto
   2026-10-30.
8. ~~Verificación de la app de Google~~ — **APROBADA el 2026-11-03** (`gmail.send`). Cambiar la pantalla de
   consentimiento o sumar permisos obliga a verificar de nuevo. Falta limpiar BioKinetics: borrar el
   usuario `google-review` y el mu-plugin. Historia: textos y guion en
   `server/google/VERIFICACION.md`. **Enviada el 2026-10-30**: marca verificada (sin logo: con logo Google
   la objetó), app "En producción", acceso a los datos (`gmail.send`) en revisión. En el cuestionario se
   respondió "No" a "¿complemento de SMTP de Gmail para admins de WordPress?" (no reemplaza `wp_mail`, usa
   la API, un solo cliente para todos los socios). Mientras tanto: aviso de "app no verificada" y tope de
   100 usuarios, sin vencimiento a los 7 días. Google responde al email del desarrollador.
   **2026-11-02**: Google pidió protección de datos en la política, video más completo (consentimiento
   desplegado, emails en "Enviados", permisos idénticos a los declarados: faltaban `openid` y
   `userinfo.email` en Acceso a los datos) y un sitio de prueba. Todo en la "Segunda ronda" de
   `VERIFICACION.md`; el sitio de prueba usa `server/google/oec-review-demo.php` (mu-plugin con contactos
   ficticios que llegan a casillas de OEC — nunca en un sitio real).

## v1.4.22 — chat directo: mensaje inicial y burbuja (2026-10-08)

- **Mensaje inicial perdido**: las funciones `bm*` aparecen antes de que Botmaker se conecte con su
  servidor, y `bmSendMessage` descarta el mensaje sin avisar si todavía no tiene usuario (en su
  código: `"No user or business defined yet"`). Medido en vivo: ~500 ms entre una cosa y la otra, así
  que el delay fijo de 500 ms fallaba seguido en redes lentas. Ahora `whenConnected()` espera a que
  `bmInfo().platformContactId` exista (se setea junto con el usuario). El `data-msg` se manda una
  sola vez por visita (reabrir no lo repite).
- **Burbuja + cruz superpuestas**: con `body.oec-bm-chat-open` se esconde `.oec-float-botmaker`
  (la cruz "Cerrar chat" de Botmaker queda en el mismo lugar); vuelve al cerrar. Si Botmaker queda
  minimizado por otra vía (`bmInfo().isMinimized`), también se marca como cerrado.
- Mismo cambio en el tema (v1.0.119, `assets/js/botmaker.js`) para home y landings.

## v1.4.24 — chat con IA en lugar de Botmaker (2026-10-12)

Decisión de Mario: el webchat de Botmaker se da de baja en todos lados (JS, CSS, constante, plantilla).
**Las secciones de arriba que hablan de Botmaker / "chat directo" / "chat anónimo" quedan como historia.**
- **Regla de contacto** (Twig, "CANAL DE CONTACTO"): formulario siempre; además WhatsApp O chat con IA,
  nunca los dos. Venta del socio (`extra.equipo_oec` en 0) → WhatsApp del socio. Venta de OEC → chat con
  IA si el sitio lo tiene (`extra.chat_ia`) y (precio < 200 o inscripción cerrada); si no, WhatsApp de OEC.
- **`extra.chat_ia`** = `apply_filters('oec_chat_ia_available', false)` y no es ficha incrustada. El filtro
  lo responde el tema `oec-wp-theme` (≥ 1.0.143) cuando tiene el chat con IA configurado. En un sitio de
  socio (otro tema) da false → WhatsApp: el plugin no trae ningún chat propio.
- **Quién abre el chat**: el tema. El plugin solo pone elementos con la clase `.oec-chat-ia-trigger`
  (`data-msg="Hola"` es el saludo inicial): el bloque "Con nuestro asistente con IA" de la sección Contacto
  y el ícono flotante `#oec-float-chat` (`.oec-float-chat`, con el globito "¿Alguna pregunta?"). El tema
  escucha el clic (`assets/js/ai-chat.js`) y marca `body.oec-chat-open` mientras está abierto.
- **Plantillas ya pegadas**: `upgrade_template()` les reescribe la expresión de `showChatDirecto` /
  `showChatAnonimo` (el nombre viejo de la variable se conserva), reemplaza el bloque de chat y el
  flotante por los nuevos (`CHAT_IA_BLOCK`, `CHAT_IA_FLOAT`) y saca `window.OEC_BOTMAKER_SRC`. No hace
  falta volver a pegarla. La plantilla nueva usa `showChatIA` / `showFloatChatIA`.
- Se fueron: `OEC_BOTMAKER_PROJECT_ID`, `extra.botmaker_id`, `initBotmakerChat()`, las reglas CSS del
  iframe de Botmaker y `.oec-botmaker-trigger`. `.oec-float-botmaker` pasó a llamarse `.oec-float-chat`
  (también en el blindaje de CSS y en `tests/hostile-audit.js`).
- Probado en local con la plantilla vieja de la base (camino `upgrade_template()`) y con la nueva: fichas
  de 100 y 170 → solo chat con IA; de 400 y 600 → solo WhatsApp; con `oec_equipo_ventas = 0` o sin chat en
  el sitio (filtro en false) → todas WhatsApp; 0 restos de Botmaker en el HTML.
- **Ojo al tocar la plantilla por script**: el flotante lleva un `{% if %}…{% endif %}` DENTRO del atributo
  `class`; cortar "hasta el primer `{% endif %}`" deja medio elemento colgado (pasó armando esta versión:
  "Unknown endif tag").


## v1.4.25 — el día de cierre se compara en la hora del sitio (2026-10-13)

Revisión general de fechas (junto con el tema v1.0.151). Regla: "inscripción hasta el 13" = abierta
todo el 13 en la hora del sitio; cierra al llegar el 14. Lo mismo para cupones y pago anticipado.
- `process_twig` / `get_similar_open_trainings()`: comparaban con `date('Ymd')` (UTC) → desde las 21:00
  de Argentina del último día daban la formación por cerrada. Ahora `substr(fecha, 0, 10)` contra
  `current_time('Y-m-d')`.
- `get_valid_coupons()` (créditos): el cupón vencía a las 21:00 de Argentina de su último día. Mismo
  criterio de día del sitio.
- `oec-formacion.js`: el descuento por pago anticipado se ocultaba según el día del NAVEGADOR; ahora
  compara el instante (`early_payment.expiration` ya llega como fin del día en la hora del sitio).
- **Ojo, no es de horarios**: una ficha que sigue "cerrada" después de extender la inscripción en el
  campus es caché (24 h de `oec_cache_…` + Cloudflare). Se arregla con `/purge-cache.php?url=…` (tema)
  o esperando al sync del tema, que desde 1.0.151 borra las fichas cuyas fechas cambiaron.

## v1.4.26 — la caja de pago anticipado dice hasta cuándo vale (2026-10-14)

Pedido de Mario: debajo de "X% dto. por pago anticipado" va `.oec-disc-until` "Hasta el {día de mes}"
(`early_payment.expiration|format_date(false)`, el mismo formato que ya usa el anillo del hero: día del
sitio, sin año). Hace falta sobre todo con más de 15 días, cuando el countdown de la caja todavía no
aparece. Plantillas ya pegadas: `upgrade_template()` la agrega después del título (solo si no está).
Probado en local con la plantilla vieja de la base (Entrenamiento de la resistencia en el fútbol,
vence el 24/10), escritorio y 412 px.

## v1.4.28 — UTM e identificadores de clic al checkout, también sin el tema (2026-10-18)

`js/oec-campaign.js` es COPIA del `assets/js/campaign-links.js` del tema (mantenerlos iguales). Guarda la
campaña con que la persona llegó a cualquier página (utm_*, fbclid, gclid, gbraid, wbraid, msclkid,
ttclid, li_fat_id; la última reemplaza a la anterior, 30 días, fbclid 90, localStorage `oec_campaign`) y la
agrega a los enlaces a *.onlineeducation.center sin pisar los que ya traen (las UTM van en grupo). Los
enlaces internos no se tocan (rompe sesiones de GA4). Lo imprime en línea en `wp_footer` en todo el sitio
SOLO si el tema no define `OEC_CAMPAIGN_LINKS` (tema >= 1.0.177); si están los dos corre una vez
(`window.oecCampaign`). El formulario de consulta (`oec_more_info`) ahora manda `utm_*` de
`window.oecCampaign.get()` a la API (`more-info`), que antes iban vacías. Verificado en local con
twentytwentyfive (plugin solo): home con UTM → ficha → checkout con todo, y el POST del formulario.

## v1.4.29 — foto del docente en Contenidos siempre redonda (2026-10-19)

`.oec-subj-img` (foto de 18 px junto a cada clase en Contenidos) a veces quedaba ovalada (18×25). Vive
dentro de `.oec-subject`, y la capa del HTML de la API (`#oec-bleed-wrapper#oec-bleed-wrapper
:where(.oec-prose, .oec-subject, …) :where(img) { height: auto }`, doble ID) le ganaba por especificidad a
su `height: 18px`: con una foto no cuadrada el alto salía de la proporción del archivo. Ahora `width` y
`height` llevan `!important` (el JS no los toca). **Ojo**: cualquier `<img>` propio del plugin que se
agregue dentro de esas cuatro regiones necesita su tamaño con `!important`, por el mismo motivo.
Verificado en "Diplomado de Especialista en Readaptación Deportiva": 22 fotos, todas 18×18 (incluidas las
de 120×146), en 1366 y 412 px.

## v1.4.30 — la marquesina "En el campus virtual" vuelve a ancho completo (2026-10-20)

oec-wp-theme 1.0.179 (página `/especiales/live`, `inc/live.php` + `page-live.php`) usa clases con el
mismo nombre que la marquesina de sesiones en vivo de la ficha: `.oec-live-wrap { width: 88%; max-width:
1280px; margin: 0 auto }` (la dejaba angosta y centrada en la tarjeta, ~46 px de margen a cada lado) y
`.oec-live-dot` (9 px y su propia animación de sombra, sumada al pulso del plugin). El plugin fija ahora
con `!important` el ancho/márgenes de `.oec-live-wrap` y el tamaño/sombra/animación de `.oec-live-dot`
(el JS solo toca el `display` del wrap). El resto de las `.oec-live-*` del tema (`__hero`, `-block`,
`-grupo`…) no coinciden con las del plugin. Verificado en "Fuerza de la A a la Z": wrap 772 de 774 px de
la tarjeta, punto 8 px con `oec-live-pulse`.

## v1.4.31 — canales de contacto: comunidad por dominio, USD 300 y `b2c_package` (2026-10-20)

Regla de Mario (reemplaza la de v1.4.21/v1.4.24). **Una sola fuente**: `oec_contact_channels($data,
$embed, $open)` en `oec-main.php` (filtro `oec_contact_channels` al final, para casos especiales y para
probar ramas que la API no trae). Devuelve `form` ('crm' | 'partner' | ''), `email` (destino del socio,
NUNCA va al HTML), `whatsapp` (dígitos o ''), `chat`, `csm`.
- **Comunidad** = dominio en `OEC_CREDITS_ALLOWED_DOMAINS` (ahora g-se.com, fisio.one, traumato.site,
  swimming.science, voley.org, is.fitness, oec-test.local; sin `www.`; se sacaron scalify.business y
  nuevo.g-se.com) y no incrustada. Atiende OEC siempre (se ignoran el switch y `b2c_package`): CRM +
  WhatsApp de OEC (`OEC_SALES_WHATSAPP`) si la inscripción está abierta y `prices.total` >= 300 (USD);
  si no, chat con IA — y si el tema no lo ofrece (`oec_chat_ia_available`), WhatsApp de OEC.
- **Socio o incrustada**: `b2c_package` true (o ausente) → switch de ventas (OEC: CRM + WhatsApp de OEC;
  socio: email + WhatsApp configurados en el plugin; sin email cargado, el formulario sigue yendo a la
  CRM). `b2c_package` false → `organization.data.email_b2c` / `phone_b2c`, los que haya; sin ninguno, no
  hay contacto.
- Teléfono válido (`oec_normalize_whatsapp()`): sin espacios, guiones, puntos, paréntesis ni "+", 10 a 15
  dígitos; si no, no hay botón de WhatsApp.
- **Cómo se aplica a cualquier plantilla (nueva o ya pegada)**: `extra.contact` para el número y el chat
  (`upgrade_template()` reescribe `wa_number`, `showChatIA`/`showChatDirecto`/`showChatAnonimo` y
  `showWhatsappBlock`), y clases en `#oec-bleed-wrapper` para ocultar: `oec-c-no-form` (bloque del
  formulario), `oec-c-no-csm` (foto/nombre del CSM: solo se ve si atiende OEC), `oec-c-none` (sección
  `#oec-contacto`, todo `[where="oec-contacto"]` — tab de la barra, botones "SOLICITAR INFORMACIÓN" — y el
  párrafo que lo contiene; con `body:has(…)` porque la barra y la barra mobile se mudan a `<body>`).
- **Formulario** (`oec_more_info_ajax()`): recalcula los canales con `OEC_Api::call('trainings/{uid}')`;
  del navegador solo toma `embed` (elige entre destinos válidos de esa formación). Partner → `wp_mail` al
  email; CRM → API; sin formulario → error.
- Se eliminó el script viejo de `full_bleed_wrap()` que reemplazaba en toda la página el WhatsApp de OEC
  por el del socio según el switch (en una comunidad le hubiera pisado el número).
- Datos reales (120 formaciones, 2026-10-20): `b2c_package` siempre true y `email_b2c`/`phone_b2c` vacíos;
  la rama false se probó forzándola con el filtro. Verificado: 17 casos de la regla con datos simulados;
  en local, plantilla vieja de la base y la nueva (comunidad ≥300 → WhatsApp, <300 y cerrada → chat,
  incrustada → WhatsApp de OEC); visibilidad en Chrome headless (socio sin CSM, solo WhatsApp sin
  formulario, sin contacto sin sección/tab/enlaces/párrafo); formulario: partner llega al Mailpit local,
  sin contacto devuelve error (la CRM real no se tocó).

## v1.4.32 — teléfono con caracteres invisibles (2026-10-20)

La primera formación real con `b2c_package = false` (Fisiología Aplicada al Ultra Trail, `t-T6ad233682dd07`,
Gonzalo Inzaurralde) trae `phone_b2c` = "59898805827" envuelto en U+202A/U+202C (marcas de dirección que
se cuelan al copiar desde WhatsApp o un documento): `oec_normalize_whatsapp()` lo rechazaba. Ahora también
saca `\p{Cf}` (caracteres invisibles de formato) y el espacio no separable (U+00A0). Verificado: esa ficha
incrustada → formulario al mail de Gonzalo (sin CSM) + WhatsApp 59898805827.

## v1.4.33 — textos y mensaje de WhatsApp cuando atiende el socio (2026-10-20)

Pedido de Mario probando la incrustada de Ultra Trail: el socio probablemente no tiene bot de WhatsApp y
el formulario le llega directo por email, no a nuestra CRM. `oec_contact_channels()` suma `wa_partner`
(el WhatsApp es del socio). En la plantilla (`org_contact_name` = nombre de la organización o "el
organizador"):
- WhatsApp del socio: mensaje inicial "Hola, quisiera la siguiente información sobre {data.title}:" (sin
  el enlace) y texto "Escríbele directamente a {org} por WhatsApp con tus dudas sobre esta formación.".
- Formulario al email del socio: "Deja tus datos y {org} te escribirá por email con más información sobre
  esta formación." / cerrada: "…te avisará por email apenas {título} vuelva a abrir inscripciones.".
- Cuando atiende OEC no cambia nada (nuestro bot recibe "Info sobre {canonical} por favor.").
Plantillas ya pegadas: `upgrade_template()` cambia esas 4 piezas si no tienen `org_contact_name`.
Verificado con la plantilla vieja de la base y la nueva: Ultra Trail incrustada con los textos de Gonzalo,
fichas de comunidad iguales que antes, sin errores de Twig.

## v1.4.34 — video con miniatura, JS minificado y auditoría PageSpeed (2026-10-23)

PageSpeed móvil de la ficha de VBT en g-se.com: 61 (FCP 4,6 s, LCP 8,0 s simulados); los datos reales
(CrUX) aprueban todo (LCP 1,4 s). Lo del plugin:
- **Video de "Presentación" con miniatura** (`video_facade()` en `class-oec-shortcodes.php`): en vez del
  `<iframe>` sale un `<button class="oec-video-facade">` con la miniatura y un play; el click
  (`oec-formacion.js`, delegado) lo reemplaza por el iframe con `autoplay=1`. Sin JS, `<noscript>` con el
  iframe de siempre. Motivo: el reproductor son ~520 KiB y 4 tareas largas, y Chrome baja los iframes
  `lazy` que están a menos de ~2.500 px de la pantalla → se descargaba al cargar en celular. Vale para
  `video_url` y para el iframe de Vimeo pegado en el texto (datos viejos), sin volver a pegar la plantilla.
- **Miniatura de Vimeo**: oEmbed (`vimeo.com/api/oembed.json`), transient `oec_vthumb_{id}` 7 días (también
  el "no hay"). Los videos de OEC están restringidos por dominio: el oEmbed solo da `thumbnail_url` con un
  `Referer` permitido → prueba con `home_url()` y después con `data.community` (`$video_community`, se
  setea en `render_content()`). La URL se pide a 480 px (`-d?mw=480&q=75`). En local el video NO se
  reproduce (dominio no permitido, "cannot be played here"), igual que antes: probar la reproducción en
  g-se.com. YouTube: `i.ytimg.com/vi/{id}/hqdefault.jpg`.
- **Caja del video en celular**: medía 240×220 (apilada en columna, el `flex: 0 0 220px` de escritorio
  pasaba a ser el alto y el video vertical quedaba recortado). Ahora `flex: none` → 240×427.
- **Preconnect**: `api.onlineeducation.center` y `api.g-se.com` con `crossorigin` (se piden con fetch;
  sin el atributo la conexión no se reusa) y sin el de `player.vimeo.com`. Plantillas ya pegadas: lo
  corrige `render_content()` sobre el HTML.
- **JS minificado**: `js/oec-formacion.min.js` y `js/oec-frontend.min.js` con **`python3 tools/build-js.py`**
  (terser 5.36.0 vía `npx`) — correrlo después de CADA cambio en esos dos archivos y commitear los .min.
  Mismo seguro que el CSS: se sirve el .min solo si no es más viejo que el original. 21,8 → 10,2 KB
  comprimido el de la ficha.
- **Countdown**: el "tic" ya no fuerza el diseño cada segundo (`void offsetWidth`); alterna las clases
  `oec-cd-pulse`/`oec-cd-pulse2` (misma animación con dos nombres).
- **Contraste**: textos chicos en `#9ca3af` → `#6b7280` (fechas de módulos, precio tachado, fecha de la
  barra mobile, countdown, fecha de opiniones, etc.).
- **Del tema, no del plugin**: `region.js` se carga bloqueante SOLO en la ficha (`functions.php`:
  `is_page('formacion') ? false : defer`), con el argumento de que tiene que correr antes que el plugin.
  No hace falta: `oec-frontend.js`/`oec-formacion.js` van con `defer`, y los `defer` corren en orden de
  documento, así que `region.js` con `defer` en el `<head>` igual corre antes. **Arreglado en oec-wp-theme
  1.0.201** (probado: país guardado a mano y detección automática, precios con el país correcto desde el
  primer pedido). `style.css` bloquea en todas las páginas (normal para la hoja principal).
  **Ojo**: si algún día los scripts de la ficha dejan de ir con `defer`, `region.js` tiene que volver a
  correr antes que ellos.
- Tema hostil (375 px): la miniatura sin diferencias; queda una de antes en `#oec-float-chat`
  (`min-height` 0 → 60px con el CSS hostil).

## v1.4.35 — un módulo con pago anticipado: sticky y barra de celular con el descuento (2026-10-23)

Reportado en "La Fuerza Invisible del Rendimiento" (`t-76ad61e1f0004d`, un módulo, 15% anticipado): la caja
fija y el hero mostraban ARS 42.500, pero la caja sticky y la barra de celular decían "Total ARS 50.000".
No era una regresión: desde v1.3 esas dos solo contemplaban el descuento con MÁS de un módulo; con uno,
siempre `.just-price`. El hero (v1.4) sí lo contemplaba.
- Con `earlyPayDiscount` y un módulo: sticky → "Sin descuento" (`.just-price`, tachado y gris) + "Total
  (X% off pagando ahora)" (`.total-price`); barra → "Total con X% off pagando ahora (`.total-price`)".
  Sin descuento anticipado, igual que antes. (El descuento por pago completo no aplica con un módulo.)
- Plantillas ya pegadas: `upgrade_template()` cambia las dos piezas (`STICKY_TOTAL_OLD/NEW`,
  `MB_TOTAL_OLD/NEW`) salvo que ya traigan `oec-sticky-early` / `oec-mb-early`.
- La reserva de dos renglones de la barra en celular (v1.4.9) queda solo para el texto de varios módulos
  (`:not(:has(.oec-mb-early))`): el de un módulo entra en una línea (a 320 px pasa a dos solo con montos
  de millones, p. ej. COP).

## v1.4.36 — anillo "EN VIVO" en formaciones asincrónicas (2026-10-24)

Reportado en "Análisis biomecánico…" (`t-T623dc4c8f1fa1`, `synchronicity: ASYNC`): el 2º anillo del hero
decía "100% online EN VIVO". El anillo (`showLiveRing`, todo lo que no sea `mkp_only`) calculaba el % en
vivo por fechas de inicio/fin sin mirar la sincronicidad (antes del inicio → 100% "EN VIVO"). Ahora, con
`ASYNC`/`ASYNC-F` (`ring2_async`): 100% "online A TU RITMO". SYNC y MIXED, igual que antes.
De paso, tuteo: "Estudie a su ritmo" → "Estudia a tu ritmo" en el texto de las asincrónicas.
Plantillas ya pegadas: `upgrade_template()` (si no traen `ring2_async`).

## v1.4.37 — asincrónicas: anillo de cuenta regresiva y repaso de SYNC/ASYNC (2026-10-24)

En "Biomecánica de la Carrera" (`t-T623dc4c8f1fa1`, ASYNC): el 1er anillo del hero decía "8 días para
comenzar". Las ASYNC igual traen `start` y fechas por módulo (en esta, inicio 1/11, inscripción hasta el
26/11), pero se empiezan cuando uno quiere. Ahora (`cd_fromStart`): en ASYNC/ASYNC-F cuenta hasta el
cierre de inscripción ("días para inscribirte"); el de pago anticipado sigue teniendo prioridad.
- Caja de precios de las asincrónicas: debajo de "COMIENZA CUANDO QUIERAS", "Inscripción hasta el …"
  (`.oec-cal-async-until`) — el anillo enlaza ahí y antes no había ninguna fecha.
- Tuteo en "Acceso extendido": "tendrá UN AÑO MÁS" → "tendrás".
- Plantillas ya pegadas: `upgrade_template()`. OJO: las viejas dicen "COMIENCE CUANDO QUIERA" y se pasa a
  "QUIERAS" MÁS ABAJO en la misma función → una regla que busque el texto nuevo tiene que aceptar los dos.
- Repaso hecho de todo lo que depende de la sincronicidad (ya estaba bien): fechas de módulos en
  Contenidos y en precios (solo `synchronic`), chip de calendario / "Añadir al calendario" / fecha de la
  caja sticky y de la barra de celular (`showCalendarChip = synchronic and openEnrollment`), sección
  "¿Me pierdo algo?" y su FAQ, `startDate`/`endDate` del JSON-LD (solo SYNC/MIXED), tarjetas de
  `[oec-list]` ("Comienza cuando quieras", sin countdown), marquesina de sesiones en vivo (vacía sin sesiones).

## v1.5.25 — el registro avisa si las consultas las contesta OEC (2026-11-26)

`OEC_Site_Registry::features()` suma `oec_sales` cuando "Equipo de ventas de OEC" (`oec_equipo_ventas`) está
activado. Con eso Lead Journey guarda el token del sitio cifrado y baja su catálogo para el chat con IA de los
socios (`docs/socios-chat.md` del proyecto Lead Journey; piloto: joselareta.site). Si el socio contesta él, no
se manda y el Worker no guarda el token.

## v1.5.26 — chat con IA de Lead Journey en los sitios de socios (2026-11-26)

Nuevo `includes/class-oec-journey-chat.php` (`OEC_Journey_Chat`). El registro diario manda el `subdomain`
(opción `oec_subdomain`) y guarda `oec_journey_chat` con lo que responde el Worker (`chat: true` cuando el
socio tiene "Equipo de ventas de OEC", está en el piloto y su catálogo ya está bajado). Con eso:
- carga `https://journey.oe.center/chat.js` (la interfaz del chat del Tema OEC, servida por el Worker) con
  `window.oecAiChat`: la ficha que se ve, su link de inscripción (el del botón) y el pase a WhatsApp de la
  Bandeja (`/wa/chat`), que reemplaza a Botmaker;
- en la ficha, `oec_contact_channels_base()` muestra el chat en lugar del WhatsApp.
No hace nada en las comunidades (tienen el tema), en fichas incrustadas ni si el socio contesta él. Al
desactivar el plugin se borra `oec_journey_chat`. Diseño: `docs/socios-chat.md` del proyecto Lead Journey.

## v1.5.27 — el formulario de la ficha del socio va directo a Lead Journey (2026-11-26)

Con el chat de Lead Journey activo (`OEC_Journey_Chat::active()`), la consulta del formulario de la ficha va solo a
`journey.oe.center/v1/consulta` con el token de oas-api del sitio en `X-OEC-Token`
(`OEC_Ajax::consulta_journey_partner()`). La responde la IA por email con el checkout, la ficha y la firma del socio,
y la persona queda atribuida al socio por 30 días. Si el Worker no responde (5 s), va a la CRM como antes. El campo
"Tu consulta" se muestra también en esos sitios (`consulta_ia`). Diseño: `docs/socios-chat.md` de Lead Journey (paso 6).

## v1.5.28 — ajustes más simples en los sitios de socios (2026-11-26)

En un socio (no comunidad), la pantalla de ajustes ya no muestra "Token de Lead Journey" ni "Consultas por email con
IA" (son de las comunidades, con el token de servicio de OEC); siguen visibles si el token ya estaba configurado. Con
"Equipo de ventas de OEC" en SÍ aparece "Chat con IA de OEC": activo, o que se activa solo (opción `oec_journey_chat`).

## v1.5.29 — email del socio para consultas académicas (2026-11-26)

En un socio (no comunidad), el campo de email (`oec_ventas_email`) queda visible también con "Equipo de ventas de
OEC" en SÍ, con el nombre "Email para consultas académicas": el equipo de OEC le escribe ahí desde la Bandeja de Lead
Journey cuando una persona pregunta algo que solo el socio puede responder, y su respuesta vuelve a la conversación.
No se muestra en la ficha (con OEC atendiendo, el email no sale al público). El registro (`class-oec-site-registry.php`)
lo manda como `contact_email`. Al guardar los ajustes, el plugin se registra enseguida (sin esperar el diario).

## v1.5.30 — atribución paga en los socios (2026-11-26)

Decisión de OEC: si el socio con "Equipo de ventas de OEC" en SÍ quiere mantener la atribución (las inscripciones de
quienes atiende OEC van al checkout de su subdominio, con su firma), paga un monto mensual a mes vencido; si no, OEC
los atiende con las fichas y el checkout de la comunidad que publica la formación y firma "Online Education Center de
{Socio} y {Comunidad}". En los ajustes (solo socios, con el switch en SÍ) aparece "Mantener mi atribución" (opción
`oec_attrib`, apagada por defecto) con el monto que manda Lead Journey en el registro (`attrib_fee_usd`, guardado en
`oec_attrib_fee`). Prendida, el registro manda la feature `oec_attrib`. El botón "Inscribirme" del chat usa el
checkout de la comunidad (`register_url`) salvo con la atribución prendida. Al guardar los ajustes, el registro ahora
espera la respuesta (hasta 10 s) para mostrar enseguida el estado del chat y el monto.

## v1.5.31 — socios: créditos a la vista, chat siempre con el socio, globo con su color (2026-11-27)

- **Recuadro "Canjea créditos por descuentos" en los socios con el chat de Lead Journey.** `credits_enabled` vale
  también ahí. `oec_list_coupons` (class-oec-ajax.php), en un socio, le pide los descuentos de la edición a Lead
  Journey (`GET /v1/partner/coupons`, con su token; caché 10 min) y responde `{chat: true, coupons}`. El JS
  (`initCreditsChat` en oec-formacion.js) muestra los mismos descuentos, sin pedir el email: "Obtener descuento" y
  "¿Cuántos créditos tengo?" son `.oec-chat-ia-trigger` con el pedido escrito ("Quiero canjear 180 créditos por el
  30% de descuento"); el chat verifica el email con un código y hace el canje. Los manejadores del canje de las
  comunidades no actúan (`window.OEC_CREDITS_CHAT`). Minificado con `python3 tools/build-js.py`.
- **El botón "Inscribirme" del chat vuelve al checkout del subdominio del socio**, con o sin la atribución paga: en
  el chat la persona sigue en el sitio del socio. La atribución decide solo lo que sale por email y WhatsApp (Lead
  Journey cambia ahí los links por los de la comunidad).
- **El globo flotante del chat** (páginas sin el botón de la ficha) recibe el color de marca del sitio
  (`brandColor` = `oec_brand_color`) y se ve igual al botón de la ficha.

## v1.5.32 — recuadro de créditos del socio igual al de las comunidades (2026-11-27)

- En un socio con el chat de Lead Journey, el recuadro de créditos funciona como en las comunidades: reconoce el
  email guardado (el que dejó en el recuadro o en el chat), muestra el saldo y, por cada descuento, si le alcanza
  o si ya tiene uno igual o mejor. El saldo lo consulta Lead Journey (`oec_check_credits` → `GET
  /v1/partner/balance`, con el token del sitio). Solo cambia el botón: "Obtener descuento" abre el chat con el
  pedido escrito (`.oec-chat-ia-trigger`), donde se confirma con un código por email (`showDiscountBtns`).
- El chat recibe el logo del tema (`custom_logo`), no el favicon; sin logo, muestra el nombre del sitio. Si el
  sitio tiene un menú fijo arriba, el chat (journey.oe.center/chat.js) se abre debajo y lo deja a la vista.

## v1.5.33 — "Mi viaje": el viaje de los leads del socio (2026-11-27)

Etapa 1 de las herramientas para los socios que atienden ellos (diseño y decisiones en `docs/socios-herramientas.md`
de Lead Journey). Los datos viven en Lead Journey (`src/mi-viaje.js`, migración 0046); el plugin solo muestra y anota.

- **wp-admin → OEC → Mi viaje** (`includes/class-oec-mi-viaje.php`, `OEC_Mi_Viaje`): embudo por formación (o todas)
  y período, con las etapas Identificado (dejó sus datos), Considerando (preguntó precio, cuotas, fechas… o volvió),
  Decidiendo (empezó el checkout en su subdominio) y Alumno (pagó), activas y frías, y el mes contra el anterior.
  Al tocar una etapa: la lista (filtros de estado, "sin contactar" y búsqueda) con WhatsApp (`wa.me` con el texto de
  esa etapa, editable y guardado en `oec_mv_wa`), llamar, email, el estado y la nota (los mismos de `OEC_Contacts`) y
  "Descargar CSV" (`admin-post` `oec_mv_csv`, BOM, celdas `= + - @` neutralizadas). La persona: su historia
  (consultas, checkout, pago, contactos, cambios) y "Dar de baja" (también en `oec_mail_unsubs`).
- **Todo pasa por el servidor:** `admin-ajax` `oec_mv` (nonce `oec_mv` + `manage_options`) → `POST
  journey.oe.center/v1/mi-viaje/<op>` con `X-OEC-Token` y el dominio + prefijo del registro. Cada pedido lleva las
  formaciones del token (título, cierre, asincrónica; transient `oec_mv_forms`, 6 h), porque Lead Journey no guarda el
  catálogo de los socios que contestan ellos.
- **Formulario de la ficha con "¿Equipo de Ventas de OEC?" en NO:** sigue yendo al email del socio y además avisa a
  `/v1/mi-viaje/lead` sin esperar respuesta (`blocking => false`), con el teléfono normalizado.
- **Migración:** la primera vez que se abre Mi viaje se mandan `oec_contact_state`, `oec_contact_events` y
  `oec_mail_unsubs` (`OEC_Mi_Viaje::migrate()`, tandas de 200–1000; se puede repetir sin duplicar). Marca
  `oec_mv_migrated`.
- **Con "¿Equipo de Ventas de OEC?" en SÍ:** solo el embudo, sin datos de contacto (lo atiende OEC). El modo lo decide
  la respuesta de Lead Journey (`mode`), que sigue al registro diario.
- **Estadísticas (Zoho)** sigue, con un aviso: se va el 31/12/2026.
- **Actualizaciones automáticas:** filtro `auto_update_plugin` para este plugin (se apaga con
  `add_filter('oec_auto_update', '__return_false')`). Hasta la 1.5.32 WordPress solo avisaba y 30 de 33 socios
  quedaron en la 1.5.14.
- **Probado** en oec-test contra el Worker local (`wrangler dev`): consulta → Considerando, lista, estado, nota,
  persona, WhatsApp armado, CSV y el modo "OEC atiende".

## v1.5.34 — Mi viaje: email a los elegidos desde su Gmail; se va Estadísticas (Zoho) (2026-11-27)

Etapa 2 de las herramientas para socios (`docs/socios-herramientas.md` de Lead Journey). Mario decidió apagar Zoho ya,
con esta versión, y sumar `{precio}`.

- **Email desde Mi viaje:** casillas en la lista de cada etapa ("elegir todas" no toma a las que se dieron de baja) y
  "Enviar email (N)". El panel muestra el texto de la etapa (`MAIL_DEFAULTS`, editable y guardado en `oec_mv_mail`),
  las variables `{nombre} {apellido} {formacion} {link} {precio} {vencimiento}`, la vista previa con la primera
  persona, "Enviarme una prueba" y "Enviar desde tu Gmail (N)", con el progreso.
- **Envío:** se reutiliza `OEC_Mailer` (Gmail por OAuth, cola, tope diario, bajas, List-Unsubscribe). `OEC_Mi_Viaje`
  vuelve a pedir la lista a Lead Journey y encola solo a las personas elegidas que siguen en el viaje del sitio, sin
  las que se dieron de baja. Arma una campaña por formación (`stage` = `mv:<etapa>`). Cada email enviado avisa a Lead
  Journey (`oec_mail_sent` → `seguimiento` con `contact: email` y el asunto) y queda en la historia de la persona.
- **`{precio}`** (`OEC_Mi_Viaje::price_text`): sale de la API pública de la ficha (`api-oas/v1/trainings/{id}/prices`),
  en la moneda del país de la persona: ARS, MXN, COP, CLP, EUR (España y la zona euro) o USD. Si hay un descuento
  vigente, va con su porcentaje y su fecha: "ARS 194.400 (40 % de descuento hasta el 20 de diciembre)". Caché de 1 hora.
  - Si la API no responde, el email no sale con el precio vacío: vuelve a la cola y se reintenta en una hora.
  - Si la formación no tiene precio para ese país, la fila queda `failed`.
  - `OEC_Mailer::render()` devuelve un 4.º elemento con lo que faltó.
- **`{vencimiento}`:** el día de cierre de la inscripción ("30 de noviembre de 2026"). Queda vacío en las asincrónicas.
- **Se va Estadísticas:** se borró `class-oec-stats.php` (`OEC_Stats`), su menú y `OEC_Mailer::ajax_send` (el envío
  atado a Zoho). `?page=oec-stats` lleva a Mi viaje (`admin_page_access_denied`: WordPress corta las páginas que ya no
  existen antes de `admin_init`). La tarjeta y los textos de Configuración apuntan a Mi viaje. `OEC_Contacts` queda
  por los estados, el teléfono y sus tablas, que se migran.
- **El puente de Zoho** (`server/zoho/partner-contacts.php` en onlineeducation.center) lo usan solo los sitios que
  siguen en la 1.5.33 o antes. Se apaga a mano cuando todos estén actualizados.
- **Probado en oec-test** contra el Worker local, con Gmail interceptado por un mu-plugin temporal que no manda nada:
  - la prueba y el envío a 2 personas, con el precio en ARS y en MXN;
  - el pie de baja y List-Unsubscribe;
  - el registro en la historia;
  - la redirección de Estadísticas.

## v1.5.36 — Mi viaje: "Brochure con seguimiento" y bajas al día (2026-11-30)

**La 1.5.35 no existe como versión:** falló el commit y el release salió unos 13 segundos con el código de la 1.5.34.
Quedó en borrador (no publicarlo), y el tag `v1.5.35` apunta a la 1.5.34. Al publicar: script con `bash` y `set -euo
pipefail` (en zsh, una variable con varios archivos no se separa en palabras), release en borrador, bajar el zip
subido, revisar `Version:` y recién ahí hacerlo público.

Etapa 3, parte 1 (`docs/socios-herramientas.md` de Lead Journey). Necesita antes el Worker con la migración 0047.

- **Automatización "Brochure con seguimiento"** (`includes/class-oec-mi-viaje-auto.php`, `OEC_Mi_Viaje_Auto`), para
  los socios que atienden ellos. Viene apagada y vale solo para las consultas que entran desde que se prende.
  - Al dejar los datos en una ficha abierta, sale el link al PDF (`{brochure}`). A los 2 días hábiles, "¿pudiste verlo?".
  - Lead Journey decide (`src/partner-auto.js`) y **este sitio envía con su Gmail: el permiso no sale del WordPress.**
- **Tarea de WP-Cron** cada 10 minutos (`oec_mv_auto`), solo si hay algo prendido o sin avisar. `POST
  /v1/mi-viaje/auto` informa el estado y retira pendientes; `auto-resultado` avisa cómo terminaron. Lead Journey
  puede visitar `wp-cron.php`, sin datos ni claves, para despertar al sitio.
- **Nunca dos veces:**
  - El envío se anota en `oec_mv_jobs` **antes** de mandarlo (único por envío e intento). Corre una sola tarea por
    sitio (`GET_LOCK`).
  - `OEC_Mailer::$outcome` distingue `sent`, `not_sent` (se puede reintentar) y `unknown` (Gmail no respondió o dio
    5xx: pudo haber salido, no se repite).
  - **Ojo:** los envíos masivos no usan `$outcome`. Ante un corte de red con Gmail siguen reintentando, como antes.
- **Antes de cada envío** se revisan el interruptor (sin caché), la baja, Gmail y el tope. El tope diario es uno solo
  para masivos y automáticos. Si faltan los datos de la formación, el envío espera.
- **`rev`** (milisegundos) crece con cada cambio de ajustes: un pedido viejo no puede volver a prender una automatización.
- **Bajas:** la baja del link del email ahora también llega a Lead Journey (`oec_mail_unsubs.mv_synced`; tabla en la
  versión 3). La primera vez se mandan todas las que habían quedado solo en el WordPress.
- **Arreglo de la 1.5.34:** `oec_mail_sent` se enganchaba solo en wp-admin, así que los envíos masivos que salían por
  WP-Cron no quedaban en la historia. Ahora se engancha siempre (`OEC_Mi_Viaje::init_always()`). Los que ya salieron
  así no se recuperan.
- **Probado sin envíos reales y sin sesión de wp-admin:**
  - 31 comprobaciones por CLI, con Gmail y Lead Journey simulados: corte después de enviar, sin respuesta, 5xx, 429,
    baja, tope, bloqueo y reporte caído;
  - el recorrido contra el Worker local, con el PDF simulado;
  - la pantalla, en una página suelta con respuestas simuladas.
- **No generar cookies ni sesiones de wp-admin para probar.** Si hace falta la pantalla real, que entre Mario.

## v1.5.37 — Mi viaje: "Avísame cuando abra" (2026-11-30)

Etapa 3, parte 2 (`docs/socios-herramientas.md` de Lead Journey). Necesita antes el Worker con la migración 0048.

- **Automatización "Avísame cuando abra"** (flujo `notify`). Viene apagada y vale solo para las consultas que entran
  desde que se prende. La ficha no cambia: cerrada ya dice "te avisará por email apenas… vuelva a abrir".
  - El pedido es la consulta en una ficha cerrada, con la edición y el cierre de ese momento (`edition` en
    `/v1/mi-viaje/lead`). Sin datos de la API no hay pedido: no se sabe si está cerrada.
  - **Una vez por día**, si está prendida, la tarea manda la lista de formaciones (`forms`: id, cierre y edición) en
    `/v1/mi-viaje/auto`. Lead Journey arma el aviso si hoy está abierta y tiene un cierre posterior o una edición más
    nueva que las del pedido. Si responde `forms_more`, va otra vez en la próxima corrida (`oec_mv_forms_next`).
  - La lista se pide sin caché (`OEC_Mi_Viaje::fresh_formations()`). **Incompleta no se manda** ni pisa la caché: se
    prueba de nuevo en una hora. Lo mismo si Lead Journey no responde.
  - Antes de enviar se mira que siga abierta. Este email no acepta `{brochure}` y tiene que llevar `{link}`.
- **Lista de formaciones:** hasta 40 páginas (antes 10) y suma `edition`.
- **Automatizaciones:** guardar una no pierde lo que está sin guardar en la otra. Cada una ofrece sus variables.
- **Arreglos:** "Aquí tienes" y "Aquí ves" en lugar de "Acá" (los textos ya guardados no cambian), y el recuadro vacío
  arriba de la lista (`display: grid` pisaba `hidden`).

## v1.5.38 — Mi viaje: "Recuperación de checkout" (2026-11-30)

Etapa 3, parte 3 (`docs/socios-herramientas.md` de Lead Journey). Necesita antes el Worker con la migración 0049.

- **Automatización "Recuperación de checkout"** (flujo `recovery`), apagada por defecto. A quien empieza a pagar en el
  subdominio del socio y no termina, le escribe el socio: a la hora y al día siguiente. Si está apagada, escribe OEC.
- **Nunca los dos.** De quién es cada orden lo decide Lead Journey (`src/partner-orders.js`), no el plugin. Antes de
  retirar el primer email puede pasar a OEC (3 horas sin retirarlo, apagada, sin Gmail o pago manual). Después, no.
- **`{inscripcion}`:** el checkout en el subdominio del socio. Viene en el envío (`checkout`) y tiene que ser `https://`.
  Los dos emails lo tienen que llevar; los de las otras automatizaciones no lo aceptan. En un envío masivo queda como
  está escrito.
- Antes de enviar se mira que la inscripción no haya cerrado (no aplica a las asincrónicas ni si no tiene fecha).
- Con el recupero prendido, Lead Journey visita `wp-cron.php` una vez por hora si el sitio lleva más de una hora sin
  comunicarse (la orden le toca al socio solo si se comunicó en las últimas 2 horas).
- **Prueba de versiones en los scripts:** con `pipefail`, `git show … | grep -q` puede fallar (SIGPIPE, código 141).
  Guardar la salida en un archivo y buscar ahí.

## v1.5.39 — El país de las consultas en fichas cerradas (2026-11-30)

- **Problema:** el formulario empieza con `data-country="XX"` y `setCountryCurrency()` solo corre con la inscripción
  abierta. En **todas** las fichas cerradas la consulta salía con "XX" (también la que va a la CRM).
- **Ficha:** `setFormCountry()` (`js/oec-formacion.js`) detecta el país en las cerradas. Si no puede, queda "XX". El
  formulario lee `attr('data-country')` al enviar (jQuery guarda lo primero que lee con `.data()`).
- **`OEC_Mi_Viaje::known_country()`:** dos letras, o '' si es "XX" o no es válido. Mi viaje recibe '' en lugar de "XX" y
  no muestra "XX" (lista, persona, vista previa y CSV). El email al socio dice "—". A la CRM sigue yendo "XX".
- **`{precio}` sin país:** el email no sale y dice por qué (`OEC_Mailer::no_price()`). Antes usaba el precio de Argentina.
  Vale para los envíos masivos, las pruebas y las automatizaciones. Sin `{precio}`, sale igual.
- El Worker no convierte "XX" en vacío a propósito: los plugins anteriores pasarían a usar el precio de Argentina.
  Solo evita que "XX" pise un país que ya se sabe.

## v1.5.40 — El anuncio de sesiones en vivo lo maneja Lead Journey (2026-11-30)

Necesita antes el Worker con `GET /v1/sessions` (`src/sessions.js` de Lead Journey).

- **Problema:** `onlineeducation.center/endpoints.php` solo le da permiso a `https://g-se.com`. En biokinetics.site el
  navegador lo bloquea, y con ese permiso pasaría lo mismo en cualquier otro dominio. Además devuelve datos de Zoom.
- **Ahora:** `initLiveSessionsMarquee()` pide `https://journey.oe.center/v1/sessions?edition=te-…`. Responde solo a las
  comunidades y a los sitios activos del registro (los automáticos, si avisaron en los últimos 7 días), con el nombre y
  el inicio de las sesiones futuras: `{ sessions: [{ name, start }] }`. El dominio no es una clave: otro programa puede
  falsificarlo. Por eso no manda nada más.
- El nombre se agrega **como texto**, nunca como HTML. La espera se corta a los 6 segundos y libera el carrusel. Sin
  permiso, sin respuesta o sin sesiones: sin anuncio, y el resto de la ficha sigue igual.
- **No dar de baja `endpoints.php`** hasta que todos los sitios, incluido G-SE, tengan la 1.5.40: los anteriores lo
  siguen usando.

## v1.5.41 — Envíos masivos sin duplicados y links cortos (2026-11-30)

- **Envíos masivos:** si Gmail no confirma (sin respuesta o 5xx), el email pudo haber salido: queda `unknown` y **no
  vuelve a la cola** (antes se reintentaba). Lo mismo si el proceso se corta a mitad (antes figuraba `failed`). La
  actualización de la base (versión 4, sin cambios en las tablas) pasa a `unknown` los viejos con "Se interrumpió el
  envío".
- **Pausa de 15 minutos** (`oec_mail_hold`) después de uno sin confirmar, para que no quede así toda la lista. El cron
  sigue en una hora.
- **"Seguro no salió"** (`never_reached()`): solo los errores de cURL 5, 6, 7 y 60, o que WordPress no lo intente. Un
  tiempo agotado (28) o un corte (35, 52, 56) es dudoso. El pedido a Gmail no sigue redirecciones. Vale también para las
  automatizaciones: con esos errores reintentan. El mensaje de un envío dudoso ya no dice "Se reintenta".
- **Aviso en Mi viaje** (arriba, en todas sus pantallas): los masivos sin confirmar de los últimos 30 días, hasta 50.
  "Ya los revisé" (`mail_checked`) los pasa a `checked`; no los reenvía. El progreso los cuenta aparte, y los dos
  estados gastan el tope diario, igual que `sending`. No figuran como enviados en la historia. Los de las
  automatizaciones siguen en "Últimos envíos".
- **Links cortos en el HTML:** "Ver el programa (PDF)", "Ver la formación e inscribirme" y "Terminar mi inscripción". La
  versión de texto y el asunto llevan la dirección. Formación cerrada, sin datos o con `{inscripcion}`: "Ver la
  formación". Solo direcciones http(s); lo demás queda como texto. WhatsApp no cambia.
- **Corte de conexión al tocar "Enviar":** la pantalla avisa y no habilita otro envío. No evita que se repita si se
  recarga la página y se envía de nuevo.
- "Aquí" en lugar de "Acá" en la plantilla inicial de seguimiento.

## v1.5.42 — Doble clic en el formulario y textos (2026-12-01)

- **Doble clic en "Quiero más información"** (`.oecMoreInfoForm`): enviaba la consulta dos veces, porque el envío
  sale después del `fadeOut`. Ahora el formulario se bloquea (`oecSending`) desde el primer envío y **se libera solo si
  hay un error**, para poder reintentar. Si el envío llegó pero se perdió la respuesta, un reintento todavía puede
  duplicarlo: no hay control en el servidor.
- **Plantillas de seguimiento:** "Aquí tienes toda la información:", sin "y la inscripción", porque la formación puede
  estar cerrada. El aviso de apertura la mantiene a propósito. Los textos que el socio ya guardó no cambian.
- **Descripción de la recuperación de checkout:** ya no promete que OEC sigue los pagos manuales o informados. La forma
  de pago no llega a Lead Journey, así que esa regla hoy no se puede aplicar. Cuando llegue, volver a explicarla.

## v1.5.43 — Dos emails para el aviso de apertura (2026-12-01)

Va después del Worker que manda `variant` con el aviso (`src/partner-auto.js` de Lead Journey).

- **"Avísame cuando abra" tiene dos textos editables:** edición nueva (`variant = 'new'`, paso 1) y la misma edición que
  volvió a abrir (paso 2). Lead Journey siempre manda el paso 1: `process()` pasa al 2 si `variant` no es `new`. Con un
  Worker anterior, o si no se sabe la edición, va el 2, cuyo texto vale para los dos casos. Por eso ese texto no tiene
  que decir "nueva edición", "se extendió" ni que las fechas no cambiaron.
- **Lo que el socio ya guardó** queda para la edición nueva. Si guardó el texto anterior sin cambios (`was`), se usa el
  nuevo.
- **`{inicio}`:** la fecha de inicio. Si falta (o es asincrónica), no sale el renglón que la lleva. La lista de
  formaciones ahora guarda `start`. Una copia anterior (dura hasta 6 horas) no lo tiene y tampoco
  sale el renglón; antes de armar los avisos, el sitio ya pide una lista nueva.
- **Si la inscripción cierra antes de mandar el aviso**, el Worker deja el pedido esperando la próxima apertura.
  Reconoce ese caso por el texto exacto `La inscripción volvió a cerrar`: **no cambiarlo** (`SITE_CLOSED` en el Worker).

## v1.5.44 — "Mi viaje" ahora se llama "Lead Journey" (2026-12-01)

Pedido de Mario: los socios creían que "Mi viaje" era su propio viaje dentro de la empresa.

- **El nombre visible está en `OEC_Mi_Viaje::NAME`** (menú, título, tarjeta de inicio y la sección de Gmail). No
  escribirlo a mano en otro lado.
- **Lo interno no cambia:** la dirección (`page=oec-mi-viaje`), las clases, las opciones, las tablas y `/v1/mi-viaje/*`.
  Así siguen funcionando los enlaces guardados y el Worker. En los comentarios y en las notas anteriores, "Mi viaje" es
  esta pantalla, y "Lead Journey", el sistema de OEC.
- **En los avisos para el socio, el sistema es "OEC":** "Tu último cambio todavía no llegó a OEC". Si no, parecería
  hablar de la misma pantalla. "Token de Lead Journey" (Configuración, cuando corresponde) sí se refiere al sistema.
- **"Enviarme una prueba":** si la lista guardada es de antes de la 1.5.43 (sin `start`), pide una nueva. En
  biokinetics.site la prueba salió sin la fecha de inicio por eso. Si la API no responde, usa la guardada.

## v1.5.45 — Textos: la opción SÍ/NO y lo que quedaba del nombre anterior (2026-12-01)

- **Con OEC atendiendo (SÍ):** la pantalla ya no invita a desactivar "¿Equipo de Ventas de OEC?" para ver los contactos.
  Explica por qué ve solo cantidades y pide escribir a OEC antes de cambiar la opción: también cambia quién recibe y
  responde las consultas, y no recupera los contactos anteriores. **No volver a sugerir ese cambio como solución.**
- **Nombre:** salieron los "tu viaje" y el CSV ahora es `lead-journey-AAAA-MM-DD.csv` (sale de `OEC_Mi_Viaje::NAME`).
  Al cambiar un nombre, buscar también los mensajes que no están a la vista, sus variantes y los nombres de archivo.

## v1.5.46 — `[oec-list filtros="…"]`: búsqueda, filtros, orden y paginación (2026-12-02)

Pedido de Mario para academiadecienciasdelejercicio.online (socio con muchas formaciones): lo mismo que
`/formaciones` de las comunidades (que arma el TEMA), activable por shortcode en cualquier sitio.
Da vuelta en parte la decisión del 2026-09-26 (ver la sección de `[oec-list]`), solo con el atributo.

```
[oec-list filtros="busqueda,orden,tematica,duracion,sincronicidad,tipo" tematicas="fuerza:Entrenamiento de la Fuerza, nutricion-deportiva:Nutrición Deportiva" por-pagina="12"]
```
- `filtros`: grupos a mostrar, en ese orden (`todos` = todos): `busqueda`, `orden` (barra de arriba) y
  `tematica`, `tipo`, `inscripcion`, `mes`, `sincronicidad`, `modalidad`, `duracion`, `organizador`
  (columna). Acepta alias en inglés. El viejo `filters="yes"` se sigue ignorando a propósito.
- `tematicas`: `etiqueta:Nombre` de `wpgroup`. Sin el atributo se arman solas con las etiquetas sin
  números (las de campaña traen año: `blackdays26`) — mejor definirlas. Varias elegidas = OR.
- `duraciones`: cortes en horas cátedra (`lecture_hours`), default `10,40,100`.
- `por-pagina` (1–48, default 12; `limit` como alias), `title`, `countdown`.
- `type`, `enrollment` (también valor inicial de "Inscripción"; default `opened`), `subject-id` (AND),
  `synchronicity`, `modality`, `search`: filtros FIJOS, se aplican antes que los del visitante.
- URL: los mismos parámetros que el tema (`oec_subject` con comas, `oec_type`, `oec_enrollment`,
  `oec_month`=AAAA-MM, `oec_sync`, `oec_modality`, `oec_order`, `q`) + `oec_hours`, `oec_org`, `oec_pg`.
  Un solo listado con filtros por página. Con cualquiera de esos parámetros la página va `noindex, follow`.
- **Precio: solo para ordenar** ("Precio: de mayor/menor"), nunca se muestra (decisión de Mario: el precio
  real depende del país del visitante y se calcula en el navegador). Usa `prices.total` de la ficha. Las
  que todavía no tienen precio leído van al final. Otros órdenes: sugerido (el de la API; con búsqueda,
  coincidencias en el título primero), fecha de inicio, cierre de inscripción, más recientes
  (`publish_start`). Abiertas siempre antes que cerradas.
- Conteos por opción con el resto de los filtros activos (mismo criterio que el tema); opciones en 0 no
  se muestran. Paginador: primera, última, actual ±1.

**Catálogo (`includes/class-oec-catalog.php`, `OEC_Catalog`)**: el listado de la API NO trae precio ni
horas (salen de `trainings/{id}`), así que no se puede filtrar pidiéndole a la API. Copia en la opción
`oec_catalog` (por sitio, sin autoload): filas recortadas del listado + `_price`, `_hours`, `_pub`,
`_teachers` (para la búsqueda), `_search`, `_open`, `_d` (cuándo se leyó la ficha).
- **No duplica lo del tema**: no hay tarea fija. Existe solo donde se muestra un listado con filtros
  (`oec_catalog_used`); si nadie lo usa en 14 días, la tarea la borra y no se agenda más. En las
  comunidades nadie lo usa (ahí `/formaciones` sale de `listing.json` del tema), así que no se arma.
- Primera visita: arma en el momento solo la primera página de abiertas (100 filas; ~8 s con el token
  maestro de oec-test, ~1–2 s con un token de socio) y agenda la tarea.
- **Tarea por etapas** (`oec_catalog_refresh`, evento único que se reagenda): cada corrida trabaja como
  mucho 20 s (muchos hostings cortan WP-Cron a los 30) y guarda el avance en `oec_catalog_job`: primero
  el listado (una página de 100 por vez; abiertas hasta 1000, cerradas hasta 300 y solo si algún listado
  las pide), después las fichas de a 10 en paralelo. La copia anterior sigue sirviendo mientras tanto.
  Candado `oec_catalog_lock` (2 min). Listado cada 6 h; ficha de una abierta cada 24 h; de una cerrada,
  una vez. API caída → reintenta en 5 min sin tocar la copia.
- "Actualizar caché" (`OEC_Api::clear_cache()`) → `OEC_Catalog::invalidate()`: relee todo en segundo
  plano sin borrar la copia. Al desactivar el plugin se borra el evento.
- Medido con el token maestro (357 abiertas + 300 cerradas): ~1,3 MB de opción, unas 15 corridas.

**Código**: `includes/trait-oec-list-filters.php` (`OEC_List_Filters`, usado por `OEC_Shortcodes`;
`render_list()` deriva ahí si hay `filtros`). Sin constantes en el trait (exigen PHP 8.2). Tarjetas:
`card_html()` de siempre. CSS al final de `css/oec-formaciones.css` (clases `oec-flt-*`, no las `.art-*`
del tema; inputs con `height … !important` porque la capa de aislamiento fija `height: auto !important`).
JS al final de `js/oec-formaciones.js`: botón "Filtros" en ≤900 px, ordenar al cambiar el menú, sin JS
queda el botón "Buscar" y la columna abierta.

**Arreglo de paso**: `card_html()` leía la organización de `organization.data.name`, pero el listado de
la API la manda sin `data` (`organization.name`) → las tarjetas de `[oec-list]` salían sin organizador.
Ahora acepta las dos formas.

## v1.5.47 — Contador de visitas a las fichas (2026-12-02)

Va después de publicar **los dos Workers**: `journey-visits`, que recibe `POST /v1/visit` **sin registros** (los automáticos
de Cloudflare guardan la IP), y el principal, que muestra los totales (plan en `docs/contador-visitas.md` de Lead Journey).
Si `journey-visits` no atiende la ruta, los avisos van al principal, que los registra: **comprobarlo antes de publicar.
Empieza a contar recién cuando Mario prende `VISITS` en `journey-visits`.**

- **`includes/class-oec-visits.php`** firma la ficha en el servidor e imprime `window.OEC_VISIT` en el pie (prioridad 5,
  antes que los scripts). La firma es fija, así que sirve en caché. Ni el token ni su hash van a la página. **`sign()` y
  `visitMessage()` del Worker tienen que armar el mismo texto:** las dos pruebas usan la misma firma fija.
- **`initVisit()` en `js/oec-formacion.js`** avisa una vez por carga, cuando la ficha sumó 5 segundos a la vista. No usar
  el modo `cors` (error en la consola) ni `no-referrer` (`Origin` puede llegar como `null`). Sin cookies, sin guardar nada
  en el navegador, sin reintentos y sin frenar la ficha.
- **No cuenta:** comunidades, fichas incrustadas, vistas previas, sesiones iniciadas, Global Privacy Control, navegadores
  automatizados que se identifican ni un sitio local que apunte a producción. El PDF usa otra página. Se apaga en un sitio
  con el filtro `oec_count_visits` (y vaciando la caché).
- **En Lead Journey, "Visitas" va aparte:** no es una etapa ni son personas. "Curioso" (chat sin email, con OEC
  atendiendo) no cambia. **Sin dato es "–" o "No disponible", nunca 0.** `visits.on` es `true`, `false` (en pausa) o
  `null` (no se sabe: la pantalla no dice que está en pausa). "Por formación" suma las que solo tienen visitas.

## v1.5.48 — La ficha sin jquery-migrate, con cualquier tema (2026-12-02)

En biokinetics.site (twentytwentyfive) la consola mostraba "jQuery is not defined". Desde la 1.4.7 la ficha manda
`jquery` y `jquery-core` al pie, pero `jquery-migrate` quedaba en el `<head>` (en WordPress, cada script toma el menor
grupo entre el suyo y el de quien lo pide): migrate corría antes que jQuery. En las comunidades no pasaba porque
oec-wp-theme ya saca migrate del sitio público (`inc/performance.php`, `oec_dequeue_jquery_migrate`).

- En la ficha, `jquery` deja de depender de `jquery-migrate` (igual que con el tema propio). Si otro plugin igual pide
  migrate, se le agrega la dependencia de `jquery-core` y va al pie: siempre después de jQuery.
- Probado en oec-test simulando la ficha (sin página "formacion" ni cambios en la base), con twentytwentyfive y con
  oec-wp-theme, y con scripts de otros plugins que piden jQuery o migrate en el `<head>` o al pie.

## v1.5.49 — "Tu consulta" también cuando atiende el socio (2026-12-07)

En academiadecienciasdelejercicio.online (NO, con "Email de contacto") el formulario de la ficha pedía solo nombre,
apellido y email. `extra.consulta_ia` mostraba el campo solo si respondía Lead Journey (interruptor con token, o el chat
del socio en SÍ). Ahora también vale cuando el formulario va al email del socio (`oec_contact_channels()` con
`form = 'partner'` y email, incrustada incluida). El resto ya estaba: `OEC_Ajax` manda la consulta en el email
("Consulta: …") y `OEC_Mi_Viaje::lead()` la guarda en Lead Journey (`partner_leads.question`). Las plantillas viejas
reciben el mismo campo por el reemplazo de < 1.5.21. Probado aparte con PHP (7 casos); el sitio local estaba apagado.

## v1.5.50 — Email de la consulta al socio, en HTML (2026-12-07)

El email que recibe el socio en NO (formulario a su "Email de contacto") era texto plano con el ID de la formación.
Ahora `includes/oec-consulta-email.php` (funciones puras, sin opciones de WordPress, para poder verlo fuera de WP) arma:
- Asunto "Nueva consulta de {nombre}: {formación}" (la formación se corta a 70 caracteres).
- HTML con tablas y estilos en línea: logo del sitio (`OEC_Brochure::brand()`, solo si el encabezado es claro) y
  `oec_brand_color` (si es muy claro, un oscuro de respaldo); la formación con foto (`img_url`, 1080) y enlace a la
  ficha; la consulta destacada; email, teléfono (E.164 → WhatsApp) y país con nombre (intl); botones "Responder a
  {nombre}" y "Escribirle por WhatsApp"; enlace a Lead Journey si el sitio tiene token.
- Versión en texto como `AltBody` (`phpmailer_init`, solo durante este envío). Reply-To con nombre, sin caracteres que
  rompan el encabezado.
Vista previa en `docs/previews/email-consulta-socio*.png` de Lead Journey. Probado con PHP aparte y Chrome a 700 y 500 px;
falta verlo en Gmail con una consulta real.

## v1.5.51 — invitar a preguntar: chat verde con la pregunta escrita, formulario con un nombre (2026-12-08)

Pedido de Mario: que la gente consulte más y pruebe el chat con IA.
- **Verde de WhatsApp (`#25d366`) en todos los sitios**, no el color de marca, y `bi-chat-dots` (sin relleno): ícono
  flotante de la ficha, globo del tema (1.0.243) y globo del chat de Lead Journey en los socios. El botón con texto
  ("Preguntar ahora") usa `#1da851` para que el blanco se lea.
  Las líneas de `bi-chat-dots` son finas: se engrosan con `-webkit-text-stroke: 1.2px currentColor` (en el botón y
  el título, .6px) y, en el SVG de Lead Journey, con `stroke-width=".65"`. Si algún día no alcanza, volver a `-fill`.
- **Primera pregunta ya escrita y editable** (`OEC_Shortcodes::ASK_TWIG`): "Precio, cuotas, descuentos y fechas, por
  favor"; con la inscripción cerrada, "¿Cuándo abre la próxima edición?".
  - Globo junto al ícono (`#oec-float-ask`, se muda a `<body>`; aparece a los 1,2 s). Escritorio: campo de dos líneas,
    Enter o el ícono lo mandan. Celular: la pregunta como botón (un toque y se manda) + lápiz para editar + cruz.
    La cruz lo esconde por la sesión (`sessionStorage.oec_ask_closed`). Después de mandar, el globo se va y el ícono
    solo reabre el chat (`data-msg="Hola"`, sin `data-typed`).
  - "¿Alguna duda?" → "Por chat, al instante": texto corto, el mismo campo, atajos (Precio y cuotas, Descuentos,
    Certificado, Fechas; solo con la inscripción abierta) y el botón.
  - **Contrato con el chat**: `.oec-chat-ia-trigger` con `data-typed="1"` = la pregunta es de la persona. El chat (tema
    `ai-chat.js` ≥ 1.0.243 y `chat.widget.js` de Lead Journey) la manda aunque ya haya conversación en la página y sin
    `launch` (la IA responde, no presenta la formación). Con un chat anterior funciona igual, pero con `launch`.
    `initAsk()` (oec-formacion.js) copia el texto del campo a `data-msg` en cada tecla: el chat lo lee en el clic.
  - "¿O necesitas más información?" de la caja que sigue al scroll: en la 1.5.51 abría el chat; Mario pidió
    volverlo atrás en la 1.5.52 (sigue bajando hasta Contacto).
- **Formulario por email**: un solo campo `fullname` ("Nombre y apellido"); `oec_more_info_ajax()` lo corta en el primer
  espacio y el apellido puede quedar vacío (a la CRM va "-"; **no se probó contra la CRM real**). "Tu consulta" trae la
  misma pregunta. Textos según quién responde (socio / Lead Journey / solo CRM) y botón "Enviar mi consulta" / "Quiero
  más información". Se sacó "Te respondo personalmente" (contesta la IA).
- **Precarga**: el formulario se completa con `userEmail` y `userName` (localStorage). Al enviarlo se guardan los dos;
  el chat manda `credits.name` y la IA la saluda por su nombre (`name_note()` del tema, `nameNote()` de Lead Journey).
- **Medición**: `dataLayer` evento `oec_contact` con `channel` (chat/email), `source` (globo, icono, contacto, chip,
  caja) y `edited` (si cambió la pregunta de fábrica).
- Plantillas ya pegadas: el paso "< 1.5.51" de `upgrade_template()` (cada pieza por separado). La plantilla nueva se
  generó pasando `page-formacion.txt` por esa función (la `.txt` estaba más al día que la `-testing.html`: tenía los
  cambios de 1.5.19 y 1.5.21; ahora las dos son iguales).

## v1.5.52 — botón del formulario con ícono; la caja vuelve a bajar a Contacto (2026-12-08)

- "Enviar mi consulta" / "Quiero más información" / "SOLICITAR INFORMACIÓN": centrado y con `bi-envelope-fill`
  (`FORM_BUTTON`). Las plantillas pegadas con la de 1.5.51 lo reciben por `upgrade_template()` (`FORM_BUTTON_1551`).
- "¿O necesitas más información?" de la caja de precios: otra vez un `scroll-link` a `#oec-contacto` (se sacó el
  código de `initAsk()` que lo convertía en un botón del chat).

## v1.5.53 — la pregunta del globo rota (2026-12-08)

Pedido de Mario: cada 6 s la pregunta de `#oec-float-ask` se desvanece y aparece otra (`rotateAsk()`, oec-formacion.js;
fade con `.is-rot-out`). Lista: la de fábrica (`ASK_TWIG`), "¿Me cuentas más sobre esta formación?", "¿Alcanzan mis
créditos para los descuentos?" (solo con cupones en `window.OEC_COUPONS`, que llena
`initCreditsBox()`), "¿Cuál es la metodología y horarios?" (`data-ask-method`: `data.methodology` con texto) y "¿Me
cuentas más sobre el/los docente(s)?" (`data-ask-teachers`: cantidad de docentes si `great_lecturers`). Los dos
atributos van en `ASK_ROT_ATTRS`; las plantillas ya pegadas los reciben en `upgrade_template()` (paso < 1.5.53).
- Se frena para siempre si la persona escribe (evento `input`) o toca el lápiz (celular); se pausa con el mouse
  encima, con el campo enfocado, con la pestaña oculta o con el chat abierto. Sin animación con reduced-motion.
- `data-msg` sigue al texto visible (el chat recibe la pregunta que se ve). Un texto puesto por la rotación lleva
  `input.dataset.auto = '1'` y no cuenta como "edited" en `oec_contact`.
- Solo el globo; el bloque "Por chat, al instante" de Contacto no rota.
- Con la inscripción cerrada no rota: queda siempre "¿Cuándo abre la próxima edición?" (decisión de Mario).

## v1.5.54 — con la burbuja cerrada, vuelve "¿Alguna pregunta?" (2026-12-08)

La X del globo guarda `sessionStorage.oec_ask_closed`: la burbuja no vuelve mientras dure esa pestaña (al cerrarla o
abrir el sitio en otra, sí). En ese período, `initAsk()` agrega al ícono flotante el globito de antes
(`<span class="oec-float-chat-tip">¿Alguna pregunta?</span>`, la misma animación: aparece a los 1,5 s, se va a los ~9 s y
se ve de nuevo con el mouse encima). Solo en las cargas siguientes, no en el momento de cerrar. Lo crea el JS: la
plantilla no cambia.

## v1.5.55 — Meta Pixel en el sitio del socio (2026-12-14)

`includes/class-oec-meta-pixel.php`. Para las campañas de Meta Ads con atribución (el anuncio lleva al sitio del socio).
- Ajuste "Meta Pixel ID" (opción `oec_meta_pixel`), solo en socios. Es el mismo Pixel que Mario carga por socio en el panel
  interno de OEC y que usa el checkout (sale como `metaPixel` en el HTML del checkout; la API de formaciones no lo trae).
  El token de la API de conversiones es solo del checkout: no pedirlo acá.
- Código base + PageView en todo el sitio. ViewContent y AddToCart ya los mandaba la ficha si existe `window.fbq`.
- No sale: en las comunidades (lo carga el tema), en local, en vistas previas, en la ficha incrustada ni para quien puede
  editar entradas. Si ya hay otro Pixel se suma (`trackSingle`); si es el mismo, no se repite. Un Pixel que se carga
  después (GTM) no se detecta: en ese caso, dejar el campo vacío.
- Filtro `oec_meta_pixel_id` para apagarlo o condicionarlo al aviso de cookies. Después de guardar hay que vaciar la caché.
- Probado en local con un ID inventado: PageView, ViewContent y AddToCart salen una vez cada uno.

## v1.5.56 — Meta Ads: solicitar campañas (2026-12-14)

`includes/class-oec-meta-ads.php` (wp-admin → OEC → Meta Ads). Habla con `ads.oe.center` (carpeta `ads/` de Lead Journey; diseño en
`docs/meta-ads-socios.md`). Solo en socios y con el sitio habilitado en el panel de OEC.
- El menú depende de la opción `oec_ads_show`, que se actualiza por WP-Cron como mucho una vez por hora. Si el servidor no contesta, queda como estaba.
- El texto de la autorización del descuento tiene que coincidir letra por letra con `consentText()` de `ads/src/rules.js`: si cambia uno, cambiar el otro.
- Las piezas se mandan como ID de adjunto y el servidor arma el enlace. Filtro `oec_ads_url` para probar en local.

## v1.5.57 — Meta Ads: aprobar anuncios y ver resultados (2026-12-14)

- `includes/class-oec-meta-ads.php`: pantalla de aprobación (anuncios, a quién y monto; **Aprobar** / **Pedir cambios**, con la versión vista: si OEC la cambió, hay que mirarla de nuevo) y de resultados (datos de Meta por grupo y anuncio). Con menos de 3 días o sin ventas no muestra ROAS. Estado nuevo: `lista` ("Aprobada").
- La solicitud manda el email del administrador y la dirección de la pantalla: OEC le avisa ahí cuando los anuncios están listos.
- `includes/class-oec-ajax.php`: la consulta de la ficha manda a Lead Journey el `utm_campaign`. Quien llega por una campaña con atribución (`socio-<número>`) queda con el socio 30 días para esa formación.


## v1.5.58 — Meta Ads: formulario más claro (2026-12-14)

- `includes/class-oec-meta-ads.php`: los porcentajes (90/60) vienen de `ads.oe.center` (`partner_pct` en `state`): no escribirlos acá. Necesita el Worker con ese dato publicado antes.
- Formulario: diálogo "¿Qué es la atribución?", fecha de comienzo y de cierre con botones que completan "Hasta", casilla "Todos" en países, y qué hacemos con las imágenes y los comentarios. Cuba salió de la lista: Meta no permite anuncios ahí.
- Detalle: ID de la edición (`te-…`) y, si la campaña ya existía en Meta (`plan.running`), desde qué día cuenta el gasto.

## v1.5.65 — se da de baja la CRM vieja: si atiende OEC, atiende Lead Journey (2026-12-18)

Pedido de Mario y su socio: la CRM vieja (Zoho, alimentada por `oas-api …/api-oas/v1/more-info`) se apaga. **Las
secciones anteriores que hablan de "formulario a la CRM", `oec_journey_consulta`, "Token de Lead Journey" /
`journey_token()` / `OEC_JOURNEY_TOKEN`, `notify_journey()`, `consulta_journey_partner()` o `server/zoho/` quedan como
historia.**
- `oec_contact_channels()`: `form` es `'journey'` (atiende OEC: comunidades, socios con "Equipo de Ventas de OEC",
  ficha incrustada de esos), `'partner'` (atiende el socio, a su email) o `''`. Un socio que atiende él y no cargó
  email ya no tiene formulario (antes iba a la CRM de OEC) y no muestra la foto del CSM de OEC.
- `OEC_Ajax::consulta_journey()` es la única ruta de OEC: `POST /v1/consulta` con `X-OEC-Token: <oec_token>` en
  TODOS los sitios. **El plugin ya no tiene token de Lead Journey** (decisión de Mario: alcanza con el OEC API Token):
  se borraron el campo de Configuración, la opción (se borra al guardar), la constante y la lectura del token del
  tema. El Worker reconoce el token por el registro de sitios (`communityByToken()` para las comunidades,
  `partnerByToken()` para los socios con `oec_sales`; visto en los últimos 7 días). Si da 401, el sitio se registra
  en el momento y reintenta una vez (como mucho cada 10 min, transient `oec_journey_reregister`). Timeout 8 s.
  **El Worker con `communityByToken` tiene que estar publicado antes que este plugin.**
- El token de Lead Journey del TEMA (Tema OEC → Chat IA) sigue existiendo para el chat del tema; no tiene que ver.
- **Sin CRM de respaldo**: si Lead Journey no responde, la persona ve "No pudimos enviar tu consulta. Intenta de nuevo
  en unos minutos." (el formulario se libera para reintentar) y queda en el `error_log`. El "Avísame cuando abra" lo
  anota el propio `/v1/consulta` (formación cerrada); ya no se llama a `/v1/notify` desde el plugin.
- "Tu consulta" (`extra.consulta_ia`) se ve siempre que haya formulario. Se sacó el interruptor "Consultas por email
  con IA".
- Se borraron `server/zoho/` (puente de Estadísticas; el de SiteGround hay que apagarlo a mano) y
  `OEC_ZOHO_CONTACTS_ENDPOINT`.
- Probado por CLI en oec-test con journey.oe.center simulado: comunidad y socio con OEC (2xx, 401 → registro →
  reintento, 500), socio con email propio y sin email, formación cerrada; la ficha renderiza con el campo y la
  pantalla de Configuración sin el token. Worker: `test/community-token.test.mjs` + `consulta` y `partner-consulta`.

## v1.5.66 — campañas de Meta Ads de socios sin WordPress (2026-12-21)

Los socios sin plugin piden campañas desde dashboard.onlineeducation.center. Con atribución, el anuncio lleva a la ficha
incrustada de la comunidad, que inscribe en el checkout del socio. Dos detalles del plugin:
- **Brochure con `?socio=1`** (lo pide el Worker de Lead Journey): inscripción con `register` (el campus del socio), enlaces a
  `/formacion-incrustada/` y sin mencionar el chat. Con un plugin anterior, el PDF sale con el checkout de la comunidad.
- **Ficha incrustada**: si la persona llegó con `utm_campaign=socio-<número>`, el botón de WhatsApp de OEC
  (`journey.oe.center/wa/ficha`) suma `&c=socio-<número>` y Lead Journey la deja atribuida al socio.
La consulta por formulario ya mandaba el `utm_campaign`.
