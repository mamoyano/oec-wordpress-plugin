<?php
/**
 * Copia liviana del catálogo de formaciones del token del sitio, para [oec-list filtros="…"]
 * (búsqueda, filtros, orden y paginación en memoria, sin esperar a la API en cada visita).
 *
 * El listado de la API no trae ni el precio ni las horas: salen de la ficha de cada
 * formación (`trainings/{id}`), que se pide en segundo plano (WP-Cron), de a tandas.
 *
 * SOLO EXISTE DONDE SE USA: no hay tarea fija. La primera vez que se muestra un listado con
 * filtros se arma la copia y se agenda la actualización; cada visita la vuelve a agendar si
 * pasaron 6 horas. Si nadie la usa en 14 días, la próxima tarea la borra y no se agenda más.
 * Por eso en las comunidades (donde /formaciones la arma oec-wp-theme con su propio catálogo)
 * no se duplica nada: ahí nadie usa los filtros del plugin.
 *
 * Fila guardada: la del listado de la API, recortada a lo que usan la tarjeta y los filtros,
 * más `_open` (abierta), `_price` (precio de lista; solo para ORDENAR, no se muestra nunca),
 * `_hours` (horas cátedra), `_pub` (fecha de publicación), `_search` (texto normalizado para
 * buscar, con los docentes) y `_d` (cuándo se leyó la ficha).
 */
if (!defined('ABSPATH')) exit;

