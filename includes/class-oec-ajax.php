<?php
if (!class_exists('OEC_Ajax')) {
    class OEC_Ajax {

        public function __construct() {
            add_action('wp_ajax_oec_more_info',        [$this, 'oec_more_info_ajax']);
            add_action('wp_ajax_nopriv_oec_more_info', [$this, 'oec_more_info_ajax']);

            // Sistema de créditos por descuentos
            add_action('wp_ajax_oec_check_credits',        [$this, 'oec_check_credits_ajax']);
            add_action('wp_ajax_nopriv_oec_check_credits', [$this, 'oec_check_credits_ajax']);
            add_action('wp_ajax_oec_list_coupons',         [$this, 'oec_list_coupons_ajax']);
            add_action('wp_ajax_nopriv_oec_list_coupons',  [$this, 'oec_list_coupons_ajax']);
            add_action('wp_ajax_oec_request_redeem',        [$this, 'oec_request_redeem_ajax']);
            add_action('wp_ajax_nopriv_oec_request_redeem', [$this, 'oec_request_redeem_ajax']);

            // Shortcode que expone la URL de AJAX al frontend (útil en templates Twig)
            add_shortcode('oec-ajax-url', function () {
                return admin_url('admin-ajax.php');
            });

            // Página de confirmación del segundo paso del canje (link del primer email)
            add_shortcode('oec-confirm-redeem', [$this, 'oec_confirm_redeem_shortcode']);
        }

        /**
         * Nonce compartido por todos los endpoints públicos de este archivo — solo
         * se genera embebido en la página de la formación (ver class-oec-shortcodes.php),
         * así que un request directo a admin-ajax.php sin haber cargado esa página
         * primero no lo tiene. No para contra un atacante dirigido, pero frena bots
         * y scrapers genéricos que le peguen directo al endpoint.
         */
        private function check_nonce() {
            $sent = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
            for ($days_ago = 0; $days_ago <= self::TOKEN_DAYS; $days_ago++) {
                if ($sent !== '' && hash_equals(self::token($days_ago), $sent)) {
                    return;
                }
            }
            // Páginas generadas antes de este cambio (nonce de WordPress).
            if (check_ajax_referer('oec_ajax', 'nonce', false)) {
                return;
            }
            wp_send_json_error('Sesión inválida, recarga la página e intenta de nuevo.');
        }

        /**
         * Código que va embebido en la ficha (extra.ajax_nonce) en lugar de un
         * nonce de WordPress: la ficha queda hasta 1 día en la caché de
         * Cloudflare (+1 día sirviéndose mientras se renueva) y un nonce vence
         * en 12-24 h — la página cacheada mostraba "Sesión inválida" y
         * recargar no lo arreglaba. Este dura TOKEN_DAYS días: es el mismo para
         * todos los visitantes de un día (las páginas son públicas y anónimas
         * igual), y cumple la misma función que antes: frenar bots que le
         * pegan directo a admin-ajax.php sin haber cargado una ficha.
         */
        const TOKEN_DAYS = 3;

        public static function token($days_ago = 0) {
            $day = (int) floor(time() / DAY_IN_SECONDS) - (int) $days_ago;
            return substr(hash_hmac('sha256', 'oec_ajax|' . $day, wp_salt('nonce')), 0, 20);
        }

        /**
         * Throttle simple por email: como mucho un request cada $seconds a esta
         * acción. Pensado para oec_request_redeem, que manda un email real —
         * sin esto, cualquiera puede usarlo para bombardear de emails a otra
         * persona con solo saber su dirección.
         */
        private function throttle($action, $key, $seconds) {
            $throttle_key = 'oec_throttle_' . $action . '_' . md5(strtolower($key));
            if (get_transient($throttle_key)) return false;
            set_transient($throttle_key, 1, $seconds);
            return true;
        }

        public function oec_more_info_ajax() {
            $this->check_nonce();

            // 1. Sanitización de entradas
            $uid      = sanitize_text_field($_POST['uid']      ?? '');
            $name     = sanitize_text_field($_POST['name']     ?? '');
            $lastname = sanitize_text_field($_POST['lastname'] ?? '');
            $phone    = sanitize_text_field($_POST['phone']    ?? '');
            $email    = sanitize_email($_POST['email']         ?? '');
            $country  = sanitize_text_field($_POST['country']  ?? 'AR');
            $question = mb_substr(sanitize_textarea_field(wp_unslash($_POST['question'] ?? '')), 0, 2000);
            $locale   = sanitize_text_field($_POST['locale']   ?? 'es');
            // 1.5.51: la ficha pide un solo campo, "Nombre y apellido". Se corta en el primer espacio; con una sola
            // palabra, el apellido queda vacío (la CRM recibe "-"). Las páginas en caché siguen mandando los dos.
            $fullname = trim(preg_replace('/\s+/u', ' ', sanitize_text_field($_POST['fullname'] ?? '')));
            if ($fullname !== '' && $name === '') {
                $parts    = explode(' ', $fullname, 2);
                $name     = $parts[0];
                $lastname = $parts[1] ?? '';
            }

            if (!$uid || !$name || !is_email($email)) {
                wp_send_json_error('Datos incompletos.');
            }

            // 2. ¿A quién va la consulta? Misma regla que la ficha (oec_contact_channels()), calculada
            // acá con los datos de la formación: no se confía en lo que diga el navegador. Lo único que
            // llega de él es si la ficha está incrustada (solo elige entre destinos válidos de ESTA
            // formación). Sin datos de la API (caída), queda la regla del switch de ventas.
            $data = [];
            if (preg_match('/^t-[A-Za-z0-9]{14}$/', $uid) && class_exists('OEC_Api')) {
                $d    = OEC_Api::call('trainings/' . $uid);
                $data = is_array($d) ? ($d['data'] ?? $d) : [];
            }
            $embed    = !empty($_POST['embed']);
            $channels = function_exists('oec_contact_channels')
                ? oec_contact_channels($data, $embed)
                : ['form' => 'crm', 'email' => ''];

            if ($channels['form'] === 'partner' && $channels['email']) {
                // v1.5.33: la consulta también queda en "Mi viaje" (Lead Journey), sin esperar la respuesta: el socio
                // recibe su email igual aunque Lead Journey no responda.
                if (class_exists('OEC_Mi_Viaje')) OEC_Mi_Viaje::lead($email, $uid, $name, $lastname, $phone, $country, $question, (array) $data, $data && self::enrollment_open($data));
                $this->enviar_email_propio($channels['email'], $uid, $name, $lastname, $email, $phone, $country, $question, (array) $data);
            } elseif ($channels['form'] === 'crm' && !$embed && class_exists('OEC_Journey_Chat') && OEC_Journey_Chat::active()
                && self::consulta_journey_partner($email, $uid, $country, $name, $lastname, $phone, $question, $this->utm_from_post()['utm_campaign'])) {
                // v1.5.27: socio con "Equipo de ventas de OEC" y el chat de Lead Journey activo: la consulta va directo
                // al Worker con el token del sitio (la responde la IA por email, con su checkout y su firma). Si el
                // Worker no responde, sigue como antes (CRM).
                wp_send_json_success($question !== ''
                    ? '¡Listo! Te respondemos por email en unos minutos (revisa también la carpeta de spam o promociones).'
                    : '¡Listo! Ya recibimos tu consulta — te vamos a contactar a la brevedad.');
            } elseif ($channels['form'] === 'crm') {
                $ok = $this->enviar_a_api_oec($uid, $name, $lastname, $email, $phone, $country, $locale);
                // v1.5.21: la consulta va también a Lead Journey, que la responde por email con IA (o manda el
                // brochure si no escribió nada; si la formación está cerrada, además "Avísame cuando abra").
                // Sin token de Lead Journey, como antes: solo la CRM (y el aviso de apertura si está cerrada).
                $journey = $ok ? self::consulta_journey($email, $uid, $country, $name, $lastname, $phone, $question) : null;
                if ($ok && $journey === null && $data && !self::enrollment_open($data)) {
                    self::notify_journey($email, $uid, $country);
                }
                if ($ok) {
                    // El mensaje de éxito NO se toma de la respuesta de la API externa (venía con "usted"):
                    // mismo texto que enviar_email_propio().
                    wp_send_json_success($journey && $question !== ''
                        ? '¡Listo! Te respondemos por email en unos minutos (revisa también la carpeta de spam o promociones).'
                        : '¡Listo! Ya recibimos tu consulta — te vamos a contactar a la brevedad.');
                }
                wp_send_json_error('Error en la comunicación con la API.');
            } else {
                wp_send_json_error('Esta formación no recibe consultas por este medio.');
            }
        }

        /** UTM de la campaña con que llegó la persona (las manda js/oec-campaign.js vía el formulario). */
        private function utm_from_post() {
            $out = [];
            foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'] as $k) {
                $out[$k] = substr(sanitize_text_field(wp_unslash($_POST[$k] ?? '')), 0, 200);
            }
            return $out;
        }

        /**
         * Envía los datos del formulario por email al equipo de ventas del cliente.
         */
        private function enviar_email_propio($destino, $uid, $name, $lastname, $email, $phone, $country, $question = '', array $data = []) {
            // v1.5.50: email en HTML con la marca del sitio (includes/oec-consulta-email.php), con versión en texto.
            require_once __DIR__ . '/oec-consulta-email.php';
            $country = strtoupper((string) $country);
            $brand   = class_exists('OEC_Brochure') ? OEC_Brochure::brand($data) : [];
            $image   = (string) ($data['image'] ?? '');
            $e164    = class_exists('OEC_Contacts') ? (string) OEC_Contacts::normalize_phone($phone, $country) : '';
            $v = [
                'site_name'      => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
                'site_host'      => preg_replace('/^www\./', '', (string) wp_parse_url(home_url(), PHP_URL_HOST)),
                'logo'           => ($brand['header'] ?? '') === 'light' ? (string) ($brand['logo'] ?? '') : '',
                'color'          => (string) (get_option('oec_brand_color', '') ?: ($brand['primary'] ?? '')),
                'name'           => trim(wp_unslash($name) . ' ' . wp_unslash($lastname)),
                'email'          => $email,
                'phone'          => $e164 !== '' ? $e164 : $phone,
                'country_name'   => self::country_label($country),
                'question'       => $question,
                'training_title' => (string) ($data['title'] ?? ''),
                'training_url'   => class_exists('OEC_Brochure') && $data ? OEC_Brochure::ficha_url($data) : home_url('/'),
                'training_image' => $image !== '' && class_exists('OEC_Brochure') ? OEC_Brochure::img_url($image, 1080) : '',
                'panel_url'      => get_option('oec_token', '') !== '' ? admin_url('admin.php?page=oec-mi-viaje') : '',
            ];
            if ($v['training_title'] === '') $v['training_title'] = $uid;
            $asunto = oec_consulta_email_subject($v);
            $cuerpo = oec_consulta_email_html($v);
            $texto  = oec_consulta_email_text($v);

            $headers = [
                'Content-Type: text/html; charset=UTF-8',
                // Responder directamente al interesado (sin caracteres que rompan el encabezado).
                'Reply-To: ' . trim(preg_replace('/[\r\n<>",;:\\\\]+/', ' ', $v['name'])) . ' <' . $email . '>',
            ];
            $alt = function ($phpmailer) use ($texto) { $phpmailer->AltBody = $texto; };
            add_action('phpmailer_init', $alt);

            $enviado = wp_mail($destino, $asunto, $cuerpo, $headers);
            remove_action('phpmailer_init', $alt);

            if ($enviado) {
                // Mismo texto que enviar_a_api_oec() más abajo — un solo
                // mensaje de éxito para las dos rutas posibles del formulario.
                wp_send_json_success('¡Listo! Ya recibimos tu consulta — te vamos a contactar a la brevedad.');
            } else {
                wp_send_json_error('Hubo un problema al enviar el mensaje. Por favor intenta de nuevo.');
            }
        }

        /** "Argentina" para AR (extensión intl); el código si no se conoce; '' sin país. */
        private static function country_label($code) {
            if ($code === '' || $code === 'XX') return '';
            if (class_exists('Locale')) {
                $n = (string) \Locale::getDisplayRegion('-' . $code, 'es');
                if ($n !== '' && strcasecmp($n, $code) !== 0) return $n;
            }
            return $code;
        }

        /**
         * Envía los datos a la API de OEC (comportamiento original).
         */
        private function enviar_a_api_oec($uid, $name, $lastname, $email, $phone, $country, $locale) {
            $payload = [
                'uid'          => $uid,
                'name'         => $name,
                'lastname'     => $lastname !== '' ? $lastname : '-',
                'email'        => $email,
                'country'      => $country,
                'locale'       => $locale,
                'phone'        => $phone,
            ] + $this->utm_from_post();

            $res = wp_remote_post('https://oas-api.onlineeducation.center/api-oas/v1/more-info', [
                'timeout' => 20,
                'headers' => [
                    'X-API-TOKEN'  => (string) get_option('oec_token', ''),
                    'Content-Type' => 'application/json',
                ],
                'body'    => wp_json_encode($payload),
            ]);
            $response = is_wp_error($res) ? '' : wp_remote_retrieve_body($res);
            $data = json_decode((string) $response, true);
            return isset($data['success']);
        }

        /** Misma regla que la ficha: abierta hasta el final del día de cierre, en la hora del sitio. */
        private static function enrollment_open($data) {
            return !empty($data['enrollment_end'])
                && substr((string) $data['enrollment_end'], 0, 10) >= current_time('Y-m-d');
        }

        /**
         * Token de journey.oe.center (el mismo que usa el tema para el brochure): constante
         * OEC_JOURNEY_TOKEN de wp-config, opción del plugin o, si no, la del tema (Tema OEC → Chat IA).
         */
        public static function journey_token() {
            if (defined('OEC_JOURNEY_TOKEN') && OEC_JOURNEY_TOKEN) return (string) OEC_JOURNEY_TOKEN;
            $t = trim((string) get_option('oec_journey_token', ''));
            if ($t !== '') return $t;
            if (function_exists('oec_get_options')) {
                $opts = oec_get_options();
                return trim((string) (is_array($opts) ? ($opts['oec_journey_token'] ?? '') : ''));
            }
            return '';
        }

        /** De dónde sale el token ('constant' | 'plugin' | 'theme' | ''), para la pantalla de ajustes. */
        public static function journey_token_source() {
            if (defined('OEC_JOURNEY_TOKEN') && OEC_JOURNEY_TOKEN) return 'constant';
            if (trim((string) get_option('oec_journey_token', '')) !== '') return 'plugin';
            return self::journey_token() !== '' ? 'theme' : '';
        }

        /**
         * POST {OEC_JOURNEY_URL}/v1/notify — "Avísame cuando abra". Del lado del servidor (el token
         * nunca va al navegador), timeout corto; cualquier fallo solo queda en el log.
         * Devuelve el código HTTP (0 = sin respuesta), o null si no hay token.
         */
        /**
         * Consulta de la ficha → journey.oe.center/v1/consulta (src/consulta.js del Worker). Devuelve el código HTTP,
         * o null si el sitio no tiene el token de Lead Journey. Nunca frena el formulario (3 s de espera como máximo).
         */
        public static function consulta_journey($email, $uid, $country, $name, $lastname, $phone, $question) {
            $token = self::journey_token();
            if ($token === '' || get_option('oec_journey_consulta', '0') !== '1') return null;
            $body = ['email' => $email, 'training_uid' => $uid, 'name' => $name, 'lastname' => $lastname, 'phone' => $phone, 'question' => $question, 'source' => 'ficha'];
            $country = strtoupper((string) $country);
            if (preg_match('/^[A-Z]{2}$/', $country) && $country !== 'XX') $body['country'] = $country;
            $base = defined('OEC_JOURNEY_URL') ? OEC_JOURNEY_URL : 'https://journey.oe.center';
            $res  = wp_remote_post(apply_filters('oec_journey_url', $base) . '/v1/consulta', [
                'timeout' => 3,
                'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $token],
                'body'    => wp_json_encode($body),
            ]);
            $code = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
            if ($code < 200 || $code >= 300) {
                error_log('OEC journey: consulta ' . $uid . ' → ' . ($code ?: (is_wp_error($res) ? $res->get_error_message() : 'sin respuesta')));
                return 0;
            }
            return $code;
        }

        /**
         * v1.5.27: consulta de la ficha de un socio → journey.oe.center/v1/consulta con el token de oas-api del sitio
         * (X-OEC-Token, el mismo del registro: OEC_Site_Registry). Devuelve true si el Worker la tomó (2xx).
         */
        public static function consulta_journey_partner($email, $uid, $country, $name, $lastname, $phone, $question, $utm_campaign = '') {
            $token = (string) get_option('oec_token');
            if ($token === '') return false;
            $body = ['email' => $email, 'training_uid' => $uid, 'name' => $name, 'lastname' => $lastname, 'phone' => $phone, 'question' => $question, 'source' => 'ficha_socio'];
            // v1.5.57: si llegó por una campaña de Meta Ads del socio (socio-<número>), la venta queda con él 30 días.
            if ($utm_campaign !== '') $body['utm_campaign'] = $utm_campaign;
            $country = strtoupper((string) $country);
            if (preg_match('/^[A-Z]{2}$/', $country) && $country !== 'XX') $body['country'] = $country;
            $base = defined('OEC_JOURNEY_URL') ? OEC_JOURNEY_URL : 'https://journey.oe.center';
            $res  = wp_remote_post(apply_filters('oec_journey_url', $base) . '/v1/consulta', [
                'timeout' => 5,
                'headers' => ['Content-Type' => 'application/json', 'X-OEC-Token' => $token],
                'body'    => wp_json_encode($body),
            ]);
            $code = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
            if ($code < 200 || $code >= 300) {
                error_log('OEC journey: consulta socio ' . $uid . ' → ' . ($code ?: (is_wp_error($res) ? $res->get_error_message() : 'sin respuesta')));
                return false;
            }
            return true;
        }

        public static function notify_journey($email, $uid, $country = '') {
            $token = self::journey_token();
            if ($token === '') return null;
            $body = ['email' => $email, 'training_uid' => $uid, 'source' => 'ficha'];
            $country = strtoupper((string) $country);
            if (preg_match('/^[A-Z]{2}$/', $country) && $country !== 'XX') $body['country'] = $country;

            $base = defined('OEC_JOURNEY_URL') ? OEC_JOURNEY_URL : 'https://journey.oe.center';
            $res  = wp_remote_post(apply_filters('oec_journey_url', $base) . '/v1/notify', [
                'timeout' => 3,
                'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $token],
                'body'    => wp_json_encode($body),
            ]);
            $code = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
            if ($code < 200 || $code >= 300) {
                error_log('OEC journey: notify ' . $uid . ' → ' . ($code ?: (is_wp_error($res) ? $res->get_error_message() : 'sin respuesta')));
            }
            return $code;
        }

        /**
         * El sistema de créditos solo existe en nuestras comunidades propias
         * (ver OEC_CREDITS_ALLOWED_DOMAINS en oec-main.php) — en un sitio de
         * socio queda completamente inactivo.
         */
        private function credits_enabled() {
            return function_exists('oec_credits_system_enabled') && oec_credits_system_enabled();
        }

        /**
         * Llamada genérica a la API de créditos/cupones (siempre server-side, la
         * API key nunca se expone al navegador). La key solo se usa si el
         * dominio actual está habilitado (credits_enabled()) — en cualquier
         * otro sitio esto ni se llega a leer.
         */
        private function credits_api_request($method, $url, $body = null) {
            $api_key = $this->credits_enabled() ? oec_credits_api_key_value() : '';

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['X-API-KEY: ' . $api_key, 'Content-Type: application/json']);
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
            }
            $response = curl_exec($ch);
            curl_close($ch);

            return json_decode($response, true);
        }

        /**
         * Trae los cupones vigentes (no vencidos) de una edición, ordenados de
         * mayor a menor porcentaje. No incluye el código de descuento — eso solo
         * se revela al confirmar el canje por email.
         */
        private function get_valid_coupons($edition_uid) {
            $data = $this->credits_api_request('GET', 'https://api.onlineeducation.center/contable/api/coupons?edition_uid=' . urlencode($edition_uid));
            if (empty($data) || !is_array($data)) return [];

            // "expiration" es un día de calendario: el cupón vale hasta terminar ese
            // día en la hora del sitio (en UTC vencía 3 horas antes en Argentina).
            $today = current_time('Y-m-d');
            $valid = array_filter($data, function ($coupon) use ($today) {
                $exp = (string) ($coupon['expiration'] ?? '');
                return preg_match('/^\d{4}-\d{2}-\d{2}/', $exp) && substr($exp, 0, 10) >= $today;
            });

            usort($valid, function ($a, $b) { return $b['percentage'] - $a['percentage']; });
            return array_values($valid);
        }

        /**
         * Balance de créditos de un email.
         */
        public function oec_check_credits_ajax() {
            $this->check_nonce();
            // v1.5.32: socio con el chat de Lead Journey: el saldo lo consulta Lead Journey (como en las comunidades, sin
            // confirmar el email; el canje sí se confirma en el chat con un código por email).
            if (!$this->credits_enabled() && class_exists('OEC_Journey_Chat') && OEC_Journey_Chat::active()) {
                $email = sanitize_email($_POST['email'] ?? '');
                if (!is_email($email)) wp_send_json_error('Email inválido.');
                $base = defined('OEC_JOURNEY_URL') ? OEC_JOURNEY_URL : 'https://journey.oe.center';
                $res  = wp_remote_get(apply_filters('oec_journey_url', $base) . '/v1/partner/balance?email=' . rawurlencode($email), [
                    'timeout' => 6,
                    'headers' => ['X-OEC-Token' => (string) get_option('oec_token')],
                ]);
                $body = is_wp_error($res) ? null : json_decode((string) wp_remote_retrieve_body($res), true);
                if (!isset($body['balance'])) wp_send_json_error('No se pudo verificar el balance.');
                wp_send_json_success(['balance' => intval($body['balance'])]);
            }
            if (!$this->credits_enabled()) wp_send_json_error('Este sistema no está disponible en este sitio.');

            $email = sanitize_email($_POST['email'] ?? '');
            if (!is_email($email)) wp_send_json_error('Email inválido.');

            $data = $this->credits_api_request('GET', 'https://api.onlineeducation.center/contable/api/points/' . urlencode($email));
            if (!isset($data['balance'])) wp_send_json_error('No se pudo verificar el balance.');

            wp_send_json_success(['balance' => intval($data['balance'])]);
        }

        /**
         * Lista de descuentos disponibles (porcentaje + créditos que cuesta cada uno).
         */
        public function oec_list_coupons_ajax() {
            $this->check_nonce();
            // v1.5.31: socio con el chat de Lead Journey: los descuentos los da Lead Journey (tiene la clave de la API de
            // créditos) y el canje se hace en el chat. La respuesta lleva chat = true (js/oec-formacion.js, initCreditsBox).
            if (!$this->credits_enabled() && class_exists('OEC_Journey_Chat') && OEC_Journey_Chat::active()) {
                $edition_uid = sanitize_text_field($_POST['edition_uid'] ?? '');
                if (!preg_match('/^te-[A-Za-z0-9]{14}$/', $edition_uid)) wp_send_json_error('Falta edition_uid.');
                $key = 'oec_jcoupons_' . md5($edition_uid);
                $list = get_transient($key);
                if (!is_array($list)) {
                    $base = defined('OEC_JOURNEY_URL') ? OEC_JOURNEY_URL : 'https://journey.oe.center';
                    $res  = wp_remote_get(apply_filters('oec_journey_url', $base) . '/v1/partner/coupons?edition_uid=' . rawurlencode($edition_uid), [
                        'timeout' => 5,
                        'headers' => ['X-OEC-Token' => (string) get_option('oec_token')],
                    ]);
                    $body = is_wp_error($res) ? null : json_decode((string) wp_remote_retrieve_body($res), true);
                    $list = [];
                    foreach ((array) ($body['coupons'] ?? []) as $c) {
                        $pct = intval($c['percentage'] ?? 0); $pts = intval($c['points_value'] ?? 0);
                        if ($pct > 0 && $pts > 0) $list[] = ['percentage' => $pct, 'points_value' => $pts];
                    }
                    if (!is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) set_transient($key, $list, 10 * MINUTE_IN_SECONDS);
                }
                wp_send_json_success(['chat' => true, 'coupons' => $list]);
            }
            if (!$this->credits_enabled()) wp_send_json_error('Este sistema no está disponible en este sitio.');

            $edition_uid = sanitize_text_field($_POST['edition_uid'] ?? '');
            if (!$edition_uid) wp_send_json_error('Falta edition_uid.');

            $coupons = $this->get_valid_coupons($edition_uid);
            $out = array_map(function ($c) {
                return ['percentage' => intval($c['percentage']), 'points_value' => intval($c['points_value'])];
            }, $coupons);

            wp_send_json_success($out);
        }

        /**
         * Paso 1 del canje: valida balance y el cupón pedido contra la lista real
         * (nunca confía ciegamente en lo que mande el navegador), genera un token
         * de un solo uso (expira en 30 min) y manda el email de confirmación.
         */
        public function oec_request_redeem_ajax() {
            $this->check_nonce();
            if (!$this->credits_enabled()) wp_send_json_error('Este sistema no está disponible en este sitio.');

            $email         = sanitize_email($_POST['email'] ?? '');
            $training_uid  = sanitize_text_field($_POST['training_uid'] ?? '');
            $edition_uid   = sanitize_text_field($_POST['edition_uid'] ?? '');
            $points_amount = intval($_POST['points_amount'] ?? 0);
            $training_name = sanitize_text_field($_POST['training_name'] ?? '');

            if (!is_email($email) || !$training_uid || !$edition_uid || $points_amount <= 0) {
                wp_send_json_error('Datos incompletos.');
            }

            // Este paso manda un email real al destinatario — sin este freno,
            // alguien podría usarlo para bombardear de emails a otra persona con
            // solo conocer su dirección.
            if (!$this->throttle('redeem', $email, 2 * MINUTE_IN_SECONDS)) {
                wp_send_json_error('Ya te enviamos un email hace un momento. Revisa tu bandeja (y spam) antes de pedir otro.');
            }

            // Balance
            $balanceData = $this->credits_api_request('GET', 'https://api.onlineeducation.center/contable/api/points/' . urlencode($email));
            $balance = intval($balanceData['balance'] ?? 0);
            if ($balance < $points_amount) wp_send_json_error('No tienes créditos suficientes para este descuento.');

            // El cupón pedido tiene que existir de verdad en la lista vigente — no
            // confiamos en el "discpercent" que mande el navegador.
            $coupons = $this->get_valid_coupons($edition_uid);
            $match = null;
            foreach ($coupons as $c) {
                if (intval($c['points_value']) === $points_amount) { $match = $c; break; }
            }
            if (!$match) wp_send_json_error('Ese descuento ya no está disponible.');

            $token = wp_generate_password(32, false);
            set_transient('oec_redeem_' . $token, [
                'email'          => $email,
                'training_uid'   => $training_uid,
                'edition_uid'    => $edition_uid,
                'points_amount'  => $points_amount,
                'disc_percent'   => intval($match['percentage']),
                'training_name'  => $training_name,
            ], 30 * MINUTE_IN_SECONDS);

            // La página con [oec-confirm-redeem] se crea sola (ver
            // OEC_Admin::oec_ensure_redeem_confirm_page) — nada que configurar acá.
            $confirm_slug = defined('OEC_REDEEM_CONFIRM_SLUG') ? OEC_REDEEM_CONFIRM_SLUG : 'confirmacion-de-canje-de-creditos';
            $confirm_page = get_page_by_path($confirm_slug, OBJECT, 'page');
            $confirm_base = $confirm_page ? get_permalink($confirm_page) : home_url('/');
            $confirm_url  = add_query_arg('oec_redeem_token', $token, $confirm_base);

            $body  = '<p>Se solicitó canjear ' . $points_amount . ' de tus créditos para obtener un ' . intval($match['percentage']) . '% de descuento en <b>' . esc_html($training_name) . '</b>.</p>';
            $body .= '<p>Si fuiste tú, confirma el canje:</p>';
            $body .= '<p><a href="' . esc_url($confirm_url) . '" style="display:inline-block;background:#2271b1;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:700;">CONFIRMAR CANJE</a></p>';
            $body .= '<p>Si no fuiste tú, ignora este email — no se va a descontar nada de tu balance.</p>';
            $body .= '<p>Este enlace es de un solo uso y expira en 30 minutos.</p>';

            $sent = wp_mail($email, 'Confirmación de canje de créditos por descuento', $body, ['Content-Type: text/html; charset=UTF-8']);
            if (!$sent) wp_send_json_error('No se pudo enviar el email de confirmación.');

            wp_send_json_success('Te enviamos un email a ' . esc_html($email) . ' para confirmar el canje.');
        }

        /**
         * CSS de la tarjeta de confirmación de canje — con estilo propio (esta
         * página vive suelta dentro del tema de WordPress, no dentro del Twig
         * de [oec-content], así que no puede depender de su CSS).
         */
        private function credits_page_style() {
            $color = get_option('oec_brand_color', '#a435f0');
            return "<style>
                .oecrd-wrap{max-width:520px;margin:60px auto;padding:0 20px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;box-sizing:border-box;}
                .oecrd-wrap *{box-sizing:border-box;}
                .oecrd-card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:32px;box-shadow:0 4px 16px rgba(0,0,0,.06);}
                .oecrd-icon{width:56px;height:56px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin-bottom:18px;}
                .oecrd-icon.is-ok{background:#ecfdf3;color:#12b76a;}
                .oecrd-icon.is-error{background:#fef3f2;color:#f04438;}
                .oecrd-icon svg{width:28px;height:28px;}
                .oecrd-title{font-size:20px;font-weight:800;color:#111827;margin:0 0 10px;}
                .oecrd-text{font-size:15px;color:#374151;line-height:1.6;margin:0 0 14px;}
                .oecrd-text:last-child{margin-bottom:0;}
                .oecrd-text a{color:{$color};font-weight:700;text-decoration:none;}
                .oecrd-text a:hover{text-decoration:underline;}
                .oecrd-code-box{display:flex;align-items:center;justify-content:space-between;gap:12px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:16px 18px;margin:16px 0;}
                .oecrd-code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:19px;font-weight:700;color:#111827;letter-spacing:.5px;word-break:break-all;}
                .oecrd-copy-btn{display:flex;align-items:center;gap:6px;background:{$color};color:#fff;border:none;border-radius:8px;padding:9px 14px;font-size:13px;font-weight:700;cursor:pointer;flex-shrink:0;white-space:nowrap;}
                .oecrd-copy-btn:hover{opacity:.88;}
                .oecrd-copy-btn svg{width:14px;height:14px;flex-shrink:0;}
                .oecrd-howto{background:#f9fafb;border-radius:10px;padding:14px 16px;font-size:13.5px;color:#4b5563;line-height:1.6;margin-top:18px;}
                .oecrd-howto b{color:#111827;}
                .oecrd-balance{font-size:13.5px;color:#6b7280;margin-top:14px;}
            </style>";
        }

        /**
         * Envuelve el contenido de la página de confirmación en una tarjeta con
         * el estilo de marca (ícono de check/error, título, cuerpo).
         */
        private function credits_page_html($status, $title, $body_html) {
            $icon = $status === 'ok'
                ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>'
                : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>';
            $icon_class = $status === 'ok' ? 'is-ok' : 'is-error';

            return $this->credits_page_style() . '
            <div class="oecrd-wrap">
                <div class="oecrd-card">
                    <div class="oecrd-icon ' . $icon_class . '">' . $icon . '</div>
                    <h2 class="oecrd-title">' . esc_html($title) . '</h2>
                    ' . $body_html . '
                </div>
            </div>';
        }

        /**
         * Paso 2 del canje (shortcode para la página donde cae el link del email):
         * valida el token, resta los créditos de verdad, y manda el código real
         * por un segundo email. El token se borra apenas se usa (un solo uso).
         */
        public function oec_confirm_redeem_shortcode($atts) {
            if (!$this->credits_enabled()) {
                return $this->credits_page_html('error', 'No disponible', '<p class="oecrd-text">Este sistema no está disponible en este sitio.</p>');
            }

            $token = sanitize_text_field($_GET['oec_redeem_token'] ?? '');
            if (!$token) {
                return $this->credits_page_html('error', 'Falta el código', '<p class="oecrd-text">No se proporcionó ningún código de confirmación.</p>');
            }

            $data = get_transient('oec_redeem_' . $token);
            if (!$data) {
                return $this->credits_page_html('error', 'Enlace no válido', '<p class="oecrd-text">Puede que ya se haya usado, o que hayan pasado más de 30 minutos desde que lo pediste. Vuelve a solicitar el canje desde la página de la formación.</p>');
            }

            // Un solo uso: lo borramos ya mismo, antes de procesar nada más.
            delete_transient('oec_redeem_' . $token);

            $email         = $data['email'];
            $training_uid  = $data['training_uid'];
            $edition_uid   = $data['edition_uid'];
            $points_amount = $data['points_amount'];
            $disc_percent  = $data['disc_percent'];
            $training_name = $data['training_name'];

            // Re-chequeo de balance por si cambió entre el paso 1 y este clic
            $balanceData = $this->credits_api_request('GET', 'https://api.onlineeducation.center/contable/api/points/' . urlencode($email));
            $balance = intval($balanceData['balance'] ?? 0);
            if ($balance < $points_amount) {
                return $this->credits_page_html('error', 'Créditos insuficientes', '<p class="oecrd-text">Ya no tienes créditos suficientes para este descuento.</p>');
            }

            // Buscar el cupón vigente que corresponde, para obtener el código real
            $coupons = $this->get_valid_coupons($edition_uid);
            $match = null;
            foreach ($coupons as $c) {
                if (intval($c['points_value']) === $points_amount) { $match = $c; break; }
            }
            if (!$match || empty($match['code'])) {
                return $this->credits_page_html('error', 'Descuento no disponible', '<p class="oecrd-text">No encontramos el descuento seleccionado. Puede que ya no esté disponible.</p>');
            }

            // Restar los créditos
            $this->credits_api_request('POST', 'https://api.onlineeducation.center/contable/api/points', [
                'email'        => $email,
                'amount'       => -$points_amount,
                'reference'    => 'Compra de descuento',
                'training_uid' => $training_uid,
                'edition_uid'  => $edition_uid,
            ]);
            $remaining = $balance - $points_amount;

            // Link directo a la matriculación (mismo criterio que usa el Twig
            // de la formación): si estamos viendo la formación en el sitio de
            // su propia comunidad, el checkout es "register_url"; si no,
            // "register". Si por lo que sea la API no responde, volvemos a la
            // ficha de la formación como respaldo — desde ahí el botón de
            // inscripción real igual funciona.
            $training_url = home_url('/formacion/?id=' . $training_uid);
            $training_data = class_exists('OEC_Api') ? OEC_Api::call('trainings/' . $training_uid) : null;
            if (!empty($training_data['community'])) {
                $in_community = function_exists('oec_is_community_site') && oec_is_community_site($training_data['community']);
                $register_link = $in_community ? ($training_data['register_url'] ?? '') : ($training_data['register'] ?? '');
                if ($register_link) $training_url = $register_link;
            }

            // Email con el código real
            $body  = '<p>¡Gracias por canjear tus créditos!</p>';
            $body .= '<p>El código de descuento del ' . esc_html($disc_percent) . '% para <b>' . esc_html($training_name) . '</b> es:</p>';
            $body .= '<p style="background:#f3f4f6;padding:16px;border-radius:6px;font-weight:700;font-size:18px;">' . esc_html($match['code']) . '</p>';
            $body .= '<p>Para usarlo: inicia tu inscripción y, en el resumen de compra, pégalo en el campo "Código de descuento" y presiona "Aplicar".</p>';
            $body .= '<p><a href="' . esc_url($training_url) . '">Iniciar inscripción</a></p>';
            wp_mail($email, 'Tu código de descuento para ' . $training_name, $body, ['Content-Type: text/html; charset=UTF-8']);

            $code = esc_html($match['code']);
            $body_html = '
                <p class="oecrd-text">El código del descuento del <b>' . esc_html($disc_percent) . '%</b> para <b>' . esc_html($training_name) . '</b> es:</p>
                <div class="oecrd-code-box">
                    <span class="oecrd-code" id="oecrd-code-value">' . $code . '</span>
                    <button type="button" class="oecrd-copy-btn" id="oecrd-copy-btn" data-code="' . $code . '">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>
                        <span class="oecrd-copy-label">Copiar</span>
                    </button>
                </div>
                <div class="oecrd-howto">
                    <b>¿Cómo lo uso?</b><br>
                    <a href="' . esc_url($training_url) . '">Inicia la inscripción</a> y, en el resumen de compra, pega el código en el campo <b>"Código de descuento"</b> y presiona <b>"Aplicar"</b>.
                </div>
                <p class="oecrd-balance">Ahora te quedan <b>' . number_format($remaining, 0, ',', '.') . '</b> créditos. También te enviamos esta información a ' . esc_html($email) . '.</p>
                <script>
                // Saldo nuevo en el navegador (mismas claves que la ficha, el header
                // del tema y el chat IA): si no, el resto del sitio sigue mostrando
                // el saldo de antes del canje. Solo si el email guardado es el del
                // canje (o no hay ninguno: quien abre este link es dueño del email).
                (function(){
                    try {
                        var email = ' . wp_json_encode($email) . ', remaining = ' . (int) $remaining . ';
                        var saved = localStorage.getItem("userEmail");
                        if (saved && saved.trim().toLowerCase() !== email.toLowerCase()) return;
                        if (!saved) localStorage.setItem("userEmail", email);
                        sessionStorage.setItem("userCredits", String(remaining));
                        localStorage.setItem("oec_credits_balance", String(remaining));
                        window.dispatchEvent(new CustomEvent("oec:credits-updated", { detail: { balance: remaining } }));
                    } catch (e) {}
                })();
                (function(){
                    var btn = document.getElementById("oecrd-copy-btn");
                    if (!btn) return;
                    var label = btn.querySelector(".oecrd-copy-label");
                    var original = label.textContent;

                    function flash(text){
                        label.textContent = text;
                        setTimeout(function(){ label.textContent = original; }, 1500);
                    }

                    // navigator.clipboard solo existe en contexto seguro (HTTPS,
                    // o el hostname exacto "localhost") — en un sitio de prueba
                    // por http:// (como oec-test.local) es undefined. Fallback
                    // con execCommand para que el botón funcione igual.
                    function fallbackCopy(text){
                        var ta = document.createElement("textarea");
                        ta.value = text;
                        ta.style.position = "fixed";
                        ta.style.opacity = "0";
                        document.body.appendChild(ta);
                        ta.focus();
                        ta.select();
                        var ok = false;
                        try { ok = document.execCommand("copy"); } catch (e) { ok = false; }
                        document.body.removeChild(ta);
                        return ok;
                    }

                    btn.addEventListener("click", function(){
                        var code = btn.dataset.code;
                        if (navigator.clipboard && window.isSecureContext) {
                            navigator.clipboard.writeText(code).then(
                                function(){ flash("¡Copiado!"); },
                                function(){ flash(fallbackCopy(code) ? "¡Copiado!" : "No se pudo copiar"); }
                            );
                        } else {
                            flash(fallbackCopy(code) ? "¡Copiado!" : "No se pudo copiar");
                        }
                    });
                })();
                </script>';

            return $this->credits_page_html('ok', 'Muchas gracias por canjear créditos por descuentos', $body_html);
        }
    }
}
