<?php
/**
 * Automatizaciones de Mi viaje (desde v1.5.36; docs/socios-herramientas.md de Lead Journey, Etapa 3, y src/partner-auto.js).
 *
 * Lead Journey decide qué email toca y cuándo; este sitio lo envía con el Gmail del socio (el permiso no sale de acá).
 * Cada 10 minutos, si hay algo prendido, WP-Cron pide los envíos pendientes, los manda y avisa el resultado.
 *
 * Nunca dos veces: cada envío se anota ANTES de mandarlo (único por envío e intento). Si se corta en el medio queda
 * "unknown" y no se repite. "retry" solo cuando seguro no salió (OEC_Mailer::$outcome).
 *
 * Opciones: oec_mv_auto (ajustes y textos; "rev" crece con cada cambio, para que un pedido viejo no pise al nuevo),
 * oec_mv_auto_synced (el último "rev" que recibió Lead Journey) y oec_mv_auto_active (¿hace falta la tarea?).
 * oec_mv_forms_next: desde cuándo se puede mandar de nuevo la lista de formaciones (una vez por día, para saber cuáles
 * volvieron a abrir).
 * También avisa a Lead Journey las bajas del link del email (oec_mail_unsubs.mv_synced).
 */
if (!defined('ABSPATH')) exit;

