<?php
/**
 * [oec-list filtros="…"] — listado con búsqueda, filtros, orden y paginación (v1.5.46).
 *
 * Pensado para los sitios de socios con muchas formaciones (en las comunidades, /formaciones la
 * arma oec-wp-theme). Filtra en memoria sobre la copia del catálogo (OEC_Catalog), así ninguna
 * visita espera a la API. Los parámetros de la URL son los mismos que usa el tema
 * (oec_subject, oec_type, oec_enrollment, oec_month, oec_sync, oec_modality, oec_order, q) más
 * oec_hours (duración), oec_org (organizador) y oec_pg (página).
 *
 *   [oec-list filtros="busqueda,tematica,duracion,sincronicidad,orden" tematicas="fuerza:Entrenamiento de la Fuerza, nutricion:Nutrición"]
 *
 * - filtros: los grupos a mostrar, en ese orden ("todos" = todos). "busqueda" y "orden" van en la
 *   barra de arriba; el resto, en la columna de filtros.
 * - tematicas: "etiqueta:Nombre visible, …" (etiquetas de wpgroup). Sin el atributo, se arman solas
 *   con las etiquetas de wpgroup que no tienen números (las de campaña sí: "blackdays26").
 * - duraciones: cortes en horas cátedra (default "10,40,100").
 * - por-pagina: 1 a 48 (default 12). title, countdown: como en el listado simple.
 * - type, enrollment, subject-id, synchronicity, modality, search: filtros FIJOS del listado (se
 *   aplican antes que los del visitante). enrollment también es el valor inicial de "inscripcion".
 *
 * Una sola página con un listado con filtros: los parámetros de la URL son de toda la página.
 * El precio sirve solo para ORDENAR (precio de lista de la API): nunca se muestra.
 */
if (!defined('ABSPATH')) exit;