if (!class_exists('OEC_Catalog')) {
    class OEC_Catalog {
        const OPTION      = 'oec_catalog';
        const USED        = 'oec_catalog_used';
        const HOOK        = 'oec_catalog_refresh';
        const API         = 'https://oas-api.onlineeducation.center/api-oas/v1/';
        const STALE       = 21600;      // 6 h: listado y precios de las abiertas
        const DETAIL_TTL  = 86400;      // 24 h: ficha de una abierta (las cerradas no se vuelven a leer)
        const UNUSED      = 14 * DAY_IN_SECONDS;
        const PAGE        = 100;
        const MAX_OPEN    = 1000;
        const MAX_CLOSED  = 300;        // las más recientes que da la API: el filtro de cerradas es secundario
        const BATCH       = 10;         // fichas en paralelo por tanda
        const RUN         = 20;         // segundos de trabajo por corrida de la tarea
        const JOB         = 'oec_catalog_job'; // avance de la lectura del listado
        const LOCK        = 'oec_catalog_lock';

        public static function init() {
            add_action(self::HOOK, [__CLASS__, 'refresh']);
        }

        /**
         * Filas para mostrar. Sin copia todavía, la arma en el momento (solo el listado, sin
         * precios ni horas: llegan con la tarea en segundo plano, a los pocos minutos).
         * $closed: el listado necesita también las cerradas (filtro "inscripcion" o enrollment).
         */
        public static function rows($closed = false) {
            if (time() - (int) get_option(self::USED, 0) > HOUR_IN_SECONDS) update_option(self::USED, time(), false);
            $cat = get_option(self::OPTION);
            if ($closed && is_array($cat) && isset($cat['rows']) && empty($cat['closed'])) {
                $cat['closed'] = true;
                $cat['at']     = 0; // la próxima tarea las suma
                update_option(self::OPTION, $cat, false);
            }
            if (!is_array($cat) || !isset($cat['rows'])) {
                // Primera visita: solo la primera página de abiertas. Las demás, las cerradas y las
                // fichas las suma la tarea en segundo plano ('at' = 0).
                $cat = self::first_build($closed);
                if ($cat) update_option(self::OPTION, $cat, false);
                self::schedule(true);
                return $cat['rows'] ?? [];
            }
            if (time() - (int) $cat['at'] > self::STALE || !empty($cat['pending'])) self::schedule();
            return $cat['rows'];
        }

        /** Agenda la tarea (si no hay una ya agendada). $now: corre en el próximo pedido. */
        public static function schedule($now = false) {
            if (wp_next_scheduled(self::HOOK)) return;
            wp_schedule_single_event(time() + ($now ? 0 : 5), self::HOOK);
        }

        /** "Actualizar caché" de wp-admin: vuelve a leer todo en segundo plano (la copia sigue sirviendo mientras tanto). */
        public static function invalidate() {
            $cat = get_option(self::OPTION);
            if (!is_array($cat)) return;
            $cat['at'] = 0;
            foreach ($cat['rows'] as &$r) $r['_d'] = 0;
            unset($r);
            update_option(self::OPTION, $cat, false);
            self::schedule(true);
        }

        /**
         * Tarea en segundo plano, POR ETAPAS: cada corrida trabaja como mucho RUN segundos (muchos
         * hostings cortan WP-Cron a los 30) y guarda el avance. Primero el listado (una página de la API
         * por vez, en la opción JOB; la copia anterior sigue sirviendo hasta que termina), después las
         * fichas pendientes. Si queda trabajo, se vuelve a agendar.
         */
        public static function refresh() {
            if (time() - (int) get_option(self::USED, 0) > self::UNUSED) {
                delete_option(self::OPTION);
                delete_option(self::USED);
                delete_option(self::JOB);
                return;
            }
            if (!get_option('oec_token')) return;

            // Una sola corrida a la vez (WP-Cron puede dispararse en dos visitas casi juntas).
            if (!add_option(self::LOCK, time(), '', 'no')) {
                if (time() - (int) get_option(self::LOCK) < 120) return;
                update_option(self::LOCK, time(), false); // quedó trabada (proceso cortado): se toma
            }
            try {
                self::run();
            } finally {
                delete_option(self::LOCK);
            }
        }

        private static function run() {
            $start = microtime(true);
            $cat   = get_option(self::OPTION);
            $job   = get_option(self::JOB);
            if (!is_array($job) && (!is_array($cat) || !isset($cat['rows']) || time() - (int) $cat['at'] > self::STALE)) {
                $job = ['phase' => 'opened', 'pg' => 1, 'opened' => [], 'closed' => [], 'want_closed' => !empty($cat['closed'])];
            }

            if (is_array($job)) {
                while (microtime(true) - $start < self::RUN) {
                    $page = self::fetch_page($job['phase'], $job['pg']);
                    if ($page === null) { // API caída: se reintenta en 5 minutos, con la copia anterior sirviendo
                        update_option(self::JOB, $job, false);
                        wp_schedule_single_event(time() + 300, self::HOOK);
                        return;
                    }
                    foreach ($page['data'] as $r) {
                        if (!empty($r['id'])) $job[$job['phase']][] = self::slim($r, $job['phase'] === 'opened');
                    }
                    $max  = $job['phase'] === 'opened' ? self::MAX_OPEN : self::MAX_CLOSED;
                    $done = count($page['data']) < self::PAGE || $job['pg'] >= $page['pages'] || count($job[$job['phase']]) >= $max;
                    if (!$done) { $job['pg']++; continue; }
                    if ($job['phase'] === 'opened' && $job['want_closed']) { $job['phase'] = 'closed'; $job['pg'] = 1; continue; }

                    $cat = self::merge(array_slice($job['opened'], 0, self::MAX_OPEN), array_slice($job['closed'], 0, self::MAX_CLOSED), is_array($cat) ? $cat : []);
                    // Si mientras tanto una visita pidió también las cerradas, se vuelve a leer enseguida.
                    $late          = !$job['want_closed'] && !empty(get_option(self::OPTION)['closed']);
                    $cat['closed'] = $job['want_closed'] || $late;
                    $cat['at']     = $late ? 0 : time();
                    update_option(self::OPTION, $cat, false);
                    delete_option(self::JOB);
                    $job = null;
                    break;
                }
                if ($job) {
                    update_option(self::JOB, $job, false);
                    wp_schedule_single_event(time() + 10, self::HOOK);
                    return;
                }
            }

            // Fichas pendientes: sin leer, o abiertas con la lectura vencida.
            $now  = time();
            $todo = [];
            foreach ($cat['rows'] as $i => $r) {
                if (empty($r['_d']) || ($r['_open'] && $now - (int) $r['_d'] > self::DETAIL_TTL)) $todo[] = $i;
            }

            $token = get_option('oec_token');
            while ($todo && microtime(true) - $start < self::RUN) {
                $batch = array_splice($todo, 0, self::BATCH);
                $reqs  = [];
                foreach ($batch as $i) {
                    $reqs[$i] = ['url' => self::API . 'trainings/' . rawurlencode($cat['rows'][$i]['id']), 'headers' => ['X-API-TOKEN' => $token, 'Accept' => 'application/json']];
                }
                $resps = \WpOrg\Requests\Requests::request_multiple($reqs, ['timeout' => 10, 'connect_timeout' => 5]);
                $ok = 0;
                foreach ($batch as $i) {
                    $resp = $resps[$i] ?? null;
                    if (!($resp instanceof \WpOrg\Requests\Response)) continue;
                    if ($resp->status_code === 404) { $cat['rows'][$i]['_d'] = $now; $ok++; continue; } // ya no existe: no reintentar
                    if (!$resp->success) continue;
                    $d = json_decode($resp->body, true);
                    $d = $d['data'] ?? $d;
                    if (!is_array($d) || empty($d['id'])) continue;
                    $cat['rows'][$i] = self::with_detail($cat['rows'][$i], $d);
                    $ok++;
                }
                if (!$ok) { $todo = array_merge($batch, $todo); break; } // la API no responde: en la próxima corrida
            }

            $cat['pending'] = count($todo);
            update_option(self::OPTION, $cat, false);
            if ($todo) wp_schedule_single_event(time() + 30, self::HOOK);
        }

        /** Primera visita: la primera página de abiertas, en el momento. La tarea completa el resto ('at' = 0). */
        private static function first_build($want_closed) {
            $page = self::fetch_page('opened', 1);
            if ($page === null) return null;
            $rows = [];
            foreach ($page['data'] as $r) if (!empty($r['id'])) $rows[] = self::slim($r, true);
            $cat = self::merge($rows, [], []);
            $cat['at']     = 0;
            $cat['closed'] = (bool) $want_closed;
            return $cat;
        }

        /** Junta abiertas y cerradas (sin repetir) conservando lo ya leído de cada ficha. */
        private static function merge(array $open, array $closed, array $prev) {
            $old = [];
            foreach ($prev['rows'] ?? [] as $r) $old[$r['id']] = $r;
            $rows = [];
            $seen = [];
            foreach (array_merge($open, $closed) as $row) {
                if (isset($seen[$row['id']])) continue;
                $seen[$row['id']] = true;
                if (isset($old[$row['id']])) {
                    foreach (['_price', '_hours', '_pub', '_teachers', '_d'] as $k) {
                        if (array_key_exists($k, $old[$row['id']])) $row[$k] = $old[$row['id']][$k];
                    }
                    if ($row['_open'] !== $old[$row['id']]['_open']) $row['_d'] = 0; // cambió de estado: releer
                    $row['_search'] = self::search_text($row);
                }
                $rows[] = $row;
            }
            return ['at' => time(), 'closed' => !empty($prev['closed']), 'rows' => $rows, 'pending' => 0];
        }

        /** Una página del listado: ['data' => filas, 'pages' => total de páginas], o null si la API no respondió. */
        private static function fetch_page($enrollment, $pg) {
            $url  = self::API . 'trainings?' . http_build_query(['enrollment' => $enrollment, 'inc-reviews' => 1, 'relevance' => 0, 'pagination' => self::PAGE, 'pg' => $pg], '', '&');
            $resp = wp_remote_get($url, ['timeout' => 20, 'headers' => ['X-API-TOKEN' => get_option('oec_token'), 'Accept' => 'application/json']]);
            if (is_wp_error($resp) || (int) wp_remote_retrieve_response_code($resp) !== 200) return null;
            $d = json_decode(wp_remote_retrieve_body($resp), true);
            if (!is_array($d)) return null;
            return ['data' => is_array($d['data'] ?? null) ? $d['data'] : [], 'pages' => (int) ($d['meta']['pagination']['total_pages'] ?? 1)];
        }

        /** La fila del listado, solo con lo que usan la tarjeta, los filtros y el orden. */
        private static function slim(array $r, $open) {
            $keep = ['id', 'slug', 'title', 'type', 'image', 'start', 'end', 'enrollment_end', 'synchronicity', 'modality',
                     'edition_number', 'wpgroup', 'great_lecturers', 'great_topic', 'great_organizer', 'great_certification', 'great_price'];
            $row = array_intersect_key($r, array_flip($keep));
            $desc = trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags((string) ($r['short_description'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $row['short_description'] = mb_substr($desc, 0, 400);
            $org = $r['organization']['data'] ?? $r['organization'] ?? [];
            $row['organization']    = ['name' => (string) ($org['name'] ?? ''), 'slug' => (string) ($org['slug'] ?? '')];
            $row['reviews_summary'] = [
                'average' => (float) ($r['reviews_summary']['average'] ?? 0),
                'count'   => (int) ($r['reviews_summary']['count'] ?? 0),
            ];
            $row['_open']   = (bool) $open;
            $row['_price']  = null;
            $row['_hours']  = null;
            $row['_pub']    = '';
            $row['_teachers'] = '';
            $row['_d']      = 0;
            $row['_search'] = self::search_text($row);
            return $row;
        }

        private static function with_detail(array $row, array $d) {
            $row['_price'] = isset($d['prices']['total']) && is_numeric($d['prices']['total']) ? (float) $d['prices']['total'] : null;
            $row['_hours'] = isset($d['lecture_hours']) && is_numeric($d['lecture_hours']) ? (int) $d['lecture_hours'] : null;
            $row['_pub']   = (string) ($d['publish_start'] ?? '');
            $names = [];
            foreach ($d['teachers']['data'] ?? $d['teachers'] ?? [] as $t) {
                if (!empty($t['full_name'])) $names[] = $t['full_name'];
            }
            $row['_teachers'] = implode(' ', $names);
            $row['_d']        = time();
            $row['_search']   = self::search_text($row);
            return $row;
        }

        private static function search_text(array $row) {
            return self::normalize(implode(' ', [
                $row['title'] ?? '', $row['organization']['name'] ?? '', $row['type'] ?? '',
                $row['wpgroup'] ?? '', $row['_teachers'] ?? '', $row['short_description'] ?? '',
            ]));
        }

        /** Minúsculas, sin tildes ni HTML, espacios simples (mismo criterio que oec_search_normalize() del tema). */
        public static function normalize($text) {
            return trim(preg_replace('/\s+/u', ' ', remove_accents(mb_strtolower(wp_strip_all_tags((string) $text)))));
        }
    }
    OEC_Catalog::init();
}
