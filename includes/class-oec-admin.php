<?php
if (!class_exists('OEC_Admin')) {
    class OEC_Admin {
        public function __construct() {
            add_action('admin_menu', [$this, 'add_menus']);

            // Corre en cada carga de wp-admin (no solo en la instalación
            // inicial) para que también se cree sola en sitios donde el plugin
            // ya estaba instalado antes de que existiera el sistema de créditos.
            add_action('admin_init', [$this, 'oec_ensure_redeem_confirm_page']);
            add_action('admin_head', [$this, 'button_icon_css']);
        }

        /**
         * Íconos centrados en los botones de las pantallas del plugin. Antes cada botón
         * tenía un margin-top a mano pensado para botones de 30px; WordPress los hace de
         * 32 o 40px según la versión y el ancho de pantalla, y el ícono quedaba corrido.
         */
        public function button_icon_css() {
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            if (!$screen || strpos($screen->id, 'oec-') === false) return;
            echo '<style>.button:has(> .dashicons){display:inline-flex;align-items:center;justify-content:center;gap:6px}'
               . '.button > .dashicons{margin:0!important;width:1em;height:1em;line-height:1!important}</style>'; // WordPress les pone line-height 1.9/2.3 (.wp-core-ui .button .dashicons)
        }

        /**
         * Crea (y publica directo, sin borrador) la página con
         * [oec-confirm-redeem] en comunidades con el sistema de créditos
         * habilitado — nadie tiene que crearla ni configurar su URL a mano.
         * Idempotente: si ya existe, no hace nada.
         */
        public function oec_ensure_redeem_confirm_page() {
            if (!function_exists('oec_credits_system_enabled') || !oec_credits_system_enabled()) return;

            $slug = defined('OEC_REDEEM_CONFIRM_SLUG') ? OEC_REDEEM_CONFIRM_SLUG : 'confirmacion-de-canje-de-creditos';
            if (get_page_by_path($slug, OBJECT, 'page')) return;

            kses_remove_filters();
            wp_insert_post([
                'post_title'   => 'Confirmación de canje de créditos',
                'post_name'    => $slug,
                'post_content' => wp_slash('<!-- wp:html -->[oec-confirm-redeem]<!-- /wp:html -->'),
                'post_status'  => 'publish',
                'post_type'    => 'page',
                'post_author'  => get_current_user_id(),
            ], false, false);
            kses_init_filters();
            flush_rewrite_rules();
        }

        public function add_menus() {
            add_menu_page('OEC', 'Online Education Center', 'manage_options', 'oec-main', [$this, 'page_config'], 'dashicons-welcome-learn-more', 20);
            add_submenu_page('oec-main', 'Configuración', 'Configuración', 'manage_options', 'oec-main', [$this, 'page_config']);
            add_submenu_page('oec-main', 'Campus Virtual', 'Campus Virtual', 'manage_options', 'oec-campus', [$this, 'page_campus']);
            add_submenu_page('oec-main', 'Cuenta Contable', 'Cuenta Contable', 'manage_options', 'oec-account', [$this, 'page_account']);
            add_submenu_page('oec-main', 'Mesa de Ayuda', 'Mesa de Ayuda', 'manage_options', 'oec-help', [$this, 'page_help']);
            add_submenu_page('oec-main', 'Documentación', 'Documentación', 'manage_options', 'oec-docs', [$this, 'page_docs']);
            add_submenu_page('oec-main', 'Contáctenos', 'Contáctenos', 'manage_options', 'oec-contact', [$this, 'page_contact']);

            // Suprimir notices de otros plugins en todas las páginas de OEC
            add_action('admin_head', function() {
                $page = $_GET['page'] ?? '';
                if (str_starts_with($page, 'oec-')) {
                    remove_all_actions('admin_notices');
                    remove_all_actions('all_admin_notices');
                }
            });
        }


        /**
         * MOTOR REUTILIZABLE: Renderiza el sistema de auth + iframe para cualquier slug
         * @param string $title Título de la página
         * @param string $target_url URL a incrustar
         * @param bool $requires_auth Si es falso, carga el iframe directamente
         */
        public function render_oec_iframe($title, $target_url, $requires_auth = true) {
            $current_domain = home_url(); 
            $auth_url = "https://account.onlineeducation.center/wp-login?urlorigin=" . urlencode($current_domain);
            ?>
            <div class="wrap oec-wrapper-page" data-target="<?php echo esc_url($target_url); ?>" data-auth="<?php echo $requires_auth ? 'true' : 'false'; ?>">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h1 style="margin: 0;"><?php echo esc_html($title); ?></h1>
                
                    <div class="oec-page-actions" style="display: flex; gap: 8px;">

                        <?php if ($requires_auth) : ?>
                        <button onclick="clearOECSession();" 
                                class="button button-small oec-btn-reconnect" 
                                style="display:none; border-color:#d63638; color:#d63638; background: #fff8f7;">
                            <span class="dashicons dashicons-update" style="font-size: 14px;"></span> 
                            Reconectar aquí
                        </button>
                        <?php endif; ?>

                        <a href="<?php echo esc_url($target_url); ?>" 
                           target="_blank" 
                           class="button button-small" 
                           title="Abrir en una nueva pestaña">
                            <span class="dashicons dashicons-external" style="font-size: 14px;"></span> 
                            En otra pestaña
                        </a>


                    </div>
                </div>
            
                <div class="oec-main-container" style="background:#fff; border:1px solid #ccd0d4; padding:20px; text-align:center; border-radius:8px; min-height: 450px; position: relative; overflow: hidden;">
                
                    <?php if ($requires_auth) : ?>
                        <div class="oec-login-block" style="display:none; padding:60px 0;">
                            <span class="dashicons dashicons-lock" style="font-size:50px; width:50px; height:50px; color:#a435f0; margin-bottom:20px;"></span>
                            <h2>Sincronización de Sesión</h2>
                            <p>Haz clic abajo para iniciar sesión en <strong><?php echo esc_html($title); ?></strong>.</p>
                            <button class="button button-primary button-large oec-btn-auth">Iniciar Sesión Segura</button>
                        </div>
                    <?php endif; ?>

                    <div class="oec-loading-block" style="padding:100px 0;">
                        <span class="spinner is-active" style="float:none; margin-bottom:10px; width:30px; height:30px;"></span>
                        <p>Cargando plataforma...</p>
                    </div>

                    <iframe class="oec-content-frame" 
                            src="about:blank" 
                            style="width:100%; height:calc(100dvh - 180px); border:none; display:none;">
                    </iframe>
                </div>
            </div>

            <script>
            (function() {
                const wrapper = document.querySelector('.oec-wrapper-page[data-target="<?php echo $target_url; ?>"]');
                const requiresAuth = wrapper.dataset.auth === 'true';
            
                const btnAuth = wrapper.querySelector('.oec-btn-auth');
                const loginBlock = wrapper.querySelector('.oec-login-block');
                const loadingBlock = wrapper.querySelector('.oec-loading-block');
                const frame = wrapper.querySelector('.oec-content-frame');
                const btnReconnect = wrapper.querySelector('.oec-btn-reconnect');
            
                const authUrl = "<?php echo $auth_url; ?>";
                const targetUrl = "<?php echo $target_url; ?>";

                function activateFrame() {
                    if(loginBlock) loginBlock.style.display = 'none';
                    loadingBlock.style.display = 'block';
                    if(btnReconnect) btnReconnect.style.display = 'inline-block'; 
                
                    frame.src = targetUrl;
                    frame.onload = function() {
                        loadingBlock.style.display = 'none';
                        frame.style.display = 'block';
                    };
                }

                window.clearOECSession = function() {
                    localStorage.removeItem('oec_validated');
                    location.reload();
                
                };

                if (!window.oecMessageListenerSet) {
                    window.addEventListener('message', (event) => {
                        if (event.origin !== "https://account.onlineeducation.center") return;
                        if (event.data.success) {
                            localStorage.setItem('oec_validated', 'true');
                            location.reload();
                        }
                    });
                    window.oecMessageListenerSet = true;
                }

                // Lógica de decisión: ¿Cargamos directo o pedimos Auth?
                if (!requiresAuth || localStorage.getItem('oec_validated') === 'true') {
                    activateFrame();
                } else {
                    loadingBlock.style.display = 'none';
                    if(loginBlock) loginBlock.style.display = 'block';
                    if(btnReconnect) btnReconnect.style.display = 'none';
                }

                if(btnAuth) {
                    btnAuth.addEventListener('click', function() {
                        window.open(authUrl, 'OECAuth', 'width=600,height=700');
                    });
                }
            })();
            </script>
            <?php
        }



        public function page_config() {
            // 0. ACTUALIZAR CACHÉ (botón "Actualizar caché": fichas, listados, colores dominantes)
            if (isset($_POST['oec_clear_cache']) && check_admin_referer('oec_clear_cache_action', 'oec_clear_cache_nonce')) {
                OEC_Api::clear_cache();
                delete_option('oec_admin_cache');
                echo '<div class="updated" style="margin: 20px 0;"><p>Caché actualizado. Las fichas, listados y colores se vuelven a pedir a la API en la próxima visita.</p></div>';
            }

            // 1. PROCESAR GUARDADO MANUAL
            if (isset($_POST['oec_save'])) {
                update_option('oec_token', sanitize_text_field($_POST['oec_token']));
                update_option('oec_brand_color', sanitize_hex_color($_POST['oec_brand_color']));

                // Equipo de ventas
                $equipo_oec = isset($_POST['oec_equipo_ventas']) ? '1' : '0';
                update_option('oec_equipo_ventas', $equipo_oec);
                $is_community_save = function_exists('oec_credits_system_enabled') && oec_credits_system_enabled();
                if ($equipo_oec === '0') {
                    update_option('oec_ventas_whatsapp', sanitize_text_field($_POST['oec_ventas_whatsapp'] ?? ''));
                    update_option('oec_ventas_email', sanitize_email($_POST['oec_ventas_email'] ?? ''));
                }
                // v1.5.30: atribución paga (solo socios con OEC atendiendo).
                if (!$is_community_save && $equipo_oec === '1') {
                    update_option('oec_attrib', isset($_POST['oec_attrib']) ? '1' : '0', false);
                }
                if ($equipo_oec === '1' && !$is_community_save && isset($_POST['oec_ventas_email'])) {
                    // v1.5.29: con OEC atendiendo, el email del socio es para las consultas académicas que le hace el
                    // equipo de OEC desde la Bandeja de Lead Journey (va en el registro, class-oec-site-registry.php).
                    update_option('oec_ventas_email', sanitize_email($_POST['oec_ventas_email']));
                }
                // v1.5.55: Meta Pixel del socio (class-oec-meta-pixel.php). Si no es válido, queda el que estaba.
                $pixel_error = false;
                if (!$is_community_save && isset($_POST['oec_meta_pixel'])) {
                    $pixel = OEC_Meta_Pixel::clean(wp_unslash($_POST['oec_meta_pixel']));
                    if ($pixel === null) $pixel_error = true;
                    else update_option(OEC_Meta_Pixel::OPTION, $pixel);
                }
                // Token de journey.oe.center (aviso "Avísame cuando abra"). Vacío = se deja el guardado.
                $jt = trim((string) wp_unslash($_POST['oec_journey_token'] ?? ''));
                if (!empty($_POST['oec_journey_token_clear'])) {
                    delete_option('oec_journey_token');
                } elseif ($jt !== '' && preg_match('/^[A-Za-z0-9_-]{16,200}$/', $jt)) {
                    update_option('oec_journey_token', $jt, false);
                }
                // v1.5.21: las consultas del formulario las responde Lead Journey con IA (apagado por defecto: se prende
                // después de apagar los emails de "More Info Request" en la CRM, para que no lleguen duplicados).
                update_option('oec_journey_consulta', isset($_POST['oec_journey_consulta']) ? '1' : '0', false);

                // Limpiar caché de API (compatible con multisitio)
                OEC_Api::clear_cache();
                delete_option('oec_admin_cache');
                // v1.5.29: avisarle ya a Lead Journey (el switch y el email para consultas), sin esperar el registro diario.
                // v1.5.30: esperando la respuesta (hasta 10 s), para mostrar ya el estado del chat y el monto de la atribución.
                if (class_exists('OEC_Site_Registry')) OEC_Site_Registry::register(true, true);
            
                echo '<div class="updated" style="margin: 20px 0;"><p>Configuración guardada.</p></div>';
                if ($pixel_error) echo '<div class="error" style="margin: 20px 0;"><p>El Meta Pixel ID no se guardó: son solo números (entre 10 y 20).</p></div>';
            }
        
            $pages_just_created = false;
            $token = get_option('oec_token');
            $color = get_option('oec_brand_color', '#a435f0');

            // 2. LÓGICA DE CACHÉ Y VALIDACIÓN DE API (usando options para compatibilidad multisitio)
            $admin_cache = get_option('oec_admin_cache');
            $cached_data = ($admin_cache && isset($admin_cache['expires']) && $admin_cache['expires'] > time())
                ? $admin_cache['data']
                : false;
            $api_error = false;

            if (false === $cached_data && $token) {
                $list = OEC_Api::call('trainings?pagination=1');
            
                // VERIFICAR SI LA API DEVOLVIÓ ERROR (401, 403, etc)
                if (isset($list['error']) || !$list) {
                    $api_error = true;
                    delete_option('oec_admin_cache'); // No guardamos errores en caché
                } else {
                    $first_id = (!empty($list) && isset($list[0]['id'])) ? $list[0]['id'] : 't-n5adc84f2e3786';
                    $content = OEC_Api::call('trainings/' . $first_id);

                    $cached_data = [
                        'list'    => $list,
                        'content' => $content
                    ];

                    update_option('oec_admin_cache', [
                        'data'    => $cached_data,
                        'expires' => time() + 72 * 3600,
                    ], false);
                
                    // GUARDAR DATOS EN LA DB
                    if (isset($content['organization']['data']['subdomain'])) {
                        update_option('oec_subdomain', $content['organization']['data']['subdomain']);
                    }
                    if (isset($content['key_account_manager'])) {
                        update_option('oec_kam_name', $content['key_account_manager']['full_name']);
                        update_option('oec_kam_email', $content['key_account_manager']['email']);
                        update_option('oec_kam_phone', $content['key_account_manager']['phone_number']);
                        update_option('oec_kam_avatar', $content['key_account_manager']['image'] ?? '');
                    }

                    // CREAR PÁGINAS OEC (solo la primera vez que el token es válido)
                    $pages_just_created = $this->oec_create_pages();
                }
            }

            // Recuperar opciones para la vista
            $sub = get_option('oec_subdomain', 'esperando...');
            $equipo_oec    = get_option('oec_equipo_ventas', '1');
            $ventas_wa     = get_option('oec_ventas_whatsapp', '');
            $ventas_email  = get_option('oec_ventas_email', '');
            $test_data_content = $cached_data['content'] ?? null;

            // DECISIÓN DE PANTALLA: Si no hay token O hay error de API, mostramos activación
            $show_activation = empty($token) || $api_error;
            ?>
        
            <div class="wrap">
                <header style="margin-bottom: 40px;">
                    <img src="https://onlineeducation.center/wp-content/uploads/2024/12/online-education.center.webp" alt="OEC" style="max-height: 75px;">
                    <p class="about-description" style="margin: 0; font-size: 16px;">
                        Portal avanzado para gestionar tus formaciones, tu dinero, comunicaciones, estadísticas y mucho más.
                    </p>
                </header>

                <?php if ( $pages_just_created ) : ?>
                    <div style="background: #edfaef; border: 1px solid #00a32a; border-left: 4px solid #00a32a; padding: 16px 20px; border-radius: 4px; margin-bottom: 16px; display: flex; align-items: flex-start; gap: 14px;">
                        <span class="dashicons dashicons-yes-alt" style="color: #00a32a; font-size: 26px; width: 26px; height: 26px; flex-shrink: 0; margin-top: 2px;"></span>
                        <div>
                            <p style="margin: 0 0 6px; font-weight: 600; font-size: 14px; color: #1a3d1f;">¡Páginas creadas correctamente!</p>
                            <p style="margin: 0; font-size: 13px; color: #2d6a35; line-height: 1.5;">
                                Se crearon dos páginas en borrador en tu WordPress:<br>
                                <strong>Formaciones</strong> (slug: <code>formaciones</code>) y <strong>Formación</strong> (slug: <code>formacion</code>).<br>
                                Revísalas y publícalas desde
                                <a href="<?php echo admin_url('edit.php?post_type=page'); ?>" style="color: #00a32a; font-weight: 600;">Páginas → Todos los borradores</a>.
                            </p>
                        </div>
                    </div>
                    <div style="background: #fff8e5; border: 1px solid #dba617; border-left: 4px solid #dba617; padding: 16px 20px; border-radius: 4px; margin-bottom: 24px; display: flex; align-items: flex-start; gap: 14px;">
                        <span class="dashicons dashicons-warning" style="color: #dba617; font-size: 26px; width: 26px; height: 26px; flex-shrink: 0; margin-top: 2px;"></span>
                        <div>
                            <p style="margin: 0 0 6px; font-weight: 600; font-size: 14px; color: #6b4c00;">⚠️ Paso obligatorio: regenerar los enlaces permanentes</p>
                            <p style="margin: 0; font-size: 13px; color: #7a5800; line-height: 1.5;">
                                Para que las URLs de las formaciones funcionen correctamente, debes regenerar los enlaces permanentes de WordPress.<br><br>
                                <strong>Haz clic acá ahora:</strong>
                                <a href="<?php echo admin_url('options-permalink.php'); ?>" style="color: #7a5800; font-weight: 700; text-decoration: underline;">
                                    Ajustes → Enlaces permanentes
                                </a>
                                → y luego clic en <strong>"Guardar cambios"</strong> sin modificar nada.<br><br>
                                Sin este paso las páginas van a dar <strong>error 404</strong>.
                            </p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ( $show_activation ) : ?>
                    <div class="card" style="max-width: 600px; margin: 40px auto; padding: 40px; text-align: center; border: 1px solid #ccd0d4;">
                        <?php if ($api_error) : ?>
                            <div style="background: #fbeaea; color: #d63638; padding: 15px; border-radius: 4px; margin-bottom: 20px; border: 1px solid #d63638;">
                                <span class="dashicons dashicons-warning" style="vertical-align: middle;"></span>
                                <strong>Error de Autenticación:</strong> El token ingresado es inválido o ha expirado.
                            </div>
                        <?php endif; ?>

                        <span class="dashicons dashicons-lock" style="font-size: 60px; width: 60px; height: 60px; color: #ccc; margin-bottom: 20px;"></span>
                        <h2 style="font-size: 24px;">Activar Online Education Center</h2>
                        <p style="font-size: 16px; color: #666; line-height: 1.5;">
                            Pide tu OEC API Token a tu Key Account Manager.
                        </p>
                        <hr style="margin: 30px 0;">
                        <form method="post">
                            <table class="form-table" style="text-align: left;">
                                <tr>
                                    <th scope="row" style="width: 150px;">OEC API Token</th>
                                    <td>
                                        <input type="password" name="oec_token" value="<?php echo esc_attr($token); ?>" class="regular-text" style="width: 100%;" placeholder="Ingresa tu token aquí" required>
                                    </td>
                                </tr>
                            </table>
                            <div style="margin-top: 20px;">
                                <?php submit_button('Activar Plugin', 'primary', 'oec_save', false); ?>
                            </div>
                        </form>
                    </div>

                <?php else : ?>
                    <h2 style="margin-top: 30px;">Gestión de Herramientas</h2>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; margin-top: 15px;">
                        <div class="card" style="margin: 0; padding: 20px;">
                            <span class="dashicons dashicons-admin-appearance" style="font-size: 40px; width: 40px; height: 40px; color: <?php echo $color; ?>;"></span>
                            <h3>Campus Virtual</h3>
                            <p>Accede al campus virtual para enviar nuevas formaciones, gestionarlas, administrar alumnos, clases, exámenes y mucho más.</p>
                            <a href="<?php echo admin_url('admin.php?page=oec-campus'); ?>" class="button button-secondary">Ir al Campus</a>
                        </div>

                        <div class="card" style="margin: 0; padding: 20px;">
                            <span class="dashicons dashicons-chart-bar" style="font-size: 40px; width: 40px; height: 40px; color: <?php echo $color; ?>;"></span>
                            <h3><?php echo esc_html(OEC_Mi_Viaje::NAME); ?></h3>
                            <p>Las personas que consultaron por tus formaciones, en qué etapa están y cuántas se inscribieron. Escríbeles por WhatsApp o por email.</p>
                            <a href="<?php echo admin_url('admin.php?page=oec-mi-viaje'); ?>" class="button button-secondary">Ver <?php echo esc_html(OEC_Mi_Viaje::NAME); ?></a>
                        </div>

                        <div class="card" style="margin: 0; padding: 20px;">
                            <span class="dashicons dashicons-money-alt" style="font-size: 40px; width: 40px; height: 40px; color: <?php echo $color; ?>;"></span>
                            <h3>Cuenta Contable</h3>
                            <p>Gestiona tu dinero, revisa estados de cuenta, transferencias y detalles de pagos realizados.</p>
                            <a href="<?php echo admin_url('admin.php?page=oec-account'); ?>" class="button button-secondary">Ver Facturación</a>
                        </div>

                        <div class="card" style="margin: 0; padding: 20px;">
                            <span class="dashicons dashicons-sos" style="font-size: 40px; width: 40px; height: 40px; color: <?php echo $color; ?>;"></span>
                            <h3>Mesa de Ayuda</h3>
                            <p>Responde las consultas privadas de todos tus alumnos en todas tus formaciones.</p>
                            <a href="<?php echo admin_url('admin.php?page=oec-help'); ?>" class="button button-secondary">Solicitar Soporte</a>
                        </div>

                        <div class="card" style="margin: 0; padding: 20px;">
                            <span class="dashicons dashicons-media-document" style="font-size: 40px; width: 40px; height: 40px; color: <?php echo $color; ?>;"></span>
                            <h3>Documentación</h3>
                            <p>Consulta manuales, guías de uso y bases de conocimiento sobre la plataforma.</p>
                            <a href="<?php echo admin_url('admin.php?page=oec-docs'); ?>" class="button button-secondary">Leer Guías</a>
                        </div>

                        <div class="card" style="margin: 0; padding: 20px;">
                            <span class="dashicons dashicons-email" style="font-size: 40px; width: 40px; height: 40px; color: <?php echo $color; ?>;"></span>
                            <h3>Contáctanos</h3>
                            <p>Habla directamente con tu Key Account Manager asignado para atención personalizada.</p>
                            <a href="<?php echo admin_url('admin.php?page=oec-contact'); ?>" class="button button-secondary">Vías de Contacto</a>
                        </div>
                    </div>

                    <hr style="margin: 40px 0;">

                    <div style="width: 100%;">
                        <div style="background: #fff; padding: 30px; border: 1px solid #ccd0d4; border-radius: 4px;">
                            <h2 style="margin-top:0;">Caché del plugin</h2>
                            <p class="description" style="margin-bottom: 16px; max-width: 800px;">
                                El plugin guarda por un tiempo las respuestas de la API (fichas, listados y colores de portada)
                                para que las páginas carguen rápido. Si cambiaste algo en OEC (precio, fechas, inscripción) y
                                todavía no se ve en el sitio, actualiza el caché.
                            </p>
                            <form method="post" style="margin: 0;">
                                <?php wp_nonce_field('oec_clear_cache_action', 'oec_clear_cache_nonce'); ?>
                                <button type="submit" name="oec_clear_cache" value="1" class="button button-primary">
                                    <span class="dashicons dashicons-update" style="font-size: 16px;"></span>
                                    Actualizar caché
                                </button>
                            </form>
                        </div>
                    </div>

                    <hr style="margin: 40px 0;">

                    <?php if (class_exists('OEC_Mailer')) :
                        $g_email  = OEC_Mailer::google_email();
                        $g_broken = OEC_Mailer::google_broken();
                        $g_msgs   = [
                            'connected'    => ['ok', 'Listo: tu cuenta de Google quedó conectada. Prueba el envío con el botón de abajo.'],
                            'disconnected' => ['ok', 'Se desconectó tu cuenta de Google.'],
                            'saved'        => ['ok', 'Guardado.'],
                            'denied'       => ['err', 'No se conectó: en la pantalla de Google se canceló el permiso.'],
                            'scope'        => ['err', 'No se conectó: en la pantalla de Google hay que dejar marcada la opción de enviar emails en tu nombre.'],
                            'expired'      => ['err', 'Pasó demasiado tiempo. Vuelve a tocar "Conectar con Google".'],
                            'error'        => ['err', 'No se pudo completar la conexión con Google. Prueba de nuevo en unos minutos.'],
                        ];
                        $g_msg = $g_msgs[sanitize_key($_GET['oec_google'] ?? '')] ?? null;
                    ?>
                    <div style="width: 100%;" id="oec-gmail">
                        <div style="background: #fff; padding: 30px; border: 1px solid #ccd0d4; border-radius: 4px;">
                            <h2 style="margin-top:0;">Enviar emails desde tu Gmail</h2>
                            <p class="description" style="margin-bottom: 16px; max-width: 800px;">
                                Conecta tu cuenta de Google y los emails que envíes a tus contactos desde
                                <a href="<?php echo esc_url(admin_url('admin.php?page=oec-mi-viaje')); ?>"><?php echo esc_html(OEC_Mi_Viaje::NAME); ?></a> salen
                                automáticamente desde tu Gmail (o Google Workspace): con tu nombre, quedan en tus "Enviados" y
                                las respuestas te llegan ahí. El permiso es solo para enviar: no se puede leer tu correo.
                            </p>
                            <?php if ($g_msg) : ?>
                                <div class="notice <?php echo $g_msg[0] === 'ok' ? 'notice-success' : 'notice-error'; ?> inline" style="margin: 0 0 16px;"><p><?php echo esc_html($g_msg[1]); ?></p></div>
                            <?php endif; ?>

                            <?php if ($g_email && !$g_broken) : ?>
                                <p style="color:#1a7a33; font-weight:600; margin: 0 0 16px;"><span class="dashicons dashicons-yes-alt"></span> Conectado: los emails salen desde <?php echo esc_html($g_email); ?>.</p>
                            <?php elseif ($g_email && $g_broken) : ?>
                                <p style="color:#b32d2e; font-weight:600; margin: 0 0 16px;"><span class="dashicons dashicons-warning"></span> Google ya no permite enviar desde <?php echo esc_html($g_email); ?> (se quitó el permiso o venció). Vuelve a conectar tu cuenta.</p>
                            <?php endif; ?>

                            <p style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin: 0 0 8px;">
                                <a class="oec-google-btn" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=oec_google_connect'), 'oec_google_connect')); ?>">
                                    <svg viewBox="0 0 48 48" width="18" height="18" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
                                    <span><?php echo $g_email && !$g_broken ? 'Conectar otra cuenta' : ($g_broken ? 'Volver a conectar con Google' : 'Conectar con Google'); ?></span>
                                </a>
                                <style>
                                    .oec-google-btn { display: inline-flex; align-items: center; justify-content: center; gap: 12px; height: 40px; padding: 0 16px 0 12px; border: 1px solid #747775; border-radius: 20px; background: #fff; color: #1f1f1f; font: 500 14px/1 Roboto, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; text-decoration: none; box-sizing: border-box; transition: background .15s, box-shadow .15s; }
                                    .oec-google-btn svg { flex: 0 0 18px; display: block; }
                                    .oec-google-btn:hover, .oec-google-btn:focus { background: #f8f9fa; color: #1f1f1f; box-shadow: 0 1px 3px rgba(60,64,67,.3); outline: none; }
                                    .oec-google-btn:focus-visible { box-shadow: 0 0 0 2px #fff, 0 0 0 4px #2271b1; }
                                </style>
                                <?php if ($g_email && !$g_broken) : ?>
                                    <button type="button" class="button" id="oec-gmail-test">Enviarme un email de prueba</button>
                                <?php endif; ?>
                                <?php if ($g_email) : ?>
                                    <a class="button button-link-delete" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=oec_google_disconnect'), 'oec_google_disconnect')); ?>" onclick="return confirm('¿Desconectar tu cuenta de Google? Los envíos automáticos se van a detener.');">Desconectar</a>
                                <?php endif; ?>
                                <span id="oec-gmail-test-msg" style="font-size: 13px;"></span>
                            </p>
                            <?php if (!$g_email) : ?>
                                <p class="description">Sin conectar tu cuenta también puedes escribirles: en <?php echo esc_html(OEC_Mi_Viaje::NAME); ?>, el botón de email de cada persona abre el mensaje en tu programa de correo.</p>
                            <?php endif; ?>

                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top: 16px;">
                                <input type="hidden" name="action" value="oec_google_settings">
                                <?php wp_nonce_field('oec_google_settings'); ?>
                                <table class="form-table">
                                    <tr>
                                        <th scope="row"><label for="oec_mail_from_name">Nombre del remitente</label></th>
                                        <td><input type="text" id="oec_mail_from_name" name="oec_mail_from_name" value="<?php echo esc_attr(get_option('oec_mail_from_name', '')); ?>" class="regular-text" placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>"></td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label for="oec_mail_daily_limit">Máximo de emails por día</label></th>
                                        <td>
                                            <input type="number" id="oec_mail_daily_limit" name="oec_mail_daily_limit" value="<?php echo intval(OEC_Mailer::daily_limit()); ?>" min="1" max="2000" style="width: 90px;">
                                            <p class="description">Gmail permite unos 500 por día (Google Workspace, 2.000). Lo que pase el límite sale al día siguiente.</p>
                                        </td>
                                    </tr>
                                </table>
                                <?php submit_button('Guardar', 'secondary', 'submit', false); ?>
                            </form>
                            <?php if ($g_email && !$g_broken) : ?>
                            <script>
                            (function () {
                                var b = document.getElementById('oec-gmail-test'), m = document.getElementById('oec-gmail-test-msg');
                                b.addEventListener('click', function () {
                                    b.disabled = true; m.style.color = '#50575e'; m.textContent = 'Enviando…';
                                    fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ action: 'oec_mail_test', nonce: <?php echo wp_json_encode(wp_create_nonce('oec_mail')); ?> }) })
                                        .then(function (r) { return r.json(); })
                                        .then(function (res) { m.style.color = res.success ? '#1a7a33' : '#b32d2e'; m.textContent = (res.data && res.data.message) || 'No se pudo enviar.'; })
                                        .catch(function () { m.style.color = '#b32d2e'; m.textContent = 'No se pudo enviar.'; })
                                        .then(function () { b.disabled = false; });
                                });
                            })();
                            </script>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <hr style="margin: 40px 0;">

                    <div style="width: 100%;">
                        <div style="background: #fff; padding: 30px; border: 1px solid #ccd0d4; border-radius: 4px;">
                            <h2 style="margin-top:0;">Configuración de Conexión</h2>
                            <form method="post">
                                <table class="form-table">
                                    <tr>
                                        <th scope="row">OEC API Token</th>
                                        <td>
                                            <input type="password" name="oec_token" value="<?php echo esc_attr($token); ?>" class="regular-text" required>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Subdominio OEC</th>
                                        <td>
                                            <strong>https://</strong> 
                                            <input type="text" value="<?php echo esc_attr($sub); ?>" readonly style="width: 150px; background: #f0f0f1; border:1px solid #ccc;"> 
                                            <strong>.onlineeducation.center</strong>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Color de Identidad</th>
                                        <td>
                                            <input type="color" name="oec_brand_color" value="<?php echo esc_attr($color); ?>" style="width: 60px; height: 30px; padding: 2px;">
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">¿Equipo de Ventas de OEC?</th>
                                        <td>
                                            <label class="oec-toggle" style="display:inline-flex; align-items:center; gap:10px; cursor:pointer;">
                                                <div style="position:relative; width:46px; height:26px;">
                                                    <input type="checkbox" name="oec_equipo_ventas" id="oec_equipo_ventas" value="1" <?php checked($equipo_oec, '1'); ?> style="opacity:0; width:0; height:0; position:absolute;">
                                                    <span id="oec-toggle-track" style="position:absolute; inset:0; border-radius:13px; transition:.3s; cursor:pointer; background:<?php echo $equipo_oec === '1' ? '#2271b1' : '#ccc'; ?>;"></span>
                                                    <span id="oec-toggle-thumb" style="position:absolute; height:20px; width:20px; left:<?php echo $equipo_oec === '1' ? '23px' : '3px'; ?>; bottom:3px; background:#fff; border-radius:50%; transition:.3s;"></span>
                                                </div>
                                                <span id="oec-toggle-label" style="font-weight:600;"><?php echo $equipo_oec === '1' ? 'SÍ' : 'NO'; ?></span>
                                            </label>
                                            <p class="description" style="margin-top:6px;">Si está en SÍ, se usa el equipo comercial de OEC para los contactos del formulario y WhatsApp. No aplica en las comunidades de OEC (ahí atiende siempre OEC) ni en las formaciones en las que el organizador pidió recibir él las consultas: esas van a su email y su WhatsApp.</p>
                                        </td>
                                    </tr>
                                    <tr id="oec-ventas-fields" style="<?php echo $equipo_oec === '1' ? 'display:none;' : ''; ?>">
                                        <th scope="row">WhatsApp de contacto</th>
                                        <td>
                                            <input type="text" name="oec_ventas_whatsapp" value="<?php echo esc_attr($ventas_wa); ?>" class="regular-text" placeholder="Ej: 5491112345678 (con código de país, sin +)">
                                            <p class="description">Número internacional con código de país (10 a 15 dígitos). Ej: 5491112345678. Si no es válido, no se muestra el botón de WhatsApp.</p>
                                        </td>
                                    </tr>
                                    <?php $is_community_row = function_exists('oec_credits_system_enabled') && oec_credits_system_enabled(); ?>
                                    <tr id="oec-ventas-email-field" data-partner="<?php echo $is_community_row ? '0' : '1'; ?>" style="<?php echo ($equipo_oec === '1' && $is_community_row) ? 'display:none;' : ''; ?>">
                                        <th scope="row" id="oec-ventas-email-label"><?php echo ($equipo_oec === '1' && !$is_community_row) ? 'Email para consultas académicas' : 'Email de contacto'; ?></th>
                                        <td>
                                            <input type="email" name="oec_ventas_email" value="<?php echo esc_attr($ventas_email); ?>" class="regular-text" placeholder="ventas@tuorganizacion.com">
                                            <?php if (!$is_community_row): ?>
                                            <p class="description" id="oec-ventas-email-desc" style="<?php echo $equipo_oec === '1' ? '' : 'display:none;'; ?>">OEC te escribe acá solo si una persona pregunta algo que solo ustedes pueden responder (contenidos, requisitos). Respondés el email y nuestro equipo le pasa la respuesta.</p>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php
                                    $jt_src = class_exists('OEC_Ajax') ? OEC_Ajax::journey_token_source() : '';
                                    // v1.5.28: el token de Lead Journey y "Consultas por email con IA" son de las comunidades (token de
                                    // servicio de OEC). En un socio no hacen falta: con "Equipo de ventas de OEC" en SÍ, el sitio usa su
                                    // propio token (OEC API Token) y Lead Journey atiende todo (chat, formulario, WhatsApp).
                                    $is_community = function_exists('oec_credits_system_enabled') && oec_credits_system_enabled();
                                    $show_jt = $is_community || $jt_src !== '';
                                    ?>
                                    <?php if (!$is_community): ?>
                                    <tr id="oec-journey-chat-status" style="<?php echo $equipo_oec === '1' ? '' : 'display:none;'; ?>">
                                        <th scope="row">Chat con IA de OEC</th>
                                        <td>
                                            <?php if (get_option('oec_journey_chat', '0') === '1'): ?>
                                                <p style="margin:0;"><strong>Activo.</strong> Las consultas de las fichas (chat, formulario y WhatsApp) las atiende OEC.</p>
                                            <?php else: ?>
                                                <p style="margin:0;">Se activa solo, sin hacer nada: OEC prepara el catálogo de este sitio y, en el próximo registro diario, aparece el chat en las fichas.</p>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if (!$is_community): $attrib_on = get_option('oec_attrib', '0') === '1'; $attrib_fee = get_option('oec_attrib_fee', '20'); ?>
                                    <tr id="oec-attrib-row" style="<?php echo $equipo_oec === '1' ? '' : 'display:none;'; ?>">
                                        <th scope="row">Mantener mi atribución</th>
                                        <td>
                                            <label><input type="checkbox" name="oec_attrib" value="1" <?php checked($attrib_on); ?>> Sí, que las inscripciones vayan a mi checkout</label>
                                            <p class="description" style="margin-top:6px;">Con la atribución, quienes te consultan se inscriben en el checkout de tu subdominio (tu comisión) y les escribimos con tu firma. Cuesta <strong>USD <?php echo esc_html($attrib_fee); ?> por mes</strong>, a mes vencido, descontado de tu liquidación. Sin la atribución, OEC los atiende igual, pero con las fichas y el checkout de la comunidad de OEC que publica la formación.</p>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if (!$is_community): ?>
                                    <tr>
                                        <th scope="row"><label for="oec_meta_pixel">Meta Pixel ID</label></th>
                                        <td>
                                            <input type="text" id="oec_meta_pixel" name="oec_meta_pixel" value="<?php echo esc_attr(get_option(OEC_Meta_Pixel::OPTION, '')); ?>" class="regular-text" inputmode="numeric" autocomplete="off" placeholder="Solo números">
                                            <p class="description">Mide las visitas que llegan a este sitio desde los anuncios de Meta. Es el mismo Pixel que usa tu checkout: si no lo tienes, pídeselo a OEC. Si ya lo instalaste con otro plugin, deja este campo vacío. Después de guardar, vacía la caché del sitio.</p>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if ($show_jt): ?>
                                    <tr>
                                        <th scope="row">Token de Lead Journey</th>
                                        <td>
                                            <input type="password" name="oec_journey_token" value="" class="regular-text" autocomplete="off" placeholder="<?php echo $jt_src ? 'Configurado — vacío para no cambiarlo' : 'Pega el token'; ?>">
                                            <?php if ($jt_src === 'plugin'): ?><label style="margin-left:8px;"><input type="checkbox" name="oec_journey_token_clear" value="1"> Borrar</label><?php endif; ?>
                                            <p class="description">Con el token, quien deja sus datos en "Avísame cuando abra inscripciones" (formación cerrada) también queda anotado en journey.oe.center, que le escribe cuando vuelve a abrir. <?php
                                                if ($jt_src === 'constant') echo 'Ahora se usa la constante <code>OEC_JOURNEY_TOKEN</code> de wp-config.php.';
                                                elseif ($jt_src === 'theme') echo 'Ahora se usa el token del tema (Tema OEC → Chat IA).';
                                                elseif ($jt_src === 'plugin') echo 'Ahora se usa el token guardado acá.';
                                                else echo 'Sin token, el formulario sigue llegando solo a la CRM.';
                                            ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Consultas por email con IA</th>
                                        <td>
                                            <label><input type="checkbox" name="oec_journey_consulta" value="1" <?php checked(get_option('oec_journey_consulta', '0'), '1'); ?>> Que Lead Journey responda las consultas del formulario de la ficha</label>
                                            <p class="description">Con el token cargado, la consulta escrita la responde la IA por email en unos minutos (y si no escribió nada, le llega el brochure). La CRM la sigue recibiendo igual. Prendelo después de apagar los emails de "More Info Request" en la CRM: si no, la persona recibe los dos.</p>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </table>
                                <?php submit_button('Actualizar Configuración', 'primary', 'oec_save'); ?>
                            </form>
                            <script>
                            (function(){
                                var cb = document.getElementById('oec_equipo_ventas');
                                var track = document.getElementById('oec-toggle-track');
                                var thumb = document.getElementById('oec-toggle-thumb');
                                var label = document.getElementById('oec-toggle-label');
                                var emailRow = document.getElementById('oec-ventas-email-field');
                                var partner = emailRow && emailRow.getAttribute('data-partner') === '1';
                                var emailLabel = document.getElementById('oec-ventas-email-label');
                                var emailDesc = document.getElementById('oec-ventas-email-desc');
                                // En un socio, el email queda visible también con OEC atendiendo: es para las consultas académicas.
                                var rows  = [document.getElementById('oec-ventas-fields')].concat(partner ? [] : [emailRow]);
                                var chat = document.getElementById('oec-journey-chat-status');
                                var attribRow = document.getElementById('oec-attrib-row');
                                var setEmail = function(on){
                                    if (!partner) return;
                                    emailLabel.textContent = on ? 'Email para consultas académicas' : 'Email de contacto';
                                    if (emailDesc) emailDesc.style.display = on ? '' : 'none';
                                };
                                cb.addEventListener('change', function(){
                                    if (cb.checked) {
                                        track.style.background = '#2271b1';
                                        thumb.style.left = '23px';
                                        label.textContent = 'SÍ';
                                        rows.forEach(function(r){ r.style.display = 'none'; });
                                        if (chat) chat.style.display = '';
                                        if (attribRow) attribRow.style.display = '';
                                        setEmail(true);
                                    } else {
                                        track.style.background = '#ccc';
                                        thumb.style.left = '3px';
                                        label.textContent = 'NO';
                                        rows.forEach(function(r){ r.style.display = ''; });
                                        if (chat) chat.style.display = 'none';
                                        if (attribRow) attribRow.style.display = 'none';
                                        setEmail(false);
                                    }
                                });
                            })();
                            </script>
                        </div>
                    </div>

                    <hr style="margin: 40px 0;">

                    <div style="background: #fff; padding: 30px; border: 1px solid #ccd0d4; border-radius: 4px; margin-top: 20px;">
                        <div style="margin-bottom: 30px;">
                            <h3 style="display: flex; align-items: center; gap: 10px; margin-top: 0;">
                                <span class="dashicons dashicons-editor-code" style="font-size: 24px; width: 24px; height: 24px;"></span> 
                                Desarrollo con Twig 3.x
                            </h3>
                            <p style="font-size: 14px; color: #444; max-width: 800px;">
                                Twig es un motor de plantillas moderno y seguro para PHP que permite separar la lógica de los datos del diseño visual. 
                                Usa la sintaxis <code>{{ ... }}</code> para imprimir valores y <code>{% ... %}</code> para estructuras lógicas (bucles o condiciones).
                            </p>
                            <p>
                                <strong>Filtros personalizados incluidos:</strong> 
                                <code>|format_date</code> (fecha larga: "06 de Agosto de 2026"; con <code>|format_date(false)</code> sin el año),
                                <code>|format_date_short</code> (fecha corta: "06 de Ago.") y <code>|truncate(n)</code> (corta textos largos en (n) caracteres).
                            </p>
                            <a href="https://twig.symfony.com/doc/3.x/" target="_blank" class="button button-secondary">
                                <span class="dashicons dashicons-external" style="font-size: 16px;"></span> Saber más sobre Twig
                            </a>
                        </div>

                        <div style="display: flex; gap: 30px; align-items: flex-start;">
                        
                            <div style="flex: 1; min-width: 0;">
                                <h3 style="margin-top: 0;">Listados de Formaciones</h3>
                                <p class="description" style="margin-bottom: 10px;">Muestra unas pocas formaciones en cualquier página, en una sola línea (sin código adentro). El diseño de las tarjetas lo pone el plugin y se ve igual en cualquier tema.</p>
                                <p><code>[oec-list layout="grid" limit="6" subject-id="nutricion-deportiva" enrollment="opened"]</code></p>
                                <p><code>[oec-list layout="scroll" limit="10" order="enrollment_end" title="Últimos días para inscribirte" more-url="/formaciones" countdown="yes"]</code></p>
                                <p style="margin: 10px 0; font-weight: bold;">Atributos:</p>
                                <ul style="margin: 0 0 0 18px; list-style: disc; font-size: 13px;">
                                    <li><code>layout</code>: <code>grid</code> (todas visibles, por defecto) o <code>scroll</code> (tira horizontal con flechas).</li>
                                    <li><code>limit</code>: cuántas formaciones (máximo 24; por defecto 6 en grid y 10 en scroll).</li>
                                    <li><code>title</code>: título opcional arriba. <code>more-url</code>: link opcional "Ver todas".</li>
                                    <li><code>countdown="yes"</code>: cuenta regresiva del cierre de inscripción cuando faltan 15 días o menos.</li>
                                    <li>Filtros: <code>subject-id</code> (varias separadas por coma = todas a la vez), <code>type</code>, <code>enrollment</code> (<code>opened</code>/<code>closed</code>), <code>order</code> (<code>start_date</code>, <code>enrollment_end</code>, <code>published_date</code>), <code>from-date</code>/<code>to-date</code> (<code>AAAA-MM-DD</code>, <code>this-month</code>, <code>next-month</code>), <code>synchronicity</code>, <code>modality</code>, <code>search</code>.</li>
                                </ul>
                            </div>

                            <div style="flex: 1; min-width: 0;">
                                <h3 style="margin-top: 0;">Detalle de Formación</h3>
                                <p class="description" style="margin-bottom: 10px;">Los datos de tus formaciones en el detalle de cada formación son:</p>
                            
                                <pre style="background: #272822; color: #f8f8f2; padding: 15px; border-radius: 5px; height: 250px; overflow-y: auto; font-size: 11px; white-space: pre-wrap; word-wrap: break-word; margin-bottom: 15px;"><?php 
                                    echo $test_data_content ? esc_html(json_encode($test_data_content, JSON_PRETTY_PRINT)) : 'Sin datos disponibles.'; 
                                ?></pre>
                                <p class="description" style="margin-bottom: 10px;">Puedes mostrar el detalle de tus formaciones en cualquier página, con el shortcode: <code>[oec-content] ... [/oec-content]</code>. Ejemplo funcional: (Objeto <code>data</code>)</p>
                                <pre style="background: #272822; color: #f8f8f2; padding: 15px; border-radius: 5px; height: 250px; overflow-y: auto; font-size: 11px; white-space: pre-wrap; word-wrap: break-word; margin-bottom: 15px;">
                                    <?php 
                                    $example_code = '
    [oec-content]
        <h1>{{ data.name }}</h1>
        <p class="description">
            {{ data.short_description|raw }}
        </p>
        {% set enrollmentLink = extra.in_community ? data.register_url : data.register %}
        <a class="enroll-button" href="{{ enrollmentLink }}">INICIAR INSCRIPCIÓN</a>
    [/oec-content]';
                                    echo esc_html($example_code); 
                                    ?>
                                </pre>

                            </div>

                        </div>
                    </div>


                <?php endif; ?>
            </div>
            <?php
        }


        public function page_contact() { 
            $kam_name   = get_option('oec_kam_name', 'Tu Asistente OEC');
            $kam_email  = get_option('oec_kam_email', 'soporte@onlineeducation.center');
            $kam_phone  = get_option('oec_kam_phone');
            $kam_avatar = get_option('oec_kam_avatar');
        
            // Limpiamos el número para el enlace de WhatsApp (solo números)
            $wa_phone = preg_replace('/[^0-9]/', '', $kam_phone);
            ?>
            <div class="wrap">
                <h1>Contáctenos</h1>
                <div class="card" style="max-width: 600px; padding: 30px; margin-top: 20px;">
                    <h2>Estamos para ayudarte</h2>
                    <p>Si tienes alguna duda técnica o comercial, tu Key Account Manager asignado se pondrá en contacto contigo.</p>
                    <hr style="margin: 20px 0;">
                
                    <div style="display: flex; align-items: center; gap: 20px; margin-bottom: 25px;">
                        <div style="background: #f0f0f1; border-radius: 50%; width: 80px; height: 80px; display: flex; align-items: center; justify-content: center; overflow: hidden; border: 1px solid #ccd0d4; flex-shrink: 0;">
                            <?php if (!empty($kam_avatar)) : ?>
                                <img src="<?php echo esc_url($kam_avatar); ?>" alt="<?php echo esc_attr($kam_name); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                            <?php else : ?>
                                <span class="dashicons dashicons-businessman" style="font-size: 40px; width: 40px; height: 40px;"></span>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h3 style="margin:0; font-size: 18px;"><?php echo esc_html($kam_name); ?></h3>
                            <p style="margin: 5px 0; color: #666;">Key Account Manager</p>
                            <p style="margin: 0; font-size: 13px;"><strong>Email:</strong> <?php echo esc_html($kam_email); ?></p>
                            <?php if ($kam_phone) : ?>
                                <p style="margin: 0; font-size: 13px;"><strong>Teléfono:</strong> <?php echo esc_html($kam_phone); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div style="display: flex; gap: 10px;">
                        <a href="mailto:<?php echo esc_attr($kam_email); ?>" class="button button-primary" style="display: inline-flex; align-items: center; gap: 6px; height: 35px; padding: 0 15px;">
                            <span class="dashicons dashicons-email" style="font-size: 18px; width: 18px; height: 18px; line-height: 18px;"></span>
                            Contactar por Email
                        </a>

                        <?php if (!empty($wa_phone)) : ?>
                            <a href="https://wa.me/<?php echo esc_attr($wa_phone); ?>" target="_blank" class="button" style="display: inline-flex; align-items: center; gap: 6px; height: 35px; padding: 0 15px; background-color: #25D366; color: white; border-color: #128C7E;">
                                <span class="dashicons dashicons-whatsapp" style="font-size: 18px; width: 18px; height: 18px; line-height: 18px;"></span>
                                WhatsApp
                            </a>
                        <?php endif; ?>
                    </div>

                </div>
            </div>
            <?php
        }



        // Campus Virtual
        public function page_campus() { 
            $sub = get_option('oec_subdomain', 'g-se');
            $target_url = "https://{$sub}.onlineeducation.center/es/campus";
            $this->render_oec_iframe('Campus Virtual', $target_url, true); 
        }





        // Cuenta contable
        public function page_account() { 
            $target_url = "https://account.onlineeducation.center/es/billing";
            $this->render_oec_iframe('Cuenta Contable', $target_url, true); 
        }

        // Mesa de ayuda
        public function page_help() { 
            $target_url = "https://account.onlineeducation.center/es/help-desk";
            $this->render_oec_iframe('Mesa de Ayuda', $target_url, true); 
        }

        // Documentación
        public function page_docs() { 
            $target_url = "https://kb.onlineeducation.center/es/";
            $this->render_oec_iframe('Documentación', $target_url, false); 
        }






        // ─────────────────────────────────────────────────────────────────
        // CREAR PÁGINAS OEC AUTOMÁTICAMENTE
        // Se ejecuta una sola vez cuando el token se valida correctamente.
        // Las páginas se crean en estado "borrador" para que el usuario
        // las revise y publique cuando quiera.
        // ─────────────────────────────────────────────────────────────────
        public function oec_create_pages() {

            // Flag para no volver a crearlas si ya existen
            if (get_option('oec_pages_created')) {
                return false;
            }

            $pages = [
                [
                    'title'   => 'Formaciones',
                    'slug'    => 'formaciones',
                    'content' => $this->oec_get_page_formaciones(),
                    'status'  => 'draft',
                ],
                [
                    'title'   => 'Formación',
                    'slug'    => 'formacion',
                    'content' => $this->oec_get_page_formacion(),
                    'status'  => 'draft',
                ],
            ];

            // El bloque <!-- wp:html --> le indica a WordPress que es HTML puro
            // y no aplica wpautop ni ningún otro filtro de formato al contenido.
            kses_remove_filters();

            foreach ($pages as $page) {
                $existing = get_page_by_path($page['slug'], OBJECT, 'page');
                if ($existing) {
                    continue;
                }

                wp_insert_post([
                    'post_title'   => $page['title'],
                    'post_name'    => $page['slug'],
                    'post_content' => wp_slash('<!-- wp:html -->' . $page['content'] . '<!-- /wp:html -->'),
                    'post_status'  => $page['status'],
                    'post_type'    => 'page',
                    'post_author'  => get_current_user_id(),
                ], false, false);
            }

            kses_init_filters();

            update_option('oec_pages_created', true);
            flush_rewrite_rules();

            return true;
        }


        private function oec_get_page_formaciones() {
            $file = plugin_dir_path(__FILE__) . '../data/page-formaciones.txt';
            if (file_exists($file)) {
                return file_get_contents($file);
            }
            return '[oec-list][/oec-list]';
        }


        private function oec_get_page_formacion() {
            $file = plugin_dir_path(__FILE__) . '../data/page-formacion.txt';
            if (file_exists($file)) {
                return file_get_contents($file);
            }
            return '[oec-content][/oec-content]';
        }

    }
}
