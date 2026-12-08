<?php
require_once __DIR__ . '/trait-oec-list-filters.php';

if (!class_exists('OEC_Shortcodes')) {
    class OEC_Shortcodes {
        use OEC_List_Filters; // [oec-list filtros="…"]: búsqueda, filtros, orden y paginación (trait-oec-list-filters.php)

        private $twig;

        public function __construct() {
            $loader = new \Twig\Loader\ArrayLoader([]);
            $this->twig = new \Twig\Environment($loader, [
                'autoescape' => false,
                'debug' => true
            ]);

            // 1. FILTRO: format_date
            // $includeYear=false para los casos donde el año sobra (ej. un ring
            // chico del hero) — "17 de Septiembre" en vez de "17 de Septiembre de 2026".
            $this->twig->addFilter(new \Twig\TwigFilter('format_date', function ($date, $includeYear = true) {
                return self::format_date_es($date, $includeYear);
            }));

            // 1b. FILTRO: format_date_short — "06 de Ago." (mismo timestamp que
            // format_date, mes abreviado a 3 letras + punto, sin año). Pensado
            // para mobile angosto, donde la fecha larga ("06 de Agosto de 2026")
            // no entra en una línea dentro de la lista de módulos de precios.
            $this->twig->addFilter(new \Twig\TwigFilter('format_date_short', function ($date) {
                if (!$date) return '';

                if (is_numeric($date)) {
                    $timestamp = (int) $date;
                } else {
                    try {
                        // Sin zona en el string (ej. "2026-10-16"): es un día de
                        // calendario en la hora del sitio, no medianoche UTC.
                        $dt = new \DateTime($date, wp_timezone());
                        $timestamp = $dt->getTimestamp();
                    } catch (\Exception $e) {
                        $timestamp = strtotime($date);
                    }
                }

                if (!$timestamp || $timestamp === -1) return '';

                $meses_abrev = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
                $mes = $meses_abrev[(int) self::site_date('n', $timestamp) - 1];
                return self::site_date('d', $timestamp) . ' de ' . $mes . '.';
            }));

            // 2. FILTRO: truncate
            $this->twig->addFilter(new \Twig\TwigFilter('truncate', function ($string, $limit = 150, $separator = '...') {
                $string = strip_tags($string);
                if (mb_strlen($string) <= $limit) return $string;

                $truncated  = mb_substr($string, 0, $limit);
                $last_space = mb_strrpos($truncated, ' ');

                if ($last_space !== false) {
                    $truncated = mb_substr($truncated, 0, $last_space);
                }

                return $truncated . $separator;
            }));

            // 3. FILTRO: split_vimeo_intro(video_url)
            // Video + texto de "Presentación" para el layout de 2 columnas. Desde 2026-10
            // la API manda el video aparte, en data.video_url: si viene, el iframe se arma
            // con esa URL (video_embed_iframe()) y "rest" es el texto entero. Si no viene,
            // se sigue buscando como antes un <iframe> de Vimeo pegado AL PRINCIPIO de
            // short_description y se lo separa del resto. Sin video, "iframe" es null y
            // "rest" el HTML intacto: el Twig cae al layout de una sola columna.
            $this->twig->addFilter(new \Twig\TwigFilter('split_vimeo_intro', function ($html, $video_url = '') {
                $html  = trim((string) $html);
                $embed = self::video_embed_iframe($video_url);
                if ($embed) {
                    // Si además quedó un iframe viejo pegado al principio del texto, no se duplica.
                    $rest = preg_replace('/^<iframe\b[^>]*>.*?<\/iframe>\s*/is', '', $html, 1);
                    return ['iframe' => $embed, 'rest' => trim((string) $rest)];
                }
                if (preg_match('/^(<iframe\b[^>]*>.*?<\/iframe>)\s*(.*)$/is', $html, $m)) {
                    $iframe = $m[1];
                    // Un src de una plataforma conocida (Vimeo, Bunny, YouTube…) → la misma miniatura con play.
                    if (preg_match('#\bsrc=["\']([^"\']+)["\']#i', $iframe, $s) && ($facade = self::video_embed_iframe($s[1]))) {
                        return ['iframe' => $facade, 'rest' => trim($m[2])];
                    }
                    // Datos viejos: cualquier otro iframe de Vimeo, tal cual pero con loading="lazy"
                    // (sin esto el player carga apenas el DOM llega a esta sección).
                    if (stripos($iframe, 'vimeo') !== false) {
                        if (!preg_match('/\bloading\s*=/i', $iframe)) {
                            $iframe = preg_replace('/^<iframe\b/i', '<iframe loading="lazy"', $iframe, 1);
                        }
                        return ['iframe' => $iframe, 'rest' => trim($m[2])];
                    }
                }
                return ['iframe' => null, 'rest' => $html];
            }));

            // 4. FILTRO: fix_orphan_li
            // A veces el HTML que carga quien arma la formación trae <li> sueltos,
            // sin el <ul> que los tiene que envolver — el navegador igual los
            // muestra (por eso "andan"), pero quedan afuera de cualquier estilo
            // que apunte a "ul li" (los bullets lindos con cuadradito de color,
            // por ejemplo), así que se ven como bullets default del navegador y
            // mezclados sin criterio con el resto. Esto agrupa cualquier racha de
            // <li> que aparezca como hijo directo (sin <ul>/<ol> de por medio) y
            // los envuelve en un <ul> real, para que el HTML quede válido y
            // tome el mismo estilo que el resto de las listas.
            $this->twig->addFilter(new \Twig\TwigFilter('fix_orphan_li', function ($html) {
                $html = (string) $html;
                if (stripos($html, '<li') === false) return $html;

                $dom = new \DOMDocument();
                libxml_use_internal_errors(true);
                $dom->loadHTML(
                    '<?xml encoding="UTF-8"><div id="oec-root">' . $html . '</div>',
                    LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
                );
                libxml_clear_errors();

                $root = $dom->getElementById('oec-root');
                if (!$root) return $html;

                $children = iterator_to_array($root->childNodes);
                $i = 0;
                $count = count($children);
                while ($i < $count) {
                    $node = $children[$i];
                    if ($node->nodeType === XML_ELEMENT_NODE && strtolower($node->nodeName) === 'li') {
                        $ul = $dom->createElement('ul');
                        $root->insertBefore($ul, $node);
                        while ($i < $count) {
                            $cur = $children[$i];
                            if ($cur->nodeType === XML_ELEMENT_NODE && strtolower($cur->nodeName) === 'li') {
                                $ul->appendChild($cur);
                                $i++;
                            } elseif ($cur->nodeType === XML_TEXT_NODE && trim($cur->textContent) === '') {
                                // Espacio en blanco entre <li> (saltos de línea del HTML de
                                // origen) — no corta la racha, se descarta sin más (el <ul>
                                // ya resuelve el espaciado visual).
                                $root->removeChild($cur);
                                $i++;
                            } else {
                                break;
                            }
                        }
                    } else {
                        $i++;
                    }
                }

                $out = '';
                foreach ($root->childNodes as $child) {
                    $out .= $dom->saveHTML($child);
                }
                return $out;
            }));

            // 5. Shortcodes. [oec-list] arma su propio HTML (ver render_list()): no lleva
            // cuerpo Twig. Si una página vieja todavía lo trae ([oec-list]...[/oec-list]),
            // el cuerpo se ignora.
            add_shortcode('oec-list', function ($a) { return $this->scope($this->render_list($a)); });
            add_shortcode('oec-content', [$this, 'render_content']); // la ficha trae su propio envoltorio (#oec-bleed-wrapper)

            // Varios [oec-list] en la misma página: sus listados se piden en paralelo
            // antes de renderizar (ver prefetch_page()).
            add_action('template_redirect', [$this, 'prefetch_page'], 5);

            // Listado con filtros: cada combinación de filtros/página es una URL distinta con el mismo
            // contenido de fondo → noindex (siguen los links a las fichas). La página sin parámetros se indexa.
            add_filter('wp_robots', function ($robots) {
                if (is_admin() || !is_singular()) return $robots;
                foreach (self::flt_params() as $p) {
                    if (isset($_GET[$p]) && $_GET[$p] !== '') {
                        $post = get_queried_object();
                        if ($post instanceof WP_Post && strpos($post->post_content, 'filtros=') !== false && has_shortcode($post->post_content, 'oec-list')) {
                            $robots['noindex'] = true;
                            $robots['follow']  = true;
                            unset($robots['index']);
                        }
                        break;
                    }
                }
                return $robots;
            });

            // 4. jQuery + CSS/JS del plugin, solo en la página de formación — es el
            // único lugar del plugin que usa jQuery (js/oec-formacion.js), así que
            // no tiene sentido cargarlo (+ jquery-migrate) en TODAS las páginas del
            // sitio solo porque el plugin está activo.
            add_action('wp_enqueue_scripts', function() {
                if (!is_page('formacion')) return;

                wp_enqueue_script('jquery');
                // Al pie: en el <head> bloqueaba el render (~30 KB) y lo usan solo los scripts de la
                // ficha, que ya van al pie. Si otro plugin pone en el <head> algo que dependa de
                // jQuery, WordPress lo vuelve a subir solo.
                wp_script_add_data('jquery', 'group', 1);
                wp_script_add_data('jquery-core', 'group', 1);
                // Sin jquery-migrate en la ficha, como ya hace oec-wp-theme en las comunidades: el JS
                // de la ficha no lo necesita, y así la ficha se comporta igual con cualquier tema.
                // Antes, con twentytwentyfive, migrate quedaba en el <head> y jquery-core al pie:
                // migrate corría primero y tiraba "jQuery is not defined" (biokinetics.site, 1.5.47).
                // Si otro plugin igual pide migrate, se carga siempre después de jquery-core (en WordPress
                // migrate no declara esa dependencia).
                $wp_scripts = wp_scripts();
                if (isset($wp_scripts->registered['jquery'])) {
                    $wp_scripts->registered['jquery']->deps = array_values(array_diff($wp_scripts->registered['jquery']->deps, ['jquery-migrate']));
                }
                if (isset($wp_scripts->registered['jquery-migrate']) && !in_array('jquery-core', $wp_scripts->registered['jquery-migrate']->deps, true)) {
                    $wp_scripts->registered['jquery-migrate']->deps[] = 'jquery-core';
                }
                wp_script_add_data('jquery-migrate', 'group', 1);

                // CSS/JS de la ficha de formación solo se cargan en esa página. El
                // HTML/Twig de data/page-formacion-testing.html (pegado a mano en el
                // editor) tiene un <style> y un <script> chicos con SOLO lo que
                // depende de datos de esta formación puntual (color de marca, la
                // isla de datos window.OEC_TRAINING_DATA/OEC_CONFIG/OEC_AJAX_NONCE);
                // todo lo demás (~500 líneas de CSS y ~800 de JS, sin nada de Twig)
                // vive acá, en archivos estáticos versionables.
                //
                // La versión se calcula con filemtime() (no un número fijo tipo
                // "1.0") para que cada edición de estos archivos invalide sola el
                // caché del navegador — con un número fijo, el navegador puede
                // seguir sirviendo una versión vieja de la caché indefinidamente
                // después de editar el CSS/JS.
                // Versión minificada (tools/build-css.py, ~11 KB comprimida en vez de ~21) solo si no es
                // más vieja que el original: si alguien edita oec-formacion.css y no la regenera, se sirve
                // el original. Así nunca llega al navegador un CSS desactualizado.
                $css_file = 'css/oec-formacion.css';
                $css_src  = plugin_dir_path(dirname(__FILE__)) . $css_file;
                $css_min  = plugin_dir_path(dirname(__FILE__)) . 'css/oec-formacion.min.css';
                if (file_exists($css_min) && file_exists($css_src) && filemtime($css_min) >= filemtime($css_src)) {
                    $css_file = 'css/oec-formacion.min.css';
                }
                $css_path = plugin_dir_path(dirname(__FILE__)) . $css_file;
                // Mismo criterio con los JS (tools/build-js.py, v1.4.34): el .min solo si no es más viejo.
                $js_pick = function ($name) {
                    $dir = plugin_dir_path(dirname(__FILE__));
                    $min = "js/{$name}.min.js";
                    return (file_exists($dir . $min) && file_exists($dir . "js/{$name}.js") && filemtime($dir . $min) >= filemtime($dir . "js/{$name}.js")) ? $min : "js/{$name}.js";
                };
                $js_frontend_file  = $js_pick('oec-frontend');
                $js_formacion_file = $js_pick('oec-formacion');
                $js_frontend_path  = plugin_dir_path(dirname(__FILE__)) . $js_frontend_file;
                $js_formacion_path = plugin_dir_path(dirname(__FILE__)) . $js_formacion_file;

                // Íconos de la ficha, en el <head> y con el MISMO handle que usa
                // oec-wp-theme: si el tema ya lo encola, WordPress lo carga una sola
                // vez; en un tema que no lo trae, sigue llegando. Reemplaza el <link>
                // que antes iba pegado dentro del Twig (en el <body>, descubierto tarde).
                wp_enqueue_style('bootstrap-icons', 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css', [], null);

                wp_enqueue_style(
                    'oec-formacion',
                    plugin_dir_url(dirname(__FILE__)) . $css_file,
                    [],
                    file_exists($css_path) ? filemtime($css_path) : '1.0'
                );

                wp_enqueue_script(
                    'oec-frontend',
                    plugin_dir_url(dirname(__FILE__)) . $js_frontend_file,
                    ['jquery'],
                    file_exists($js_frontend_path) ? filemtime($js_frontend_path) : '1.0',
                    true  // footer
                );
                // oec-formacion.js referencia OEC_TRAINING_DATA/OEC_CONFIG/
                // OEC_AJAX_NONCE, que el <script> inline del Twig define ANTES
                // (ese bloque va embebido en el propio contenido de la página,
                // que el navegador parsea/ejecuta antes que cualquier script
                // encolado con footer=true). Por eso alcanza con footer+defer
                // acá también, sin declarar una dependencia explícita de un
                // handle que no existe (el bloque inline no es un asset
                // encolado por WordPress).
                wp_enqueue_script(
                    'oec-formacion',
                    plugin_dir_url(dirname(__FILE__)) . $js_formacion_file,
                    ['jquery'],
                    file_exists($js_formacion_path) ? filemtime($js_formacion_path) : '1.0',
                    true  // footer
                );
                // URL de admin-ajax de ESTE sitio: con una ruta fija "/wp-admin/admin-ajax.php", en un
                // multisite por subcarpeta (/es/) los formularios caían en el sitio raíz de la red.
                wp_add_inline_script('oec-formacion', 'window.OEC_AJAX_URL = ' . wp_json_encode(admin_url('admin-ajax.php')) . ';', 'before');
                if (function_exists('oec_is_embed') && oec_is_embed()) {
                    wp_add_inline_script('oec-formacion', 'window.OEC_EMBED = true;', 'before');
                }
                // Agregar defer para no bloquear el render
                add_filter('script_loader_tag', function($tag, $handle) {
                    if ($handle === 'oec-frontend' || $handle === 'oec-formacion') {
                        return str_replace(' src=', ' defer src=', $tag);
                    }
                    return $tag;
                }, 10, 2);
            });

            // CSS/JS de [oec-list]: en cualquier página que lo use (has_shortcode, no
            // is_page(): se puede pegar en cualquier página, varias veces). Con page
            // builders el shortcode no está en post_content — ahí lo encola scope()
            // al renderizar.
            add_action('wp_enqueue_scripts', function() {
                global $post;
                if ($post && has_shortcode($post->post_content, 'oec-list')) $this->enqueue_list_assets();
            });

            // Desactivar wptexturize en la ficha: convierte " en “ ” y -- en –,
            // rompiendo la sintaxis Twig del cuerpo de [oec-content].
            add_filter('no_texturize_shortcodes', function($shortcodes) {
                $shortcodes[] = 'oec-content';
                return $shortcodes;
            });
        }

        /**
         * Envoltorio de la salida de [oec-list]: le da a css/oec-formaciones.css UNA raíz
         * segura (.oec-scope) sobre la que aplicar su capa de aislamiento del tema, y lleva
         * el color de marca como variable CSS (--oec-brand) en el propio elemento — así no
         * depende de ningún <style> en el <head> ni de en qué punto de la página se imprima.
         */
        private function scope($html) {
            // Encolado "tardío" como red de seguridad: con page builders (Elementor, algunos modos
            // de Divi) el shortcode NO está en post_content (vive en metadatos del builder), así que
            // el has_shortcode() de wp_enqueue_scripts no lo ve y la página quedaba sin CSS/JS.
            // Encolar acá, en el momento en que el shortcode realmente se renderiza, hace que
            // WordPress los imprima igual (en el footer). Si ya estaban encolados, no duplica nada.
            $this->enqueue_list_assets();
            if (trim((string) $html) === '') return '';
            $brand = sanitize_hex_color(get_option('oec_brand_color', '#a435f0')) ?: '#a435f0';
            return '<div class="oec-scope" style="--oec-brand:' . esc_attr($brand) . '">' . $html . '</div>';
        }

        /** CSS/JS de [oec-list] (+ íconos). Idempotente. Las tiras del tema oec-wp-theme también los usan. */
        public function enqueue_list_assets() {
            static $done = false;
            if ($done) return;
            $done = true;
            $css_path = plugin_dir_path(dirname(__FILE__)) . 'css/oec-formaciones.css';
            $js_path  = plugin_dir_path(dirname(__FILE__)) . 'js/oec-formaciones.js';
            // Mismo handle que usa oec-wp-theme: si el tema ya lo encola, se carga una sola vez.
            wp_enqueue_style('bootstrap-icons', 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css', [], null);
            wp_enqueue_style('oec-formaciones', plugin_dir_url(dirname(__FILE__)) . 'css/oec-formaciones.css', [], file_exists($css_path) ? filemtime($css_path) : '1.0');
            wp_enqueue_script('oec-formaciones', plugin_dir_url(dirname(__FILE__)) . 'js/oec-formaciones.js', [], file_exists($js_path) ? filemtime($js_path) : '1.0', true);
            add_filter('script_loader_tag', function ($tag, $handle) {
                return $handle === 'oec-formaciones' ? str_replace(' src=', ' defer src=', $tag) : $tag;
            }, 10, 2);
        }

        /**
         * Resuelve una URL "de este sitio" escrita en un atributo de shortcode
         * (more-url="/formaciones?..."). Una ruta que empieza con UNA sola "/" es
         * relativa a la raíz del DOMINIO, y en un multisite por subdirectorio
         * (oec-test.local/es/) eso apunta afuera del subsitio → 404. Acá se la ancla
         * al sitio actual con home_url(): "/formaciones" → "https://sitio/es/formaciones".
         * Se deja intacto: lo vacío, una URL absoluta, una protocol-relative
         * ("//cdn..."), un "#ancla" o una ruta sin "/" inicial. Si la ruta YA trae el
         * prefijo del subsitio ("/es/formaciones"), no se lo duplica.
         */
        private function resolve_site_url($url) {
            $url = trim((string) $url);
            if ($url === '' || $url[0] !== '/' || (isset($url[1]) && $url[1] === '/')) return $url;

            $home   = wp_parse_url(home_url());
            $prefix = rtrim($home['path'] ?? '', '/'); // "/es" o ""
            if ($prefix !== '' && preg_match('#^' . preg_quote($prefix, '#') . '(?:[/?\#]|$)#', $url)) {
                $origin = $home['scheme'] . '://' . $home['host'] . (isset($home['port']) ? ':' . $home['port'] : '');
                return $origin . $url;
            }
            return home_url($url);
        }

        /**
         * Atributos de [oec-list] que pasan directo como filtro a la API (izquierda: nombre
         * en el shortcode; derecha: query param real de la API). No se validan contra una
         * lista fija de valores: se mandan tal cual, así no hay que tocar el plugin si la
         * API suma un valor nuevo.
         */
        const LIST_FILTER_MAP = [
            'type'          => 'type',           // Curso, Webinar, etc.
            'enrollment'    => 'enrollment',     // opened | closed
            'subject-id'    => 'subject-id',     // temática — varias separadas por coma = AND (todas a la vez)
            'from-date'     => 'from_date',      // sobre fecha de inicio: YYYY-MM-DD, this-month, next-month
            'to-date'       => 'to_date',        // YYYY-MM-DD, this-month, next-month, month-after-next
            'search'        => 'search-term',
            'order'         => 'order',          // start_date | enrollment_end | published_date (vacío = orden sugerido)
            'synchronicity' => 'synchronicity',  // SYNC | MIXED | ASYNC | ASYNC-F
            'modality'      => 'modality',       // ONLINE | ONSITE | BLEND
        ];

        /** Tope de formaciones por [oec-list]: es para vidrieras chicas, no un catálogo. */
        const LIST_MAX = 24;

        /**
         * Varios [oec-list] en una misma página (ej. 3-4 tiras en una landing): sin esto
         * cada uno pide su listado a la API cuando le toca renderizarse, uno tras otro. Acá
         * se leen del post_content ANTES de renderizar (template_redirect), se calcula el
         * MISMO endpoint que va a pedir cada uno (prepare_list()) y se piden todos juntos
         * en paralelo (OEC_Api::fetch_many()); cada shortcode encuentra después su dato en
         * memoria. Es solo una optimización: si algo falla, el shortcode lo pide él mismo.
         * Con un solo listado no hace nada.
         */
        public function prefetch_page() {
            if (is_admin() || !is_singular()) return;
            $post = get_queried_object();
            if (!($post instanceof WP_Post) || strpos($post->post_content, '[oec-list') === false) return;
            if (!preg_match_all('/' . get_shortcode_regex(['oec-list']) . '/', $post->post_content, $matches, PREG_SET_ORDER)) return;

            $jobs = [];
            foreach ($matches as $m) {
                if ($m[1] === '[' && $m[6] === ']') continue; // [[oec-list]] escapado: no se ejecuta
                $raw      = shortcode_parse_atts($m[3]);
                if (is_array($raw) && trim((string) ($raw['filtros'] ?? '')) !== '') continue; // usa el catálogo, no la API
                $endpoint = $this->prepare_list(is_array($raw) ? $raw : [])['endpoint'];
                $jobs[$endpoint] = ['key' => 'oec_cache_pg_' . md5($endpoint), 'kind' => 'paginated', 'endpoint' => $endpoint, 'ttl' => 21600];
            }
            if (count($jobs) < 2) return;
            OEC_Api::fetch_many(array_values($jobs), 'Prefetch de listados [oec-list]');
        }

        /**
         * Atributos resueltos + endpoint de la API de un [oec-list]. Separado de
         * render_list() para que prefetch_page() calcule exactamente el mismo endpoint.
         */
        private function prepare_list($atts) {
            $defaults = [
                'layout'             => 'grid', // grid (todas visibles) | scroll (tira horizontal con flechas)
                'limit'              => '',     // cuántas formaciones (1 a LIST_MAX)
                'title'              => '',     // <h2> opcional arriba
                'more-url'           => '',     // link "ver todas" opcional
                'countdown'          => 'no',   // yes = cuenta regresiva del cierre de inscripción (si faltan ≤15 días)
                'trainings-per-page' => '',     // nombre viejo de "limit", se sigue aceptando
            ];
            foreach (self::LIST_FILTER_MAP as $attr_key => $api_key) {
                $defaults[$attr_key] = '';
            }
            $atts = shortcode_atts($defaults, $atts, 'oec-list');

            $atts['layout'] = $atts['layout'] === 'scroll' ? 'scroll' : 'grid';
            $limit = $atts['limit'] !== '' ? $atts['limit'] : $atts['trainings-per-page'];
            $limit = $limit !== '' ? intval($limit) : ($atts['layout'] === 'scroll' ? 10 : 6);
            $atts['limit'] = min(self::LIST_MAX, max(1, $limit));

            list($atts['from-date'], $atts['to-date']) = $this->resolve_relative_dates(trim($atts['from-date']), trim($atts['to-date']));

            $params = [
                'inc-reviews' => 1,              // estrellas de cada tarjeta (hace más lenta la respuesta de la API, ver CLAUDE.md)
                'relevance'   => 0,
                'pagination'  => $atts['limit'], // en la API, "pagination" es el TAMAÑO de página
                'pg'          => 1,
            ];
            foreach (self::LIST_FILTER_MAP as $attr_key => $api_key) {
                $value = trim((string) $atts[$attr_key]);
                if ($value !== '') $params[$api_key] = $value;
            }

            return ['atts' => $atts, 'endpoint' => 'trainings?' . http_build_query($params, '', '&')];
        }

        public function render_list($atts) {
            if (is_array($atts) && trim((string) ($atts['filtros'] ?? '')) !== '') {
                return oec_debug_time('Shortcode [oec-list filtros]', function () use ($atts) {
                    return $this->render_filtered_list($atts);
                });
            }
            $prepared = $this->prepare_list($atts);
            $atts     = $prepared['atts'];
            $endpoint = $prepared['endpoint'];

            $rows = oec_debug_time('Shortcode [oec-list]: API trainings', function () use ($endpoint) {
                return OEC_Api::call_paginated($endpoint)['data'];
            }, function ($r) { return (is_array($r) ? count($r) : 0) . ' formaciones'; });
            $rows = is_array($rows) ? array_slice($rows, 0, $atts['limit']) : [];

            return oec_debug_time('Shortcode [oec-list]: HTML', function () use ($rows, $atts) {
                return $this->list_html($rows, $atts);
            });
        }

        /**
         * HTML de un [oec-list]. Todo el markup es del plugin (no hay plantilla que pegue
         * cada sitio): así se puede blindar contra cualquier tema (ver la capa de
         * aislamiento de css/oec-formaciones.css) y todos los sitios reciben las mejoras.
         */
        private function list_html(array $rows, array $atts) {
            $is_scroll = $atts['layout'] === 'scroll';
            $more_url  = $this->resolve_site_url($atts['more-url']);
            $title     = $atts['title'] !== '' ? '<h2 class="oec-list-title">' . esc_html($atts['title']) . '</h2>' : '';

            if (!$rows) {
                // Una tira vacía no se muestra (es una vidriera: mejor nada que un hueco); una
                // grilla avisa, porque suele ser el contenido principal de la página.
                if ($is_scroll) return '';
                return '<section class="oec-list oec-list--grid">' . $title . '<p class="oec-empty-title">No hay formaciones disponibles en este momento.</p></section>';
            }

            $rows      = $this->normalize_dates($rows);
            $countdown = $atts['countdown'] === 'yes';
            $cards     = '';
            foreach ($rows as $row) {
                if (is_array($row)) $cards .= $this->card_html($row, $countdown);
            }

            if ($is_scroll) {
                $more = $more_url ? '<a class="oec-scroll-more" href="' . esc_url($more_url) . '" aria-label="Ver todas las formaciones"><i class="bi bi-arrow-right"></i></a>' : '';
                return '<section class="oec-list oec-list--scroll">' . $title
                    . '<div class="oec-scroll-wrapper">'
                    . '<button type="button" class="oec-scroll-arrow oec-scroll-arrow-left" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>'
                    . '<div class="oec-scroll-track">' . $cards . $more . '</div>'
                    . '<button type="button" class="oec-scroll-arrow oec-scroll-arrow-right" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></button>'
                    . '</div></section>';
            }

            $more = $more_url ? '<div class="oec-list-more"><a class="oec-list-more-link" href="' . esc_url($more_url) . '">Ver todas las formaciones <i class="bi bi-arrow-right"></i></a></div>' : '';
            return '<section class="oec-list oec-list--grid">' . $title . '<div class="oec-grid">' . $cards . '</div>' . $more . '</section>';
        }

        /**
         * Tarjeta de una formación. Mismas clases que las tarjetas de oec-wp-theme
         * (oec_formacion_card(), inc/tiras.php), que usan este mismo CSS/JS.
         * Las fechas ya vienen normalizadas a la hora del sitio (normalize_dates()).
         */
        private function card_html(array $row, $countdown) {
            $now      = time();
            $end_ts   = !empty($row['enrollment_end']) ? strtotime($row['enrollment_end']) : 0;
            $start_ts = !empty($row['start']) ? strtotime($row['start']) : 0;
            $closed   = $end_ts && $end_ts < $now;
            $is_async = in_array($row['synchronicity'] ?? '', ['ASYNC', 'ASYNC-F'], true);

            if ($is_async && !$closed) {
                list($fecha_clase, $fecha_icono, $fecha_tipo) = ['fecha-async', 'bi-infinity', 'async'];
            } elseif ($closed) {
                list($fecha_clase, $fecha_icono, $fecha_tipo) = ['fecha-cerrada', 'bi-lock', 'cerrada'];
            } elseif ($start_ts && self::site_date('Ymd', $start_ts) > self::site_date('Ymd', $now)) {
                list($fecha_clase, $fecha_icono, $fecha_tipo) = ['fecha-inicio', 'bi-calendar3', 'inicio'];
            } else {
                // Ya empezó pero la inscripción sigue abierta → se muestra el cierre.
                list($fecha_clase, $fecha_icono, $fecha_tipo) = ['fecha-cierre', 'bi-calendar-check', 'cierre'];
            }

            $modality_raw = (string) ($row['modality'] ?? '');
            $modality     = strpos($modality_raw, 'BLEND') !== false ? 'Mixta' : self::capitalize($modality_raw);
            $sync         = ['SYNC' => 'Sincrónica', 'MIXED' => 'Mixta', 'ASYNC-F' => 'Asincrónica c/foros'][$row['synchronicity'] ?? ''] ?? 'Asincrónica';
            $type         = self::plain($row['type'] ?? '');
            $edition      = intval($row['edition_number'] ?? 0);
            $rev_count    = intval($row['reviews_summary']['count'] ?? 0);
            $rev_avg      = (float) ($row['reviews_summary']['average'] ?? 0);
            $title        = self::plain($row['title'] ?? '');
            // El listado de la API trae la organización sin "data" ({id, name, slug…}); se aceptan las dos formas.
            $org          = self::plain($row['organization']['data']['name'] ?? $row['organization']['name'] ?? '');
            $image_file   = basename((string) wp_parse_url((string) ($row['image'] ?? ''), PHP_URL_PATH));
            $url          = get_site_url() . '/formacion/' . ($row['slug'] ?? '');

            $badges = [];
            foreach (['great_lecturers' => 'Docentes Destacados', 'great_topic' => 'Temática Destacada', 'great_organizer' => 'Organizador Líder', 'great_certification' => 'Certificación Oficial', 'great_price' => 'Mejor Precio'] as $key => $label) {
                if (!empty($row[$key])) $badges[] = '<div class="oec-badge-item">' . esc_html($label) . '</div>';
            }

            $h  = '<a href="' . esc_url($url) . '" class="oec-card' . ($closed ? ' enrollment-closed' : '') . '">';
            $h .= '<div class="oec-image-wrapper"><div class="oec-badges-container">' . implode('', $badges) . '</div>';
            if ($image_file !== '') {
                $img = 'https://imgrsize.oe-img.center/campus/capacitacion/imagen/' . rawurlencode($image_file) . '?w=640&q=89';
                $h  .= '<img src="' . esc_url($img) . '" class="oec-image" alt="' . esc_attr($title) . '" loading="lazy">';
            }
            $h .= '</div>';

            $h .= '<div class="oec-body">';
            $h .= '<div class="oec-title">' . esc_html(self::cut($title, 100)) . '</div>';
            if ($org !== '') {
                $h .= '<div class="oec-organization"><i class="bi bi-building"></i> ' . esc_html(self::cut($org, 35)) . '</div>';
            }
            $h .= '<div class="oec-description-container"><div class="oec-description">' . esc_html(self::plain($row['short_description'] ?? '')) . '</div></div>';
            $h .= '<div class="oec-grid-reviews">';
            if ($rev_count > 0) {
                $h .= '<div class="oec-stars-container"><div class="oec-stars" style="width:' . esc_attr(round($rev_avg * 20, 2)) . '%"></div></div>';
                $h .= '<span class="oec-stars-average">' . esc_html(number_format($rev_avg, 1, ',', '.')) . '</span>';
                $h .= '<span class="oec-cant-reviewers' . ($rev_count > 30 ? ' destacado-review' : '') . '">(' . $rev_count . ' opiniones)</span>';
            } else {
                $h .= '<div class="oec-new-label">Nueva formación</div>';
            }
            $h .= '</div></div>';

            $h .= '<div class="oec-footer"><div class="oec-footer-top"><div class="oec-tags-container">' . esc_html(self::capitalize($type));
            if ($edition > 0) {
                $h .= '<span class="separador">•</span><span class="' . ($edition > 5 ? 'destacado-edicion' : '') . '">' . $edition . 'ª ed</span>';
            }
            if ($modality !== '') $h .= '<span class="separador">•</span> ' . esc_html($modality);
            $h .= '<span class="separador">•</span> ' . esc_html($sync) . '</div></div>';

            $h .= '<div class="oec-footer-bottom"><div class="oec-start-date ' . $fecha_clase . '"><i class="bi ' . $fecha_icono . '"></i>';
            if ($fecha_tipo === 'async') {
                $h .= '<span class="fecha-texto">Comienza cuando quieras</span>';
            } elseif ($fecha_tipo === 'cerrada') {
                $h .= '<span class="fecha-texto">Inscripciones cerradas</span>';
            } else {
                $is_inicio = $fecha_tipo === 'inicio';
                $h .= '<div class="fecha-contenedor"><span class="fecha-valor">' . esc_html(self::format_date_es($is_inicio ? $row['start'] : $row['enrollment_end'])) . '</span>'
                    . '<span class="fecha-etiqueta">' . ($is_inicio ? 'Fecha de inicio' : 'Cierre de inscripciones') . '</span></div>';
            }
            $h .= '</div><div class="oec-btn-fake">Ver ' . esc_html($type !== '' ? $type : 'formación') . '</div></div>';

            if ($countdown && !$is_async && !$closed && $end_ts) {
                // El JS lo muestra recién cuando faltan 15 días o menos (ver js/oec-formaciones.js).
                $h .= '<div class="oec-countdown" date="' . esc_attr(gmdate('c', $end_ts)) . '">'
                    . '<div class="oec-cd-unit oec-cd-days"><span class="oec-cd-num" data-unit="d">00</span><span class="oec-cd-label">Días</span></div>'
                    . '<div class="oec-cd-unit"><span class="oec-cd-num" data-unit="h">00</span><span class="oec-cd-label">Hs</span></div>'
                    . '<div class="oec-cd-unit"><span class="oec-cd-num" data-unit="m">00</span><span class="oec-cd-label">Min</span></div>'
                    . '<div class="oec-cd-unit"><span class="oec-cd-num" data-unit="s">00</span><span class="oec-cd-label">Seg</span></div>'
                    . '</div>';
            }
            $h .= '</div></a>';
            return $h;
        }

        /** Texto plano de un campo de la API: sin HTML, con las entidades decodificadas (se escapa al imprimir). */
        private static function plain($s) {
            $s = html_entity_decode(wp_strip_all_tags((string) $s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return trim(preg_replace('/\s+/u', ' ', str_replace("\xc2\xa0", ' ', $s)));
        }

        private static function cut($s, $max) {
            return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 3)) . '...' : $s;
        }

        /** Como el filtro capitalize de Twig: primera letra en mayúscula, el resto en minúscula. */
        private static function capitalize($s) {
            $s = mb_strtolower((string) $s);
            return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
        }

        /**
         * "this-month" / "next-month" → primer y último día de ese mes (YYYY-MM-DD), para
         * no tener que editar una fecha fija a mano cada mes. to-date acepta además
         * "this-month" / "next-month" / "month-after-next" → ÚLTIMO día de ese mes. Cualquier
         * otro valor (fecha literal, o vacío) pasa sin tocar.
         */
        private function resolve_relative_dates($from, $to) {
            $meses_adelante = ['this-month' => 0, 'next-month' => 1, 'month-after-next' => 2];
            $ultimo_dia = function ($meses) {
                $dt = new DateTime('first day of this month', wp_timezone());
                if ($meses > 0) $dt->modify('+' . $meses . ' month');
                return $dt->format('Y-m-t');
            };
            if (isset($meses_adelante[$to])) {
                $to = $ultimo_dia($meses_adelante[$to]);
            }
            if (!isset($meses_adelante[$from])) {
                return [$from, $to];
            }
            $dt = new DateTime('first day of this month', wp_timezone());
            if ($meses_adelante[$from] > 0) {
                $dt->modify('+' . $meses_adelante[$from] . ' month');
            }
            $computed_from = $dt->format('Y-m-01');
            $computed_to   = $dt->format('Y-m-t');
            return [$computed_from, $to !== '' ? $to : $computed_to];
        }

        public function render_content($atts, $content = null) {
            preg_match('/t-[a-zA-Z0-9]{14}/', $_SERVER['REQUEST_URI'], $matches);
            $id = !empty($matches[0]) ? $matches[0] : '';

            if (!$id) return "ID de formación no encontrado en la URL.";

            $full_url    = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
            $current_url = strtok($full_url, '?');
            $brand_color = get_option('oec_brand_color', '#a435f0');

            // Plantillas pegadas con versiones anteriores del plugin: se ponen al día al vuelo.
            $content = $this->upgrade_template($content);

            // Formación + reviews + resumen + color dominante: todo sale de acá,
            // compartido con la metadata de SEO de wp_head (oec_get_page_bundle(),
            // en oec-main.php). Esa función memoiza el resultado dentro del mismo
            // request y dispara el batch en paralelo bien temprano — wp_head
            // corre antes que este shortcode, así que para cuando llegamos acá
            // ya está todo resuelto, sin pedir nada de nuevo.
            $bundle             = oec_get_page_bundle();
            $data               = $bundle['data'];
            $reviews_data       = $bundle['reviews'];
            $reviews_summary    = $bundle['summary'];
            $dominant_color     = $bundle['dominant_color'];
            $dominant_color_css = $bundle['dominant_color_css'];
            self::$video_community = (string) ($data['community'] ?? '');

            // Seleccionar hasta 5 reviews destacadas
            $reviews_top = [];
            if (!empty($reviews_data['reviews'])) {
                foreach ($reviews_data['reviews'] as $review) {
                    if (count($reviews_top) >= 5) break;
                    if (
                        $review['rating'] >= 4 &&
                        $review['author']['image'] !== '/img/user-default.jpg' &&
                        strlen($review['comment']) >= 50
                    ) {
                        $reviews_top[] = $review;
                    }
                }
            }

            // Formaciones similares con inscripción abierta — solo se pide si
            // ESTA formación tiene las inscripciones cerradas (mismo cálculo que
            // "openEnrollment" en el Twig, pero acá hace falta en PHP porque
            // dispara una llamada de red). Con inscripciones abiertas no tiene
            // sentido gastar la llamada: nunca se muestran.
            // La parte AAAA-MM-DD de la API es el día de cierre, y cierra al terminar
            // ese día en la hora del sitio (ver normalize_dates()): con date() (UTC)
            // se daba por cerrada 3 horas antes en Argentina.
            $openEnrollment = !empty($data['enrollment_end'])
                && substr((string) $data['enrollment_end'], 0, 10) >= current_time('Y-m-d');
            // Solo en una comunidad propia de OEC (lista de dominios OEC_CREDITS_ALLOWED_DOMAINS) y
            // nunca en la ficha incrustada: en el sitio de un socio no se le ofrecen al visitante
            // formaciones de otros organizadores.
            $embed      = function_exists('oec_is_embed') && oec_is_embed();
            $own_site   = function_exists('oec_credits_system_enabled') && oec_credits_system_enabled();
            $similar    = ($openEnrollment || $embed || !$own_site) ? [] : $this->get_similar_open_trainings($data);
            // Canales de contacto (formulario / WhatsApp / chat con IA): ver oec_contact_channels().
            $contact = function_exists('oec_contact_channels') ? oec_contact_channels($data, $embed, $openEnrollment) : null;
            if (class_exists('OEC_Visits')) OEC_Visits::set_page($data, $embed); // v1.5.47: contador de visitas
            // v1.5.26: el chat de Lead Journey (sitios de socios) necesita la ficha y su link de inscripción (el mismo del botón).
            if (class_exists('OEC_Journey_Chat') && !$embed) {
                $in_comm = function_exists('oec_is_community_site') && oec_is_community_site($data['community'] ?? '');
                // v1.5.31: en el chat del sitio la persona sigue en el sitio del socio, con o sin la atribución paga: el botón
                // "Inscribirme" va al checkout de su subdominio. La atribución decide solo email y WhatsApp (Lead Journey).
                OEC_Journey_Chat::set_page($data, $in_comm ? ($data['register_url'] ?? '') : ($data['register'] ?? ''), $openEnrollment);
            }

            // Ficha incrustada en el sitio de un socio ($embed, ver oec_is_embed()): inscripción con
            // el link del socio (data.register), sin breadcrumb, y las demás fichas también incrustadas.
            $output = oec_debug_time('Shortcode: render Twig', function () use ($contact, $embed, $content, $data, $current_url, $brand_color, $dominant_color, $dominant_color_css, $reviews_top, $reviews_data, $reviews_summary, $similar) {
                return $this->process_twig($content, [
                'data'    => $data,
                'similar' => $similar,
                'extra' => [
                    'current_url'         => $current_url,
                    // ¿Estamos en la comunidad dueña de la formación? (solo dominio, ver oec_is_community_site()).
                    'in_community'        => !$embed && function_exists('oec_is_community_site') && oec_is_community_site($data['community'] ?? ''),
                    'embedded'            => $embed,
                    // Landing de la organización en ESTE sitio (vacío si el sitio no la tiene, ver organization_url()).
                    'org_url'             => $this->organization_url($data),
                    // Hasta cuándo hay acceso al campus (access_info()): lo usan "¿Cómo son los horarios…?",
                    // su respuesta del FAQPage y el bullet "Acceso extendido".
                    'access'              => self::access_info($data),
                    'brand_color'         => $brand_color,
                    'detail_url'          => get_site_url() . ($embed ? '/formacion-incrustada/' : '/formacion/'),
                    'equipo_oec'          => get_option('oec_equipo_ventas', '1') === '1',
                    'ventas_whatsapp'     => get_option('oec_ventas_whatsapp', ''),
                    'ventas_email'        => get_option('oec_ventas_email', ''),
                    'dominant_color'      => $dominant_color,
                    'dominant_color_css'  => $dominant_color_css,
                    'ajax_nonce'          => class_exists('OEC_Ajax') ? OEC_Ajax::token() : wp_create_nonce('oec_ajax'), // dura días: ver OEC_Ajax::token()
                    // v1.5.31: también en un socio con el chat de Lead Journey: el recuadro muestra los descuentos de la
                    // edición (se los pide a Lead Journey, OEC_Ajax::oec_list_coupons_ajax) y el canje se hace en el chat.
                    'credits_enabled'     => !$embed && ((function_exists('oec_credits_system_enabled') && oec_credits_system_enabled())
                                              || (class_exists('OEC_Journey_Chat') && OEC_Journey_Chat::active())),
                    // ¿El sitio tiene chat con IA? Lo dice el tema (oec-wp-theme) por este filtro; un
                    // sitio de socio o la ficha incrustada no lo tienen y ofrecen WhatsApp.
                    'chat_ia'             => !$embed && (bool) apply_filters('oec_chat_ia_available', false),
                    // v1.5.21: "Tu consulta" en el formulario, solo si Lead Journey responde las consultas (token + interruptor).
                    // v1.5.27: también en el sitio de un socio con el chat de Lead Journey (la consulta va a su Worker).
                    // v1.5.49: y cuando el formulario va al email del socio (NO, con "Email de contacto"): la consulta le llega
                    // en el email y queda en Lead Journey (OEC_Ajax, rama 'partner').
                    'consulta_ia'         => (!$embed && ((get_option('oec_journey_consulta', '0') === '1' && class_exists('OEC_Ajax') && OEC_Ajax::journey_token() !== '')
                        || (class_exists('OEC_Journey_Chat') && OEC_Journey_Chat::active())))
                        || (($contact['form'] ?? '') === 'partner' && !empty($contact['email'])),
                    // Sin el email de destino: el Twig solo necesita saber qué mostrar.
                    'contact'             => $contact ? array_diff_key($contact, ['email' => 1]) : ['form' => 'crm', 'whatsapp' => '5493512584960', 'chat' => false, 'csm' => true, 'wa_partner' => false],
                    // Mismos ítems que el BreadcrumbList JSON-LD (oec-main.php): el hero los muestra visibles.
                    'breadcrumb'          => !$embed && function_exists('oec_training_breadcrumb_items') ? oec_training_breadcrumb_items($data) : [],
                ],
                'reviews' => [
                    'top'        => $reviews_top,
                    'all'        => $reviews_data['reviews'] ?? [],
                    'pagination' => $reviews_data['pagination'] ?? [],
                    'summary'    => $reviews_summary,
                ],
                ]);
            });

            // El JSON-LD Course ahora sale del <head> (oec_course_jsonld(), oec-main.php, con
            // wp_json_encode). Las plantillas pegadas antes de v1.4.2 todavía traen el suyo armado
            // en Twig: se saca acá para no declarar dos Course distintos en la misma página.
            $output = preg_replace('#<script type="application/ld\+json">\s*\{\s*"@context":\s*"https://schema\.org",\s*"@type":\s*"Course".*?</script>#s', '', (string) $output, 1);

            // Plantillas pegadas antes de v1.4.7 (no hace falta volver a pegarlas):
            // - el preload del hero lo imprime oec_hero_preload() en el <head>; el del Twig elegía
            //   otra variante que la que pinta el CSS y la imagen se bajaba dos veces.
            $output = preg_replace('#<link rel="preload" as="image"\s+href="https://imgrsize\.oe-img\.center/campus/capacitacion/imagen/[^"]*"\s+imagesrcset="[^"]*"\s+imagesizes="[^"]*">\s*#', '', $output, 1);
            // - preconnect a jsdelivr solo si los íconos salen de ahí (con oec-wp-theme van en el sitio).
            $bi = wp_styles()->registered['bootstrap-icons'] ?? null;
            if (!$bi || false === strpos((string) $bi->src, 'jsdelivr')) {
                $output = preg_replace('#<link rel="preconnect" href="https://cdn\.jsdelivr\.net">\s*#', '', $output, 1);
            }
            // Plantillas pegadas antes de v1.4.34: las APIs se piden con fetch (CORS), y una conexión
            // abierta sin crossorigin no les sirve (Lighthouse: "conexión previa no utilizada"). El
            // reproductor de Vimeo ahora carga recién al hacer click: su preconnect sobra.
            $output = preg_replace('#<link rel="preconnect" href="(https://api\.(?:onlineeducation\.center|g-se\.com))">#', '<link rel="preconnect" href="$1" crossorigin>', $output);
            $output = preg_replace('#<link rel="preconnect" href="https://player\.vimeo\.com">\s*#', '', $output, 1);
            // - enlaces rastreables: los atajos del hero (.scroll-link) no tenían href. El JS ya
            //   cancela la navegación.
            $output = preg_replace_callback('/<a\b(?![^>]*\bhref=)([^>]*\bscroll-link\b[^>]*\bwhere="([a-z0-9_-]+)"[^>]*)>/i', fn($m) => '<a href="#' . $m[2] . '"' . $m[1] . '>', $output);

            // Microdatos (itemscope/itemtype/itemprop) de la plantilla: estaban sueltos (Review sin
            // itemReviewed, Person/Syllabus fuera de un Course, ImageObject con el título) y el Rich
            // Results Test los marcaba inválidos. Todo eso ya lo declara el JSON-LD del Course
            // (oec_course_jsonld), que es la única fuente.
            $output = preg_replace('/\s(?:itemscope(?:="[^"]*")?|itemtype="[^"]*"|itemprop="[^"]*")/', '', $output);

            // Las cuentas regresivas (.oec-countdown) arrancan ocultas y updateCountdowns()
            // (oec-formacion.js) las muestra si faltan 15 días o menos: en la barra fija de
            // celular eso la hacía crecer una fila al cargar (CLS ~0,05 en Lighthouse). Con la
            // fecha en el HTML ya se sabe acá: salen visibles de entrada. Si una versión cacheada
            // queda "oculta" y entretanto cruza los 15 días, el JS la muestra como antes.
            $output = preg_replace_callback('/<div class="oec-countdown([^"]*)" date="([^"]+)"/', function ($m) {
                $end = strtotime(html_entity_decode($m[2]));
                if (!$end || floor(max(0, $end - time()) / DAY_IN_SECONDS) > 15) return $m[0];
                return '<div class="oec-countdown' . $m[1] . '" style="display:flex" date="' . $m[2] . '"';
            }, $output);

            $cls = [];
            if ($contact) {
                if (!$contact['form']) $cls[] = 'oec-c-no-form';
                if (!$contact['csm']) $cls[] = 'oec-c-no-csm';
                if (!$contact['form'] && !$contact['whatsapp'] && !$contact['chat']) $cls[] = 'oec-c-none';
            }
            return $this->full_bleed_wrap($output, $dominant_color_css, implode(' ', $cls));
        }

        /**
         * Primer token de "wpgroup" que sirve como subject-id real. El campo
         * mezcla temática y tags de campaña en cualquier orden (ej. "mundial2026
         * hot-gse2026 marzoal50-2026 nutricion-deportiva") — los tags de campaña
         * siempre traen un año/número pegado, la temática real nunca. Saltear
         * los que tengan un dígito alcanza para encontrar la temática sin
         * mantener una lista hardcodeada de campañas.
         */
        /**
         * Hasta cuándo hay acceso a la formación en el campus de OEC (regla de Mario, 2026-11-05):
         * - SYNC / MIXED: un año después del fin del último módulo (fecha exacta; un 29/02 pasa al 28/02).
         * - ASYNC / ASYNC-F: un año desde la inscripción de cada alumno (no hay fecha única).
         * - LMS externo (mkp_only): se cursa en el campus del socio, no aplica → todo vacío.
         * Si la coordinación escribió algo en "metodología" (data.methodology), se aclara que manda lo que
         * diga ahí; si viene vacío, no se nombra (no habría nada "más arriba").
         * @return array until (fecha legible o ''), html (párrafo del acordeón), text (lo mismo sin HTML, para
         *               el FAQPage) y short (bullet "Acceso extendido"). Todo '' si no aplica.
         */
        public static function access_info($data) {
            $empty = ['until' => '', 'html' => '', 'text' => '', 'short' => ''];
            if (!is_array($data) || !empty($data['mkp_only'])) return $empty;

            $sync  = strtoupper((string) ($data['synchronicity'] ?? ''));
            $async = in_array($sync, ['ASYNC', 'ASYNC-F'], true);
            $has_coord = trim(html_entity_decode(wp_strip_all_tags((string) ($data['methodology'] ?? '')), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") !== '';
            // En la página el texto de la coordinación está "más arriba"; en el FAQPage va justo antes, sin "arriba".
            $coord  = $has_coord ? ', salvo que la coordinación indique otra fecha más arriba' : '';
            $coordT = $has_coord ? ', salvo que la coordinación indique otra fecha' : '';
            $todo  = 'asegúrate de rendir las evaluaciones pendientes y de descargar el material y tus certificados: después ya no vas a poder ingresar a la formación.';

            if ($async) {
                $lead = 'Acceso al campus durante un año desde tu inscripción';
                return [
                    'until' => '',
                    'html'  => '<strong>' . $lead . '</strong>' . esc_html($coord) . '. Antes de que se cumpla ese año, ' . esc_html($todo),
                    'text'  => $lead . $coordT . '. Antes de que se cumpla ese año, ' . $todo,
                    'short' => 'Tendrás acceso al campus durante un año desde el día en que te inscribas.',
                ];
            }

            // Fin del último módulo (en la API coincide con data.end; se toma el más tardío por las dudas).
            $ends = [];
            foreach ((array) ($data['modules']['data'] ?? []) as $m) {
                if (!empty($m['end'])) $ends[] = (string) $m['end'];
            }
            if (!empty($data['end'])) $ends[] = (string) $data['end'];
            $last = null;
            foreach ($ends as $e) {
                try { $dt = new \DateTime($e, wp_timezone()); } catch (\Exception $ex) { continue; }
                $dt->setTimezone(wp_timezone());
                if (!$last || $dt > $last) $last = $dt;
            }
            if (!$last) return $empty;

            [$y, $mo, $d] = array_map('intval', explode('-', $last->format('Y-m-d')));
            $y++;
            if ($mo === 2 && $d === 29 && !checkdate(2, 29, $y)) $d = 28;
            $until = self::format_date_es(sprintf('%04d-%02d-%02d', $y, $mo, $d));
            $lead  = 'Acceso al campus hasta el ' . $until;
            $why   = ', un año después de que termine el último módulo%s. Antes de esa fecha, ';
            return [
                'until' => $until,
                'html'  => '<strong>' . esc_html($lead) . '</strong>' . esc_html(sprintf($why, $coord) . $todo),
                'text'  => $lead . sprintf($why, $coordT) . $todo,
                'short' => 'Tendrás acceso al campus hasta el ' . $until . ', un año después de que termine la formación.',
            ];
        }

        /**
         * URL de la landing de la organización que dicta la formación, en ESTE sitio:
         * {página "organizacion"}?slug={organization.data.slug} (la arma oec-wp-theme,
         * page-organizacion.php). El plugin también se instala en sitios sin ese tema, así
         * que solo se devuelve si el sitio tiene publicada una página con slug "organizacion";
         * si no, "" y la plantilla usa el link de antes ({comunidad}/es/socio/{id}).
         */
        private function organization_url($data) {
            $slug = sanitize_title($data['organization']['data']['slug'] ?? '');
            if ($slug === '') return '';
            $page = get_page_by_path('organizacion');
            if (!$page || $page->post_status !== 'publish') return '';
            return add_query_arg('slug', $slug, get_permalink($page));
        }

        private function extract_subject_id($wpgroup) {
            if (empty($wpgroup)) return null;
            foreach (preg_split('/\s+/', trim($wpgroup)) as $token) {
                if ($token !== '' && !preg_match('/\d/', $token)) {
                    return $token;
                }
            }
            return null;
        }

        /**
         * Hasta 10 formaciones de la misma temática (subject-id) que SÍ tengan
         * inscripción abierta — para ofrecer como alternativa cuando la
         * formación actual ya cerró la suya. Se cachea vía OEC_Api::call() como
         * cualquier otra llamada a la API (1 hora, por ser un listado).
         */
        private function get_similar_open_trainings($data) {
            $subjectId = $this->extract_subject_id($data['wpgroup'] ?? '');
            if (!$subjectId) return [];

            $endpoint = 'trainings?relevance=0&inc-reviews=1&subject-id=' . urlencode($subjectId);
            $results  = OEC_Api::call($endpoint);
            if (empty($results) || !is_array($results)) return [];

            $today   = current_time('Y-m-d'); // día del sitio, no UTC (ver normalize_dates())
            $similar = [];
            foreach ($results as $t) {
                if (($t['id'] ?? null) === ($data['id'] ?? null)) continue; // excluir la formación actual
                if (empty($t['enrollment_end']) || substr((string) $t['enrollment_end'], 0, 10) < $today) continue;
                $similar[] = $t;
                if (count($similar) >= 10) break;
            }
            return $similar;
        }

        /**
         * Envuelve el contenido en un div que ocupa el 100% del ancho de la ventana,
         * escapando cualquier contenedor limitado del tema activo.
         * Funciona con cualquier tema porque usa JavaScript para calcular el offset
         * real del elemento respecto al borde de la pantalla.
         */
        private function full_bleed_wrap($html, $dominant_color_css = 'rgb(248,250,252)', $classes = '') {
            $uid = 'oec-fb-' . substr(md5(microtime()), 0, 8);
            // (Hasta 1.4.30 había acá un script que reemplazaba el WhatsApp de OEC por el del socio en
            // toda la página según el switch de ventas. El número ahora lo decide oec_contact_channels().)
            $wa_script = '';
            $classes   = $classes !== '' ? ' class="' . esc_attr($classes) . '"' : '';

            // Ancho completo ("full bleed") sin importar el contenedor del tema:
            // - SIN transform (antes: left:50% + translateX(-50%)). Un ancestro con transform se
            //   vuelve el marco de referencia de todo lo position:fixed que tenga adentro — era la
            //   causa real de los íconos flotantes/paneles que aparecían a miles de px de pantalla.
            // - El script de abajo corre ANTES de que se pinte el contenido y mide la posición real
            //   del contenedor del tema y el ancho sin barra de scroll (documentElement.clientWidth):
            //   funciona aunque el contenedor no esté centrado (temas con sidebar) y no genera scroll
            //   horizontal en Windows (100vw incluye la barra de scroll). Sin JS, cae a la fórmula
            //   clásica calc(50% - 50vw), que asume contenedor centrado.
            // - overflow-x: clip (no visible, como antes) en html/body: evita cualquier scroll
            //   horizontal igual que el "overflow-x: hidden" que usan muchos temas, pero sin volver
            //   a body un contenedor de scroll (eso rompía el position:sticky de la columna de
            //   precios). "visible" destapaba desbordes del propio tema (menús fuera de pantalla).
            return <<<HTML
    <div id="{$uid}" class="oec-bleed-host">
        <style>
            .oec-bleed-host { position: relative !important; width: 100% !important; overflow: visible !important; }
            #oec-bleed-wrapper {
                position: relative !important;
                width: var(--oec-bleed-w, 100vw) !important;
                max-width: none !important;
                margin-left: var(--oec-bleed-ml, calc(50% - 50vw)) !important;
                margin-right: 0 !important;
                left: auto !important; right: auto !important; transform: none !important;
                overflow: visible !important;
            }
            html, body { overflow-x: clip !important; }
            .wp-block-post-title { display: none !important; }
        </style>
        <div id="oec-bleed-wrapper"{$classes}>
            <script>(function(){var w=document.getElementById('oec-bleed-wrapper');if(!w)return;function f(){var p=w.parentElement.getBoundingClientRect();w.style.setProperty('--oec-bleed-ml',(-p.left)+'px');w.style.setProperty('--oec-bleed-w',document.documentElement.clientWidth+'px');}f();window.addEventListener('resize',f);window.addEventListener('load',f);})();</script>
            {$html}
        </div>
    </div>{$wa_script}
    HTML;
        }

        /**
         * Fechas "de calendario" de la API → instantes reales en la zona
         * horaria del sitio (Ajustes > Generales).
         *
         * La API manda días sueltos como si fueran instantes UTC, y no siempre
         * igual: el cierre de inscripción de un mismo curso llega como
         * 2026-09-24T00:00:00+00:00 en los listados y 2026-09-24T23:59:59+00:00
         * en la ficha. Para el negocio significa "la inscripción cierra al
         * TERMINAR el 24" en la hora del sitio. Leídos tal cual, el countdown
         * terminaba el 23 a las 21:00 (hora argentina) y el template daba la
         * inscripción por cerrada desde las 21:00 del 24.
         *
         * - Claves de CIERRE (enrollment_end, expiration del pago anticipado):
         *   se toma el día y se lleva a las 23:59:59 de ese día. Vale también
         *   para fechas sueltas "YYYY-MM-DD" (así llega expiration).
         * - Otras fechas de día (start, end, publish_start, date) que llegan
         *   como medianoche UTC: ese mismo día a las 00:00. Las que traen una
         *   hora real (ej. start 12:00) no se tocan.
         */
        private const DAY_END_KEYS = ['enrollment_end', 'expiration'];
        private const DAY_KEYS     = ['start', 'end', 'publish_start', 'date'];

        private function normalize_dates($value, $key = null) {
            if (is_array($value)) {
                foreach ($value as $k => $v) {
                    $value[$k] = $this->normalize_dates($v, $k);
                }
                return $value;
            }
            if (!is_string($value) || !is_string($key)) return $value;

            if (in_array($key, self::DAY_END_KEYS, true)
                && preg_match('/^(\d{4}-\d{2}-\d{2})(?:T(?:00:00:00|23:59:59)(?:\.0+)?(?:\+00:00|Z))?$/', $value, $m)) {
                return (new \DateTime($m[1] . ' 23:59:59', wp_timezone()))->format('c');
            }
            if (in_array($key, self::DAY_KEYS, true)
                && preg_match('/^(\d{4}-\d{2}-\d{2})(?:T00:00:00(?:\.0+)?(?:\+00:00|Z))?$/', $value, $m)) {
                return (new \DateTime($m[1] . ' 00:00:00', wp_timezone()))->format('c');
            }
            return $value;
        }

        /**
         * Video de "Presentación" a partir de data.video_url (o del src de un <iframe> pegado en el
         * texto). Devuelve la miniatura con play (video_facade()) o "" si la URL no es de una
         * plataforma conocida: no se embebe una página cualquiera que llegue por la API.
         *  - Vimeo: vimeo.com/ID, vimeo.com/ID/hash, player.vimeo.com/video/ID
         *  - Bunny Stream: iframe.mediadelivery.net / player.mediadelivery.net (/embed/ o /play/{librería}/{video}),
         *    y archivos de su CDN (vz-….b-cdn.net/{video}/play_720p.mp4, /playlist.m3u8 → solo si es mp4)
         *  - YouTube: watch?v=, youtu.be/, /embed/, /shorts/, /live/
         *  - Instagram: /p/, /reel/, /reels/, /tv/
         *  - TikTok: tiktok.com/@usuario/video/ID, tiktok.com/player/v1/ID
         *  - Facebook: facebook.com/…/videos/…, fb.watch/…, /reel/
         *  - Un archivo de video directo (https, .mp4/.webm/.mov/.m4v) → <video>
         */
        public static function video_embed_iframe($url) {
            $v = self::video_source($url);
            return $v ? self::video_facade($v['src'], $v) : '';
        }

        /**
         * Reconoce la URL del video: ['src' => URL del reproductor, 'kind' => 'iframe'|'file',
         * 'autoplay' => parámetro a sumar al hacer click, 'thumb' => miniatura si se sabe sin pedir nada].
         */
        public static function video_source($url) {
            $url = trim(html_entity_decode((string) $url, ENT_QUOTES, 'UTF-8'));
            if ($url === '' || !preg_match('#^https?://#i', $url) || preg_match('#[\s"\'<>]#', $url)) return null;
            $url = preg_replace('#^http://#i', 'https://', $url);
            $q   = parse_url($url, PHP_URL_QUERY);

            if (preg_match('#^https://(?:www\.)?player\.vimeo\.com/video/(\d+)#i', $url, $m)) {
                return ['src' => 'https://player.vimeo.com/video/' . $m[1] . ($q ? '?' . $q : ''), 'kind' => 'iframe', 'autoplay' => 'autoplay=1'];
            }
            if (preg_match('#^https://(?:www\.)?vimeo\.com/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d+)(?:/([0-9a-f]+))?#i', $url, $m)) {
                return ['src' => 'https://player.vimeo.com/video/' . $m[1] . (!empty($m[2]) ? '?h=' . $m[2] : ''), 'kind' => 'iframe', 'autoplay' => 'autoplay=1'];
            }
            // Bunny Stream: el reproductor (/play/ es la página para ver; /embed/ el iframe; mismo video).
            if (preg_match('#^https://(?:iframe|player)\.mediadelivery\.net/(?:embed|play)/(\d+)/([0-9a-f-]{36})#i', $url, $m)) {
                $keep = [];
                parse_str((string) $q, $params);
                foreach (['token', 'expires'] as $k) if (isset($params[$k])) $keep[$k] = $params[$k];
                return ['src' => 'https://iframe.mediadelivery.net/embed/' . $m[1] . '/' . strtolower($m[2]) . ($keep ? '?' . http_build_query($keep) : ''),
                        'kind' => 'iframe', 'autoplay' => 'autoplay=true'];
            }
            // Bunny Stream, archivo de su CDN: la miniatura vive al lado (thumbnail.jpg). Un .m3u8 no se
            // puede reproducir en un <video> en Chrome: sin la librería no hay forma de embeberlo.
            if (preg_match('#^(https://vz-[a-z0-9-]+\.b-cdn\.net/[0-9a-f-]{36})/[^?]+\.(?:mp4|webm|mov|m4v)(?:\?|$)#i', $url, $m)) {
                return ['src' => $url, 'kind' => 'file', 'autoplay' => '', 'thumb' => $m[1] . '/thumbnail.jpg'];
            }
            if (preg_match('#^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/)|youtube-nocookie\.com/embed/|youtu\.be/)([A-Za-z0-9_-]{11})#i', $url, $m)) {
                return ['src' => 'https://www.youtube-nocookie.com/embed/' . $m[1], 'kind' => 'iframe', 'autoplay' => 'autoplay=1',
                        'thumb' => 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg'];
            }
            if (preg_match('#^https://(?:www\.)?instagram\.com/(?:[A-Za-z0-9_.]+/)?(p|reels?|tv)/([A-Za-z0-9_-]+)#i', $url, $m)) {
                $type = strtolower($m[1]) === 'reels' ? 'reel' : strtolower($m[1]);
                return ['src' => 'https://www.instagram.com/' . $type . '/' . $m[2] . '/embed/', 'kind' => 'iframe', 'autoplay' => ''];
            }
            if (preg_match('#^https://(?:www\.)?tiktok\.com/(?:@[^/]+/video/|player/v1/|embed/v2/|embed/)(\d+)#i', $url, $m)) {
                return ['src' => 'https://www.tiktok.com/player/v1/' . $m[1], 'kind' => 'iframe', 'autoplay' => 'autoplay=1',
                        'oembed' => 'https://www.tiktok.com/oembed?url=' . rawurlencode('https://www.tiktok.com/video/' . $m[1])];
            }
            if (preg_match('#^https://(?:www\.|m\.|web\.)?(?:facebook\.com/(?:[^?]+/videos/|watch/?\?v=|reel/|share/v/)|fb\.watch/)#i', $url)) {
                return ['src' => 'https://www.facebook.com/plugins/video.php?show_text=false&href=' . rawurlencode($url), 'kind' => 'iframe', 'autoplay' => 'autoplay=true'];
            }
            if (preg_match('#\.(?:mp4|webm|mov|m4v)$#i', (string) parse_url($url, PHP_URL_PATH))) {
                return ['src' => $url, 'kind' => 'file', 'autoplay' => ''];
            }
            return null;
        }

        /** Comunidad de la formación que se está mostrando (render_content): segundo Referer para el oEmbed de Vimeo. */
        private static $video_community = '';

        /**
         * Miniatura + botón de play en lugar del <iframe> del video (v1.4.34). El reproductor de
         * Vimeo son ~520 KiB de JS y Chrome baja los iframes "lazy" que están a menos de ~2.500 px
         * de la pantalla, así que se descargaba al cargar la ficha en celular y le competía a la
         * imagen del hero. Ahora el iframe se crea recién al hacer click (initVideoFacade(),
         * oec-formacion.js), con autoplay. Sin JS queda el iframe de siempre en un <noscript>.
         */
        public static function video_facade($src, $v = null) {
            $src   = (string) $src;
            $v     = $v ?: (self::video_source($src) ?: ['src' => $src, 'kind' => 'iframe', 'autoplay' => 'autoplay=1']);
            $thumb = self::video_thumbnail($src, $v);
            $file  = ($v['kind'] ?? '') === 'file';
            $ap    = $v['autoplay'] ?? '';
            $play  = $ap ? $src . (strpos($src, '?') === false ? '?' : '&') . $ap : $src;
            $img   = $thumb ? '<img src="' . esc_url($thumb) . '" alt="" loading="lazy" decoding="async" width="480" height="853">' : '';
            $fallback = $file
                ? '<video src="' . esc_url($src) . '" controls preload="none" playsinline' . ($thumb ? ' poster="' . esc_url($thumb) . '"' : '') . '></video>'
                : '<iframe loading="lazy" src="' . esc_url($src) . '" title="Video de presentación" allow="autoplay; fullscreen; picture-in-picture; encrypted-media" allowfullscreen></iframe>';
            return '<button type="button" class="oec-video-facade" data-oec-video-src="' . esc_url($play) . '"' . ($file ? ' data-oec-video-kind="file"' : '')
                . ' aria-label="Reproducir el video de presentación">'
                . $img . '<span class="oec-video-play" aria-hidden="true"><i class="bi bi-play-fill"></i></span></button>'
                . '<noscript>' . $fallback . '</noscript>';
        }

        /**
         * URL de la miniatura del video. YouTube: directa. Vimeo: oEmbed, cacheado 7 días (también
         * el "no hay", para no repetir el pedido). Los videos de OEC están restringidos a ciertos
         * dominios y el oEmbed solo da la miniatura si el Referer es uno de ellos: se prueba con
         * este sitio y, si no, con la comunidad de la formación. Sin miniatura, el botón queda
         * negro con el play.
         */
        private static function video_thumbnail($src, $v = []) {
            if (!empty($v['thumb'])) return $v['thumb'];
            if (!empty($v['oembed'])) return self::oembed_thumbnail($v['oembed']);
            if (preg_match('#^https://iframe\.mediadelivery\.net/embed/(\d+)/([0-9a-f-]{36})#', $src, $m)) return self::bunny_thumbnail($src, $m[2]);
            if (!preg_match('#player\.vimeo\.com/video/(\d+)(?:\?(?:.*&)?h=([0-9a-f]+))?#', $src, $m)) return '';
            $key    = 'oec_vthumb_' . $m[1];
            $cached = get_transient($key);
            if ($cached !== false) return $cached === 'none' ? '' : $cached;

            $video    = 'https://vimeo.com/' . $m[1] . (!empty($m[2]) ? '/' . $m[2] : '');
            $referers = array_unique(array_filter([home_url('/'), self::$video_community ? trailingslashit(self::$video_community) : '']));
            $thumb    = '';
            foreach ($referers as $referer) {
                $res = wp_remote_get('https://vimeo.com/api/oembed.json?url=' . rawurlencode($video), ['timeout' => 3, 'headers' => ['Referer' => $referer]]);
                if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) continue;
                $json = json_decode(wp_remote_retrieve_body($res), true);
                if (!empty($json['thumbnail_url'])) {
                    // ".../2216098010-079b…-d_295x166?region=us" → mismo cuadro, de 480 px de ancho.
                    $thumb = preg_replace('#-d(?:_\d+x\d+)?(?:\?.*)?$#', '-d?mw=480&q=75', $json['thumbnail_url']);
                    break;
                }
            }
            set_transient($key, $thumb ?: 'none', 7 * DAY_IN_SECONDS);
            return $thumb;
        }

        /**
         * Miniatura de un video de Bunny Stream: está en el CDN de la librería
         * (https://vz-….b-cdn.net/{video}/thumbnail.jpg), que no se deduce del ID de la librería: se lee
         * de la página del reproductor (og:image / poster). Cacheada 7 días (también el "no hay"). Como en
         * Vimeo, una librería restringida a ciertos dominios solo responde con un Referer permitido.
         */
        private static function bunny_thumbnail($src, $guid) {
            $key    = 'oec_vthumb_b_' . md5($src);
            $cached = get_transient($key);
            if ($cached !== false) return $cached === 'none' ? '' : $cached;
            $referers = array_unique(array_filter([home_url('/'), self::$video_community ? trailingslashit(self::$video_community) : '']));
            $thumb    = '';
            foreach ($referers as $referer) {
                $res = wp_remote_get($src, ['timeout' => 3, 'headers' => ['Referer' => $referer]]);
                if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) continue;
                $body = wp_remote_retrieve_body($res);
                if (preg_match('#https://[a-z0-9.-]+/' . preg_quote($guid, '#') . '/thumbnail[^"\'\s<>]*\.(?:jpg|jpeg|png|webp)#i', $body, $m)
                    || preg_match('#<meta[^>]+property=["\']og:image["\'][^>]+content=["\'](https://[^"\']+)#i', $body, $m)) {
                    $thumb = html_entity_decode($m[1] ?? $m[0], ENT_QUOTES, 'UTF-8');
                    break;
                }
            }
            set_transient($key, $thumb ?: 'none', 7 * DAY_IN_SECONDS);
            return $thumb;
        }

        /** Miniatura desde un oEmbed público (TikTok). Cacheada 7 días, también el "no hay". */
        private static function oembed_thumbnail($endpoint) {
            $key    = 'oec_vthumb_o_' . md5($endpoint);
            $cached = get_transient($key);
            if ($cached !== false) return $cached === 'none' ? '' : $cached;
            $res   = wp_remote_get($endpoint, ['timeout' => 3]);
            $json  = (!is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) ? json_decode(wp_remote_retrieve_body($res), true) : null;
            $thumb = (is_array($json) && !empty($json['thumbnail_url']) && preg_match('#^https://#', $json['thumbnail_url'])) ? $json['thumbnail_url'] : '';
            set_transient($key, $thumb ?: 'none', 7 * DAY_IN_SECONDS);
            return $thumb;
        }

        /**
         * Pone al día una plantilla de la ficha pegada con una versión anterior del plugin, para
         * que cada sitio quede bien con solo actualizar el plugin, sin volver a pegarla. Cada
         * reemplazo apunta a un texto EXACTO de la plantilla vieja: en la actual no matchea nada.
         */
        /**
         * Primera pregunta para el chat con IA y el formulario (1.5.51): la persona la puede editar. Con la
         * inscripción cerrada, la pregunta útil es otra.
         */
        const ASK_TWIG = '{% if openEnrollment %}Precio, cuotas, descuentos y fechas, por favor{% else %}¿Cuándo abre la próxima edición?{% endif %}';

        /**
         * Bloque "chat con IA" de la sección Contacto (igual al de data/page-formacion.txt). Sin <div> adentro:
         * upgrade_template() lo encuentra con un regex que corta en el primer </div>.
         */
        const CHAT_IA_BLOCK = '<div class="oec-contact-block oec-contact-block--chat">
                    <h3 class="oec-contact-block-title"><i class="bi bi-chat-dots"></i> Por chat, al instante</h3>
                    <p class="oec-contact-sub">Nuestro asistente con IA te responde ahora mismo, a cualquier hora y sin que tengas que dejar tus datos.</p>
                    <form class="oec-ask oec-ask--block" data-src="contacto">
                        <textarea class="oec-ask-input" rows="2" maxlength="1000" aria-label="Tu pregunta para el asistente">' . self::ASK_TWIG . '</textarea>
                        {% if openEnrollment %}<span class="oec-ask-chips">
                            <button type="button" class="oec-ask-chip oec-chat-ia-trigger" data-typed="1" data-src="chip" data-msg="¿Cuánto cuesta y en cuántas cuotas puedo pagarla?">Precio y cuotas</button>
                            <button type="button" class="oec-ask-chip oec-chat-ia-trigger" data-typed="1" data-src="chip" data-msg="¿Qué descuentos hay?">Descuentos</button>
                            <button type="button" class="oec-ask-chip oec-chat-ia-trigger" data-typed="1" data-src="chip" data-msg="¿Qué certificado voy a recibir?">Certificado</button>
                            <button type="button" class="oec-ask-chip oec-chat-ia-trigger" data-typed="1" data-src="chip" data-msg="¿Cuándo empieza y cuáles son las fechas?">Fechas</button>
                        </span>{% endif %}
                        <button type="submit" class="oec-contact-cta oec-contact-cta--chat oec-chat-ia-trigger" data-typed="1" data-ask-send="1" data-msg="' . self::ASK_TWIG . '">
                            <i class="bi bi-chat-dots"></i> Preguntar ahora
                        </button>
                    </form>
                </div>';

        /**
         * Datos para las otras preguntas que rotan en el globo (1.5.53): metodología con texto y cuántos docentes,
         * si son destacados (great_lecturers). Los créditos los decide el JS (cupones de oec_list_coupons).
         */
        const ASK_ROT_ATTRS = ' data-ask-method="{% if data.methodology|default(\'\')|striptags|replace({\'&nbsp;\':\'\'})|trim %}1{% endif %}" data-ask-teachers="{% if data.great_lecturers %}{{ data.teachers.data|default([])|length }}{% endif %}"';

        /**
         * Ícono flotante del chat con IA (igual al de data/page-formacion.txt): el botón redondo manda la pregunta
         * del globo (#oec-float-ask), que la persona puede editar. Lo abre el tema / el chat de Lead Journey.
         */
        const CHAT_IA_FLOAT = '<a href="#chat" role="button" id="oec-float-chat" class="oec-float-chat oec-chat-ia-trigger{% if not openEnrollment %} oec-float-chat--no-mobile-bar{% endif %}" aria-label="Preguntar al asistente con IA" data-typed="1" data-msg="' . self::ASK_TWIG . '">
    <i class="bi bi-chat-dots"></i>
</a>
<form id="oec-float-ask" class="oec-ask oec-ask--float oec-float-ask{% if not openEnrollment %} oec-float-ask--no-mobile-bar{% endif %}" data-src="globo"' . self::ASK_ROT_ATTRS . ' hidden>
    <button type="button" class="oec-ask-close" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
    <span class="oec-ask-head"><i class="bi bi-lightning-charge-fill"></i> Respuesta al instante</span>
    <textarea class="oec-ask-input" rows="2" maxlength="1000" aria-label="Tu pregunta para el asistente">' . self::ASK_TWIG . '</textarea>
    <button type="button" class="oec-ask-pill oec-chat-ia-trigger" data-typed="1" data-msg="' . self::ASK_TWIG . '"><span class="oec-ask-pill-text">' . self::ASK_TWIG . '</span></button>
    <button type="button" class="oec-ask-edit" aria-label="Editar la pregunta"><i class="bi bi-pencil-square"></i></button>
    <span class="oec-ask-hint">Enter para enviar</span>
</form>';

        /** Formulario "Por Email" (1.5.51): un solo campo de nombre. */
        const FULLNAME_INPUT = '<input type="text" name="fullname" placeholder="Nombre y apellido" required="" autocomplete="name" maxlength="80">';

        /** "Tu consulta" con la misma primera pregunta que el chat. */
        const QUESTION_TEXTAREA = '{% if extra.consulta_ia|default(false) %}<textarea name="question" rows="3" maxlength="2000" aria-label="Tu consulta" placeholder="Escribe tu consulta">' . self::ASK_TWIG . '</textarea>{% endif %}';

        /** Texto de arriba del formulario, con la inscripción abierta. */
        const FORM_SUB_OPEN = '{% if extra.contact.form|default(\'\') == \'partner\' %}<p class="oec-contact-sub">Escríbele tu consulta a {{ org_contact_name }} y te responderá por email.</p>{% elseif extra.consulta_ia|default(false) %}<p class="oec-contact-sub">Escríbenos tu consulta y te respondemos por email en minutos, con el precio, las cuotas y los descuentos para tu país.</p>{% else %}<p class="oec-contact-sub">Déjanos tus datos y te enviamos por email toda la información de esta formación.</p>{% endif %}';

        /** Botón del formulario. */
        const FORM_BUTTON = '<i class="bi bi-envelope-fill" aria-hidden="true"></i> {% if force_contact %}SOLICITAR INFORMACIÓN{% elseif extra.consulta_ia|default(false) %}Enviar mi consulta{% else %}Quiero más información{% endif %}';

        /** Botón del formulario de 1.5.51 (sin el ícono): lo cambia upgrade_template() por FORM_BUTTON. */
        const FORM_BUTTON_1551 = '<button type="submit">{% if force_contact %}SOLICITAR INFORMACIÓN{% elseif extra.consulta_ia|default(false) %}Enviar mi consulta{% else %}Quiero más información{% endif %}</button>';

        // < 1.5.9: hasta cuándo hay acceso al campus (access_info()), en el acordeón de horarios, su FAQ y el
        // bullet "Acceso extendido".
        const ACCESS_NOTE = '{% if extra.access.html|default(\'\') %}<p class="oec-access-note"><i class="bi bi-hourglass-split" aria-hidden="true"></i><span>{{ extra.access.html|raw }}</span></p>{% endif %}';

        private function upgrade_template($content) {
            $content = (string) $content;
            // < 1.4.1: "¿es la comunidad dueña?" buscaba la URL de la comunidad como texto dentro
            // de la URL de la página → falla con subdominios (nuevo.g-se.com). Ahora: solo dominio.
            $content = preg_replace('/data\.community\s+in\s+extra\.current_url/', 'extra.in_community', $content);
            // < 1.4.3: la bajada salía de description_oa (si tenía hasta 200 caracteres); ahora sale
            // de headline, y description_oa queda de respaldo con el mismo tope.
            $old_sub = "{% set oa_text = data.description_oa|default('')|striptags|trim %}";
            if (strpos($content, $old_sub) !== false) {
                $content = str_replace($old_sub, self::SUBTITLE_TWIG, $content);
                $content = str_replace('{% if oa_text and oa_text|length > 0 and oa_text|length <= 200 %}', '{% if oa_text and (headline_text or oa_text|length <= 200) %}', $content);
            }
            // < 1.4.3: el video de "Presentación" solo se buscaba pegado en short_description;
            // ahora también llega aparte en video_url.
            $content = preg_replace('/split_vimeo_intro(?!\s*\()/', "split_vimeo_intro(data.video_url|default(''))", $content);
            // < 1.4.37: en las asincrónicas el anillo de cuenta regresiva decía "días para comenzar" (se
            // empieza cuando uno quiere): ahora cuenta hasta el cierre de inscripción. Y la caja de precios
            // ("COMIENZA CUANDO QUIERAS") suma hasta cuándo hay inscripción.
            if (strpos($content, 'cd_fromStart') === false) {
                $content = preg_replace(
                    "/\{%\s*set\s+cd_target\s*=\s*beforeStart \? data\.start : data\.enrollment_end\s*%\}\s*\{%\s*set\s+cd_label\s*=\s*beforeStart \? 'días para comenzar' : 'días para inscribirte'\s*%\}/u",
                    "{% set cd_fromStart = beforeStart and data.synchronicity not in ['ASYNC', 'ASYNC-F'] %}{% set cd_target = cd_fromStart ? data.start : data.enrollment_end %}{% set cd_label = cd_fromStart ? 'días para comenzar' : 'días para inscribirte' %}",
                    $content, 1);
            }
            if (strpos($content, 'oec-cal-async-until') === false) {
                $content = preg_replace(
                    '/(\{% if openEnrollment %\}(?:COMIENZA CUANDO QUIERAS|COMIENCE CUANDO QUIERA)\{% else %\}INSCRIPCIONES CERRADAS\{% endif %\}<\/p>)/',
                    '$1{% if openEnrollment %}<p class="oec-cal-label oec-cal-async-until">Inscripción hasta el {{ data.enrollment_end|format_date }}</p>{% endif %}',
                    $content, 1);
            }
            // Tuteo en "Acceso extendido": quedaba "tendrá UN AÑO MÁS".
            $content = str_replace('tendrá UN AÑO MÁS', 'tendrás UN AÑO MÁS', $content);
            // < 1.4.36: el anillo 2 del hero decía "online EN VIVO" también en formaciones asincrónicas
            // (calculaba el % en vivo por fechas sin mirar data.synchronicity). Ahora: 100% "A TU RITMO".
            if (strpos($content, 'ring2_async') === false) {
                $content = preg_replace(
                    '/\{%\s*set\s+ring2_val\s*=\s*onlinePercent > 0 \? onlinePercent : offlinePercent\s*%\}/',
                    "{% set ring2_async = data.synchronicity in ['ASYNC', 'ASYNC-F'] %}{% set ring2_val = ring2_async ? 100 : (onlinePercent > 0 ? onlinePercent : offlinePercent) %}",
                    $content, 1);
                $content = preg_replace(
                    "/\{%\s*set\s+ring2_label\s*=\s*onlinePercent > 0 \? 'online<br>EN VIVO' : 'offline<br>GRABADO'\s*%\}/",
                    "{% set ring2_label = ring2_async ? 'online<br>A TU RITMO' : (onlinePercent > 0 ? 'online<br>EN VIVO' : 'offline<br>GRABADO') %}",
                    $content, 1);
            }
            // Tuteo en el texto de las asincrónicas ("¿Por qué elegir…?"): quedaba "Estudie a su ritmo".
            $content = str_replace('. Estudie a su ritmo.', '. Estudia a tu ritmo.', $content);
            // < 1.4.35: un solo módulo con pago anticipado vigente → la caja sticky y la barra de celular
            // muestran el precio con descuento (antes, siempre el total sin descuento). La plantilla nueva
            // trae las clases oec-sticky-early / oec-mb-early: si están, ya está al día.
            if (strpos($content, 'oec-sticky-early') === false) $content = str_replace(self::STICKY_TOTAL_OLD, self::STICKY_TOTAL_NEW, $content);
            if (strpos($content, 'oec-mb-early') === false) $content = str_replace(self::MB_TOTAL_OLD, self::MB_TOTAL_NEW, $content);
            // < 1.4.24: el webchat de Botmaker se dio de baja; su lugar lo ocupa el chat con IA del
            // sitio (extra.chat_ia). Regla: WhatsApp O chat con IA, nunca los dos — chat con IA si
            // atiende OEC, el sitio lo tiene y (precio < 200 o inscripción cerrada); si no, WhatsApp.
            // Las plantillas viejas llaman a la variable showChatDirecto (o showChatAnonimo, < 1.4.0)
            // y a su flotante showFloatBotmaker: se les reescribe la expresión, no el nombre.
            if (preg_match('/\{%\s*set\s+(showChatDirecto|showChatAnonimo)\s*=/', $content, $m)) {
                $chat = $m[1];
                $defs = [
                    $chat               => "extra.equipo_oec and extra.chat_ia and (data.prices.total < 200 or not openEnrollment)",
                    'showWhatsappBlock' => "not $chat",
                    'showFloatWhatsapp' => 'showWhatsappBlock',
                    'showFloatBotmaker' => $chat,
                ];
                foreach ($defs as $var => $expr) {
                    $content = preg_replace('/\{%\s*set\s+' . $var . '\s*=[^%]*%\}/', '{% set ' . $var . ' = ' . $expr . ' %}', $content, 1);
                }
                // Bloque de la sección Contacto ("Por chat directo" / "Por chat anónimo").
                $content = preg_replace(
                    '#<div class="oec-contact-block oec-contact-block--chat">.*?</div>#s',
                    self::CHAT_IA_BLOCK,
                    $content,
                    1
                );
                // Ícono flotante.
                $content = preg_replace('#<a\b[^>]*\bid="oec-float-botmaker"[^>]*>.*?</a>#s', self::CHAT_IA_FLOAT, $content, 1);
                // La URL del script de Botmaker que la plantilla le pasaba al JS (con su comentario y su {% if %}).
                $content = preg_replace('#\{%\s*if\s+' . $chat . '\s*%\}\s*(?://[^\n]*\n\s*)*window\.OEC_BOTMAKER_SRC[^\n]*\n\s*\{%\s*endif\s*%\}\n?#', '', $content);
                $content = preg_replace('#^[ \t]*window\.OEC_BOTMAKER_SRC[^\n]*\n#m', '', $content);
                // Plantillas muy viejas: el <script> que inyectaba el widget en cada visita.
                $content = preg_replace('#<script\b[^>]*>(?:(?!</script>|OEC_CONFIG).)*go\.botmaker\.com(?:(?!</script>|OEC_CONFIG).)*</script>#s', '', $content);
            }
            // < 1.5.21: el formulario "¿Alguna duda? Por Email" suma "Tu consulta" (la responde la IA de Lead Journey por email).
            if (strpos($content, 'name="question"') === false) {
                $content = preg_replace('#(<form class="oecMoreInfoForm[^>]*>(?:(?!</form>).)*?<input type="email" name="email"[^>]*>)#s', '$1' . "\n" . '{% if extra.consulta_ia|default(false) %}<textarea name="question" rows="3" maxlength="2000" placeholder="Tu consulta (opcional): precio, cuotas, fechas, certificado…"></textarea>{% endif %}', $content, 1);
            }
            // < 1.5.19: con el WhatsApp de OEC, el botón va a la Bandeja de Lead Journey (extra.contact.wa_link).
            if (strpos($content, 'extra.contact.wa_link') === false) {
                $content = preg_replace('/(\{%\s*set\s+wa_link\s*=[^%]*%\})/', "$1\n{% if extra.contact.wa_link|default('') %}{% set wa_link = extra.contact.wa_link %}{% endif %}", $content, 1);
            }
            // < 1.4.31: los canales de contacto los decide oec_contact_channels() (extra.contact): comunidad
            // por dominio, umbral USD 300, b2c_package y los datos de contacto de la organización.
            $content = preg_replace('/\{%\s*set\s+wa_number\s*=\s*extra\.equipo_oec[^%]*%\}/', '{% set wa_number = extra.contact.whatsapp %}', $content, 1);
            $content = preg_replace('/(\{%\s*set\s+(?:showChatIA|showChatDirecto|showChatAnonimo)\s*=\s*)extra\.equipo_oec and extra\.chat_ia[^%]*%\}/', '$1extra.contact.chat %}', $content, 1);
            $content = preg_replace('/\{%\s*set\s+showWhatsappBlock\s*=\s*not\s+\w+\s*%\}/', "{% set showWhatsappBlock = wa_number != '' %}", $content, 1);
            // < 1.4.33: cuando atiende el socio (formulario a su email / su WhatsApp), textos en su nombre y
            // un mensaje inicial de WhatsApp simple (sin el enlace que lee nuestro bot). Solo si la
            // plantilla todavía no los tiene.
            if (strpos($content, 'org_contact_name') === false) {
                $content = str_replace(
                    ['{% set chat_message = "Info sobre " ~ data.canonical ~ " por favor." %}', '<p class="oec-contact-sub">Envíame tus datos, te respondo automáticamente con más información y puedes contestarme con tus dudas o consultas. Te respondo personalmente.</p>', '<p class="oec-contact-sub">Deja tus datos y te aviso apenas <strong>{{ data.title }}</strong> vuelva a abrir inscripciones.</p>', '<p class="oec-contact-sub">Empiezas hablando con nuestro asistente automático por WhatsApp. Cuando quieras, puedes pedir hablar con un asesor pedagógico.</p>'],
                    ['{% set chat_message = "Info sobre " ~ data.canonical ~ " por favor." %}
{# Con el WhatsApp del socio, un saludo simple con el nombre (sin el enlace: no hay un bot que lo lea). #}
{% if extra.contact.wa_partner|default(false) %}{% set chat_message = "Hola, quisiera la siguiente información sobre " ~ data.title ~ ":" %}{% endif %}
{% set org_contact_name = data.organization.data.name|default(\'\') ?: \'el organizador\' %}', '{% if extra.contact.form|default(\'\') == \'partner\' %}<p class="oec-contact-sub">Deja tus datos y {{ org_contact_name }} te escribirá por email con más información sobre esta formación.</p>{% else %}<p class="oec-contact-sub">Envíame tus datos, te respondo automáticamente con más información y puedes contestarme con tus dudas o consultas. Te respondo personalmente.</p>{% endif %}', '{% if extra.contact.form|default(\'\') == \'partner\' %}<p class="oec-contact-sub">Deja tus datos y {{ org_contact_name }} te avisará por email apenas <strong>{{ data.title }}</strong> vuelva a abrir inscripciones.</p>{% else %}<p class="oec-contact-sub">Deja tus datos y te aviso apenas <strong>{{ data.title }}</strong> vuelva a abrir inscripciones.</p>{% endif %}', '{% if extra.contact.wa_partner|default(false) %}<p class="oec-contact-sub">Escríbele directamente a {{ org_contact_name }} por WhatsApp con tus dudas sobre esta formación.</p>{% else %}<p class="oec-contact-sub">Empiezas hablando con nuestro asistente automático por WhatsApp. Cuando quieras, puedes pedir hablar con un asesor pedagógico.</p>{% endif %}'],
                    $content
                );
            }
            // < 1.4.14: sin formaciones alternativas (sitio de socio o ficha incrustada) el texto
            // seguía invitando a "conocer alternativas".
            $content = str_replace('para conocer alternativas disponibles.', 'y te avisamos apenas se reabra esta formación.', $content);
            // < 1.4.15 (auditoría PageSpeed): tuteo, títulos de "¿Por qué elegir…?" como <h3> (iban
            // <h4> directo debajo de un <h2>), avatares al doble del tamaño que se muestran y en webp,
            // y width/height en las imágenes para reservar su lugar antes de que carguen.
            $content = str_replace('COMIENCE CUANDO QUIERA', 'COMIENZA CUANDO QUIERAS', $content);
            // < 1.4.26: la caja de pago anticipado no decía hasta cuándo vale el descuento.
            $disc_title = '<div class="oec-disc-title"><i class="bi bi-tags-fill"></i> {{ data.prices.discounts.early_payment.percentage }}% dto. por pago anticipado</div>';
            if (strpos($content, 'oec-disc-until') === false && strpos($content, $disc_title) !== false) {
                $content = str_replace($disc_title, $disc_title . '<div class="oec-disc-until">Hasta el {{ data.prices.discounts.early_payment.expiration|format_date(false) }}</div>', $content);
            }
            $a = strpos($content, 'id="oec-bullets"');
            $b = $a !== false ? strpos($content, 'id="oec-masinformacion"', $a) : false;
            if ($a !== false && $b !== false) {
                $mid     = str_replace(['<h4>', '<h4 ', '</h4>'], ['<h3>', '<h3 ', '</h3>'], substr($content, $a, $b - $a));
                $content = substr($content, 0, $a) . $mid . substr($content, $b);
            }
            $content = str_replace(
                [
                    "~ review.author.image ~ '?w=100&amp;q=90'",
                    "~ review.author.image ~ '?w=200&amp;q=90'",
                    'class="oec-rev-avatar" alt=',
                    'class="oec-rf-avatar" alt=',
                    'class="oec-subj-img" loading=',
                    '?w=300&amp;q=89&amp;format=webp" alt="{{ cert.name }}"',
                    '?w=200&amp;q=89&amp;format=webp" loading="lazy" alt="{{ data.salesman.full_name }}"',
                ],
                [
                    "~ review.author.image ~ '?w=80&amp;q=85&amp;format=webp'",
                    "~ review.author.image ~ '?w=80&amp;q=85&amp;format=webp'",
                    'class="oec-rev-avatar" width="36" height="36" alt=',
                    'class="oec-rf-avatar" width="40" height="40" alt=',
                    'class="oec-subj-img" width="18" height="18" loading=',
                    '?w=300&amp;q=89&amp;format=webp" width="300" height="212" alt="{{ cert.name }}"',
                    '?w=200&amp;q=89&amp;format=webp" width="52" height="52" loading="lazy" alt="{{ data.salesman.full_name }}"',
                ],
                $content
            );
            // < 1.4.18: imágenes más livianas (PageSpeed): hero de celular a calidad 75 (también en
            // oec_hero_preload(), tiene que ser la MISMA URL), avatares a 70 y el logo de SportDiscus a
            // su tamaño real con width/height.
            $content = str_replace(
                [
                    '?w=700&amp;q=82&amp;format=webp',
                    "~ review.author.image ~ '?w=80&amp;q=85&amp;format=webp'",
                    '12410_1_FbAd_69cc46aebdb99.png?w=200&amp;q=89&amp;format=webp" alt=',
                ],
                [
                    '?w=700&amp;q=75&amp;format=webp',
                    "~ review.author.image ~ '?w=80&amp;q=70&amp;format=webp'",
                    '12410_1_FbAd_69cc46aebdb99.png?w=180&amp;q=80&amp;format=webp" width="89" height="28" alt=',
                ],
                $content
            );
            // < 1.5.18: el chat con IA usa un globo de charla en vez de estrellas (ícono flotante desde 1.5.17,
            // bloque de Contacto y su botón desde 1.5.18). En la ficha las estrellas solo marcaban el chat.
            $content = str_replace('<i class="bi bi-stars"></i>', '<i class="bi bi-chat-dots-fill"></i>', $content);
            // < 1.5.9: hasta cuándo hay acceso al campus (ver ACCESS_NOTE y access_info()).
            if (strpos($content, 'extra.access.') === false) {
                $content = preg_replace('/(Todo el material está grabado\..*?<\/p>\s*\{%\s*endif\s*%\})/s', '$1' . "\n" . self::ACCESS_NOTE, $content, 1);
                $content = preg_replace('/\{%\s*set\s+faq_answer\s*=\s*\(faq_method\s*~\s*faq_schedule\)\|trim\s*%\}/', "{% set faq_answer = (faq_method ~ faq_schedule ~ (extra.access.text|default('') ? ' ' ~ extra.access.text : ''))|trim %}", $content, 1);
                $content = preg_replace('/(\{%\s*set\s+access_text\s*=\s*"Luego de finalizada[^%]*%\}\s*\{%\s*endif\s*%\})/', "$1\n{% if extra.access.short|default('') %}{% set access_text = extra.access.short %}{% endif %}", $content, 1);
            }
            // < 1.5.51: invitar a preguntar. El chat con IA tiene un campo con la primera pregunta ya escrita
            // (en el bloque de Contacto y en un globo junto al ícono flotante, verde, bi-chat-dots), y el
            // formulario pide un solo nombre y trae la misma pregunta. Va al final: se aplica sobre lo que dejaron
            // los pasos anteriores. Cada pieza se mira por separado (un paso anterior puede haber puesto ya el
            // bloque nuevo); con la plantilla actual no hace nada.
            if (strpos($content, 'oec-ask--block') === false) {
                $content = preg_replace('#<div class="oec-contact-block oec-contact-block--chat">.*?</div>#s', self::CHAT_IA_BLOCK, $content, 1);
            }
            if (strpos($content, 'oec-float-ask') === false) {
                $content = preg_replace('#<a\b[^>]*\bid="oec-float-chat"[^>]*>.*?</a>#s', self::CHAT_IA_FLOAT, $content, 1);
            }
            if (strpos($content, 'aria-label="Tu consulta"') === false) {
                $content = preg_replace('#<input type="text" name="name"[^>]*>\s*<input type="text" name="lastname"[^>]*>#', self::FULLNAME_INPUT, $content, 1);
                $content = preg_replace('#(?:\{%\s*if\s+extra\.consulta_ia\|default\(false\)\s*%\}\s*)?<textarea name="question"[^>]*>[^<]*</textarea>(?:\s*\{%\s*endif\s*%\})?#', self::QUESTION_TEXTAREA, $content, 1);
                $content = preg_replace('#\{%\s*if\s+extra\.contact\.form\|default\(\'\'\)\s*==\s*\'partner\'\s*%\}<p class="oec-contact-sub">Deja tus datos y \{\{ org_contact_name \}\} te escribirá por email[^<]*</p>\{%\s*else\s*%\}<p class="oec-contact-sub">Envíame tus datos[^<]*</p>\{%\s*endif\s*%\}#u', self::FORM_SUB_OPEN, $content, 1);
                $content = str_replace('{% if force_contact %}SOLICITAR INFORMACIÓN{% else %}Enviar mis datos{% endif %}', self::FORM_BUTTON, $content);
            }
            // < 1.5.52: el botón del formulario lleva el ícono de email (plantillas pegadas con la de 1.5.51).
            $content = str_replace(self::FORM_BUTTON_1551, '<button type="submit">' . self::FORM_BUTTON . '</button>', $content);
            // < 1.5.53: las preguntas que rotan en el globo necesitan saber si hay metodología y docentes destacados.
            if (strpos($content, 'data-ask-method') === false) {
                $content = str_replace('id="oec-float-ask"', 'id="oec-float-ask"' . self::ASK_ROT_ATTRS, $content);
            }
            return $content;
        }

        /** Bajada del título: headline (sin HTML) o, si viene vacío, description_oa. */
        // < 1.4.35: con un solo módulo, la caja sticky y la barra de celular mostraban siempre el precio
        // sin descuento ("Total"), aunque hubiera pago anticipado vigente. Las piezas viejas y su reemplazo.
        const STICKY_TOTAL_OLD = '<div class="oec-rc-sticky-row is-total"><span>Total</span><span class="just-price oec-sticky-price">···</span></div>';
        const STICKY_TOTAL_NEW = '{% if earlyPayDiscount %}<div class="oec-rc-sticky-row oec-sticky-early"><span>Sin descuento</span><span class="just-price preciotachado oec-sticky-price-sm">···</span></div><div class="oec-rc-sticky-row is-total"><span>Total ({{ data.prices.discounts.early_payment.percentage }}% off pagando ahora)</span><span class="total-price oec-sticky-price">···</span></div>{% else %}<div class="oec-rc-sticky-row is-total"><span>Total</span><span class="just-price oec-sticky-price">···</span></div>{% endif %}';
        const MB_TOTAL_OLD = 'Total (<span class="just-price">···</span>)';
        const MB_TOTAL_NEW = '{% if earlyPayDiscount %}<span class="oec-mb-early"></span>Total con {{ data.prices.discounts.early_payment.percentage }}% off pagando ahora (<span class="total-price">···</span>){% else %}Total (<span class="just-price">···</span>){% endif %}';

        const SUBTITLE_TWIG = "{% set headline_text = data.headline|default('')|striptags|replace({'&nbsp;':' '})|trim %}{% set oa_text = headline_text ?: data.description_oa|default('')|striptags|trim %}";

        /** "17 de Septiembre de 2026" (o sin año), en la hora del sitio. Filtro Twig format_date y tarjetas de [oec-list]. */
        public static function format_date_es($date, $includeYear = true) {
            if (!$date) return '';

            if (is_numeric($date)) {
                $timestamp = (int) $date;
            } else {
                try {
                    // Sin zona en el string (ej. "2026-10-16"): es un día de
                    // calendario en la hora del sitio, no medianoche UTC.
                    $dt = new \DateTime($date, wp_timezone());
                    $timestamp = $dt->getTimestamp();
                } catch (\Exception $e) {
                    $timestamp = strtotime($date);
                }
            }

            if (!$timestamp || $timestamp === -1) return '';

            $meses_en = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            $meses_es = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

            $format = $includeYear ? 'd \d\e F \d\e Y' : 'd \d\e F';
            return str_replace($meses_en, $meses_es, self::site_date($format, $timestamp));
        }

        /** date() pero en la zona horaria del sitio. */
        private static function site_date($format, $timestamp) {
            return (new \DateTime('@' . (int) $timestamp))->setTimezone(wp_timezone())->format($format);
        }

        private function process_twig($template_string, $variables) {
            if (empty($template_string)) return '';

            try {
                // 1. Decodificar entidades HTML y caracteres especiales que mete WP
                $template_string = $this->full_html_decode($template_string);

                // 2. Fechas en la zona horaria del sitio (ver normalize_dates()):
                // "now"|date y los |date(...) del template calculan "hoy" en la
                // hora del sitio, no en UTC (WordPress fija PHP en UTC).
                $this->twig->getExtension(\Twig\Extension\CoreExtension::class)->setTimezone(wp_timezone());
                $variables = $this->normalize_dates($variables);

                // 3. Renderizado Twig
                $template = $this->twig->createTemplate($template_string);
                return $template->render($variables);
            } catch (Exception $e) {
                return "Error en Twig: " . $e->getMessage();
            }
        }

        private function full_html_decode($string) {
            // wptexturize de WordPress convierte varios caracteres tipográficos.
            // Los revertimos ANTES de html_entity_decode para que strtr los encuentre.
            $fix = [
                // Smart quotes — entidades numéricas
                '&#8220;'  => '"',
                '&#8221;'  => '"',
                '&#8216;'  => "'",
                '&#8217;'  => "'",
                // Smart quotes — caracteres Unicode directos
                "\u{201C}" => '"',
                "\u{201D}" => '"',
                "\u{2018}" => "'",
                "\u{2019}" => "'",
                // Guiones — wptexturize convierte -- y --- en estos
                '&#8211;'  => '-',   // en dash –
                '&#8212;'  => '-',   // em dash —
                "\u{2013}" => '-',   // – en dash Unicode
                "\u{2014}" => '-',   // — em dash Unicode
                // Puntos suspensivos
                '&#8230;'  => '...',
                "\u{2026}" => '...',
                // Otras entidades comunes
                '&#038;'   => '&',
                '&amp;'    => '&',
                '&nbsp;'   => ' ',
                "\xc2\xa0" => ' ',
            ];
            $string = strtr($string, $fix);

            // Decodificar el resto de entidades estándar (&gt; → > etc.)
            $string = html_entity_decode($string, ENT_QUOTES, 'UTF-8');

            return $string;
        }
    }
}