if (!class_exists('OEC_Mi_Viaje_Auto')) {
    class OEC_Mi_Viaje_Auto {
        const DB_VERSION = '1';
        const HOOK       = 'oec_mv_auto';
        const HOOK_ONCE  = 'oec_mv_auto_once';
        const HOOK_UNSUB = 'oec_mv_unsubs';
        const FLOWS = [
            'brochure' => [
                'name'  => 'Brochure con seguimiento',
                'desc'  => 'Cuando alguien deja sus datos en el formulario de una formación con la inscripción abierta, recibe el brochure en unos minutos. A los 2 días hábiles le preguntas si pudo verlo. Se corta si empieza la inscripción, se inscribe, se da de baja, cierra la inscripción o marcas "Se inscribió" o "No le interesa".',
                'steps' => [
                    1 => ['label' => 'Apenas deja sus datos: el brochure', 'need' => '{brochure}',
                          'subject' => '{nombre}, el programa de {formacion}',
                          'body'    => "Hola {nombre}:\n\n¡Gracias por tu interés en {formacion}! Aquí tienes el programa completo:\n{brochure}\n\nY toda la información, con la inscripción:\n{link}\n\nSi te queda alguna duda, responde este email y te ayudo.\n\n¡Saludos!"],
                    2 => ['label' => 'A los 2 días hábiles: ¿pudiste verlo?', 'need' => '',
                          'subject' => '{nombre}, ¿pudiste ver el programa de {formacion}?',
                          'body'    => "Hola {nombre}:\n\n¿Pudiste ver el programa de {formacion}? Por si te sirve, el precio para tu país es {precio}.\n\nEl programa:\n{brochure}\n\nLa inscripción:\n{link}\n\nSi tienes alguna duda, responde este email.\n\n¡Saludos!"],
                ],
                'vars'  => ['nombre', 'apellido', 'formacion', 'link', 'brochure', 'precio', 'vencimiento'],
            ],
            // v1.5.37. La ficha cerrada ya ofrece avisar ("te avisará por email apenas vuelva a abrir").
            'notify' => [
                'name'  => 'Avísame cuando abra',
                'desc'  => 'Cuando alguien deja sus datos en la ficha de una formación con la inscripción cerrada, recibe un email cuando vuelve a abrir: uno si hay una edición nueva y otro si es la misma. Si no sabemos qué edición era, va el segundo. Revisamos tus formaciones una vez por día. Sale una sola vez por apertura y en horario de día para la persona. Si vuelve a cerrar antes de que salga, espera la próxima apertura. Se corta si se inscribe o empieza la inscripción, se da de baja o marcas "Se inscribió" o "No le interesa". Si la apagas, se cancelan los avisos pendientes.',
                'steps' => [
                    // "was": el texto hasta la 1.5.42. Si se guardó sin cambios, se usa el de ahora.
                    1 => ['label' => 'Edición nueva: ya puede inscribirse', 'need' => '{link}',
                          'subject' => '{nombre}, ya puedes inscribirte en la nueva edición de {formacion}',
                          'body'    => "Hola {nombre}:\n\nDejaste tus datos para saber cuándo abría la inscripción a {formacion}. ¡Ya puedes inscribirte en la nueva edición!\n\nFecha de inicio: {inicio}\n\nAquí tienes toda la información y la inscripción:\n{link}\n\nSi tienes alguna duda, responde este email y te ayudo.\n\n¡Saludos!",
                          'was'     => [
                              'subject' => '{nombre}, ya abrió la inscripción a {formacion}',
                              'body'    => "Hola {nombre}:\n\nDejaste tus datos para saber cuándo abría la inscripción a {formacion}. ¡Ya está abierta!\n\nAquí tienes toda la información y la inscripción:\n{link}\n\nSi tienes alguna duda, responde este email y te ayudo.\n\n¡Saludos!",
                          ]],
                    // Lead Journey no lo manda como paso 2: es el paso 1 con variant distinto de "new" (ver process()).
                    2 => ['label' => 'La misma edición: volvió a abrir', 'need' => '{link}',
                          'subject' => '{nombre}, volvió a abrir la inscripción a {formacion}',
                          'body'    => "Hola {nombre}:\n\nDejaste tus datos para saber cuándo abría la inscripción a {formacion}. ¡Volvió a abrir! Puedes inscribirte hasta el {vencimiento}.\n\nAquí tienes toda la información y la inscripción:\n{link}\n\nSi tienes alguna duda, responde este email y te ayudo.\n\n¡Saludos!"],
                ],
                'vars'  => ['nombre', 'apellido', 'formacion', 'link', 'precio', 'vencimiento', 'inicio'],
            ],
            // v1.5.38. {inscripcion}: el checkout en el subdominio del socio (lo manda Lead Journey con el envío).
            'recovery' => [
                'name'  => 'Recuperación de checkout',
                'desc'  => 'Cuando alguien empieza a inscribirse en tu checkout y no termina de pagar, le escribes tú: a la hora y al día siguiente, en horario de día para la persona. Si está apagada, le escribe OEC; nunca los dos. OEC también la sigue si tu sitio no se comunica o no envía el primer email en 3 horas, si se desconecta tu Gmail, o si ya le estaba escribiendo. Importante: por ahora no recibimos la forma de pago, así que no podemos distinguir los pagos manuales (por ejemplo, por transferencia). Tu sitio también puede escribirles a esas personas, aunque ya hayan informado el pago. Se corta si paga, se da de baja, cierra la inscripción o marcas "Se inscribió" o "No le interesa".',
                'steps' => [
                    1 => ['label' => 'A la hora: ¿te quedó alguna duda?', 'need' => '{inscripcion}',
                          'subject' => '{nombre}, ¿te quedó alguna duda sobre {formacion}?',
                          'body'    => "Hola {nombre}:\n\nVi que empezaste tu inscripción a {formacion} y no llegaste a terminarla. ¿Te quedó alguna duda?\n\nPuedes retomarla aquí:\n{inscripcion}\n\nToda la información de la formación:\n{link}\n\nSi necesitas ayuda, responde este email.\n\n¡Saludos!"],
                    2 => ['label' => 'Al día siguiente: para terminar la inscripción', 'need' => '{inscripcion}',
                          'subject' => '{nombre}, tu inscripción a {formacion} quedó pendiente',
                          'body'    => "Hola {nombre}:\n\nTu inscripción a {formacion} todavía está pendiente. Puedes terminarla aquí:\n{inscripcion}\n\nSi tuviste algún problema con el pago, responde este email y te ayudo.\n\n¡Saludos!"],
                ],
                'vars'  => ['nombre', 'apellido', 'formacion', 'link', 'inscripcion', 'precio', 'vencimiento'],
            ],
        ];

        /** Corre siempre (también en WP-Cron y en el link de baja, no solo en wp-admin). */
        public static function init() {
            add_filter('cron_schedules', function ($s) {
                $s['oec_10min'] = ['interval' => 600, 'display' => 'Cada 10 minutos (OEC)'];
                return $s;
            });
            add_action('init', [__CLASS__, 'maybe_install'], 11);
            add_action('init', [__CLASS__, 'schedule'], 31);
            add_action(self::HOOK, [__CLASS__, 'run']);
            add_action(self::HOOK_ONCE, [__CLASS__, 'run']);
            add_action(self::HOOK_UNSUB, [__CLASS__, 'sync_unsubs']);
            add_action('oec_mail_unsubscribed', [__CLASS__, 'queue_unsubs']);
            add_action('oec_google_changed', [__CLASS__, 'touch']);
        }

        private static function table() {
            global $wpdb;
            return $wpdb->prefix . 'oec_mv_jobs';
        }

        public static function maybe_install() {
            if (get_option('oec_mv_auto_db') === self::DB_VERSION) return;
            global $wpdb;
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta("CREATE TABLE " . self::table() . " (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                job_id bigint(20) unsigned NOT NULL,
                attempt int(10) unsigned NOT NULL,
                flow varchar(20) NOT NULL,
                step tinyint(3) unsigned NOT NULL,
                email varchar(190) NOT NULL,
                training_uid varchar(20) NOT NULL,
                subject varchar(255) NOT NULL DEFAULT '',
                status varchar(10) NOT NULL DEFAULT 'sending',
                error varchar(255) NOT NULL DEFAULT '',
                reported tinyint(1) NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY job (job_id,attempt),
                KEY reported (reported,status),
                KEY created_at (created_at)
            ) " . $wpdb->get_charset_collate() . ";");
            // Sin la tabla no se manda nada: ahí se anota cada envío antes de mandarlo.
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', self::table())) !== self::table()) return;
            update_option('oec_mv_auto_db', self::DB_VERSION);
            self::queue_unsubs(); // las bajas que hasta ahora quedaron solo en este WordPress
        }

        private static function allowed() {
            return get_option('oec_token') && get_option('oec_equipo_ventas', '1') !== '1';
        }

        private static function gmail_ok() {
            return OEC_Mailer::google_email() !== '' && !OEC_Mailer::google_broken();
        }

        /* ── Ajustes ────────────────────────────────────────────────────── */

        /** { rev, flows: { brochure: { on, steps: { 1: { subject, body }, 2: … } } } }. $fresh: sin la caché del pedido. */
        public static function settings($fresh = false) {
            if ($fresh) wp_cache_delete('oec_mv_auto', 'options');
            $saved = get_option('oec_mv_auto', []);
            $out = ['rev' => (int) ($saved['rev'] ?? 0), 'flows' => []];
            foreach (self::FLOWS as $flow => $def) {
                $f = $saved['flows'][$flow] ?? [];
                $out['flows'][$flow] = ['on' => !empty($f['on']), 'steps' => []];
                foreach ($def['steps'] as $n => $st) {
                    $mine = (array) ($f['steps'][$n] ?? []);
                    if (isset($st['was']) && self::same_text($mine, $st['was'])) $mine = [];
                    foreach (['subject', 'body'] as $k) {
                        $v = (string) ($mine[$k] ?? '');
                        $out['flows'][$flow]['steps'][$n][$k] = $v !== '' ? $v : $st[$k];
                    }
                }
            }
            return $out;
        }

        /** ¿Son el mismo asunto y mensaje? Sin mirar los espacios de los bordes ni el tipo de salto de línea. */
        private static function same_text(array $a, array $b) {
            foreach (['subject', 'body'] as $k) {
                if (trim(str_replace("\r", '', (string) ($a[$k] ?? ''))) !== trim($b[$k])) return false;
            }
            return true;
        }

        private static function any_on($s) {
            foreach ($s['flows'] as $f) if ($f['on']) return true;
            return false;
        }

        private static function save($s) {
            $s['rev'] = max($s['rev'] + 1, (int) round(microtime(true) * 1000));
            update_option('oec_mv_auto', $s, false);
            update_option('oec_mv_auto_active', '1', true); // la tarea sigue hasta que Lead Journey reciba el cambio
            return $s;
        }

        /** Se conectó o desconectó Google: Lead Journey se entera ya. */
        public static function touch() {
            $s = self::settings(true);
            if ($s['rev'] && self::allowed()) { self::save($s); self::push(false); }
        }

        public static function schedule() {
            $need = get_option('oec_mv_auto_active', '0') === '1' && self::allowed();
            $next = wp_next_scheduled(self::HOOK);
            if ($need && !$next) wp_schedule_event(time() + 60, 'oec_10min', self::HOOK);
            if (!$need && $next) wp_clear_scheduled_hook(self::HOOK);
        }

        /** Entró una consulta: que la próxima visita de Lead Journey encuentre algo para correr. */
        public static function soon() {
            if (self::allowed() && self::any_on(self::settings()) && !wp_next_scheduled(self::HOOK_ONCE)) wp_schedule_single_event(time() + 5, self::HOOK_ONCE);
        }

        public static function deactivate() {
            foreach ([self::HOOK, self::HOOK_ONCE, self::HOOK_UNSUB] as $h) wp_clear_scheduled_hook($h);
        }

        /* ── Envío ──────────────────────────────────────────────────────── */

        private static function budget() {
            return max(0, OEC_Mailer::daily_limit() - OEC_Mailer::sent_today());
        }

        /** Los automáticos de hoy (para el tope diario, que es uno solo). Cuenta también los que no se sabe si salieron. */
        public static function sent_since($utc) {
            if (get_option('oec_mv_auto_db') !== self::DB_VERSION) return 0;
            global $wpdb;
            return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::table() . " WHERE created_at >= %s AND status IN ('sending', 'sent', 'unknown')", $utc));
        }

        /** Avisa el estado a Lead Journey y, con $claim, retira los envíos que tocan. null si no se pudo. */
        private static function push($claim) {
            $s = self::settings(true);
            $flows = [];
            foreach ($s['flows'] as $k => $f) $flows[$k] = $f['on'];
            $body = [
                'rev' => $s['rev'], 'flows' => $flows, 'gmail' => self::gmail_ok(),
                'budget' => self::budget(), 'claim' => $claim && self::any_on($s),
            ];
            $forms = $claim && $s['flows']['notify']['on'] ? self::forms_due() : null;
            if ($forms !== null) $body['forms'] = $forms;
            [$code, $data] = OEC_Mi_Viaje::remote('auto', $body, 20, false);
            if ($code !== 200 || !is_array($data) || !empty($data['stale'])) return null;
            update_option('oec_mv_auto_synced', $s['rev'], false);
            // Si quedaron avisos por armar, la lista va otra vez en la próxima corrida.
            if ($forms !== null && isset($data['forms_more'])) update_option('oec_mv_forms_next', $data['forms_more'] ? 0 : time() + DAY_IN_SECONDS, false);
            return (array) ($data['jobs'] ?? []);
        }

        /**
         * La lista de formaciones (id, cierre y edición), si ya toca mandarla. Se pide sin caché. Incompleta no sirve:
         * se prueba de nuevo en una hora.
         */
        private static function forms_due() {
            wp_cache_delete('oec_mv_forms_next', 'options');
            if ((int) get_option('oec_mv_forms_next', 0) > time()) return null;
            update_option('oec_mv_forms_next', time() + HOUR_IN_SECONDS, false);
            $forms = OEC_Mi_Viaje::fresh_formations();
            if ($forms === null) return null;
            return array_map(function ($f) { return ['id' => $f['id'], 'end' => $f['enrollment_end'], 'edition' => $f['edition']]; }, $forms);
        }

        public static function run() {
            if (!self::allowed() || get_option('oec_mv_auto_db') !== self::DB_VERSION) return;
            global $wpdb;
            // Una corrida por vez en este sitio. Si el hosting no tiene bloqueos, no se manda.
            $lock = substr('oec_mv_' . md5(DB_NAME . $wpdb->prefix), 0, 60);
            if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== '1') return;
            try {
                // Se cortó en el medio: pudo haber salido, no se repite.
                $wpdb->query($wpdb->prepare('UPDATE ' . self::table() . " SET status = 'unknown', error = 'Se interrumpió el envío' WHERE status = 'sending' AND created_at < %s", gmdate('Y-m-d H:i:s', time() - 600)));
                self::report();
                $jobs = self::push(true);
                foreach ((array) $jobs as $job) self::process((array) $job);
                self::report();
                $s = self::settings(true);
                $left = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::table() . " WHERE reported = 0");
                if (!self::any_on($s) && !$left && (int) get_option('oec_mv_auto_synced', 0) >= $s['rev']) update_option('oec_mv_auto_active', '0', true);
            } finally {
                $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
        }

        private static function process(array $job) {
            global $wpdb;
            $id = (int) ($job['id'] ?? 0);
            $attempt = (int) ($job['attempt'] ?? 0);
            $flow = (string) ($job['flow'] ?? '');
            $step = (int) ($job['step'] ?? 0);
            $email = strtolower(sanitize_email($job['who'] ?? ''));
            $fid = (string) ($job['formation_id'] ?? '');
            // v1.5.43: el aviso de apertura tiene dos textos. Sin saber que la edición es nueva, va el que sirve siempre.
            if ($flow === 'notify' && $step === 1 && ($job['variant'] ?? '') !== 'new') $step = 2;
            if (!$id || !$attempt) return;
            $valid = isset(self::FLOWS[$flow]['steps'][$step]) && is_email($email) && preg_match('/^t-[A-Za-z0-9]{14}$/', $fid);

            // Primero se anota: si este envío e intento ya está, no se manda de nuevo (solo se vuelve a avisar).
            $new = $wpdb->query($wpdb->prepare(
                'INSERT IGNORE INTO ' . self::table() . ' (job_id, attempt, flow, step, email, training_uid, created_at) VALUES (%d, %d, %s, %d, %s, %s, %s)',
                $id, $attempt, mb_substr($flow, 0, 20), min(255, max(0, $step)), $email, mb_substr($fid, 0, 20), gmdate('Y-m-d H:i:s')
            ));
            if ($new !== 1) {
                if ($new === 0) $wpdb->update(self::table(), ['reported' => 0], ['job_id' => $id, 'attempt' => $attempt]);
                return;
            }
            $end = function ($status, $error = '', $subject = '') use ($wpdb, $id, $attempt) {
                $wpdb->update(self::table(), ['status' => $status, 'error' => mb_substr($error, 0, 250), 'subject' => mb_substr($subject, 0, 250)], ['job_id' => $id, 'attempt' => $attempt]);
            };
            if (!$valid) return $end('failed', 'Datos inválidos');
            // Lo último antes de mandar: el interruptor, la baja, Gmail y el tope (que ya cuenta este envío).
            $s = self::settings(true);
            if (!self::allowed() || !$s['flows'][$flow]['on']) return $end('skipped', 'Automatización apagada');
            if (OEC_Mailer::unsubscribed([$email])) return $end('skipped', 'Se dio de baja');
            if (!self::gmail_ok()) return $end('retry', 'Gmail no está conectado');
            if (OEC_Mailer::sent_today() > OEC_Mailer::daily_limit()) return $end('retry', 'Tope diario');
            // Sin los datos de la formación (API caída), el email saldría con el ID en lugar del título.
            $f = OEC_Mi_Viaje::formation($fid);
            if (!$f) return $end('retry', 'No se pudieron cargar los datos de la formación');
            $closed = $f['enrollment_end'] < current_time('Y-m-d');
            if ($flow === 'notify' && $closed) return $end('skipped', 'La inscripción volvió a cerrar');
            if ($flow === 'recovery' && $closed && $f['enrollment_end'] !== '' && !$f['async']) return $end('skipped', 'Cerró la inscripción');
            $tpl = $s['flows'][$flow]['steps'][$step];
            $brochure = (string) ($job['brochure'] ?? '');
            if (strpos($tpl['subject'] . $tpl['body'], '{brochure}') !== false && strpos($brochure, 'https://') !== 0) return $end('failed', 'Falta el link del brochure');
            $checkout = (string) ($job['checkout'] ?? '');
            if (strpos($tpl['subject'] . $tpl['body'], '{inscripcion}') !== false && strpos($checkout, 'https://') !== 0) return $end('failed', 'Falta el link de la inscripción');
            [$first, $last] = OEC_Mi_Viaje::split_name($job['name'] ?? '');
            [$subject, $html, $text, $missing] = OEC_Mailer::render(
                OEC_Mi_Viaje::campaign_for($fid, $tpl['subject'], $tpl['body']),
                ['email' => $email, 'first_name' => $first, 'last_name' => $last, 'phone' => '', 'country' => (string) ($job['country'] ?? ''), 'brochure' => $brochure, 'inscripcion' => $checkout]
            );
            if ($missing === 'retry') return $end('retry', 'No se pudo obtener el precio');
            if ($missing === 'none') return $end('failed', OEC_Mailer::no_price($job['country'] ?? ''));
            $permanent = false;
            $err = OEC_Mailer::send($email, $subject, $html, $text, OEC_Mailer::list_headers($email), $permanent);
            if ($err === '') return $end('sent', '', $subject);
            if (OEC_Mailer::$outcome === 'unknown') return $end('unknown', $err, $subject);
            return $end($permanent ? 'failed' : 'retry', $err, $subject);
        }

        /** Avisa los resultados. Si Lead Journey no responde, se vuelve a intentar en la próxima corrida. */
        private static function report() {
            global $wpdb;
            for ($i = 0; $i < 5; $i++) {
                $rows = $wpdb->get_results('SELECT id, job_id, attempt, status, subject, error FROM ' . self::table() . " WHERE reported = 0 AND status <> 'sending' ORDER BY id LIMIT 50", ARRAY_A);
                if (!$rows) return;
                [$code] = OEC_Mi_Viaje::remote('auto-resultado', ['results' => array_map(function ($r) {
                    return ['id' => (int) $r['job_id'], 'attempt' => (int) $r['attempt'], 'status' => $r['status'], 'subject' => $r['subject'], 'error' => $r['error']];
                }, $rows)], 20, false);
                if ($code !== 200) return;
                foreach ($rows as $r) $wpdb->update(self::table(), ['reported' => 1], ['id' => $r['id']]);
            }
        }

        /* ── Bajas del link del email → Lead Journey ────────────────────── */

        public static function queue_unsubs() {
            if (!wp_next_scheduled(self::HOOK_UNSUB)) wp_schedule_single_event(time() + 30, self::HOOK_UNSUB);
        }

        public static function sync_unsubs() {
            // Con OEC atendiendo no se mandan: quedan pendientes por si el socio vuelve a atender él (ver render()).
            if (!self::allowed() || get_option('oec_mail_db_version') !== OEC_Mailer::DB_VERSION) return;
            global $wpdb;
            $t = $wpdb->prefix . 'oec_mail_unsubs';
            $emails = $wpdb->get_col("SELECT email FROM $t WHERE mv_synced = 0 LIMIT 500");
            if (!$emails) return;
            [$code] = OEC_Mi_Viaje::remote('importar', ['unsubs' => $emails], 30, false);
            if ($code === 200) {
                $in = implode(',', array_fill(0, count($emails), '%s'));
                $wpdb->query($wpdb->prepare("UPDATE $t SET mv_synced = 1 WHERE email IN ($in)", $emails));
                if (count($emails) === 500) wp_schedule_single_event(time() + 30, self::HOOK_UNSUB);
            } elseif (!wp_next_scheduled(self::HOOK_UNSUB)) {
                wp_schedule_single_event(time() + HOUR_IN_SECONDS, self::HOOK_UNSUB);
            }
        }

        /* ── Pantalla (la dibuja OEC_Mi_Viaje) ──────────────────────────── */

        public static function view() {
            $s = self::settings(true);
            $flows = [];
            foreach (self::FLOWS as $k => $def) {
                $steps = [];
                foreach ($def['steps'] as $n => $st) $steps[] = ['n' => $n, 'label' => $st['label']] + $s['flows'][$k]['steps'][$n];
                $flows[] = ['key' => $k, 'name' => $def['name'], 'desc' => $def['desc'], 'on' => $s['flows'][$k]['on'], 'steps' => $steps, 'vars' => $def['vars']];
            }
            $recent = [];
            if (get_option('oec_mv_auto_db') === self::DB_VERSION) {
                global $wpdb;
                $recent = $wpdb->get_results('SELECT flow, step, email, status, error, created_at AS at FROM ' . self::table() . ' ORDER BY id DESC LIMIT 20', ARRAY_A);
            }
            return [
                'flows' => $flows, 'recent' => $recent, 'ready' => get_option('oec_mv_auto_db') === self::DB_VERSION,
                'synced' => (int) get_option('oec_mv_auto_synced', 0) >= $s['rev'],
            ];
        }

        /** Operaciones de la pantalla. OEC_Mi_Viaje::ajax ya revisó el nonce y el permiso. */
        public static function ajax($op) {
            if (!self::allowed()) wp_send_json_error(['message' => 'Con "¿Equipo de Ventas de OEC?" en SÍ no hay automatizaciones.'], 403);
            if ($op === 'auto_view') wp_send_json_success(self::view());
            $flow = sanitize_key($_POST['flow'] ?? '');
            if (!isset(self::FLOWS[$flow])) wp_send_json_error(['message' => 'Automatización inválida.'], 400);
            $in = json_decode(wp_unslash($_POST['steps'] ?? '{}'), true);
            $steps = [];
            foreach (self::FLOWS[$flow]['steps'] as $n => $st) {
                $subject = sanitize_text_field($in[$n]['subject'] ?? '');
                $body    = sanitize_textarea_field($in[$n]['body'] ?? '');
                if ($subject === '' || trim($body) === '') wp_send_json_error(['message' => 'Completa el asunto y el mensaje de cada email.']);
                if ($st['need'] !== '' && strpos($body, $st['need']) === false) wp_send_json_error(['message' => 'El mensaje de «' . $st['label'] . '» tiene que llevar ' . $st['need'] . '.']);
                foreach (['brochure', 'inscripcion'] as $v) {
                    if (!in_array($v, self::FLOWS[$flow]['vars'], true) && strpos($subject . $body, '{' . $v . '}') !== false) wp_send_json_error(['message' => 'Este email no lleva {' . $v . '}: usa {link}.']);
                }
                $steps[$n] = ['subject' => mb_substr($subject, 0, 200), 'body' => mb_substr($body, 0, 5000)];
            }
            if ($op === 'auto_test') self::test($steps[(int) ($_POST['step'] ?? 1)] ?? null);
            if ($op !== 'auto_save') wp_send_json_error(null, 400);
            $on = ($_POST['on'] ?? '') === '1';
            $s  = self::settings(true);
            if ($on && !self::gmail_ok()) wp_send_json_error(['message' => 'Para prenderla, conecta tu cuenta de Google en OEC → Configuración.']);
            if ($on && get_option('oec_mv_auto_db') !== self::DB_VERSION) wp_send_json_error(['message' => 'No se pudo crear la tabla de envíos en tu WordPress. Sin ella no se puede prender.']);
            $s['flows'][$flow] = ['on' => $on, 'steps' => $steps];
            self::save($s);
            self::push(false);
            self::schedule();
            $view = self::view();
            wp_send_json_success($view + ['message' => ($on ? 'Guardado: está prendida y vale para ' . ($flow === 'recovery' ? 'las inscripciones que empiecen' : 'las consultas que entren') . ' desde ahora.' : 'Guardado: está apagada.')
                . ($view['synced'] ? '' : ' Todavía no pudimos enviarle el cambio a OEC: se reintenta solo en unos minutos.')]);
        }

        /** El email con datos de ejemplo, solo al usuario que está en la pantalla. */
        private static function test($tpl) {
            if (!$tpl || !self::gmail_ok()) wp_send_json_error(['message' => 'Conecta tu cuenta de Google en OEC → Configuración.']);
            $all = OEC_Mi_Viaje::formations();
            // Una copia de antes de la 1.5.43 no tiene la fecha de inicio: la prueba saldría sin ese renglón.
            if ($all && !isset($all[0]['start'])) $all = OEC_Mi_Viaje::fresh_formations() ?? $all;
            $forms = array_values(array_filter($all, function ($f) { return $f['slug'] !== ''; }));
            $open  = array_values(array_filter($forms, function ($f) { return $f['enrollment_end'] >= current_time('Y-m-d'); }));
            $f = $open[0] ?? $forms[0] ?? null;
            if (!$f) wp_send_json_error(['message' => 'No encontramos formaciones en tu sitio.']);
            $user = wp_get_current_user();
            $p = OEC_Site_Registry::payload(true);
            [$first, $last] = OEC_Mi_Viaje::split_name($user->display_name);
            [$subject, $html, $text, $missing] = OEC_Mailer::render(OEC_Mi_Viaje::campaign_for($f['id'], $tpl['subject'], $tpl['body']), [
                'email' => $user->user_email, 'first_name' => $first, 'last_name' => $last, 'phone' => '', 'country' => 'AR',
                'brochure' => 'https://journey.oe.center/brochure/' . $p['domain'] . '/ar/' . $f['slug'] . '.pdf',
                'inscripcion' => 'https://' . ($p['subdomain'] ?: 'www') . '.onlineeducation.center/checkout3/' . $f['id'],
            ]);
            if ($missing) wp_send_json_error(['message' => $missing === 'none' ? 'La formación de ejemplo no tiene precio para Argentina: prueba sin {precio}.' : 'No se pudo obtener el precio. Prueba de nuevo en unos minutos.']);
            $err = OEC_Mailer::send($user->user_email, '[Prueba] ' . $subject, $html, $text);
            if ($err) wp_send_json_error(['message' => $err]);
            wp_send_json_success(['message' => 'Prueba enviada a ' . $user->user_email . ', con «' . $f['title'] . '» de ejemplo.']);
        }
    }
}
