<?php
/**
 * Meta Pixel en el sitio del socio (v1.5.55). Pedido de Mario (14/12/2026) para las campañas de Meta Ads con atribución:
 * el anuncio lleva al sitio del socio y hay que medir las visitas y armar los públicos de remarketing.
 *
 * Es el MISMO Pixel que se carga para el socio en el panel interno de OEC (el que usa su checkout, donde se mide la compra).
 * El token de la API de conversiones NO va acá: solo lo usa el checkout.
 *
 * Acá van el código base y PageView, en todo el sitio. La ficha ya manda ViewContent y AddToCart si existe window.fbq
 * (js/oec-formacion.js). No va en las comunidades de OEC: ahí lo carga el tema (oec_output_trackers_head()).
 *
 * Para apagarlo en un sitio (por ejemplo, hasta que la persona acepte las cookies):
 *   add_filter('oec_meta_pixel_id', '__return_empty_string');
 */
if (!defined('ABSPATH')) exit;

if (!class_exists('OEC_Meta_Pixel')) {
    class OEC_Meta_Pixel {
        const OPTION = 'oec_meta_pixel';

        public static function init() {
            // Al final del <head>: si otro plugin ya puso un Pixel, se suma al suyo en vez de pisarlo.
            add_action('wp_head', [__CLASS__, 'print_code'], 99);
        }

        /** El ID limpio ("" si está vacío), o null si no parece un Pixel (entre 10 y 20 números). */
        public static function clean($raw) {
            $id = preg_replace('/\s+/', '', (string) $raw);
            if ($id === '') return '';
            return preg_match('/^[0-9]{10,20}$/', $id) ? $id : null;
        }

        /** El Pixel que va en esta vista, o "". */
        public static function id() {
            if (function_exists('oec_credits_system_enabled') && oec_credits_system_enabled()) $id = ''; // comunidades: el tema
            elseif (defined('OEC_ENV') && OEC_ENV === 'local') $id = ''; // un sitio local no manda visitas al Pixel real
            else $id = (string) get_option(self::OPTION, '');
            return (string) self::clean(apply_filters('oec_meta_pixel_id', $id));
        }

        public static function print_code() {
            if (is_preview() || is_customize_preview() || current_user_can('edit_posts')) return; // no contar al equipo del sitio
            if (function_exists('oec_is_embed') && oec_is_embed()) return; // dentro de un iframe contaría dos veces
            $id = self::id();
            if ($id === '') return;
            // Con otro Pixel en la página: PageView va solo al nuestro (trackSingle). Si ya es el mismo, no se repite.
            $js = <<<'JS'
(function(w,d,id){
var f=w.fbq,seen=false;
try{
(f&&f.queue||[]).forEach(function(a){if(a[0]==='init'&&String(a[1])===id)seen=true;});
if(f&&f.getState)(f.getState().pixels||[]).forEach(function(p){if(String(p.id)===id)seen=true;});
}catch(e){}
if(seen)return;
if(!f){
f=w.fbq=function(){f.callMethod?f.callMethod.apply(f,arguments):f.queue.push(arguments)};
if(!w._fbq)w._fbq=f;
f.push=f;f.loaded=!0;f.version='2.0';f.queue=[];
var s=d.createElement('script');s.async=true;s.src='https://connect.facebook.net/en_US/fbevents.js';d.head.appendChild(s);
}
w.fbq('init',id);
w.fbq('trackSingle',id,'PageView');
})(window,document,
JS;
            wp_print_inline_script_tag($js . wp_json_encode($id) . ');', ['id' => 'oec-meta-pixel']);
        }
    }
    OEC_Meta_Pixel::init();
}
