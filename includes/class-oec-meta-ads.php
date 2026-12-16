<?php
/**
 * wp-admin → OEC → Meta Ads (v1.5.56): el socio pide campañas de Meta Ads para sus formaciones y ve en qué estado están.
 * Las prepara y las gestiona OEC (ads.oe.center; diseño en docs/meta-ads-socios.md de Lead Journey).
 *
 * - El menú aparece solo si OEC habilitó el sitio en su panel, o si ya tiene campañas. Se consulta por WP-Cron como mucho
 *   una vez por hora: nunca demora wp-admin.
 * - El navegador nunca habla con ads.oe.center: todo pasa por admin-ajax con nonce + manage_options, y el servidor llama
 *   con el token de la API del sitio (X-OEC-Token).
 * - Las piezas son archivos de la biblioteca de medios: se manda el enlace, no el archivo.
 */
if (!defined('ABSPATH')) exit;

if (!class_exists('OEC_Meta_Ads')) {
    class OEC_Meta_Ads {
        const PAGE    = 'oec-meta-ads';
        const NONCE   = 'oec_ads';
        const SHOW    = 'oec_ads_show';
        const CHECKED = 'oec_ads_checked';
        const CRON    = 'oec_ads_refresh';
        // Cuba no está: Meta no permite mostrar anuncios ahí.
        const COUNTRIES = [
            'AR' => 'Argentina', 'BO' => 'Bolivia', 'BR' => 'Brasil', 'CL' => 'Chile', 'CO' => 'Colombia', 'CR' => 'Costa Rica',
            'EC' => 'Ecuador', 'SV' => 'El Salvador', 'ES' => 'España', 'US' => 'Estados Unidos', 'GT' => 'Guatemala',
            'HN' => 'Honduras', 'MX' => 'México', 'NI' => 'Nicaragua', 'PA' => 'Panamá', 'PY' => 'Paraguay', 'PE' => 'Perú',
            'PT' => 'Portugal', 'PR' => 'Puerto Rico', 'DO' => 'República Dominicana', 'UY' => 'Uruguay', 'VE' => 'Venezuela',
        ];

        public static function init() {
            add_action(self::CRON, [__CLASS__, 'refresh']);
            if (!is_admin() || !self::available()) return;
            add_action('admin_menu', [__CLASS__, 'menu'], 21);
            add_action('admin_init', [__CLASS__, 'schedule']);
            add_action('wp_ajax_oec_ads', [__CLASS__, 'ajax']);
            add_action('admin_enqueue_scripts', function ($hook) {
                if (($_GET['page'] ?? '') === self::PAGE) wp_enqueue_media();
            });
        }

        /** Solo en sitios de socios con su token cargado. */
        private static function available() {
            if (function_exists('oec_credits_system_enabled') && oec_credits_system_enabled()) return false;
            return (string) get_option('oec_token', '') !== '';
        }

        public static function menu() {
            if (get_option(self::SHOW) !== '1') return;
            add_submenu_page('oec-main', 'Meta Ads', 'Meta Ads', 'manage_options', self::PAGE, [__CLASS__, 'render_page'], 3);
        }

        /* ── ¿Va el menú? ────────────────────────────────────────────────── */

        public static function schedule() {
            if (wp_doing_ajax() || !current_user_can('manage_options') || get_transient(self::CHECKED)) return;
            set_transient(self::CHECKED, 1, HOUR_IN_SECONDS);
            if (!wp_next_scheduled(self::CRON)) wp_schedule_single_event(time(), self::CRON);
        }

        /** Si ads.oe.center no contesta, queda lo último que se supo. */
        public static function refresh() {
            if (!self::available()) return;
            [$code, $d] = self::remote('status');
            if ($code === 200 && isset($d['show'])) update_option(self::SHOW, $d['show'] ? '1' : '0', true);
        }

        public static function deactivate() {
            wp_clear_scheduled_hook(self::CRON);
            delete_transient(self::CHECKED);
        }

        /* ── ads.oe.center ───────────────────────────────────────────────── */

        /** POST /v1/partner/<op>. Devuelve [código, datos]; código 0 si no hubo respuesta. */
        private static function remote($op, array $body = [], $timeout = 15) {
            $base = apply_filters('oec_ads_url', defined('OEC_ADS_URL') ? OEC_ADS_URL : 'https://ads.oe.center');
            $p = OEC_Site_Registry::payload(true);
            $res = wp_remote_post($base . '/v1/partner/' . $op, [
                'timeout' => $timeout,
                'headers' => ['Content-Type' => 'application/json', 'X-OEC-Token' => (string) get_option('oec_token', '')],
                'body'    => wp_json_encode(['domain' => $p['domain'] ?? '', 'prefix' => $p['prefix'] ?? ''] + $body),
            ]);
            $code = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
            if (!$code || $code >= 500) error_log('OEC Meta Ads: ' . $op . ' → ' . ($code ?: $res->get_error_message()));
            $data = $code ? json_decode((string) wp_remote_retrieve_body($res), true) : null;
            return [is_array($data) ? $code : 0, $data];
        }

        /** Lo que necesitan la pantalla y la solicitud: las ediciones con inscripción abierta y el Pixel del sitio. */
        private static function site_data() {
            $open = array_values(array_filter(OEC_Mi_Viaje::formations(), ['OEC_Mi_Viaje', 'is_open']));
            usort($open, function ($a, $b) { return strcmp($a['enrollment_end'] ?: '9999', $b['enrollment_end'] ?: '9999'); });
            $keep = array_flip(['id', 'title', 'start', 'enrollment_end', 'edition', 'async']);
            return [
                'formations' => array_map(function ($f) use ($keep) { return array_intersect_key($f, $keep); }, $open),
                'pixel'      => (string) get_option('oec_meta_pixel', ''),
            ];
        }

        /** Un texto de $_POST. $raw: tal como se escribió (siempre se muestra como texto, nunca como HTML). */
        private static function post($key, $raw = false) {
            $v = isset($_POST[$key]) && is_scalar($_POST[$key]) ? wp_unslash((string) $_POST[$key]) : '';
            return $raw ? wp_check_invalid_utf8($v, true) : sanitize_text_field($v);
        }

        public static function ajax() {
            check_ajax_referer(self::NONCE, 'nonce');
            if (!current_user_can('manage_options')) wp_send_json_error(null, 403);
            $u  = wp_get_current_user();
            $by = trim($u->display_name . ' (' . $u->user_login . ')');
            switch (self::post('op')) {
                case 'state':
                    [$code, $d] = self::remote('state', self::site_data(), 25); // puede mirar el checkout (hasta 10 s)
                    if ($code === 200) update_option(self::SHOW, !empty($d['enabled']) || !empty($d['campaigns']) ? '1' : '0', true);
                    break;
                case 'request':
                    $assets = [];
                    foreach (array_slice(array_filter(array_map('absint', explode(',', self::post('assets')))), 0, 30) as $id) {
                        $url = wp_get_attachment_url($id);
                        if ($url) $assets[] = ['url' => set_url_scheme($url, 'https'), 'name' => wp_basename($url)];
                    }
                    $attrib = self::post('attrib');
                    [$code, $d] = self::remote('request', self::site_data() + ['request' => [
                        'formation_id' => self::post('formation_id'),
                        'attrib'       => $attrib === '1' ? true : ($attrib === '0' ? false : null),
                        'budget_usd'   => self::post('budget_usd'),
                        'consent'      => self::post('consent'),
                        'start_on'     => self::post('start_on'),
                        'end_on'       => self::post('end_on'),
                        'countries'    => array_values(array_intersect(array_keys(self::COUNTRIES), explode(',', self::post('countries')))),
                        'notes'        => self::post('notes', true),
                        'link'         => esc_url_raw(self::post('link')),
                        'partner_ig'   => self::post('partner_ig'),
                        'assets'       => $assets,
                        'by'           => $by,
                        'email'        => $u->user_email, // a quién se le avisa cuando los anuncios están listos
                        'admin_url'    => admin_url('admin.php?page=' . self::PAGE),
                    ]], 25);
                    break;
                case 'approve':
                case 'changes':
                    [$code, $d] = self::remote(self::post('op'), ['id' => absint($_POST['id'] ?? 0), 'version' => absint($_POST['version'] ?? 0), 'by' => $by, 'note' => self::post('note', true)]);
                    break;
                case 'cancel':
                    [$code, $d] = self::remote('cancel', ['id' => absint($_POST['id'] ?? 0), 'by' => $by]);
                    break;
                case 'contact':
                    [$code, $d] = self::remote('contact', ['wa_phone' => self::post('wa_phone'), 'wa_ok' => self::post('wa_ok') === '1', 'by' => $by]);
                    break;
                case 'seen':
                    [$code, $d] = self::remote('seen', ['id' => absint($_POST['id'] ?? 0), 'rec' => absint($_POST['rec'] ?? 0)]);
                    break;
                default:
                    wp_send_json_error(null, 400);
                    return;
            }
            if ($code === 200) wp_send_json_success($d);
            // Un 401 (el token) o una caída no le dicen nada al socio: va un texto general, en la pantalla.
            $known = $code >= 400 && $code < 500 && $code !== 401 && $code !== 404;
            wp_send_json_error(['message' => $known ? (string) ($d['error'] ?? '') : '', 'field' => $known ? (string) ($d['field'] ?? '') : ''], $known ? $code : 502);
        }

        /* ── Pantalla ────────────────────────────────────────────────────── */

        public static function render_page() {
            $cfg = ['ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce(self::NONCE), 'countries' => self::COUNTRIES, 'today' => current_time('Y-m-d')];
            ?>
            <style>
                .oec-ads { max-width: 1060px; --b: #105a78; }
                .oec-ads * { box-sizing: border-box; }
                .oec-ads-sub { color: #50575e; max-width: 780px; font-size: 14px; }
                .oec-ads h2 { margin: 28px 0 10px; font-size: 17px; }
                .oec-ads-card { background: #fff; border: 1px solid #dcdcde; border-radius: 12px; padding: 18px 20px; margin-bottom: 12px; }
                .oec-ads-top { display: flex; gap: 12px 24px; justify-content: space-between; align-items: flex-start; }
                .oec-ads-card h3 { margin: 0 0 4px; font-size: 15px; line-height: 1.4; }
                .oec-ads-meta { color: #646970; margin: 0; }
                .oec-ads-sug { background: #eef7fa; border-left: 3px solid var(--b); border-radius: 0 8px 8px 0; padding: 10px 14px; margin-top: 12px; }
                .oec-ads-sug p { margin: 2px 0 0; color: #50575e; }
                .oec-ads-new { display: inline-block; margin-left: 6px; border-radius: 20px; padding: 3px 10px; font-size: 12px; font-weight: 600; background: #dbeafe; color: #1e40af; white-space: nowrap; }
                .oec-ads-rec { border-left: 4px solid #2271b1; background: #f6f9fc; padding: 12px 16px; margin: 0 0 12px; white-space: pre-wrap; }
                .oec-ads-chip { display: inline-block; border-radius: 20px; padding: 3px 10px; font-size: 12px; font-weight: 600; background: #f0f0f1; white-space: nowrap; }
                .oec-ads-chip--solicitada, .oec-ads-chip--preparacion, .oec-ads-chip--ok_oec, .oec-ads-chip--aprobar { background: #fcf3dc; color: #7a4d00; }
                .oec-ads-chip--activa, .oec-ads-chip--lista { background: #e3f6e7; color: #14672a; }
                .oec-ads-chip--cancelada { background: #fbeaea; color: #8a2424; }
                .oec-ads .button-primary { background: var(--b); border-color: var(--b); }
                .oec-ads .button-primary:hover, .oec-ads .button-primary:focus { background: #0c465d; border-color: #0c465d; }
                .oec-ads fieldset { border: 0; padding: 0; margin: 0 0 22px; }
                .oec-ads legend, .oec-ads-l { font-weight: 600; font-size: 14px; display: block; margin-bottom: 8px; padding: 0; }
                .oec-ads-opts { display: grid; grid-template-columns: repeat(auto-fit, minmax(270px, 1fr)); gap: 12px; }
                .oec-ads-opt { display: flex; gap: 10px; border: 1px solid #c3c4c7; border-radius: 10px; padding: 14px; cursor: pointer; }
                .oec-ads-opt:has(input:checked) { border-color: var(--b); box-shadow: 0 0 0 1px var(--b); background: #f5fafc; }
                .oec-ads-opt:has(input:disabled) { background: #f6f7f7; cursor: default; }
                .oec-ads-opt input { margin-top: 3px; flex-shrink: 0; }
                .oec-ads-opt span { display: block; color: #50575e; margin-top: 3px; }
                .oec-ads-two { display: flex; flex-wrap: wrap; gap: 16px; }
                .oec-ads-split { background: #f6f7f7; border-radius: 10px; padding: 12px 16px; margin-top: 12px; font-size: 14px; max-width: 480px; }
                .oec-ads-split div { display: flex; justify-content: space-between; gap: 16px; padding: 3px 0; }
                .oec-ads-countries { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 6px; }
                .oec-ads-hint { color: #50575e; max-width: 720px; margin: 0 0 10px; }
                .oec-ads-all { display: inline-block; font-weight: 600; margin-bottom: 8px; }
                .oec-ads-dlg { border: 0; border-radius: 14px; padding: 24px 26px; width: min(540px, 92vw); color: #1d2327; font-size: 14px; }
                .oec-ads-dlg::backdrop { background: rgba(15, 23, 32, .5); }
                .oec-ads-dlg h2 { margin: 0 0 10px; } .oec-ads-dlg h3 { margin: 16px 0 4px; font-size: 14px; } .oec-ads-dlg .button { margin-top: 12px; }
                .oec-ads textarea, .oec-ads input[type=url] { width: 100%; max-width: 720px; }
                .oec-ads-files { margin: 8px 0 12px; padding: 0; list-style: none; }
                .oec-ads-files li { display: flex; gap: 10px; align-items: center; }
                .oec-ads-ok { display: flex; gap: 10px; background: #fff8e5; border: 1px solid #f0dfae; border-radius: 10px; padding: 14px; margin-bottom: 16px; }
                .oec-ads-ok input { margin-top: 2px; flex-shrink: 0; }
                .oec-ads-err { color: #b32d2e; font-weight: 600; margin: 8px 0; }
                .oec-ads-err:empty { display: none; }
                .oec-ads dl { display: grid; grid-template-columns: 190px 1fr; gap: 8px 16px; margin: 16px 0; }
                .oec-ads dt { color: #646970; } .oec-ads dd { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
                .oec-ads h3.oec-ads-h { margin: 24px 0 10px; font-size: 15px; }
                .oec-ads-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; }
                .oec-ads-ad { border: 1px solid #dcdcde; border-radius: 12px; overflow: hidden; }
                .oec-ads-ad > div { padding: 12px 14px; }
                .oec-ads-ad .oec-ads-txt { white-space: pre-wrap; overflow-wrap: anywhere; margin: 0 0 10px; }
                .oec-ads-ad img, .oec-ads-ad video { display: block; width: 100%; height: 320px; object-fit: contain; background: #f0f2f4; }
                .oec-ads-tabs { display: flex; gap: 6px; padding: 10px 14px 0 !important; }
                .oec-ads-tabs .button[aria-pressed=true] { background: var(--b); border-color: var(--b); color: #fff; }
                .oec-ads-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin: 12px 0; }
                .oec-ads-kpis div { background: #f6f7f7; border-radius: 10px; padding: 12px 16px; color: #50575e; }
                .oec-ads-kpis strong { display: block; font-size: 21px; line-height: 1.3; color: #1d2327; }
                .oec-ads-tw { overflow-x: auto; }
                .oec-ads table { width: 100%; border-collapse: collapse; }
                .oec-ads th, .oec-ads td { text-align: left; padding: 9px 10px; border-bottom: 1px solid #e5e5e5; vertical-align: top; }
                .oec-ads th { color: #646970; font-weight: 500; white-space: nowrap; }
                .oec-ads .num { text-align: right; white-space: nowrap; }
                .oec-ads tr.oec-ads-set td { background: #eef5f9; font-weight: 600; }
                .oec-ads tr.oec-ads-one td { color: #50575e; font-size: 13px; }
                .oec-ads tr.oec-ads-one td:first-child { padding-left: 28px; }
                .oec-ads-more { background: none; border: 0; padding: 0; margin-left: 10px; color: var(--b); cursor: pointer; font: inherit; font-weight: 400; font-size: 13px; text-decoration: underline; }
                .oec-ads-go { display: block; }
                .oec-ads-dest { font-size: 13px; margin: 0 0 10px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
                .oec-ads-live { font-size: 13px; margin: 0 0 6px; font-weight: 600; }
                .oec-ads-btns { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 14px; }
                @media (max-width: 600px) { .oec-ads-top { flex-direction: column; } .oec-ads dl { grid-template-columns: 1fr; gap: 2px; } .oec-ads dd { margin-bottom: 10px; } }
            </style>
            <div class="wrap oec-ads">
                <h1>Meta Ads</h1>
                <p class="oec-ads-sub">Pide una campaña de Facebook e Instagram para tus formaciones. OEC la prepara y la gestiona. Antes de publicarla, te la mostramos para que la apruebes.</p>
                <div id="oec-ads-main" aria-live="polite"><div class="oec-ads-card">Cargando…</div></div>
            </div>
            <script>
            (function () {
                var CFG = <?php echo wp_json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
                var main = document.getElementById('oec-ads-main'), D = null;
                var CLOSED = ['finalizada', 'cancelada'], BEFORE = ['solicitada', 'preparacion', 'aprobar', 'ok_oec', 'lista'];
                var NEXT = { solicitada: 'OEC la recibió y va a preparar los anuncios.', preparacion: 'OEC está preparando los anuncios.', aprobar: 'Los anuncios están listos. Míralos y, si te gustan, apruébalos.', ok_oec: 'Ya la aprobaste. OEC hace el último control antes de publicarla.', lista: 'Todo aprobado. OEC la publica en breve.', pausada: 'OEC la detuvo por el momento.' };

                // Todo el texto entra como texto, nunca como HTML.
                function el(tag, attrs, kids) {
                    var n = document.createElement(tag);
                    Object.keys(attrs || {}).forEach(function (k) {
                        if (k === 'click' || k === 'input' || k === 'change' || k === 'submit') n.addEventListener(k, attrs[k]);
                        else if (attrs[k] === true) n.setAttribute(k, '');
                        else if (attrs[k] !== false && attrs[k] !== null && attrs[k] !== undefined) n.setAttribute(k, attrs[k]);
                    });
                    [].concat(kids === undefined ? [] : kids).forEach(function (c) { if (c !== null && c !== false) n.append(c); });
                    return n;
                }
                function post(op, data) {
                    var fd = new FormData(); fd.append('action', 'oec_ads'); fd.append('nonce', CFG.nonce); fd.append('op', op);
                    Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
                    return fetch(CFG.ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); }).then(function (r) {
                        if (r && r.success) return r.data;
                        var e = new Error((r && r.data && r.data.message) || ''); e.field = (r && r.data && r.data.field) || ''; throw e;
                    });
                }
                // El mismo formato que ads.oe.center (src/rules.js): la autorización tiene que coincidir letra por letra.
                function usd(c) { var d = c % 100; return 'USD ' + String(Math.floor(c / 100)).replace(/\B(?=(\d{3})+$)/g, '.') + (d ? ',' + String(d).padStart(2, '0') : ''); }
                function pct(attrib) { return attrib ? D.partner_pct.with : D.partner_pct.without; }
                function split(c, attrib) { var p = Math.floor(c * pct(attrib) / 100); return { partner: p, oec: c - p }; }
                function consent(c, attrib) { return 'Autorizo a descontar de mi cuenta contable hasta ' + usd(split(c, attrib).partner) + ' por esta campaña. Se descuenta solo lo gastado.'; }
                function day(s) { return s ? s.slice(0, 10).split('-').reverse().join('/') : ''; }
                function local(s) { return new Date(s.replace(' ', 'T') + 'Z').toLocaleDateString('es', { day: '2-digit', month: '2-digit', year: 'numeric' }); } // viene en UTC
                function show() { main.replaceChildren.apply(main, arguments); }
                function go() { show.apply(null, arguments); window.scrollTo(0, 0); var h = main.querySelector('h2'); if (h) { h.tabIndex = -1; h.focus({ preventScroll: true }); } }
                function chip(c) { return el('span', { 'class': 'oec-ads-chip oec-ads-chip--' + c.status }, c.status_label); }
                // Hay una recomendación de OEC que el socio todavía no abrió.
                function unread(c) { return c.recs && c.recs.length && c.recs[0].id > (c.rec_seen || 0); }
                function recs(c) {
                    var out = [el('h2', { style: 'margin-top:0' }, 'Recomendación de OEC'), el('p', { 'class': 'oec-ads-meta' }, 'Del ' + local(c.recs[0].at) + '. Revisamos tu campaña tres veces por semana: lunes, miércoles y viernes.'), el('div', { 'class': 'oec-ads-rec' }, c.recs[0].text)];
                    if (c.recs.length > 1) out.push(el('details', {}, [el('summary', {}, 'Recomendaciones anteriores (' + (c.recs.length - 1) + ')')].concat(c.recs.slice(1).map(function (x) { return el('div', {}, [el('p', { 'class': 'oec-ads-meta' }, 'Del ' + local(x.at)), el('div', { 'class': 'oec-ads-rec' }, x.text)]); }))));
                    if (unread(c)) { var id = c.recs[0].id; post('seen', { id: c.id, rec: id }).then(function () { c.rec_seen = id; }).catch(function () {}); }
                    return out;
                }
                function back() { return el('p', {}, el('button', { type: 'button', 'class': 'button-link', click: list }, '← Volver')); }

                function load() {
                    return post('state').then(function (d) { D = d; list(); }).catch(function () {
                        show(el('div', { 'class': 'oec-ads-card' }, [el('p', {}, 'No pudimos cargar tus campañas. Prueba de nuevo en unos minutos.'), el('button', { type: 'button', 'class': 'button', click: load }, 'Reintentar')]));
                    });
                }

                function list() {
                    var out = [];
                    if (!D.enabled) out.push(el('div', { 'class': 'oec-ads-card' }, 'Por ahora no puedes pedir campañas nuevas desde aquí. Si necesitas una, escríbele a OEC.'));
                    if (D.enabled || D.campaigns.length) out.push(avisos());
                    if (D.campaigns.length) {
                        out.push(el('h2', {}, 'Tus campañas'));
                        D.campaigns.forEach(function (c) {
                            out.push(el('div', { 'class': 'oec-ads-card oec-ads-top' }, [
                                el('div', {}, [el('h3', {}, c.title), el('p', { 'class': 'oec-ads-meta' }, (c.attrib ? 'Con atribución' : 'Sin atribución') + ' · ' + usd(c.split.partner + c.split.oec) + ' en total · Solicitada el ' + local(c.created_at)), el('p', {}, [chip(c), unread(c) ? el('span', { 'class': 'oec-ads-new' }, 'Recomendación nueva') : null]), c.reason ? el('p', { 'class': 'oec-ads-meta' }, 'Motivo: ' + c.reason) : NEXT[c.status] ? el('p', { 'class': 'oec-ads-meta' }, NEXT[c.status]) : null]),
                                el('button', { type: 'button', 'class': 'button' + (c.status === 'aprobar' ? ' button-primary' : ''), 'aria-label': (c.status === 'aprobar' ? 'Revisar anuncios: ' : unread(c) ? 'Ver la recomendación nueva: ' : 'Ver campaña: ') + c.title, click: function () { detail(c); } }, c.status === 'aprobar' ? 'Revisar anuncios' : unread(c) ? 'Ver recomendación' : 'Ver')]));
                        });
                    }
                    if (D.enabled) {
                        out.push(el('h2', {}, 'Formaciones con inscripción abierta'));
                        if (!D.formations.length) out.push(el('div', { 'class': 'oec-ads-card' }, 'Ahora no tienes formaciones con inscripción abierta.'));
                        D.formations.forEach(function (f) {
                            var same = function (x) { return x.formation_id === f.id && x.edition === f.edition; };
                            var c = D.campaigns.filter(function (x) { return same(x) && CLOSED.indexOf(x.status) < 0; })[0], s = D.suggestions.filter(same)[0];
                            var meta = [f.edition ? 'Edición ' + f.edition : '', f.async ? 'Inscripción siempre abierta' : f.end ? 'La inscripción cierra el ' + day(f.end) : '', !f.async && f.start ? 'Empieza el ' + day(f.start) : ''].filter(Boolean).join(' · ');
                            out.push(el('div', { 'class': 'oec-ads-card' }, [
                                el('div', { 'class': 'oec-ads-top' }, [el('div', {}, [el('h3', {}, f.title), el('p', { 'class': 'oec-ads-meta' }, meta)]),
                                    c ? chip(c) : el('button', { type: 'button', 'class': 'button button-primary', 'aria-label': 'Solicitar campaña: ' + f.title, click: function () { form(f, s); } }, 'Solicitar campaña')]),
                                s && !c ? el('div', { 'class': 'oec-ads-sug' }, [el('strong', {}, 'OEC te sugiere: ' + s.text), el('p', {}, s.reason)]) : null]));
                        });
                    }
                    show.apply(null, out);
                }

                // El celular para los avisos importantes por WhatsApp: opcional y solo con la casilla marcada.
                function avisos() {
                    var card = el('div', { 'class': 'oec-ads-card' }), err = el('p', { 'class': 'oec-ads-err', role: 'alert' });
                    var head = el('h2', { style: 'margin-top:0' }, 'Avisos por WhatsApp');
                    var why = el('p', { 'class': 'oec-ads-meta' }, 'Además del correo, te avisamos por WhatsApp solo cuando tienes que hacer algo: cuando una campaña está lista para que la apruebes, si lleva una semana esperando tu respuesta o si le queda poco presupuesto. Llegan desde el número oficial de OEC.');
                    var shown = function () {
                        if (D.wa) {
                            card.replaceChildren(head, el('p', {}, 'Recibes los avisos en el +' + D.wa.phone + '.'), why, el('div', { 'class': 'oec-ads-btns' }, [el('button', { type: 'button', 'class': 'button', click: edit }, 'Cambiar el celular'), el('button', { type: 'button', 'class': 'button-link', click: function () { save('', false); } }, 'Dejar de recibir avisos')]), err);
                        } else card.replaceChildren(head, why, el('button', { type: 'button', 'class': 'button', click: edit }, 'Recibir avisos por WhatsApp'), err);
                    };
                    var save = function (phone, ok, b) {
                        err.textContent = ''; if (b) b.disabled = true;
                        post('contact', { wa_phone: phone, wa_ok: ok ? '1' : '0' }).then(function (r) { D.wa = r.wa; shown(); }).catch(function (e) { if (b) b.disabled = false; err.textContent = e.message || 'No pudimos guardarlo. Prueba de nuevo en unos minutos.'; });
                    };
                    var edit = function () {
                        var tel = el('input', { type: 'tel', id: 'oec-ads-wa', placeholder: '+34 600 123 456', maxlength: 25, autocomplete: 'tel', style: 'max-width:260px;width:100%', value: D.wa ? '+' + D.wa.phone : '' });
                        var ok = el('input', { type: 'checkbox', id: 'oec-ads-wa-ok' });
                        var b = el('button', { type: 'button', 'class': 'button button-primary', click: function () {
                            if (!tel.value.trim()) { err.textContent = 'Escribe tu celular.'; tel.focus(); return; }
                            if (!ok.checked) { err.textContent = 'Para recibir avisos por WhatsApp, marca la casilla de aceptación.'; ok.focus(); return; }
                            save(tel.value, true, b);
                        } }, 'Guardar');
                        card.replaceChildren(head, why, el('label', { 'for': 'oec-ads-wa', 'class': 'oec-ads-l' }, 'Tu celular, con el código de país'), tel,
                            el('p', {}, el('label', {}, [ok, ' Acepto recibir avisos de OEC por WhatsApp sobre mis campañas de Meta Ads. Puedo dejar de recibirlos cuando quiera desde esta pantalla.'])),
                            err, el('div', { 'class': 'oec-ads-btns' }, [b, el('button', { type: 'button', 'class': 'button', click: shown }, 'Cancelar')]));
                        tel.focus();
                    };
                    shown();
                    return card;
                }

                function detail(c) {
                    var dl = el('dl'), err = el('p', { 'class': 'oec-ads-err', role: 'alert' });
                    var row = function (a, b) { dl.append(el('dt', {}, a), el('dd', {}, b)); };
                    var link = function (u, t) { return el('div', {}, el('a', { href: u, target: '_blank', rel: 'noopener noreferrer' }, t)); };
                    row('Estado', chip(c)); if (c.reason) row('Motivo', c.reason);
                    row('Atribución', c.attrib ? 'Con atribución: los anuncios llevan a tu sitio' : 'Sin atribución: los anuncios llevan a la comunidad');
                    row('Edición', c.edition + (c.edition_uid ? ' · ' + c.edition_uid : ''));
                    row('Monto total', usd(c.split.partner + c.split.oec) + (c.plan && c.plan.total_cents < c.budget_cents ? ' (autorizaste hasta ' + usd(c.budget_cents) + ')' : '')); row('Pones tú', 'hasta ' + usd(c.split.partner)); if (c.split.oec) row('Pone OEC', 'hasta ' + usd(c.split.oec));
                    if (c.plan) { row('Fechas', 'Del ' + day(c.plan.start) + ' al ' + day(c.plan.end)); row('Los anuncios llevan a', link(c.plan.url, c.plan.url)); }
                    else row('Fechas', [c.start_on ? 'Desde el ' + day(c.start_on) : '', c.end_on ? 'hasta el ' + day(c.end_on) : ''].filter(Boolean).join(' ') || 'Las que sugiera OEC');
                    if (!c.plan) row('Países', c.countries.length >= Object.keys(CFG.countries).length ? 'Todos' : names(c.countries) || 'Los que sugiera OEC');
                    if (c.partner_ig) row('En colaboración con', '@' + c.partner_ig);
                    if (c.notes) row('Comentarios', c.notes);
                    if (c.link || c.assets.length) row('Material', [].concat(c.link ? link(c.link, c.link) : [], c.assets.map(function (a) { return link(a.url, a.name || a.url); })));
                    row('La pidió', c.requested_by + ', el ' + local(c.created_at)); if (c.partner_ok_at && c.plan) row('La aprobó', c.partner_ok_by + ', el ' + local(c.partner_ok_at));
                    var box = el('div'), ask = el('button', { type: 'button', 'class': 'button', click: function () {
                        var yes = el('button', { type: 'button', 'class': 'button button-primary', click: function () {
                            yes.disabled = true; err.textContent = '';
                            post('cancel', { id: c.id }).then(load).catch(function (e) { yes.disabled = false; err.textContent = e.message || 'No pudimos confirmar si se retiró. Actualiza la página antes de repetir.'; });
                        } }, 'Sí, retirar');
                        box.replaceChildren(el('p', {}, '¿Retiras esta solicitud? No se te descuenta nada y puedes pedir otra cuando quieras.'), yes, ' ', el('button', { type: 'button', 'class': 'button', click: function () { box.replaceChildren(ask); } }, 'No, dejarla')); yes.focus();
                    } }, 'Retirar solicitud');
                    if (BEFORE.indexOf(c.status) >= 0) box.append(ask);
                    var card = function () { return el('div', { 'class': 'oec-ads-card' }, [].slice.call(arguments)); }, out = [back(), card(el('h2', { style: 'margin-top:0' }, c.title), NEXT[c.status] ? el('p', {}, NEXT[c.status]) : null, dl)];
                    if (c.recs && c.recs.length) out.push(card.apply(null, recs(c)));
                    if (c.results) out.push(card.apply(null, results(c)));
                    if (c.plan) out.push(card.apply(null, proposal(c)));
                    if (c.status === 'aprobar') out.push(card.apply(null, decide(c)));
                    if (box.childNodes.length) out.push(el('div', {}, [err, box]));
                    go.apply(null, out);
                }

                function names(list) { return list.map(function (x) { return CFG.countries[x] || x; }).join(', '); }
                function num(x) { return String(Math.round(x || 0)).replace(/\B(?=(\d{3})+$)/g, '.'); }
                function table(head, rows) {
                    return el('div', { 'class': 'oec-ads-tw' }, el('table', {}, [el('thead', {}, el('tr', {}, head.map(function (h) { return el('th', { scope: 'col', 'class': h[0] === '#' ? 'num' : null }, h.replace('#', '')); }))), el('tbody', {}, rows)]));
                }

                // La campaña ya existía en Meta: desde cuándo el gasto es del socio.
                function already(c) {
                    return c.results && c.results.count_from ? 'Estos anuncios ya se mostraban antes de tu solicitud. El gasto cuenta para ti desde el ' + day(c.results.count_from) + ': lo anterior lo pagó OEC.'
                        : 'Estos anuncios ya se están mostrando y los paga OEC. Si los apruebas, siguen con tu presupuesto. Solo se te cuenta lo que se gaste desde entonces.';
                }

                // Lo que se aprueba: a quién, cuánto y cada anuncio como se va a ver.
                function proposal(c) {
                    var p = c.plan;
                    return [el('h2', { style: 'margin-top:0' }, 'Los anuncios'), p.running ? el('p', { 'class': 'oec-ads-sug' }, already(c)) : null, p.summary ? el('p', { style: 'white-space:pre-wrap' }, p.summary) : null,
                        el('div', { 'class': 'oec-ads-grid' }, p.ads.map(function (a) {
                            var view = el('div', { style: 'padding:0' }), tabs = el('div', { 'class': 'oec-ads-tabs' }), live = el('p', { 'class': 'oec-ads-live' });
                            var put = function (m, b) {
                                view.replaceChildren(m.type === 'video' ? el('video', { src: m.url, poster: m.cover, controls: true, preload: 'none', playsinline: true }) : el('a', { href: p.url, target: '_blank', rel: 'noopener noreferrer', title: 'Abrir la página a la que lleva el anuncio', 'class': 'oec-ads-go' }, el('img', { src: m.url, alt: 'Anuncio: ' + a.title + '. Abre la página a la que lleva.' })));
                                [].forEach.call(tabs.children, function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
                                // Ya publicado: dónde verlo y compartirlo.
                                var go = function (u, t) { return u ? el('a', { href: u, target: '_blank', rel: 'noopener noreferrer' }, t) : null; };
                                var ls = m.live ? [go(m.live.ig, 'Instagram'), go(m.live.fb, 'Facebook'), go(m.live.preview, 'Vista previa de Meta')].filter(Boolean) : [];
                                live.replaceChildren.apply(live, ls.length ? ['Verlo publicado: '].concat(ls.reduce(function (o, x, i) { return o.concat(i ? [' · ', x] : [x]); }, [])) : []);
                                live.hidden = !ls.length;
                            };
                            var label = { '4x5': 'En el muro', '1x1': 'Cuadrado', '9x16': 'En historias' };
                            a.media.forEach(function (m) { var b = el('button', { type: 'button', 'class': 'button button-small', click: function () { put(m, b); } }, label[m.format]); tabs.append(b); });
                            put(a.media[0], tabs.children[0]);
                            return el('div', { 'class': 'oec-ads-ad' }, [view, a.media.length > 1 ? tabs : null, el('div', {}, [live, p.url ? el('p', { 'class': 'oec-ads-dest', title: p.url }, ['Lleva a: ', el('a', { href: p.url, target: '_blank', rel: 'noopener noreferrer' }, p.url.replace(/^https:\/\//, ''))]) : null, a.colab && p.partnership ? el('p', { 'class': 'oec-ads-meta' }, 'En colaboración con @' + p.partnership) : null, el('p', { 'class': 'oec-ads-txt' }, a.text), el('strong', {}, a.title), a.desc ? el('p', { 'class': 'oec-ads-meta' }, a.desc) : null])]);
                        })),
                        el('h3', { 'class': 'oec-ads-h' }, 'A quién se los mostramos'),
                        table(['Grupo', 'Personas', 'Países', 'Edad', '#Monto'], p.adsets.map(function (s) { return el('tr', {}, [el('td', {}, el('strong', {}, s.name)), el('td', {}, s.audience), el('td', {}, names(s.countries)), el('td', {}, s.age_min + (s.age_max >= 65 ? ' o más' : ' a ' + s.age_max)), el('td', { 'class': 'num' }, usd(s.budget_cents))]); }))];
                }

                function decide(c) {
                    var err = el('p', { 'class': 'oec-ads-err', role: 'alert' }), box = el('div');
                    var fail = function (b) { return function (e) { b.disabled = false; err.textContent = e.message || 'No pudimos confirmar tu respuesta. Actualiza la página antes de repetir.'; }; };
                    var said = function (t) { return function () { main.prepend(el('div', { 'class': 'notice notice-success inline' }, el('p', {}, t))); window.scrollTo(0, 0); }; };
                    var first = function () {
                        var yes = el('button', { type: 'button', 'class': 'button button-primary button-hero', click: function () { yes.disabled = true; err.textContent = ''; post('approve', { id: c.id, version: c.version }).then(load).then(said('Aprobaste la campaña. OEC hace el último control y la publica.')).catch(fail(yes)); } }, 'Aprobar');
                        box.replaceChildren(el('div', { 'class': 'oec-ads-btns' }, [yes, el('button', { type: 'button', 'class': 'button button-hero', click: second }, 'Pedir cambios')]));
                    };
                    var second = function () {
                        var t = el('textarea', { id: 'oec-ads-ch', rows: 4, maxlength: 2000 });
                        var send = el('button', { type: 'button', 'class': 'button button-primary', click: function () { err.textContent = ''; if (!t.value.trim()) { err.textContent = 'Escribe qué quieres cambiar.'; t.focus(); return; } send.disabled = true; post('changes', { id: c.id, version: c.version, note: t.value }).then(load).then(said('Recibimos tu pedido. Te avisamos cuando los anuncios estén listos para revisar de nuevo.')).catch(fail(send)); } }, 'Enviar');
                        box.replaceChildren(el('label', { 'for': 'oec-ads-ch', 'class': 'oec-ads-l' }, '¿Qué quieres cambiar?'), t, el('div', { 'class': 'oec-ads-btns' }, [send, el('button', { type: 'button', 'class': 'button', click: first }, 'Volver')])); t.focus();
                    };
                    first();
                    return [el('h2', { style: 'margin-top:0' }, '¿Aprobamos esta campaña?'), el('p', {}, 'Si la apruebas, se te descuentan hasta ' + usd(c.split.partner) + ', solo por lo que se gaste.'), err, box];
                }

                function results(c) {
                    var r = c.results, t = r.totals, days = (Date.now() - new Date(r.live_on.replace(' ', 'T') + 'Z')) / 864e5, roas = function (x) { return x.spend ? (x.value / x.spend).toFixed(2).replace('.', ',') : '—'; };
                    var out = [el('h2', { style: 'margin-top:0' }, 'Resultados'), el('p', { 'class': 'oec-ads-meta' }, r.synced_at ? 'Datos actualizados el ' + local(r.synced_at) + '. Las inscripciones y su valor son los que informa Meta: pueden incluir otras formaciones y sumarse con unos días de demora.' : 'La campaña ya está publicada. Los resultados aparecen a partir de mañana.')];
                    if (!r.synced_at) return out;
                    var few = t.purchases === 0, kpi = function (a, b) { return el('div', {}, [a, el('strong', {}, b)]); };
                    out.push(el('div', { 'class': 'oec-ads-kpis' }, [kpi('Gastado', usd(t.spend)), kpi('Inscripciones', num(t.purchases)), few ? null : kpi('Costo por inscripción', usd(Math.round(t.spend / t.purchases))), few ? null : kpi('Por cada dólar, vuelven', 'USD ' + roas(t))]));
                    if (c.status !== 'finalizada' && (few || days < 3)) out.push(el('p', {}, few ? 'Todavía no hay inscripciones para saber cómo rinde.' : 'Son los primeros días: estos números todavía pueden cambiar mucho.'));
                    if (c.status === 'finalizada') out.push(el('p', {}, el('strong', {}, 'Terminó el ' + day(r.live_end) + '. De lo gastado, te corresponden ' + usd(r.spent_split.partner) + '.')));
                    var cells = function (x) { return [usd(x.spend), num(x.impressions), num(x.clicks), num(x.purchases), usd(x.value), roas(x)].map(function (v) { return el('td', { 'class': 'num' }, v); }); };
                    var rows = [];
                    ((c.plan || {}).adsets || []).forEach(function (s) {
                        var d = r.adsets[s.key]; if (!d) return;
                        var mine = s.ads.filter(function (k) { return d.ads[k]; }).map(function (k) { var a = c.plan.ads.filter(function (x) { return x.key === k; })[0]; return el('tr', { 'class': 'oec-ads-one', hidden: true }, [el('td', {}, 'Anuncio: ' + (a ? a.title : k))].concat(cells(d.ads[k]))); });
                        var more = mine.length ? el('button', { type: 'button', 'class': 'oec-ads-more', 'aria-expanded': 'false', click: function () { var open = more.getAttribute('aria-expanded') !== 'true'; more.setAttribute('aria-expanded', open ? 'true' : 'false'); more.textContent = open ? 'Ocultar' : (mine.length === 1 ? 'Ver el anuncio' : 'Ver los ' + mine.length + ' anuncios'); mine.forEach(function (r) { r.hidden = !open; }); } }, mine.length === 1 ? 'Ver el anuncio' : 'Ver los ' + mine.length + ' anuncios') : null;
                        rows.push(el('tr', { 'class': 'oec-ads-set' }, [el('td', {}, ['Grupo: ' + s.name, more])].concat(cells(d.totals))));
                        rows = rows.concat(mine);
                    });
                    if (rows.length) out.push(table(['Grupo de anuncios', '#Gastado', '#Veces visto', '#Clics', '#Inscripciones', '#Valor', '#ROAS'], rows));
                    return out;
                }

                // A quién le queda la venta en cada caso.
                function explain() {
                    var close = el('button', { type: 'button', 'class': 'button button-primary', click: function () { dlg.close(); } }, 'Entendido');
                    var part = function (a) { return 'Pones el ' + pct(a) + '\u00a0% de la campaña y OEC el ' + (100 - pct(a)) + '\u00a0%.'; };
                    var dlg = el('dialog', { 'class': 'oec-ads-dlg', 'aria-labelledby': 'oec-ads-dt' }, [el('h2', { id: 'oec-ads-dt' }, '¿Qué es la atribución?'),
                        el('p', {}, 'Cada venta se atribuye al sitio por el que se inscribe la persona. Por eso importa a dónde llevan los anuncios.'),
                        el('h3', {}, 'Con atribución'), el('p', {}, 'El anuncio lleva a la página de la formación en tu sitio. La persona se inscribe desde ahí y tú ganas la atribución porcentual de la venta. ' + part(true)),
                        el('h3', {}, 'Sin atribución'), el('p', {}, 'El anuncio lleva a la página de la formación en la comunidad de OEC. La atribución porcentual de la venta la gana Online Education Center. ' + part(false)), close]);
                    dlg.addEventListener('close', function () { dlg.remove(); });
                    main.append(dlg); dlg.showModal();
                }

                function form(f, s) {
                    var files = [], err = el('p', { 'class': 'oec-ads-err', role: 'alert' });
                    var radio = function (v, t, d, off) { return el('label', { 'class': 'oec-ads-opt' }, [el('input', { type: 'radio', name: 'attrib', value: v, required: true, disabled: off, change: calc }), el('div', {}, [el('strong', {}, t), el('span', {}, d)])]); };
                    var budget = el('input', { type: 'number', id: 'oec-ads-b', name: 'budget_usd', min: D.min_cents / 100, step: '0.01', required: true, inputmode: 'decimal', value: s && s.budget_cents ? s.budget_cents / 100 : '', input: calc });
                    var res = el('div', { 'class': 'oec-ads-split' }), okText = el('span'), ok = el('input', { type: 'checkbox', required: true, name: 'ok' });
                    var start = el('input', { type: 'date', id: 'oec-ads-s', min: CFG.today, max: f.end }), end = el('input', { type: 'date', id: 'oec-ads-e', min: CFG.today, max: f.end });
                    var ul = el('ul', { 'class': 'oec-ads-files' }), frame = null;
                    var drawFiles = function () { ul.replaceChildren.apply(ul, files.map(function (a) { return el('li', {}, [a.name, el('button', { type: 'button', 'class': 'button-link', 'aria-label': 'Quitar ' + a.name, click: function () { files.splice(files.indexOf(a), 1); drawFiles(); } }, 'Quitar')]); })); };
                    var pick = el('button', { type: 'button', 'class': 'button', click: function () {
                        if (!frame) {
                            frame = wp.media({ title: 'Elige imágenes o videos', button: { text: 'Usar estos archivos' }, multiple: 'add', library: { type: ['image', 'video'] } });
                            frame.on('select', function () { frame.state().get('selection').each(function (m) { if (files.length < 30 && !files.some(function (a) { return a.id === m.id; })) files.push({ id: m.id, name: m.get('filename') || m.get('title') }); }); drawFiles(); });
                        }
                        frame.open();
                    } }, 'Elegir imágenes o videos');
                    var ig = el('input', { type: 'text', id: 'oec-ads-ig', placeholder: '@tucuenta', maxlength: 100, autocomplete: 'off', style: 'max-width:320px;width:100%' });
                    var notes = el('textarea', { id: 'oec-ads-n', rows: 4, maxlength: 4000 }), drive = el('input', { type: 'url', id: 'oec-ads-d', placeholder: 'https://' });
                    var send = el('button', { type: 'submit', 'class': 'button button-primary button-hero' }, 'Enviar solicitud');
                    var hint = function (t) { return el('p', { 'class': 'oec-ads-hint' }, t); };
                    var lab = function (id, t) { return el('label', { 'for': id, 'class': 'oec-ads-l' }, t); };
                    var all = el('input', { type: 'checkbox', change: function () { picks.forEach(function (x) { x.checked = all.checked; }); } });
                    var picks = Object.keys(CFG.countries).map(function (k) { return el('input', { type: 'checkbox', name: 'country', value: k, change: function () {
                        var n = picks.filter(function (x) { return x.checked; }).length; all.checked = n === picks.length; all.indeterminate = n > 0 && n < picks.length;
                    } }); });
                    var boxes = picks.map(function (x) { return el('label', {}, [x, ' ' + CFG.countries[x.value]]); });
                    // Las fechas de la formación, y un toque para terminar en una de ellas.
                    var begun = f.start && f.start <= CFG.today, until = function (d, t) { return el('button', { type: 'button', 'class': 'button', click: function () { end.value = d; } }, t + ' (' + day(d) + ')'); };
                    var facts = [f.async ? 'Esta formación se puede empezar en cualquier momento.' : f.start ? (begun ? 'La formación empezó el ' : 'La formación empieza el ') + day(f.start) + '.' : '', f.end ? (begun ? 'La inscripción sigue abierta hasta el ' : 'La inscripción cierra el ') + day(f.end) + '.' : ''].filter(Boolean).join(' ');
                    var quick = [f.start && !begun && (!f.end || f.start <= f.end) ? until(f.start, 'Hasta el comienzo') : null, f.end ? until(f.end, 'Hasta el cierre de inscripción') : null].filter(Boolean);

                    var fm = el('form', { 'class': 'oec-ads-card', submit: function (e) {
                        e.preventDefault(); err.textContent = ''; send.disabled = true; send.textContent = 'Enviando…';
                        var v = vals();
                        post('request', { formation_id: f.id, attrib: v.attrib ? '1' : '0', budget_usd: v.cents / 100, consent: consent(v.cents, v.attrib), start_on: start.value, end_on: end.value,
                            countries: picks.filter(function (x) { return x.checked; }).map(function (x) { return x.value; }).join(','), notes: notes.value, partner_ig: ig.value, link: drive.value, assets: files.map(function (a) { return a.id; }).join(',') })
                            .then(load).then(function () { main.prepend(el('div', { 'class': 'notice notice-success inline' }, el('p', {}, 'Recibimos tu solicitud. Puedes seguir su estado en esta pantalla.'))); window.scrollTo(0, 0); })
                            .catch(function (x) { send.disabled = false; send.textContent = 'Enviar solicitud'; err.textContent = x.message || 'No pudimos confirmar si se envió. Actualiza la página antes de repetir.'; err.scrollIntoView({ block: 'center' }); });
                    } }, [
                        el('h2', { style: 'margin-top:0' }, 'Solicitar campaña'), el('p', { 'class': 'oec-ads-sub' }, f.title + (f.edition ? ' · Edición ' + f.edition : '')),
                        s ? el('div', { 'class': 'oec-ads-sug', style: 'margin-bottom:20px' }, [el('strong', {}, 'OEC te sugiere: ' + s.text), el('p', {}, s.reason)]) : null,
                        el('fieldset', {}, [el('legend', {}, '¿A dónde llevan los anuncios?'), el('div', { 'class': 'oec-ads-opts' }, [
                            radio('0', 'Sin atribución', 'Los anuncios llevan a la comunidad de OEC, que gana la atribución de las ventas. Tú pones el ' + pct(false) + '\u00a0% y OEC el ' + (100 - pct(false)) + '\u00a0%.', false),
                            radio('1', 'Con atribución', 'Los anuncios llevan a tu sitio y ganas la atribución de las ventas. Tú pones el ' + pct(true) + '\u00a0% y OEC el ' + (100 - pct(true)) + '\u00a0%.' + (D.attrib_ready ? '' : ' Todavía no está disponible: falta activar la medición de ventas. Escríbele a OEC para activarla.'), !D.attrib_ready)]),
                            el('p', {}, el('button', { type: 'button', 'class': 'button-link', click: explain }, '¿Qué es la atribución?'))]),
                        el('fieldset', {}, [lab('oec-ads-b', 'Monto total de la campaña (USD)'), budget, el('p', { 'class': 'description' }, 'Mínimo ' + usd(D.min_cents) + '. Es el total, no por día.'), res]),
                        el('h2', {}, 'Opcional'), el('p', { 'class': 'oec-ads-meta', style: 'margin-bottom:16px' }, 'Lo que dejes vacío lo define OEC y lo ves antes de aprobar.'),
                        el('fieldset', {}, [el('legend', {}, 'Fechas de la campaña'), facts ? hint(facts) : null, el('div', { 'class': 'oec-ads-two' }, [el('div', {}, [lab('oec-ads-s', 'Desde'), start]), el('div', {}, [lab('oec-ads-e', 'Hasta'), end])]), quick.length ? el('div', { 'class': 'oec-ads-btns' }, quick) : null]),
                        el('fieldset', {}, [el('legend', {}, 'Países'), el('label', { 'class': 'oec-ads-all' }, [all, ' Todos']), el('div', { 'class': 'oec-ads-countries' }, boxes)]),
                        el('fieldset', {}, [el('span', { 'class': 'oec-ads-l' }, 'Imágenes y videos'), hint('Nos sirven como orientación. Podemos usarlos dentro de los anuncios, por ejemplo de fondo, pero no son las piezas finales: esas las diseña OEC y las ves antes de aprobar.'), pick, ul, lab('oec-ads-d', 'O el enlace a una carpeta con tu material'), drive]),
                        el('fieldset', {}, [lab('oec-ads-ig', 'Tu cuenta de Instagram para anuncios en colaboración (opcional)'), hint('Además de los anuncios de siempre, hacemos copias en colaboración: aparecen publicadas por la comunidad y por tu cuenta juntas, con tu nombre y tu foto. Suelen generar más confianza y mejores resultados. Instagram te va a pedir que aceptes la colaboración, y te avisamos cuándo. Si prefieres no hacerlo, déjalo vacío.'), ig]),
                        el('fieldset', {}, [lab('oec-ads-n', 'Textos o comentarios'), hint('Cuéntanos qué es lo más destacable de la formación, a quién le sirve y qué te gustaría transmitir. Nos orienta para escribir los anuncios: no hace falta que sean los textos finales.'), notes]),
                        el('label', { 'class': 'oec-ads-ok' }, [ok, okText]), err, send]);
                    function vals() { var r = fm && fm.querySelector('[name=attrib]:checked'); return { attrib: r ? r.value === '1' : null, cents: Math.round(Number(budget.value) * 100) || 0 }; }
                    function calc() {
                        var v = vals(), ready = v.attrib !== null && v.cents > 0;
                        ok.checked = false; ok.disabled = !ready; // otro monto: se autoriza de nuevo
                        okText.textContent = ready ? consent(v.cents, v.attrib) : 'Elige a dónde llevan los anuncios y el monto para ver cuánto autorizas a descontar.';
                        res.hidden = !ready; if (!ready) return;
                        var p = split(v.cents, v.attrib), row = function (a, b) { return el('div', {}, [el('span', {}, a), el('strong', {}, usd(b))]); };
                        res.replaceChildren(row('Pones tú (' + pct(v.attrib) + ' %), hasta', p.partner), row('Pone OEC (' + (100 - pct(v.attrib)) + ' %), hasta', p.oec));
                    }
                    calc(); go(back(), fm);
                }
                load();
            })();
            </script>
            <?php
        }
    }
}
