<?php
/**
 * Email al socio con una consulta de la ficha (v1.5.50), cuando el formulario va a su email (NO, con "Email de
 * contacto"). Lo llama OEC_Ajax::enviar_email_propio(). Solo arma el texto: no envía ni lee opciones, así se puede ver
 * una vista previa fuera de WordPress con esc_html/esc_url/esc_attr de mentira.
 *
 * $v: site_name, site_host, logo, color, name, email, phone, country_name, question, training_title, training_url,
 * training_image, panel_url. Todo texto plano (sin escapar).
 *
 * Tablas y estilos en línea: Gmail, Outlook y Apple Mail. Responder este email le escribe al interesado (Reply-To).
 */
if (!defined('ABSPATH') && !defined('OEC_EMAIL_PREVIEW')) exit;

if (!function_exists('oec_consulta_email_subject')) {
    function oec_consulta_email_subject(array $v) {
        $t = (string) ($v['training_title'] ?? '');
        if (function_exists('mb_strlen') && mb_strlen($t) > 70) $t = rtrim(mb_substr($t, 0, 68)) . '…';
        return 'Nueva consulta de ' . $v['name'] . ($t !== '' ? ': ' . $t : '');
    }

    /** "Un hex con suficiente contraste sobre blanco": si el color es muy claro, uno oscuro de respaldo. */
    function oec_consulta_email_color($hex) {
        $hex = ltrim((string) $hex, '#');
        if (strlen($hex) === 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) return '#1e2d3d';
        [$r, $g, $b] = array_map('hexdec', str_split($hex, 2));
        $lum = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        return $lum > 0.7 ? '#1e2d3d' : '#' . strtolower($hex);
    }

    /** El mismo color, muy claro (fondo de la consulta). */
    function oec_consulta_email_tint($hex, $mix = 0.92) {
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        $f = fn($c) => (int) round($c + (255 - $c) * $mix);
        return sprintf('#%02x%02x%02x', $f($r), $f($g), $f($b));
    }

    function oec_consulta_email_html(array $v) {
        $c     = oec_consulta_email_color($v['color'] ?? '');
        $tint  = oec_consulta_email_tint($c);
        $name  = (string) ($v['name'] ?? '');
        $first = trim(explode(' ', $name)[0] ?? '') ?: $name;
        $email = (string) ($v['email'] ?? '');
        $phone = preg_replace('/\D+/', '', (string) ($v['phone'] ?? ''));
        $q     = trim((string) ($v['question'] ?? ''));
        $title = (string) ($v['training_title'] ?? '');
        $font  = "font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;";

        $reply = 'mailto:' . rawurlencode($email) . '?subject=' . rawurlencode('Re: ' . ($title !== '' ? $title : 'tu consulta'));
        $wa    = $phone !== '' ? 'https://wa.me/' . $phone . '?text=' . rawurlencode('Hola ' . $first . ', te escribo por tu consulta sobre ' . ($title !== '' ? $title : 'la formación') . '.') : '';

        $pre = $q !== '' ? $q : $name . ' pidió información sobre ' . $title;
        if (function_exists('mb_substr')) $pre = mb_substr($pre, 0, 120);

        $h  = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        $h .= '<meta name="color-scheme" content="light"><title>' . esc_html(oec_consulta_email_subject($v)) . '</title></head>';
        $h .= '<body style="margin:0;padding:0;background:#f2f4f7;">';
        $h .= '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . esc_html($pre) . '</div>';
        $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f4f7;"><tr><td align="center" style="padding:28px 12px;">';
        $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;' . $font . 'color:#1e2d3d;">';

        // Encabezado: logo (o nombre) del sitio.
        $h .= '<tr><td style="height:5px;background:' . $c . ';font-size:0;line-height:0;">&nbsp;</td></tr>';
        $h .= '<tr><td style="padding:22px 32px 6px;">';
        if (!empty($v['logo'])) {
            $h .= '<img src="' . esc_url($v['logo']) . '" alt="' . esc_attr($v['site_name']) . '" height="40" style="display:block;height:40px;width:auto;max-width:220px;border:0;">';
        } else {
            $h .= '<div style="font-size:18px;font-weight:700;color:' . $c . ';">' . esc_html($v['site_name']) . '</div>';
        }
        $h .= '</td></tr>';

        // Título.
        $h .= '<tr><td style="padding:18px 32px 0;">';
        $h .= '<div style="font-size:12px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:' . $c . ';">Nueva consulta</div>';
        $h .= '<h1 style="margin:8px 0 0;font-size:24px;line-height:1.3;font-weight:700;color:#1e2d3d;">' . esc_html($name) . ' quiere saber más</h1>';
        $h .= '</td></tr>';

        // La formación.
        if ($title !== '') {
            $h .= '<tr><td style="padding:20px 32px 0;">';
            $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e4e7ec;border-radius:10px;overflow:hidden;">';
            if (!empty($v['training_image'])) {
                $h .= '<tr><td><a href="' . esc_url($v['training_url']) . '"><img src="' . esc_url($v['training_image']) . '" alt="" width="536" style="display:block;width:100%;height:auto;border:0;"></a></td></tr>';
            }
            $h .= '<tr><td style="padding:14px 18px;">';
            $h .= '<div style="font-size:12px;color:#667085;">Formación</div>';
            $h .= '<a href="' . esc_url($v['training_url']) . '" style="display:block;margin-top:2px;font-size:16px;line-height:1.4;font-weight:600;color:#1e2d3d;text-decoration:none;">' . esc_html($title) . '</a>';
            $h .= '</td></tr></table></td></tr>';
        }

        // La consulta.
        $h .= '<tr><td style="padding:20px 32px 0;">';
        if ($q !== '') {
            $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $tint . ';border-left:4px solid ' . $c . ';border-radius:6px;"><tr><td style="padding:16px 20px;">';
            $h .= '<div style="font-size:12px;font-weight:700;color:' . $c . ';">Su consulta</div>';
            $h .= '<div style="margin-top:6px;font-size:16px;line-height:1.55;color:#1e2d3d;">' . nl2br(esc_html($q)) . '</div>';
            $h .= '</td></tr></table>';
        } else {
            $h .= '<p style="margin:0;font-size:15px;line-height:1.55;color:#475467;">No escribió una pregunta: dejó sus datos para recibir información.</p>';
        }
        $h .= '</td></tr>';

        // Datos de contacto.
        $row = function ($label, $value) {
            return '<tr><td style="padding:9px 0;border-bottom:1px solid #eef0f3;font-size:13px;color:#667085;width:96px;vertical-align:top;">' . $label . '</td>'
                . '<td style="padding:9px 0;border-bottom:1px solid #eef0f3;font-size:15px;color:#1e2d3d;">' . $value . '</td></tr>';
        };
        $h .= '<tr><td style="padding:22px 32px 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">';
        $h .= $row('Nombre', esc_html($name));
        $h .= $row('Email', '<a href="mailto:' . esc_attr($email) . '" style="color:' . $c . ';text-decoration:none;">' . esc_html($email) . '</a>');
        if ($phone !== '') $h .= $row('Teléfono', '<a href="' . esc_url($wa) . '" style="color:' . $c . ';text-decoration:none;">+' . esc_html($phone) . '</a>');
        if (!empty($v['country_name'])) $h .= $row('País', esc_html($v['country_name']));
        $h .= '</table></td></tr>';

        // Botones.
        $btn = function ($href, $label, $solid) use ($c) {
            $style = $solid
                ? 'background:' . $c . ';color:#ffffff;border:2px solid ' . $c . ';'
                : 'background:#ffffff;color:' . $c . ';border:2px solid ' . $c . ';';
            return '<a href="' . esc_url($href) . '" style="display:inline-block;margin:0 8px 10px 0;padding:12px 22px;border-radius:8px;font-size:15px;font-weight:700;text-decoration:none;' . $style . '">' . $label . '</a>';
        };
        $h .= '<tr><td style="padding:24px 32px 0;">';
        $h .= $btn($reply, 'Responder a ' . esc_html($first), true);
        if ($wa !== '') $h .= $btn($wa, 'Escribirle por WhatsApp', false);
        $h .= '<p style="margin:4px 0 0;font-size:13px;line-height:1.5;color:#667085;">También puedes responder este email: le llega directo a ' . esc_html($first) . '.</p>';
        $h .= '</td></tr>';

        // Lead Journey.
        if (!empty($v['panel_url'])) {
            $h .= '<tr><td style="padding:24px 32px 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8f9fb;border-radius:8px;"><tr><td style="padding:14px 18px;font-size:13px;line-height:1.5;color:#475467;">';
            $h .= 'Esta consulta quedó guardada en <strong>Lead Journey</strong>, con el resto de tus interesados. ';
            $h .= '<a href="' . esc_url($v['panel_url']) . '" style="color:' . $c . ';font-weight:600;text-decoration:none;">Ver en Lead Journey →</a>';
            $h .= '</td></tr></table></td></tr>';
        }

        // Pie.
        $h .= '<tr><td style="padding:26px 32px 28px;font-size:12px;line-height:1.5;color:#98a2b3;">';
        $h .= 'Llegó desde el formulario de la ficha en ' . esc_html($v['site_host']) . '. Lo envía el plugin de Online Education Center.';
        $h .= '</td></tr>';

        $h .= '</table></td></tr></table></body></html>';
        return $h;
    }

    /** Versión en texto (para clientes sin HTML y para los filtros de spam). */
    function oec_consulta_email_text(array $v) {
        $q = trim((string) ($v['question'] ?? ''));
        $t  = "Nueva consulta de {$v['name']}\n\n";
        if (!empty($v['training_title'])) $t .= "Formación: {$v['training_title']}\n{$v['training_url']}\n\n";
        $t .= $q !== '' ? "Su consulta:\n{$q}\n\n" : "No escribió una pregunta: dejó sus datos para recibir información.\n\n";
        $t .= "Email: {$v['email']}\n";
        if (!empty($v['phone'])) $t .= "Teléfono: {$v['phone']}\n";
        if (!empty($v['country_name'])) $t .= "País: {$v['country_name']}\n";
        $t .= "\nResponde este email y le llega directo a {$v['name']}.\n";
        if (!empty($v['panel_url'])) $t .= "\nVer en Lead Journey: {$v['panel_url']}\n";
        $t .= "\n—\nLlegó desde el formulario de la ficha en {$v['site_host']}.";
        return $t;
    }
}