if (!trait_exists('OEC_List_Filters')) {
    trait OEC_List_Filters {

        /** Grupos de la columna de filtros: clave => [parámetro de la URL, título]. */
        private static $flt_groups = [
            'tematica'      => ['oec_subject', 'Temática'],
            'tipo'          => ['oec_type', 'Tipo de formación'],
            'inscripcion'   => ['oec_enrollment', 'Inscripción'],
            'mes'           => ['oec_month', 'Fecha de comienzo'],
            'sincronicidad' => ['oec_sync', 'Sincronicidad'],
            'modalidad'     => ['oec_modality', 'Modalidad'],
            'duracion'      => ['oec_hours', 'Duración'],
            'organizador'   => ['oec_org', 'Organizador'],
        ];

        private static $flt_aliases = [
            'search' => 'busqueda', 'buscar' => 'busqueda', 'order' => 'orden', 'ordenar' => 'orden',
            'subject' => 'tematica', 'tematicas' => 'tematica', 'type' => 'tipo', 'enrollment' => 'inscripcion',
            'month' => 'mes', 'fecha' => 'mes', 'sync' => 'sincronicidad', 'synchronicity' => 'sincronicidad',
            'modality' => 'modalidad', 'duration' => 'duracion', 'hours' => 'duracion', 'horas' => 'duracion',
            'organization' => 'organizador', 'organizacion' => 'organizador', 'org' => 'organizador',
        ];

        private static $flt_orders = [
            ''               => 'Orden sugerido',
            'start_date'     => 'Fecha de inicio',
            'enrollment_end' => 'Cierre de inscripción',
            'published_date' => 'Más recientes',
            'price_desc'     => 'Precio: de mayor a menor',
            'price_asc'      => 'Precio: de menor a mayor',
        ];

        private static $flt_page_max = 48;

        /** Parámetros de la URL que maneja el listado con filtros (para limpiarlos y para noindex). */
        public static function flt_params() {
            return array_merge(array_column(self::$flt_groups, 0), ['q', 'oec_order', 'oec_pg']);
        }

        private function render_filtered_list(array $raw) {
            $a = shortcode_atts([
                'filtros' => '', 'tematicas' => '', 'duraciones' => '10,40,100', 'por-pagina' => '', 'limit' => '',
                'title' => '', 'countdown' => 'no', 'type' => '', 'enrollment' => '', 'subject-id' => '',
                'synchronicity' => '', 'modality' => '', 'search' => '',
            ], $raw, 'oec-list');

            // Grupos pedidos, en el orden en que se escribieron.
            $want = [];
            foreach (preg_split('/[\s,]+/', strtolower(remove_accents($a['filtros'])), -1, PREG_SPLIT_NO_EMPTY) as $f) {
                if (in_array($f, ['todos', 'all', 'yes', 'si'], true)) {
                    $want = array_merge($want, ['busqueda', 'orden'], array_keys(self::$flt_groups));
                    continue;
                }
                $f = self::$flt_aliases[$f] ?? $f;
                if ($f === 'busqueda' || $f === 'orden' || isset(self::$flt_groups[$f])) $want[] = $f;
            }
            $want = array_values(array_unique($want));

            $per = (int) ($a['por-pagina'] !== '' ? $a['por-pagina'] : ($a['limit'] !== '' ? $a['limit'] : 12));
            $per = min(self::$flt_page_max, max(1, $per));

            $base_enroll = in_array($a['enrollment'], ['opened', 'closed', 'all'], true) ? $a['enrollment'] : 'opened';
            $needs_closed = $base_enroll !== 'opened' || in_array('inscripcion', $want, true);
            $rows = class_exists('OEC_Catalog') ? OEC_Catalog::rows($needs_closed) : [];

            // Filtros fijos del shortcode.
            $today = current_time('Y-m-d');
            foreach ($rows as $i => $r) {
                $rows[$i]['_live'] = !empty($r['_open']) && (empty($r['enrollment_end']) || substr($r['enrollment_end'], 0, 10) >= $today);
            }
            $fixed_tags = array_filter(array_map('trim', explode(',', strtolower($a['subject-id']))));
            $fixed_q    = array_filter(explode(' ', OEC_Catalog::normalize($a['search'])));
            $rows = array_values(array_filter($rows, function ($r) use ($a, $fixed_tags, $fixed_q) {
                if ($a['type'] !== '' && strcasecmp($r['type'] ?? '', $a['type']) !== 0) return false;
                if ($a['synchronicity'] !== '' && ($r['synchronicity'] ?? '') !== $a['synchronicity']) return false;
                if ($a['modality'] !== '' && !$this->flt_match($r, 'modalidad', strtoupper($a['modality']))) return false;
                $tags = self::flt_tags($r);
                foreach ($fixed_tags as $t) if (!in_array($t, $tags, true)) return false;
                foreach ($fixed_q as $w) if (strpos($r['_search'] ?? '', $w) === false) return false;
                return true;
            }));

            $groups = $this->flt_group_options($want, $rows, $a);
            $state  = $this->flt_state($groups, $base_enroll, $want);

            // Filtrar + contar (cada opción: con todos los DEMÁS filtros activos, como en el tema).
            $words   = array_filter(explode(' ', OEC_Catalog::normalize($state['q'])));
            $active  = [];
            foreach ($groups as $k => $g) {
                $v = $state[$k];
                if ((is_array($v) && $v) || (!is_array($v) && $v !== '' && $v !== 'all')) $active[$k] = $v;
            }
            // "inscripcion" sin grupo visible igual filtra (por el valor del shortcode).
            if (!isset($groups['inscripcion']) && $base_enroll !== 'all') $active['inscripcion'] = $base_enroll;

            $counts  = array_fill_keys(array_keys($groups), []);
            $results = [];
            foreach ($rows as $i => $r) {
                foreach ($words as $w) {
                    if (strpos($r['_search'] ?? '', $w) === false) continue 2;
                }
                $fail = [];
                foreach ($active as $k => $v) {
                    if (!$this->flt_match($r, $k, $v)) {
                        $fail[] = $k;
                        if (count($fail) > 1) break;
                    }
                }
                if (!$fail) $results[] = $i;
                foreach ($groups as $k => $g) {
                    if ($fail && [$k] !== $fail) continue;
                    foreach ($g['options'] as $opt => $label) {
                        if ($this->flt_match($r, $k, $g['multi'] ? [$opt] : $opt)) $counts[$k][$opt] = ($counts[$k][$opt] ?? 0) + 1;
                    }
                }
            }

            $results = $this->flt_sort($results, $rows, $state['orden'], $words);
            $total   = count($results);
            $pages   = max(1, (int) ceil($total / $per));
            $page    = min(max(1, $state['pg']), $pages);
            $items   = array_map(function ($i) use ($rows) { return $rows[$i]; }, array_slice($results, ($page - 1) * $per, $per));

            return $this->flt_html($a, $want, $groups, $state, $counts, $items, $total, $page, $pages, $per);
        }

        /** Etiquetas de wpgroup de una fila (minúsculas). */
        private static function flt_tags(array $r) {
            return array_values(array_filter(explode(' ', strtolower(trim((string) ($r['wpgroup'] ?? ''))))));
        }

        /** Opciones de cada grupo pedido: [clave => ['label', 'param', 'multi', 'options' => [valor => nombre]]]. */
        private function flt_group_options(array $want, array $rows, array $a) {
            $out = [];
            foreach ($want as $k) {
                if (!isset(self::$flt_groups[$k])) continue;
                $opts = [];
                switch ($k) {
                    case 'tematica':
                        foreach (array_filter(array_map('trim', explode(',', $a['tematicas']))) as $pair) {
                            $p = array_map('trim', explode(':', $pair, 2));
                            $slug = strtolower($p[0]);
                            if ($slug !== '') $opts[$slug] = ($p[1] ?? '') !== '' ? $p[1] : self::flt_humanize($slug);
                        }
                        if (!$opts) {
                            $n = [];
                            foreach ($rows as $r) foreach (self::flt_tags($r) as $t) if (!preg_match('/\d/', $t)) $n[$t] = ($n[$t] ?? 0) + 1;
                            arsort($n);
                            foreach (array_keys($n) as $t) $opts[$t] = self::flt_humanize($t);
                        }
                        break;
                    case 'tipo':
                        $n = [];
                        foreach ($rows as $r) if (($t = trim((string) ($r['type'] ?? ''))) !== '') $n[$t] = ($n[$t] ?? 0) + 1;
                        arsort($n);
                        foreach (array_keys($n) as $t) $opts[$t] = $t;
                        break;
                    case 'inscripcion':
                        $opts = ['opened' => 'Abierta', 'closed' => 'Cerrada', 'all' => 'Todas'];
                        break;
                    case 'mes':
                        $dt = new \DateTime('first day of this month', wp_timezone());
                        $m  = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
                        for ($i = 0; $i < 6; $i++) {
                            $opts[$dt->format('Y-m')] = $m[(int) $dt->format('n') - 1] . ' ' . $dt->format('Y');
                            $dt->modify('+1 month');
                        }
                        break;
                    case 'sincronicidad':
                        $opts = ['SYNC' => '100% sincrónica', 'MIXED' => 'Mixta', 'ASYNC-F' => 'Asincrónica con foros', 'ASYNC' => '100% asincrónica'];
                        break;
                    case 'modalidad':
                        $opts = ['ONLINE' => '100% online', 'ONSITE' => '100% presencial', 'BLEND' => 'Mixta'];
                        break;
                    case 'duracion':
                        $cuts = array_values(array_unique(array_filter(array_map('intval', explode(',', $a['duraciones'])), function ($c) { return $c > 0; })));
                        sort($cuts);
                        $prev = 0;
                        foreach ($cuts as $c) {
                            $opts[$prev . '-' . $c] = $prev ? "De $prev a $c h" : "Hasta $c h";
                            $prev = $c;
                        }
                        if ($prev) $opts[$prev . '-'] = "Más de $prev h";
                        break;
                    case 'organizador':
                        $n = [];
                        $names = [];
                        foreach ($rows as $r) {
                            $slug = $r['organization']['slug'] ?? '';
                            $name = $r['organization']['name'] ?? '';
                            if ($slug === '' || $name === '') continue;
                            $n[$slug] = ($n[$slug] ?? 0) + 1;
                            $names[$slug] = $name;
                        }
                        arsort($n);
                        foreach (array_keys($n) as $s) $opts[$s] = $names[$s];
                        break;
                }
                if ($opts) {
                    $out[$k] = ['label' => self::$flt_groups[$k][1], 'param' => self::$flt_groups[$k][0], 'multi' => $k === 'tematica', 'options' => $opts];
                }
            }
            return $out;
        }

        private static function flt_humanize($slug) {
            $s = str_replace(['-', '_'], ' ', $slug);
            return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
        }

        /** Estado pedido en la URL, validado contra las opciones (lo que no existe se ignora). */
        private function flt_state(array $groups, $base_enroll, array $want) {
            $get = function ($p) { return isset($_GET[$p]) ? sanitize_text_field(wp_unslash((string) $_GET[$p])) : ''; };
            $s = [];
            foreach ($groups as $k => $g) {
                $v = $get($g['param']);
                if ($g['multi']) {
                    $s[$k] = array_values(array_intersect(array_map('strtolower', array_filter(array_map('trim', explode(',', $v)))), array_keys($g['options'])));
                } elseif ($k === 'inscripcion') {
                    $s[$k] = isset($g['options'][$v]) ? $v : $base_enroll;
                } else {
                    $s[$k] = isset($g['options'][$v]) ? (string) $v : '';
                }
            }
            $s['q']     = in_array('busqueda', $want, true) ? mb_substr($get('q'), 0, 100) : '';
            $order      = $get('oec_order');
            $s['orden'] = in_array('orden', $want, true) && isset(self::$flt_orders[$order]) ? $order : '';
            $s['pg']    = max(1, (int) $get('oec_pg'));
            $s['_base_enroll'] = $base_enroll;
            return $s;
        }

        private function flt_match(array $r, $k, $v) {
            switch ($k) {
                case 'tematica':
                    return (bool) array_intersect((array) $v, self::flt_tags($r));
                case 'tipo':
                    return strcasecmp($r['type'] ?? '', $v) === 0;
                case 'inscripcion':
                    return $v === 'all' || ($v === 'opened') === !empty($r['_live']);
                case 'mes':
                    if (empty($r['start'])) return false;
                    return self::site_date('Y-m', strtotime($r['start'])) === $v;
                case 'sincronicidad':
                    return ($r['synchronicity'] ?? '') === $v;
                case 'modalidad':
                    return $v === 'BLEND' ? strpos($r['modality'] ?? '', 'BLEND') !== false : ($r['modality'] ?? '') === $v;
                case 'duracion':
                    $h = $r['_hours'] ?? null;
                    if (!$h) return false;
                    $p = explode('-', $v);
                    return $h > (int) $p[0] && ($p[1] === '' || $h <= (int) $p[1]);
                case 'organizador':
                    return ($r['organization']['slug'] ?? '') === $v;
            }
            return true;
        }

        /**
         * Abiertas siempre primero. Dentro de cada bloque: el orden elegido (con fechas, las abiertas de
         * la más próxima a la más lejana y las cerradas de la más reciente a la más vieja, como el tema).
         * Precio: las que todavía no tienen precio leído van al final. Empates: el orden de la API.
         */
        private function flt_sort(array $results, array $rows, $order, array $words) {
            $score = [];
            if ($words && $order === '') {
                foreach ($results as $i) {
                    $title = OEC_Catalog::normalize($rows[$i]['title'] ?? '');
                    $score[$i] = 0;
                    foreach ($words as $w) $score[$i] += strpos($title, $w) !== false ? 3 : 0;
                }
            }
            usort($results, function ($a, $b) use ($rows, $order, $score) {
                $ra = $rows[$a];
                $rb = $rows[$b];
                if ($ra['_live'] !== $rb['_live']) return $ra['_live'] ? -1 : 1;
                if ($score && $score[$a] !== $score[$b]) return $score[$b] <=> $score[$a];
                if ($order === 'price_desc' || $order === 'price_asc') {
                    $pa = $ra['_price'] ?? null;
                    $pb = $rb['_price'] ?? null;
                    if (($pa === null) !== ($pb === null)) return $pa === null ? 1 : -1;
                    if ($pa !== null && $pa != $pb) return $order === 'price_asc' ? $pa <=> $pb : $pb <=> $pa;
                } elseif ($order !== '') {
                    $field = ['start_date' => 'start', 'enrollment_end' => 'enrollment_end', 'published_date' => '_pub'][$order];
                    $va = (string) (($ra[$field] ?? '') ?: ($ra['start'] ?? ''));
                    $vb = (string) (($rb[$field] ?? '') ?: ($rb['start'] ?? ''));
                    $asc = $ra['_live'] && $field !== '_pub';
                    if ($va !== $vb) return $asc ? strcmp($va, $vb) : strcmp($vb, $va);
                }
                return $a <=> $b;
            });
            return $results;
        }

        /** URL de este listado con el estado $state cambiado por $changes (siempre vuelve a la página 1, salvo que se pida otra). */
        private function flt_url(array $groups, array $state, array $changes = []) {
            $st     = array_merge($state, ['pg' => 1], $changes);
            $params = [];
            foreach ($groups as $k => $g) {
                $v = is_array($st[$k]) ? implode(',', $st[$k]) : (string) $st[$k];
                if ($k === 'inscripcion' && $v === $state['_base_enroll']) continue;
                if ($v !== '') $params[$g['param']] = $v;
            }
            if ($st['orden'] !== '') $params['oec_order'] = $st['orden'];
            if ($st['q'] !== '') $params['q'] = $st['q'];
            if ($st['pg'] > 1) $params['oec_pg'] = $st['pg'];
            $base = remove_query_arg(self::flt_params());
            return $params ? add_query_arg(array_map('rawurlencode', $params), $base) : $base;
        }

        private function flt_html(array $a, array $want, array $groups, array $state, array $counts, array $items, $total, $page, $pages, $per) {
            $u = function (array $c = []) use ($groups, $state) { return esc_url($this->flt_url($groups, $state, $c)); };

            // Filtros activos (cada uno con el link que lo quita).
            $tags = [];
            foreach ($groups as $k => $g) {
                $v = $state[$k];
                if ($g['multi']) {
                    foreach ($v as $opt) $tags[] = [$g['options'][$opt], $u([$k => array_values(array_diff($v, [$opt]))])];
                } elseif ($k === 'inscripcion') {
                    if ($v !== $state['_base_enroll']) $tags[] = ['Inscripción: ' . mb_strtolower($g['options'][$v]), $u([$k => $state['_base_enroll']])];
                } elseif ($v !== '') {
                    $tags[] = [$g['options'][$v], $u([$k => ''])];
                }
            }
            if ($state['q'] !== '') $tags[] = ['“' . $state['q'] . '”', $u(['q' => ''])];
            $clear = [];
            foreach ($groups as $k => $g) $clear[$k] = $g['multi'] ? [] : ($k === 'inscripcion' ? $state['_base_enroll'] : '');
            $clear['q'] = '';

            $h  = '<section class="oec-list oec-list--filters">';
            if ($a['title'] !== '') $h .= '<h2 class="oec-list-title">' . esc_html($a['title']) . '</h2>';
            $h .= '<div class="oec-flt' . ($groups ? '' : ' oec-flt--no-side') . '">';

            // ── Columna de filtros ──
            if ($groups) {
                $h .= '<aside class="oec-flt-side" aria-label="Filtros de formaciones">';
                $h .= '<button type="button" class="oec-flt-toggle" aria-expanded="false"><i class="bi bi-sliders" aria-hidden="true"></i><span>Filtros</span>'
                    . ($tags ? '<span class="oec-flt-toggle-count">' . count($tags) . '</span>' : '') . '<i class="bi bi-chevron-down oec-flt-toggle-arrow" aria-hidden="true"></i></button>';
                $h .= '<div class="oec-flt-body">';
                $h .= '<p class="oec-flt-heading">Filtrar por</p>';
                if ($tags) {
                    $h .= '<div class="oec-flt-active">';
                    foreach ($tags as [$label, $url]) $h .= '<a href="' . $url . '" rel="nofollow" class="oec-flt-tag">' . esc_html($label) . ' <span aria-hidden="true">×</span></a>';
                    $h .= '<a href="' . $u($clear) . '" rel="nofollow" class="oec-flt-clear">Quitar todos los filtros</a></div>';
                }
                foreach ($groups as $k => $g) {
                    $act  = $state[$k];
                    $list = '';
                    foreach ($g['options'] as $opt => $label) {
                        $n = (int) ($counts[$k][$opt] ?? 0);
                        $is = $g['multi'] ? in_array($opt, $act, true) : (string) $act === (string) $opt;
                        if (!$n && !$is && $opt !== 'all') continue;
                        if ($g['multi']) {
                            $url = $u([$k => array_values($is ? array_diff($act, [$opt]) : array_merge($act, [$opt]))]);
                        } else {
                            $url = $u([$k => $is && $k !== 'inscripcion' ? '' : $opt]); // inscripción siempre tiene valor
                        }
                        $list .= '<li><a href="' . $url . '" rel="nofollow" class="oec-flt-chip' . ($is ? ' is-active' : '') . '" aria-current="' . ($is ? 'true' : 'false') . '">'
                            . esc_html($label) . ' <span class="oec-flt-n">' . esc_html(number_format_i18n($n)) . '</span></a></li>';
                    }
                    if ($list === '') continue;
                    $h .= '<div class="oec-flt-group"><p class="oec-flt-title">' . esc_html($g['label']) . '</p><ul class="oec-flt-list">' . $list . '</ul></div>';
                }
                $h .= '</div></aside>';
            }

            // ── Barra (búsqueda + orden), contador, grilla, paginador ──
            $h .= '<div class="oec-flt-main">';
            $has_q = in_array('busqueda', $want, true);
            $has_o = in_array('orden', $want, true);
            if ($has_q || $has_o) {
                $action = $this->flt_url($groups, $state, ['q' => '', 'orden' => '']);
                $parts  = wp_parse_url($action);
                wp_parse_str($parts['query'] ?? '', $hidden);
                $h .= '<form class="oec-flt-bar" method="get" action="' . esc_url(strtok($action, '?')) . '" role="search">';
                foreach ($hidden as $name => $value) $h .= '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
                if ($has_q) {
                    $h .= '<label class="oec-flt-search"><i class="bi bi-search" aria-hidden="true"></i><span class="oec-sr">Buscar formaciones</span>'
                        . '<input type="search" name="q" placeholder="Buscar por título, docente u organización" autocomplete="off" value="' . esc_attr($state['q']) . '"></label>';
                }
                if ($has_o) {
                    $h .= '<label class="oec-flt-sort"><span>Ordenar por</span><select name="oec_order">';
                    foreach (self::$flt_orders as $val => $label) $h .= '<option value="' . esc_attr($val) . '"' . selected($state['orden'], $val, false) . '>' . esc_html($label) . '</option>';
                    $h .= '</select></label>';
                }
                $h .= '<button type="submit" class="oec-flt-submit">Buscar</button></form>';
            }

            if ($total) {
                $h .= '<p class="oec-flt-count" aria-live="polite">Mostrando ' . number_format_i18n(($page - 1) * $per + 1) . ' a ' . number_format_i18n(min($page * $per, $total))
                    . ' de ' . number_format_i18n($total) . ' ' . ($total === 1 ? 'formación' : 'formaciones') . '</p>';
                $cards = '';
                foreach ($this->normalize_dates($items) as $row) $cards .= $this->card_html($row, $a['countdown'] === 'yes');
                $h .= '<div class="oec-grid">' . $cards . '</div>';
                if ($pages > 1) $h .= $this->flt_pager($u, $page, $pages);
            } else {
                $h .= '<div class="oec-flt-empty"><p class="oec-empty-title">No hay formaciones que coincidan con la búsqueda o los filtros elegidos.</p>';
                if (isset($groups['inscripcion']) && $state['inscripcion'] === 'opened') {
                    $h .= '<a class="oec-list-more-link" rel="nofollow" href="' . $u(['inscripcion' => 'all']) . '">Buscar también en las cerradas</a> ';
                }
                if ($tags) $h .= '<a class="oec-list-more-link" rel="nofollow" href="' . $u($clear) . '">Ver todas las formaciones</a>';
                $h .= '</div>';
            }
            $h .= '</div></div></section>';
            return $h;
        }

        /** Primera, última, actual ±1, el resto con "…" (mismo criterio que el tema). */
        private function flt_pager(callable $u, $page, $pages) {
            $h = '<nav class="oec-flt-pager" aria-label="Paginación de formaciones">';
            $h .= $page > 1
                ? '<a href="' . $u(['pg' => $page - 1]) . '" class="oec-flt-pg oec-flt-pg-arrow" rel="prev nofollow" aria-label="Página anterior"><i class="bi bi-chevron-left"></i></a>'
                : '<span class="oec-flt-pg oec-flt-pg-arrow is-disabled" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>';
            for ($p = 1; $p <= $pages; $p++) {
                if ($p === 1 || $p === $pages || ($p >= $page - 1 && $p <= $page + 1)) {
                    $h .= $p === $page
                        ? '<span class="oec-flt-pg is-active" aria-current="page">' . $p . '</span>'
                        : '<a href="' . $u(['pg' => $p]) . '" class="oec-flt-pg" rel="nofollow">' . $p . '</a>';
                } elseif ($p === $page - 2 || $p === $page + 2) {
                    $h .= '<span class="oec-flt-pg-dots">…</span>';
                }
            }
            $h .= $page < $pages
                ? '<a href="' . $u(['pg' => $page + 1]) . '" class="oec-flt-pg oec-flt-pg-arrow" rel="next nofollow" aria-label="Página siguiente"><i class="bi bi-chevron-right"></i></a>'
                : '<span class="oec-flt-pg oec-flt-pg-arrow is-disabled" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>';
            return $h . '</nav>';
        }
    }
}
