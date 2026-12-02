<?php
/**
 * Contador de visitas a las fichas (v1.5.47; src/visits.js y docs/contador-visitas.md de Lead Journey). El aviso lo recibe
 * un Worker aparte, sin registros (src/visits-worker.js).
 *
 * Este sitio solo arma los datos firmados de la ficha. El aviso lo manda el navegador (initVisit() en
 * js/oec-formacion.js) cuando la ficha estuvo 5 segundos a la vista, así que la caché de página no impide contar.
 * Son visitas, no personas: sin cookies, sin guardar nada en el navegador y sin identificadores.
 *
 * La firma no depende de quién mira ni del momento: sirve dentro de una página en caché. Ni el token ni su hash van a
 * la página. Si cambia el token, las páginas en caché dejan de contar hasta que se renueven.
 *
 * Para apagarlo en un sitio: add_filter('oec_count_visits', '__return_false') y vaciar la caché.
 */
if (!defined('ABSPATH')) exit;

if (!class_exists('OEC_Visits')) {
    class OEC_Visits {
        private static $fid = '';

        public static function init() {
            // Antes de los scripts del pie (prioridad 20).
            add_action('wp_footer', [__CLASS__, 'print_data'], 5);
        }

        /** Lo llama la ficha ([oec-content]) cuando ya tiene los datos de la formación. */
        public static function set_page($data, $embed) {
            $id = (string) ($data['id'] ?? '');
            self::$fid = !$embed && preg_match('/^t-[A-Za-z0-9]{14}$/', $id) ? $id : '';
        }

        /** El mismo texto que arma visitMessage() en el Worker. La clave es el hash del token que guarda el registro. */
        public static function sign($token, $domain, $prefix, $fid) {
            // trim(): el Worker quita los espacios del token antes de guardar su hash.
            return hash_hmac('sha256', "visit:v1|$domain|$prefix|$fid", hash('sha256', trim($token)));
        }

        /** Los datos del aviso, o null si esta vista no se cuenta. */
        public static function data() {
            $token = (string) get_option('oec_token', '');
            if (self::$fid === '' || trim($token) === '' || !class_exists('OEC_Site_Registry')) return null;
            if (is_user_logged_in() || is_preview() || is_customize_preview()) return null;
            if (function_exists('oec_credits_system_enabled') && oec_credits_system_enabled()) return null; // comunidades
            $base = apply_filters('oec_journey_url', defined('OEC_JOURNEY_URL') ? OEC_JOURNEY_URL : 'https://journey.oe.center');
            // Un sitio local no avisa a producción (igual que el registro).
            if (defined('OEC_ENV') && OEC_ENV === 'local' && defined('OEC_JOURNEY_URL') && $base === OEC_JOURNEY_URL) return null;
            if (!apply_filters('oec_count_visits', true, self::$fid)) return null;
            $p = OEC_Site_Registry::payload(true);
            if (empty($p['domain'])) return null;
            return [
                'url'  => $base . '/v1/visit',
                'body' => ['v' => 1, 'd' => $p['domain'], 'p' => $p['prefix'], 'f' => self::$fid, 's' => self::sign($token, $p['domain'], $p['prefix'], self::$fid)],
            ];
        }

        public static function print_data() {
            $d = self::data();
            if ($d) wp_print_inline_script_tag('window.OEC_VISIT=' . wp_json_encode($d, JSON_HEX_TAG | JSON_HEX_AMP) . ';');
        }
    }
    OEC_Visits::init();
}
