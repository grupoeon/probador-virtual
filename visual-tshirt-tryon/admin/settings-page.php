<?php
if (! defined('ABSPATH')) exit;

add_action('admin_menu', function () {
    add_menu_page(
        __('Probador virtual', 'virtual-tshirt-tryon'),
        __('Probador virtual', 'virtual-tshirt-tryon'),
        'manage_options',
        'vtt-main',
        'vtt_render_main_page',
        'dashicons-camera',
        56
    );
    add_submenu_page(
        'vtt-main',
        __('Configuración', 'virtual-tshirt-tryon'),
        __('Configuración', 'virtual-tshirt-tryon'),
        'manage_options',
        'vtt-settings',
        'vtt_render_settings_page'
    );
    add_submenu_page(
        'vtt-main',
        __('Tipos de Probador', 'virtual-tshirt-tryon'),
        __('Tipos de Probador', 'virtual-tshirt-tryon'),
        'manage_options',
        'vtt-types',
        'vtt_render_types_page'
    );
    add_submenu_page(
        'vtt-main',
        __('Debug', 'virtual-tshirt-tryon'),
        __('Debug', 'virtual-tshirt-tryon'),
        'manage_options',
        'vtt-debug',
        'vtt_render_debug_page'
    );
});

// ─── AJAX: listar modelos disponibles en la API key ─────────────────────────

add_action('wp_ajax_vtt_list_models', function () {
    check_ajax_referer('vtt_admin_nonce', 'nonce');
    if (! current_user_can('manage_options')) {
        wp_send_json_error('Sin permisos.');
    }

    $api_key = get_option('vtt_gemini_api_key', '');
    if (empty($api_key)) {
        wp_send_json_error('API Key no configurada.');
    }

    $url      = 'https://generativelanguage.googleapis.com/v1beta/models?key=' . urlencode($api_key) . '&pageSize=100';
    $response = wp_remote_get($url, ['timeout' => 15]);

    if (is_wp_error($response)) {
        wp_send_json_error($response->get_error_message());
    }

    $status = wp_remote_retrieve_response_code($response);
    $json   = json_decode(wp_remote_retrieve_body($response), true);

    if ($status !== 200) {
        wp_send_json_error($json['error']['message'] ?? "HTTP $status");
    }

    // Filtrar solo modelos que soportan generateContent
    $models = [];
    foreach (($json['models'] ?? []) as $m) {
        $supported = $m['supportedGenerationMethods'] ?? [];
        $models[]  = [
            'name'    => $m['name']        ?? '',
            'display' => $m['displayName'] ?? '',
            'methods' => $supported,
            'image'   => in_array('generateContent', $supported, true),
        ];
    }

    wp_send_json_success($models);
});

// ─── AJAX: guardar configuración ────────────────────────────────────────────

add_action('wp_ajax_vtt_save_settings', function () {
    check_ajax_referer('vtt_admin_nonce', 'nonce');
    if (! current_user_can('manage_options')) {
        wp_send_json_error('Sin permisos.');
    }

    update_option('vtt_gemini_api_key',   sanitize_text_field(wp_unslash($_POST['vtt_gemini_api_key']   ?? '')));
    update_option('vtt_category_slug',    sanitize_text_field(wp_unslash($_POST['vtt_category_slug']    ?? 'probador-virtual')));
    update_option('vtt_rate_limit',       absint($_POST['vtt_rate_limit'] ?? 5));
    update_option('vtt_fal_api_key', sanitize_text_field(wp_unslash($_POST['vtt_fal_api_key'] ?? '')));

    // Apariencia
    $primary = sanitize_hex_color(wp_unslash($_POST['vtt_color_primary'] ?? '#060D2F'));
    $accent  = sanitize_hex_color(wp_unslash($_POST['vtt_color_accent']  ?? '#0058E6'));
    update_option('vtt_color_primary',    $primary ?: '#060D2F');
    update_option('vtt_color_accent',     $accent  ?: '#0058E6');
    update_option('vtt_loader_image_url', esc_url_raw(wp_unslash($_POST['vtt_loader_image_url'] ?? '')));

    wp_send_json_success();
});

// ─── Página principal ────────────────────────────────────────────────────────

function vtt_render_main_page()
{
    echo '<div class="wrap">';
    echo '<h1 style="font-size:2rem;font-weight:700;margin-bottom:1rem;">' . esc_html__('Probador virtual de Remeras IA', 'virtual-tshirt-tryon') . '</h1>';
    echo '<div style="background:#f8fafc;padding:2rem;border-radius:1rem;max-width:700px;box-shadow:0 2px 8px #0001;">';
    echo '<h2 style="font-size:1.3rem;font-weight:600;">' . esc_html__('¿Cómo funciona?', 'virtual-tshirt-tryon') . '</h2>';
    echo '<ol style="margin:1em 0 1em 1.5em;">';
    echo '<li>' . esc_html__('Asigná la categoría "Probador virtual" a los productos que quieras habilitar.', 'virtual-tshirt-tryon') . '</li>';
    echo '<li>' . esc_html__('El usuario verá el botón "Probarme esta remera" en esos productos.', 'virtual-tshirt-tryon') . '</li>';
    echo '<li>' . esc_html__('El modal guía al usuario para subir/capturar su foto y genera la vista previa con IA.', 'virtual-tshirt-tryon') . '</li>';
    echo '<li>' . esc_html__('Configurá la API Key y límites en la pestaña de configuración.', 'virtual-tshirt-tryon') . '</li>';
    echo '</ol>';
    echo '<div style="margin-top:2em;display:flex;gap:1em;">';
    echo '<a href="' . esc_url(admin_url('admin.php?page=vtt-settings')) . '" class="button button-primary" style="background:#060D2F;border-color:#060D2F;">' . esc_html__('Ir a Configuración', 'virtual-tshirt-tryon') . '</a>';
    echo '<a href="' . esc_url(admin_url('admin.php?page=vtt-debug')) . '" class="button">' . esc_html__('Ver Debug', 'virtual-tshirt-tryon') . '</a>';
    echo '</div>';
    echo '</div>';
    echo '</div>';
}

// ─── Página de ajustes ───────────────────────────────────────────────────────

function vtt_render_settings_page()
{
    $debug_enabled = (bool) get_option('vtt_debug_mode', 0);
    $admin_nonce   = wp_create_nonce('vtt_admin_nonce');
?>
    <div class="wrap" style="max-width:700px;">
        <h1 style="font-size:2rem;font-weight:700;margin-bottom:1rem;"><?php esc_html_e('Configuración del Probador virtual', 'virtual-tshirt-tryon'); ?></h1>

        <!-- Notificación de resultado -->
        <div id="vtt-settings-notice" style="display:none;padding:.75em 1.25em;border-radius:.5em;margin-bottom:1em;font-weight:600;"></div>

        <form id="vtt-settings-form" style="background:#f8fafc;padding:2rem;border-radius:1rem;box-shadow:0 2px 8px #0001;">
            <div style="display:grid;gap:1.5em;">

                <!-- Gemini -->
                <div>
                    <label style="font-weight:700;display:block;margin-bottom:.5em;font-size:1.05em;">🤖 <?php esc_html_e('Gemini AI (Imágenes)', 'virtual-tshirt-tryon'); ?></label>
                    <label style="font-weight:600;display:block;margin-bottom:.3em;font-size:.9em;"><?php esc_html_e('API Key', 'virtual-tshirt-tryon'); ?></label>
                    <input type="password" name="vtt_gemini_api_key" value="<?php echo esc_attr(get_option('vtt_gemini_api_key')); ?>" style="width:100%;max-width:400px;padding:.5em 1em;border-radius:.5em;border:1px solid #ddd;" autocomplete="new-password" />
                    <p style="margin:.4em 0 0;color:#6b7280;font-size:.8em;"><?php esc_html_e('Usada para generar la imagen del probador virtual.', 'virtual-tshirt-tryon'); ?></p>
                </div>

                <!-- fal.ai (Video) -->
                <div style="border-top:1px solid #e5e7eb;padding-top:1.5em;">
                    <label style="font-weight:700;display:block;margin-bottom:.5em;font-size:1.05em;">🎬 <?php esc_html_e('fal.ai — Kling Video', 'virtual-tshirt-tryon'); ?></label>
                    <p style="margin:0 0 1em;color:#6b7280;font-size:.875em;">
                        <?php esc_html_e('Usado para generar los videos. Obtené tu API Key en', 'virtual-tshirt-tryon'); ?>
                        <a href="https://fal.ai/dashboard/keys" target="_blank" rel="noopener noreferrer">fal.ai/dashboard/keys</a>.
                    </p>
                    <div style="max-width:420px;">
                        <label style="font-weight:600;display:block;margin-bottom:.3em;font-size:.9em;"><?php esc_html_e('API Key', 'virtual-tshirt-tryon'); ?></label>
                        <input type="password" name="vtt_fal_api_key" value="<?php echo esc_attr(get_option('vtt_fal_api_key', '')); ?>" style="width:100%;padding:.5em 1em;border-radius:.5em;border:1px solid #ddd;" autocomplete="new-password" placeholder="key-xxxxxxxxxxxxxxxx" />
                    </div>
                    <?php if (! empty(get_option('vtt_fal_api_key'))) : ?>
                        <p style="margin:.75em 0 0;color:#16a34a;font-size:.85em;">✓ <?php esc_html_e('API Key configurada', 'virtual-tshirt-tryon'); ?></p>
                    <?php else : ?>
                        <p style="margin:.75em 0 0;color:#6b7280;font-size:.85em;"><?php esc_html_e('Sin configurar — el botón de video no aparecerá aunque esté habilitado en el tipo.', 'virtual-tshirt-tryon'); ?></p>
                    <?php endif; ?>
                </div>

                <div style="border-top:1px solid #e5e7eb;padding-top:1.5em;">
                    <label style="font-weight:700;display:block;margin-bottom:.5em;font-size:1.05em;">⚙️ <?php esc_html_e('General', 'virtual-tshirt-tryon'); ?></label>
                    <label style="font-weight:600;display:block;margin-bottom:.3em;font-size:.9em;"><?php esc_html_e('Slug de categoría', 'virtual-tshirt-tryon'); ?></label>
                    <input type="text" name="vtt_category_slug" value="<?php echo esc_attr(get_option('vtt_category_slug', 'probador-virtual')); ?>" style="width:100%;max-width:200px;padding:.5em 1em;border-radius:.5em;border:1px solid #ddd;" />
                </div>

                <div style="margin-top:.75em;">
                    <label style="font-weight:600;display:block;margin-bottom:.3em;font-size:.9em;"><?php esc_html_e('Límite de usos por hora/IP', 'virtual-tshirt-tryon'); ?></label>
                    <input type="number" name="vtt_rate_limit" value="<?php echo esc_attr(get_option('vtt_rate_limit', 5)); ?>" min="1" max="100" style="width:100px;padding:.5em 1em;border-radius:.5em;border:1px solid #ddd;" />
                </div>
                </div><!-- /General -->

                <!-- Apariencia -->
                <div style="border-top:1px solid #e5e7eb;padding-top:1.5em;">
                    <label style="font-weight:700;display:block;margin-bottom:.75em;font-size:1.05em;">
                        🎨 <?php esc_html_e('Apariencia del popup', 'virtual-tshirt-tryon'); ?>
                    </label>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.25em;max-width:420px;">
                        <div>
                            <label style="font-weight:600;display:block;margin-bottom:.3em;font-size:.9em;"><?php esc_html_e('Color de fondo', 'virtual-tshirt-tryon'); ?></label>
                            <div style="display:flex;align-items:center;gap:.5em;">
                                <input type="color" name="vtt_color_primary" id="vtt_color_primary"
                                    value="<?php echo esc_attr(get_option('vtt_color_primary', '#060D2F')); ?>"
                                    style="width:44px;height:36px;border:1px solid #ddd;border-radius:6px;cursor:pointer;padding:2px;" />
                                <input type="text" id="vtt_color_primary_hex"
                                    value="<?php echo esc_attr(get_option('vtt_color_primary', '#060D2F')); ?>"
                                    style="width:90px;padding:.35em .6em;border-radius:.4em;border:1px solid #ddd;font-family:monospace;font-size:.85em;" />
                            </div>
                        </div>
                        <div>
                            <label style="font-weight:600;display:block;margin-bottom:.3em;font-size:.9em;"><?php esc_html_e('Color de acento', 'virtual-tshirt-tryon'); ?></label>
                            <div style="display:flex;align-items:center;gap:.5em;">
                                <input type="color" name="vtt_color_accent" id="vtt_color_accent"
                                    value="<?php echo esc_attr(get_option('vtt_color_accent', '#0058E6')); ?>"
                                    style="width:44px;height:36px;border:1px solid #ddd;border-radius:6px;cursor:pointer;padding:2px;" />
                                <input type="text" id="vtt_color_accent_hex"
                                    value="<?php echo esc_attr(get_option('vtt_color_accent', '#0058E6')); ?>"
                                    style="width:90px;padding:.35em .6em;border-radius:.4em;border:1px solid #ddd;font-family:monospace;font-size:.85em;" />
                            </div>
                        </div>
                    </div>
                    <p style="margin:.75em 0 0;color:#6b7280;font-size:.8em;"><?php esc_html_e('Fondo: color principal del modal. Acento: botones, bordes y puntos de progreso.', 'virtual-tshirt-tryon'); ?></p>
                </div>

                <!-- Loader personalizado -->
                <div style="border-top:1px solid #e5e7eb;padding-top:1.5em;">
                    <label style="font-weight:700;display:block;margin-bottom:.5em;font-size:1.05em;">
                        ⏳ <?php esc_html_e('Loader personalizado', 'virtual-tshirt-tryon'); ?>
                    </label>
                    <p style="margin:0 0 .75em;color:#6b7280;font-size:.875em;"><?php esc_html_e('Imagen que se muestra mientras la IA procesa. Si no se configura, se usa el spinner animado.', 'virtual-tshirt-tryon'); ?></p>
                    <input type="hidden" name="vtt_loader_image_url" id="vtt_loader_image_url"
                        value="<?php echo esc_url(get_option('vtt_loader_image_url', '')); ?>" />
                    <div id="vtt-loader-img-preview" style="margin-bottom:.75em;">
                        <?php $loader_url = get_option('vtt_loader_image_url', '');
                        if (!empty($loader_url)) : ?>
                            <img src="<?php echo esc_url($loader_url); ?>" style="max-width:80px;max-height:80px;border-radius:8px;border:1px solid #e5e7eb;object-fit:contain;background:#f8fafc;" />
                        <?php endif; ?>
                    </div>
                    <div style="display:flex;gap:.5em;">
                        <button type="button" id="vtt-select-loader-btn" class="button">
                            📁 <?php esc_html_e('Seleccionar imagen', 'virtual-tshirt-tryon'); ?>
                        </button>
                        <button type="button" id="vtt-remove-loader-btn" class="button" style="<?php echo empty($loader_url) ? 'display:none;' : ''; ?>color:#dc2626;border-color:#dc2626;">
                            <?php esc_html_e('Eliminar', 'virtual-tshirt-tryon'); ?>
                        </button>
                    </div>
                </div>

                <!-- Toggle de Debug (AJAX independiente) -->
                <div style="border-top:1px solid #e5e7eb;padding-top:1.5em;">
                    <label style="font-weight:700;display:block;margin-bottom:.5em;font-size:1.05em;">
                        🐞 <?php esc_html_e('Modo Debug', 'virtual-tshirt-tryon'); ?>
                    </label>
                    <label style="display:flex;align-items:center;gap:.75em;cursor:pointer;">
                        <div style="position:relative;display:inline-block;">
                            <div id="vtt-toggle-track"
                                data-enabled="<?php echo $debug_enabled ? '1' : '0'; ?>"
                                style="width:44px;height:24px;border-radius:12px;background:<?php echo $debug_enabled ? '#060D2F' : '#d1d5db'; ?>;transition:background .2s;cursor:pointer;position:relative;">
                                <div id="vtt-toggle-thumb" style="position:absolute;top:3px;left:<?php echo $debug_enabled ? '23px' : '3px'; ?>;width:18px;height:18px;border-radius:50%;background:#fff;transition:left .2s;box-shadow:0 1px 3px #0003;"></div>
                            </div>
                        </div>
                        <span id="vtt-debug-label" style="color:#374151;">
                            <?php echo $debug_enabled
                                ? esc_html__('Activado — los eventos se registran en la consola de debug', 'virtual-tshirt-tryon')
                                : esc_html__('Desactivado — no se registra nada', 'virtual-tshirt-tryon'); ?>
                        </span>
                        <span id="vtt-debug-saving" style="display:none;color:#6b7280;font-size:.85em;"><?php esc_html_e('Guardando…', 'virtual-tshirt-tryon'); ?></span>
                    </label>
                    <p style="margin:.5em 0 0 0;color:#6b7280;font-size:.875em;">
                        <?php esc_html_e('Cuando está activo, cada request al backend queda registrado. Desactivalo en producción.', 'virtual-tshirt-tryon'); ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=vtt-debug')); ?>"><?php esc_html_e('Ver consola →', 'virtual-tshirt-tryon'); ?></a>
                    </p>
                </div>

            </div>
            <div style="margin-top:2em;">
                <button type="submit" id="vtt-save-btn" class="button button-primary" style="background:#060D2F;border-color:#060D2F;padding:.5em 1.5em;font-size:1em;">
                    <?php esc_html_e('Guardar cambios', 'virtual-tshirt-tryon'); ?>
                </button>
            </div>
        </form>
    </div>

    <script>
        (function() {
            var nonce = '<?php echo esc_js($admin_nonce); ?>';
            var labelOn = '<?php echo esc_js(__('Activado — los eventos se registran en la consola de debug', 'virtual-tshirt-tryon')); ?>';
            var labelOff = '<?php echo esc_js(__('Desactivado — no se registra nada', 'virtual-tshirt-tryon')); ?>';

            // ── Toggle de debug ──────────────────────────────────────────────────
            var track = document.getElementById('vtt-toggle-track');
            var thumb = document.getElementById('vtt-toggle-thumb');
            var label = document.getElementById('vtt-debug-label');
            var saving = document.getElementById('vtt-debug-saving');

            if (track) {
                track.addEventListener('click', function() {
                    var enabled = track.getAttribute('data-enabled') === '1' ? 0 : 1;

                    track.setAttribute('data-enabled', enabled);
                    track.style.background = enabled ? '#060D2F' : '#d1d5db';
                    thumb.style.left = enabled ? '23px' : '3px';
                    label.textContent = enabled ? labelOn : labelOff;
                    saving.style.display = 'inline';
                    track.style.pointerEvents = 'none';

                    fetch(ajaxurl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded'
                            },
                            body: 'action=vtt_toggle_debug&nonce=' + encodeURIComponent(nonce) + '&enabled=' + enabled
                        })
                        .then(function(r) {
                            return r.json();
                        })
                        .then(function(data) {
                            saving.style.display = 'none';
                            track.style.pointerEvents = '';
                            if (!data.success) {
                                // Revertir
                                var rev = enabled ? 0 : 1;
                                track.setAttribute('data-enabled', rev);
                                track.style.background = rev ? '#060D2F' : '#d1d5db';
                                thumb.style.left = rev ? '23px' : '3px';
                                label.textContent = rev ? labelOn : labelOff;
                            }
                        })
                        .catch(function() {
                            saving.style.display = 'none';
                            track.style.pointerEvents = '';
                        });
                });
            }

            // ── Guardar configuración via AJAX ───────────────────────────────────
            var form = document.getElementById('vtt-settings-form');
            var saveBtn = document.getElementById('vtt-save-btn');
            var notice = document.getElementById('vtt-settings-notice');

            function showNotice(msg, ok) {
                notice.textContent = msg;
                notice.style.display = 'block';
                notice.style.background = ok ? '#f0fdf4' : '#fef2f2';
                notice.style.color = ok ? '#166534' : '#991b1b';
                notice.style.border = '1px solid ' + (ok ? '#bbf7d0' : '#fecaca');
                setTimeout(function() {
                    notice.style.display = 'none';
                }, 4000);
            }

            // ── Color pickers: sincronizar input[type=color] con el text input ──────
            function syncColorInputs(colorId, hexId) {
                var colorInput = document.getElementById(colorId);
                var hexInput = document.getElementById(hexId);
                if (!colorInput || !hexInput) return;
                colorInput.addEventListener('input', function() {
                    hexInput.value = this.value;
                });
                hexInput.addEventListener('input', function() {
                    if (/^#[0-9a-fA-F]{6}$/.test(this.value)) colorInput.value = this.value;
                });
            }
            syncColorInputs('vtt_color_primary', 'vtt_color_primary_hex');
            syncColorInputs('vtt_color_accent', 'vtt_color_accent_hex');

            // Mantener el hidden color input sincronizado con el hex text
            // (el form usa name="vtt_color_primary" en el color input directamente)
            var hexPrimary = document.getElementById('vtt_color_primary_hex');
            var hexAccent = document.getElementById('vtt_color_accent_hex');
            if (hexPrimary) hexPrimary.addEventListener('input', function() {
                var ci = document.getElementById('vtt_color_primary');
                if (ci && /^#[0-9a-fA-F]{6}$/.test(this.value)) ci.value = this.value;
            });
            if (hexAccent) hexAccent.addEventListener('input', function() {
                var ci = document.getElementById('vtt_color_accent');
                if (ci && /^#[0-9a-fA-F]{6}$/.test(this.value)) ci.value = this.value;
            });

            // ── Media picker para loader ─────────────────────────────────────────
            var selectLoaderBtn = document.getElementById('vtt-select-loader-btn');
            var removeLoaderBtn = document.getElementById('vtt-remove-loader-btn');
            var loaderInput = document.getElementById('vtt_loader_image_url');
            var loaderPreview = document.getElementById('vtt-loader-img-preview');
            var loaderFrame;

            if (selectLoaderBtn) {
                selectLoaderBtn.addEventListener('click', function() {
                    if (loaderFrame) {
                        loaderFrame.open();
                        return;
                    }
                    loaderFrame = wp.media({
                        title: '<?php echo esc_js(__('Seleccionar imagen de loader', 'virtual-tshirt-tryon')); ?>',
                        button: {
                            text: '<?php echo esc_js(__('Usar esta imagen', 'virtual-tshirt-tryon')); ?>'
                        },
                        multiple: false,
                        library: {
                            type: 'image'
                        }
                    });
                    loaderFrame.on('select', function() {
                        var att = loaderFrame.state().get('selection').first().toJSON();
                        loaderInput.value = att.url;
                        loaderPreview.innerHTML = '<img src="' + att.url + '" style="max-width:80px;max-height:80px;border-radius:8px;border:1px solid #e5e7eb;object-fit:contain;background:#f8fafc;" />';
                        if (removeLoaderBtn) removeLoaderBtn.style.display = '';
                    });
                    loaderFrame.open();
                });
            }
            if (removeLoaderBtn) {
                removeLoaderBtn.addEventListener('click', function() {
                    loaderInput.value = '';
                    loaderPreview.innerHTML = '';
                    removeLoaderBtn.style.display = 'none';
                });
            }

            if (form) {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();

                    saveBtn.disabled = true;
                    saveBtn.textContent = '<?php echo esc_js(__('Guardando…', 'virtual-tshirt-tryon')); ?>';

                    var data = new FormData(form);
                    var body = 'action=vtt_save_settings&nonce=' + encodeURIComponent(nonce);
                    data.forEach(function(val, key) {
                        body += '&' + encodeURIComponent(key) + '=' + encodeURIComponent(val);
                    });

                    fetch(ajaxurl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded'
                            },
                            body: body
                        })
                        .then(function(r) {
                            return r.json();
                        })
                        .then(function(data) {
                            saveBtn.disabled = false;
                            saveBtn.textContent = '<?php echo esc_js(__('Guardar cambios', 'virtual-tshirt-tryon')); ?>';
                            if (data.success) {
                                showNotice('<?php echo esc_js(__('✓ Configuración guardada correctamente.', 'virtual-tshirt-tryon')); ?>', true);
                            } else {
                                showNotice('<?php echo esc_js(__('✗ Error al guardar. Intentá de nuevo.', 'virtual-tshirt-tryon')); ?>', false);
                            }
                        })
                        .catch(function() {
                            saveBtn.disabled = false;
                            saveBtn.textContent = '<?php echo esc_js(__('Guardar cambios', 'virtual-tshirt-tryon')); ?>';
                            showNotice('<?php echo esc_js(__('✗ Error de red. Intentá de nuevo.', 'virtual-tshirt-tryon')); ?>', false);
                        });
                });
            }
        })();
    </script>
<?php
}

// ─── AJAX: guardar tipo de probador ─────────────────────────────────────────

add_action('wp_ajax_vtt_save_tryon_type', function () {
    check_ajax_referer('vtt_admin_nonce', 'nonce');
    if (! current_user_can('manage_options')) wp_send_json_error('Sin permisos.');

    $types = get_option('vtt_tryon_types', []);
    if (! is_array($types)) $types = [];

    $id         = sanitize_text_field(wp_unslash($_POST['type_id'] ?? ''));
    $name       = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    $raw_instrs = sanitize_textarea_field(wp_unslash($_POST['instructions'] ?? ''));
    $prompt     = sanitize_textarea_field(wp_unslash($_POST['prompt'] ?? ''));
    $video      = ! empty($_POST['video_enabled']);

    if (empty($name)) {
        wp_send_json_error('El nombre es obligatorio.');
    }

    // Generar slug de subcategoría: probador-{sanitize_title(name)}
    $category_slug = 'probador-' . sanitize_title($name);

    // Obtener ID de la categoría padre "probador-virtual"
    $parent_term = get_term_by('slug', get_option('vtt_category_slug', 'probador-virtual'), 'product_cat');
    $parent_id   = $parent_term ? $parent_term->term_id : 0;

    // Crear la subcategoría si no existe
    if (! term_exists($category_slug, 'product_cat')) {
        wp_insert_term(
            $name,
            'product_cat',
            [
                'slug'   => $category_slug,
                'parent' => $parent_id,
            ]
        );
    } else {
        // Si existe, asegurar que tenga el padre correcto
        $existing = get_term_by('slug', $category_slug, 'product_cat');
        if ($existing && $parent_id && (int) $existing->parent !== $parent_id) {
            wp_update_term($existing->term_id, 'product_cat', ['parent' => $parent_id]);
        }
    }

    // Parsear instrucciones: una por línea, ignorar vacías
    $instructions = array_values(array_filter(
        array_map('trim', explode("\n", $raw_instrs))
    ));

    if (empty($id)) {
        $id      = uniqid('vtt_type_', true);
        $types[] = [
            'id'            => $id,
            'name'          => $name,
            'category_slug' => $category_slug,
            'instructions'  => $instructions,
            'prompt'        => $prompt,
            'video_enabled' => $video,
        ];
    } else {
        $found = false;
        foreach ($types as &$type) {
            if ($type['id'] === $id) {
                $type['name']          = $name;
                $type['category_slug'] = $category_slug;
                $type['instructions']  = $instructions;
                $type['prompt']        = $prompt;
                $type['video_enabled'] = $video;
                $found = true;
                break;
            }
        }
        unset($type);
        if (! $found) wp_send_json_error('Tipo no encontrado.');
    }

    // Normalizar clave category_slug (legacy)
    foreach ($types as &$t) {
        if (isset($t['slug'])) {
            $t['category_slug'] = $t['slug'];
            unset($t['slug']);
        }
    }
    unset($t);

    update_option('vtt_tryon_types', $types);
    wp_send_json_success($types);
});

// ─── AJAX: eliminar tipo de probador ─────────────────────────────────────────

add_action('wp_ajax_vtt_delete_tryon_type', function () {
    check_ajax_referer('vtt_admin_nonce', 'nonce');
    if (! current_user_can('manage_options')) wp_send_json_error('Sin permisos.');

    $id    = sanitize_text_field(wp_unslash($_POST['type_id'] ?? ''));
    $types = get_option('vtt_tryon_types', []);
    if (! is_array($types)) $types = [];

    $types = array_values(array_filter($types, fn($t) => $t['id'] !== $id));
    update_option('vtt_tryon_types', $types);
    wp_send_json_success($types);
});

// ─── Página de tipos de probador ─────────────────────────────────────────────

function vtt_render_types_page()
{
    $types       = get_option('vtt_tryon_types', []);
    if (! is_array($types)) $types = [];
    $admin_nonce = wp_create_nonce('vtt_admin_nonce');
?>
<style>
#vtt-types-page *{box-sizing:border-box;}
#vtt-types-page{max-width:900px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;}
/* Header */
.vtt-page-header{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:2rem;padding-bottom:1.5rem;border-bottom:1px solid #e5e7eb;}
.vtt-page-header h1{font-size:1.6rem;font-weight:700;color:#0f172a;margin:0 0 .25rem;}
.vtt-page-header p{color:#64748b;font-size:.875rem;margin:0;}
/* Add button */
.vtt-btn-add{display:inline-flex;align-items:center;gap:.5rem;background:#0f172a;color:#fff!important;border:none;border-radius:.625rem;padding:.6rem 1.25rem;font-size:.875rem;font-weight:600;cursor:pointer;text-decoration:none;transition:background .15s,transform .1s;line-height:1.4;}
.vtt-btn-add:hover{background:#1e293b;transform:translateY(-1px);}
.vtt-btn-add svg{flex-shrink:0;}
/* Notice */
#vtt-type-notice{display:none;padding:.75rem 1rem;border-radius:.625rem;margin-bottom:1.25rem;font-size:.875rem;font-weight:500;}
/* Form card */
#vtt-type-form-wrap{display:none;background:#fff;border:1px solid #e2e8f0;border-radius:1rem;padding:1.75rem;margin-bottom:1.75rem;box-shadow:0 1px 3px rgba(0,0,0,.06),0 1px 2px rgba(0,0,0,.04);}
.vtt-form-header{display:flex;align-items:center;gap:.75rem;margin-bottom:1.5rem;padding-bottom:1rem;border-bottom:1px solid #f1f5f9;}
.vtt-form-icon{width:2.25rem;height:2.25rem;background:#f1f5f9;border-radius:.5rem;display:flex;align-items:center;justify-content:center;font-size:1rem;}
#vtt-form-title{font-size:1rem;font-weight:700;color:#0f172a;margin:0;}
.vtt-field{margin-bottom:1.25rem;}
.vtt-label{display:block;font-size:.8125rem;font-weight:600;color:#374151;margin-bottom:.375rem;letter-spacing:.01em;}
.vtt-label .vtt-req{color:#ef4444;margin-left:.1em;}
.vtt-input,.vtt-textarea{width:100%;padding:.5rem .875rem;border:1px solid #d1d5db;border-radius:.5rem;font-size:.875rem;color:#111827;background:#fff;transition:border-color .15s,box-shadow .15s;outline:none;}
.vtt-input:focus,.vtt-textarea:focus{border-color:#6366f1;box-shadow:0 0 0 3px rgba(99,102,241,.12);}
.vtt-input{max-width:400px;}
.vtt-textarea{resize:vertical;font-family:inherit;}
.vtt-textarea.mono{font-family:ui-monospace,monospace;font-size:.8rem;}
.vtt-hint{font-size:.75rem;color:#94a3b8;margin-top:.3rem;}
.vtt-info-banner{display:flex;align-items:flex-start;gap:.625rem;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:.5rem;padding:.625rem .875rem;font-size:.8125rem;color:#15803d;margin-bottom:1.25rem;}
.vtt-info-banner svg{flex-shrink:0;margin-top:.05rem;}
.vtt-toggle-wrap{display:flex;align-items:center;gap:.75rem;padding:.75rem 1rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:.5rem;cursor:pointer;}
.vtt-toggle-wrap input[type=checkbox]{width:1rem;height:1rem;cursor:pointer;}
.vtt-toggle-label{font-size:.875rem;font-weight:500;color:#374151;}
.vtt-toggle-badge{font-size:.7rem;background:#dbeafe;color:#1d4ed8;padding:.15em .55em;border-radius:99px;font-weight:600;margin-left:.25rem;}
/* Form actions */
.vtt-form-actions{display:flex;gap:.625rem;margin-top:1.5rem;padding-top:1.25rem;border-top:1px solid #f1f5f9;}
.vtt-btn-save{background:#0f172a;color:#fff;border:none;border-radius:.5rem;padding:.55rem 1.25rem;font-size:.875rem;font-weight:600;cursor:pointer;transition:background .15s;}
.vtt-btn-save:hover{background:#1e293b;}
.vtt-btn-cancel{background:#fff;color:#374151;border:1px solid #d1d5db;border-radius:.5rem;padding:.55rem 1rem;font-size:.875rem;font-weight:500;cursor:pointer;transition:border-color .15s,color .15s;}
.vtt-btn-cancel:hover{border-color:#9ca3af;color:#111827;}
/* Types list */
.vtt-types-card{background:#fff;border:1px solid #e2e8f0;border-radius:1rem;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.05);}
.vtt-types-table{width:100%;border-collapse:collapse;}
.vtt-types-table thead th{background:#f8fafc;padding:.75rem 1rem;text-align:left;font-size:.75rem;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:.06em;border-bottom:1px solid #e2e8f0;}
.vtt-types-table thead th.center{text-align:center;}
.vtt-types-table tbody tr{border-bottom:1px solid #f1f5f9;transition:background .1s;}
.vtt-types-table tbody tr:last-child{border-bottom:none;}
.vtt-types-table tbody tr:hover{background:#fafafa;}
.vtt-types-table td{padding:.875rem 1rem;vertical-align:middle;font-size:.875rem;color:#374151;}
.vtt-type-name{font-weight:600;color:#0f172a;}
.vtt-cat-badge{display:inline-flex;align-items:center;gap:.3rem;background:#f1f5f9;color:#475569;font-size:.75rem;font-weight:500;padding:.2em .65em;border-radius:.375rem;font-family:ui-monospace,monospace;}
.vtt-cat-badge::before{content:"#";opacity:.5;}
.vtt-video-yes{color:#16a34a;font-weight:600;}
.vtt-video-no{color:#cbd5e1;}
.vtt-instr-badge{display:inline-block;background:#ede9fe;color:#6d28d9;font-size:.72rem;font-weight:600;padding:.2em .6em;border-radius:.375rem;}
.vtt-instr-default{color:#94a3b8;font-size:.8rem;}
.vtt-td-center{text-align:center;}
.vtt-td-actions{display:flex;gap:.5rem;align-items:center;}
.vtt-btn-edit{background:#fff;color:#374151;border:1px solid #d1d5db;border-radius:.4rem;padding:.3rem .75rem;font-size:.8rem;font-weight:500;cursor:pointer;transition:all .15s;}
.vtt-btn-edit:hover{background:#f1f5f9;border-color:#9ca3af;}
.vtt-btn-delete{background:#fff;color:#dc2626;border:1px solid #fca5a5;border-radius:.4rem;padding:.3rem .75rem;font-size:.8rem;font-weight:500;cursor:pointer;transition:all .15s;}
.vtt-btn-delete:hover{background:#fef2f2;border-color:#f87171;}
/* Empty state */
.vtt-empty-state{padding:3rem 2rem;text-align:center;}
.vtt-empty-icon{font-size:2.5rem;margin-bottom:.75rem;}
.vtt-empty-state h3{font-size:1rem;font-weight:600;color:#374151;margin:0 0 .375rem;}
.vtt-empty-state p{font-size:.875rem;color:#94a3b8;margin:0;}
</style>

<div id="vtt-types-page" class="wrap">

    <!-- Header -->
    <div class="vtt-page-header">
        <div>
            <h1><?php esc_html_e('Tipos de Probador Virtual', 'virtual-tshirt-tryon'); ?></h1>
            <p><?php esc_html_e('Cada tipo define instrucciones y un prompt de IA específico para una subcategoría de producto.', 'virtual-tshirt-tryon'); ?></p>
        </div>
        <button type="button" id="vtt-add-type-btn" class="vtt-btn-add">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 1v12M1 7h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            <?php esc_html_e('Nuevo tipo', 'virtual-tshirt-tryon'); ?>
        </button>
    </div>

    <!-- Notice -->
    <div id="vtt-type-notice"></div>

    <!-- Formulario -->
    <div id="vtt-type-form-wrap">
        <div class="vtt-form-header">
            <div class="vtt-form-icon">🧩</div>
            <h2 id="vtt-form-title"><?php esc_html_e('Nuevo tipo', 'virtual-tshirt-tryon'); ?></h2>
        </div>
        <input type="hidden" id="vtt-edit-id" value="" />

        <div class="vtt-info-banner">
            <svg width="15" height="15" viewBox="0 0 15 15" fill="none"><circle cx="7.5" cy="7.5" r="6.5" stroke="#16a34a" stroke-width="1.25"/><path d="M7.5 4.5v3.5M7.5 10h.01" stroke="#16a34a" stroke-width="1.5" stroke-linecap="round"/></svg>
            <?php esc_html_e('Al guardar se creará automáticamente la subcategoría "Probador virtual › [Nombre]" en WooCommerce.', 'virtual-tshirt-tryon'); ?>
        </div>

        <div class="vtt-field">
            <label class="vtt-label" for="vtt-edit-name"><?php esc_html_e('Nombre del tipo', 'virtual-tshirt-tryon'); ?> <span class="vtt-req">*</span></label>
            <input type="text" id="vtt-edit-name" class="vtt-input" placeholder="<?php esc_attr_e('Ej: Remeras y Tops', 'virtual-tshirt-tryon'); ?>" />
        </div>

        <div class="vtt-field">
            <label class="vtt-label" for="vtt-edit-instructions"><?php esc_html_e('Instrucciones para el usuario', 'virtual-tshirt-tryon'); ?></label>
            <textarea id="vtt-edit-instructions" class="vtt-textarea" rows="4" placeholder="<?php esc_attr_e("Una instrucción por línea. Podés incluir emojis:\n📸 Foto de frente, de la cintura para arriba\n💡 Buena iluminación, sin contraluz", 'virtual-tshirt-tryon'); ?>"></textarea>
            <p class="vtt-hint"><?php esc_html_e('Una por línea. Si está vacío se usan las instrucciones por defecto.', 'virtual-tshirt-tryon'); ?></p>
        </div>

        <div class="vtt-field">
            <label class="vtt-label" for="vtt-edit-prompt"><?php esc_html_e('Prompt de IA personalizado', 'virtual-tshirt-tryon'); ?></label>
            <textarea id="vtt-edit-prompt" class="vtt-textarea mono" rows="4" placeholder="<?php esc_attr_e('Dejá vacío para usar el prompt por defecto. Solo completá si necesitás instrucciones específicas para este tipo de prenda.', 'virtual-tshirt-tryon'); ?>"></textarea>
        </div>

        <label class="vtt-toggle-wrap">
            <input type="checkbox" id="vtt-edit-video" />
            <span class="vtt-toggle-label"><?php esc_html_e('Habilitar generación de video', 'virtual-tshirt-tryon'); ?></span>
            <span class="vtt-toggle-badge"><?php esc_html_e('Fase 4', 'virtual-tshirt-tryon'); ?></span>
        </label>

        <div class="vtt-form-actions">
            <button type="button" id="vtt-type-save-btn" class="vtt-btn-save"><?php esc_html_e('Guardar tipo', 'virtual-tshirt-tryon'); ?></button>
            <button type="button" id="vtt-type-cancel-btn" class="vtt-btn-cancel"><?php esc_html_e('Cancelar', 'virtual-tshirt-tryon'); ?></button>
        </div>
    </div>

    <!-- Lista de tipos -->
    <div id="vtt-types-list">
        <?php echo vtt_render_types_list_html($types); ?>
    </div>

</div>

<script>
(function() {
    var nonce    = '<?php echo esc_js($admin_nonce); ?>';
    var formWrap = document.getElementById('vtt-type-form-wrap');
    var notice   = document.getElementById('vtt-type-notice');
    var list     = document.getElementById('vtt-types-list');

    function showNotice(msg, ok) {
        notice.textContent = msg;
        notice.style.display    = 'block';
        notice.style.background = ok ? '#f0fdf4' : '#fef2f2';
        notice.style.color      = ok ? '#15803d' : '#991b1b';
        notice.style.border     = '1px solid ' + (ok ? '#bbf7d0' : '#fecaca');
        setTimeout(function() { notice.style.display = 'none'; }, 4000);
    }

    function openForm(data) {
        document.getElementById('vtt-form-title').textContent = data ? '<?php echo esc_js(__('Editar tipo', 'virtual-tshirt-tryon')); ?>' : '<?php echo esc_js(__('Nuevo tipo', 'virtual-tshirt-tryon')); ?>';
        document.getElementById('vtt-edit-id').value           = data ? data.id           : '';
        document.getElementById('vtt-edit-name').value         = data ? data.name         : '';
        document.getElementById('vtt-edit-instructions').value = data && data.instructions ? data.instructions.join('\n') : '';
        document.getElementById('vtt-edit-prompt').value       = data ? (data.prompt || '') : '';
        document.getElementById('vtt-edit-video').checked      = data ? !!data.video_enabled : false;
        formWrap.style.display = 'block';
        formWrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function closeForm() {
        formWrap.style.display = 'none';
    }

    function postAjax(action, body, cb) {
        body += '&action=' + action + '&nonce=' + encodeURIComponent(nonce);
        fetch(ajaxurl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body })
            .then(function(r) { return r.json(); })
            .then(cb)
            .catch(function() { showNotice('<?php echo esc_js(__('Error de red.', 'virtual-tshirt-tryon')); ?>', false); });
    }

    // ── Abrir formulario nuevo ────────────────────────────────────────────────
    document.getElementById('vtt-add-type-btn').addEventListener('click', function() { openForm(null); });

    // ── Cancelar ─────────────────────────────────────────────────────────────
    document.getElementById('vtt-type-cancel-btn').addEventListener('click', closeForm);

    // ── Guardar tipo ─────────────────────────────────────────────────────────
    document.getElementById('vtt-type-save-btn').addEventListener('click', function() {
        var id     = document.getElementById('vtt-edit-id').value.trim();
        var name   = document.getElementById('vtt-edit-name').value.trim();
        var instrs = document.getElementById('vtt-edit-instructions').value;
        var prompt = document.getElementById('vtt-edit-prompt').value;
        var video  = document.getElementById('vtt-edit-video').checked ? '1' : '0';

        if (!name) {
            showNotice('<?php echo esc_js(__('El nombre es obligatorio.', 'virtual-tshirt-tryon')); ?>', false);
            return;
        }

        var body = 'type_id='      + encodeURIComponent(id)
                 + '&name='        + encodeURIComponent(name)
                 + '&instructions=' + encodeURIComponent(instrs)
                 + '&prompt='      + encodeURIComponent(prompt)
                 + '&video_enabled=' + video;

        postAjax('vtt_save_tryon_type', body, function(data) {
            if (data.success) {
                list.innerHTML = renderList(data.data);
                closeForm();
                showNotice('<?php echo esc_js(__('✓ Tipo guardado correctamente.', 'virtual-tshirt-tryon')); ?>', true);
                bindListEvents();
            } else {
                showNotice((data.data || '<?php echo esc_js(__('Error al guardar.', 'virtual-tshirt-tryon')); ?>'), false);
            }
        });
    });

    // ── Renderizar lista desde datos ─────────────────────────────────────────
    function renderList(types) {
        if (!types || !types.length) {
            return '<div class="vtt-types-card"><div class="vtt-empty-state">'
                 + '<div class="vtt-empty-icon">🧩</div>'
                 + '<h3><?php echo esc_js(__('Sin tipos creados', 'virtual-tshirt-tryon')); ?></h3>'
                 + '<p><?php echo esc_js(__('Creá el primer tipo con el botón "Nuevo tipo" de arriba.', 'virtual-tshirt-tryon')); ?></p>'
                 + '</div></div>';
        }
        var html = '<div class="vtt-types-card">'
                 + '<table class="vtt-types-table">'
                 + '<thead><tr>'
                 + '<th style="width:28%;"><?php echo esc_js(__('Nombre', 'virtual-tshirt-tryon')); ?></th>'
                 + '<th style="width:28%;"><?php echo esc_js(__('Subcategoría WC', 'virtual-tshirt-tryon')); ?></th>'
                 + '<th class="center" style="width:12%;"><?php echo esc_js(__('Video', 'virtual-tshirt-tryon')); ?></th>'
                 + '<th class="center" style="width:16%;"><?php echo esc_js(__('Instrucciones', 'virtual-tshirt-tryon')); ?></th>'
                 + '<th style="width:16%;"><?php echo esc_js(__('Acciones', 'virtual-tshirt-tryon')); ?></th>'
                 + '</tr></thead><tbody>';
        types.forEach(function(t) {
            var videoHtml = t.video_enabled
                ? '<span class="vtt-video-yes">✓</span>'
                : '<span class="vtt-video-no">–</span>';
            var instrHtml = (t.instructions && t.instructions.length)
                ? '<span class="vtt-instr-badge">' + t.instructions.length + ' pasos</span>'
                : '<span class="vtt-instr-default">default</span>';
            html += '<tr data-id="' + t.id + '">'
                  + '<td><span class="vtt-type-name">' + escHtml(t.name) + '</span></td>'
                  + '<td><span class="vtt-cat-badge">' + escHtml(t.category_slug || '') + '</span></td>'
                  + '<td class="vtt-td-center">' + videoHtml + '</td>'
                  + '<td class="vtt-td-center">' + instrHtml + '</td>'
                  + '<td><div class="vtt-td-actions">'
                  + '<button class="vtt-btn-edit vtt-edit-type" data-id="' + t.id + '"><?php echo esc_js(__('Editar', 'virtual-tshirt-tryon')); ?></button>'
                  + '<button class="vtt-btn-delete vtt-delete-type" data-id="' + t.id + '"><?php echo esc_js(__('Eliminar', 'virtual-tshirt-tryon')); ?></button>'
                  + '</div></td>'
                  + '</tr>';
        });
        html += '</tbody></table></div>';
        html += '<script id="vtt-types-data" type="application/json">' + JSON.stringify(types) + '<\/script>';
        return html;
    }

    function escHtml(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    // ── Eventos de la lista (delegados al contenedor) ─────────────────────────
    function bindListEvents() {
        list.querySelectorAll('.vtt-edit-type').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id    = this.getAttribute('data-id');
                var types = getTypesData();
                var type  = types.find(function(t) { return t.id === id; });
                if (type) openForm(type);
            });
        });
        list.querySelectorAll('.vtt-delete-type').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = this.getAttribute('data-id');
                if (!confirm('<?php echo esc_js(__('¿Eliminar este tipo? Esta acción no se puede deshacer.', 'virtual-tshirt-tryon')); ?>')) return;
                postAjax('vtt_delete_tryon_type', 'type_id=' + encodeURIComponent(id), function(data) {
                    if (data.success) {
                        list.innerHTML = renderList(data.data);
                        showNotice('<?php echo esc_js(__('Tipo eliminado.', 'virtual-tshirt-tryon')); ?>', true);
                        bindListEvents();
                    }
                });
            });
        });
    }

    function getTypesData() {
        var el = document.getElementById('vtt-types-data');
        if (!el) return [];
        try { return JSON.parse(el.textContent); } catch(e) { return []; }
    }

    bindListEvents();
})();
</script>
<?php
}

function vtt_render_types_list_html($types)
{
    if (empty($types)) {
        return '<div class="vtt-types-card"><div class="vtt-empty-state">'
             . '<div class="vtt-empty-icon">🧩</div>'
             . '<h3>' . esc_html__('Sin tipos creados', 'virtual-tshirt-tryon') . '</h3>'
             . '<p>' . esc_html__('Creá el primer tipo con el botón "Nuevo tipo" de arriba.', 'virtual-tshirt-tryon') . '</p>'
             . '</div></div>';
    }

    $html  = '<div class="vtt-types-card">';
    $html .= '<table class="vtt-types-table">';
    $html .= '<thead><tr>';
    $html .= '<th style="width:28%;">'  . esc_html__('Nombre', 'virtual-tshirt-tryon')        . '</th>';
    $html .= '<th style="width:28%;">'  . esc_html__('Subcategoría WC', 'virtual-tshirt-tryon') . '</th>';
    $html .= '<th class="center" style="width:12%;">' . esc_html__('Video', 'virtual-tshirt-tryon') . '</th>';
    $html .= '<th class="center" style="width:16%;">' . esc_html__('Instrucciones', 'virtual-tshirt-tryon') . '</th>';
    $html .= '<th style="width:16%;">'  . esc_html__('Acciones', 'virtual-tshirt-tryon')      . '</th>';
    $html .= '</tr></thead><tbody>';

    foreach ($types as $type) {
        $video_html  = ! empty($type['video_enabled'])
            ? '<span class="vtt-video-yes">✓</span>'
            : '<span class="vtt-video-no">–</span>';
        $instr_html  = ! empty($type['instructions'])
            ? '<span class="vtt-instr-badge">' . count($type['instructions']) . ' pasos</span>'
            : '<span class="vtt-instr-default">default</span>';

        $html .= '<tr data-id="' . esc_attr($type['id']) . '">';
        $html .= '<td><span class="vtt-type-name">' . esc_html($type['name']) . '</span></td>';
        $html .= '<td><span class="vtt-cat-badge">' . esc_html($type['category_slug'] ?? '') . '</span></td>';
        $html .= '<td class="vtt-td-center">' . $video_html . '</td>';
        $html .= '<td class="vtt-td-center">' . $instr_html . '</td>';
        $html .= '<td><div class="vtt-td-actions">';
        $html .= '<button class="vtt-btn-edit vtt-edit-type" data-id="' . esc_attr($type['id']) . '">' . esc_html__('Editar', 'virtual-tshirt-tryon') . '</button>';
        $html .= '<button class="vtt-btn-delete vtt-delete-type" data-id="' . esc_attr($type['id']) . '">' . esc_html__('Eliminar', 'virtual-tshirt-tryon') . '</button>';
        $html .= '</div></td></tr>';
    }

    $html .= '</tbody></table></div>';
    $html .= '<script id="vtt-types-data" type="application/json">' . wp_json_encode($types) . '</script>';
    return $html;
}

// ─── Página de debug / consola ───────────────────────────────────────────────

function vtt_render_debug_page()
{
    $logs          = get_option(VTT_Debug::OPTION_KEY, []);
    $debug_enabled = VTT_Debug::is_enabled();
    $admin_nonce   = wp_create_nonce('vtt_admin_nonce');

    $level_colors = [
        'INFO'  => '#1d4ed8',
        'WARN'  => '#d97706',
        'ERROR' => '#dc2626',
    ];
?>
    <div class="wrap" style="max-width:900px;">
        <h1 style="font-size:2rem;font-weight:700;margin-bottom:.5rem;">🐞 <?php esc_html_e('Consola de Debug', 'virtual-tshirt-tryon'); ?></h1>

        <!-- Herramienta: Listar modelos disponibles -->
        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:.75em;padding:1.25em 1.5em;margin-bottom:1.5em;">
            <div style="display:flex;align-items:center;gap:1em;flex-wrap:wrap;">
                <strong style="font-size:.95em;">🔍 <?php esc_html_e('Modelos disponibles para tu API Key', 'virtual-tshirt-tryon'); ?></strong>
                <button id="vtt-list-models" class="button button-small">
                    <?php esc_html_e('Consultar modelos', 'virtual-tshirt-tryon'); ?>
                </button>
                <span id="vtt-models-loading" style="display:none;color:#6b7280;font-size:.85em;"><?php esc_html_e('Consultando…', 'virtual-tshirt-tryon'); ?></span>
            </div>
            <div id="vtt-models-result" style="display:none;margin-top:1em;font-family:monospace;font-size:.82em;max-height:260px;overflow-y:auto;"></div>
        </div>

        <!-- Estado -->
        <div style="display:flex;align-items:center;gap:1em;margin-bottom:1.5em;flex-wrap:wrap;">
            <span style="display:flex;align-items:center;gap:.4em;padding:.4em 1em;border-radius:2em;background:<?php echo $debug_enabled ? '#f0fdf4' : '#fef2f2'; ?>;color:<?php echo $debug_enabled ? '#166534' : '#991b1b'; ?>;font-weight:600;font-size:.875em;">
                <span style="width:8px;height:8px;border-radius:50%;background:<?php echo $debug_enabled ? '#22c55e' : '#ef4444'; ?>;display:inline-block;"></span>
                <?php echo $debug_enabled ? esc_html__('Debug ACTIVO', 'virtual-tshirt-tryon') : esc_html__('Debug INACTIVO', 'virtual-tshirt-tryon'); ?>
            </span>
            <a href="<?php echo esc_url(admin_url('admin.php?page=vtt-settings')); ?>" class="button button-small">
                <?php echo $debug_enabled ? esc_html__('Desactivar debug', 'virtual-tshirt-tryon') : esc_html__('Activar debug', 'virtual-tshirt-tryon'); ?>
            </a>
            <?php if (! empty($logs)) : ?>
                <button id="vtt-clear-logs" class="button button-small" style="color:#dc2626;border-color:#dc2626;">
                    🗑 <?php esc_html_e('Limpiar logs', 'virtual-tshirt-tryon'); ?>
                </button>
            <?php endif; ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=vtt-debug')); ?>" class="button button-small" style="margin-left:auto;">
                🔄 <?php esc_html_e('Refrescar', 'virtual-tshirt-tryon'); ?>
            </a>
        </div>

        <?php if (! $debug_enabled) : ?>
            <div style="padding:1.5em;background:#fffbeb;border:1px solid #fde68a;border-radius:.75em;margin-bottom:1.5em;color:#92400e;">
                ⚠️ <?php esc_html_e('El modo debug está desactivado. Los eventos no se registran. Activalo en Configuración para empezar a ver logs.', 'virtual-tshirt-tryon'); ?>
            </div>
        <?php endif; ?>

        <!-- Consola -->
        <div style="background:#0f172a;border-radius:.75em;overflow:hidden;box-shadow:0 4px 16px #0004;">
            <div style="padding:.6em 1em;background:#1e293b;display:flex;align-items:center;justify-content:space-between;">
                <span style="color:#94a3b8;font-size:.8em;font-family:monospace;">
                    <?php printf(esc_html__('%d entradas — últimas %d máx', 'virtual-tshirt-tryon'), count($logs), VTT_Debug::MAX_LOGS); ?>
                </span>
                <span style="display:flex;gap:.4em;">
                    <span style="width:12px;height:12px;border-radius:50%;background:#ef4444;display:inline-block;"></span>
                    <span style="width:12px;height:12px;border-radius:50%;background:#f59e0b;display:inline-block;"></span>
                    <span style="width:12px;height:12px;border-radius:50%;background:#22c55e;display:inline-block;"></span>
                </span>
            </div>

            <div id="vtt-log-container" style="padding:1em;max-height:520px;overflow-y:auto;font-family:monospace;font-size:.82em;line-height:1.7;">
                <?php if (empty($logs)) : ?>
                    <span style="color:#475569;">// <?php esc_html_e('Sin registros. El log se llena al hacer requests con debug activado.', 'virtual-tshirt-tryon'); ?></span>
                <?php else : ?>
                    <?php foreach ($logs as $entry) :
                        $color = $level_colors[$entry['level']] ?? '#94a3b8';
                        $bg    = ($entry['level'] === 'ERROR') ? 'rgba(220,38,38,.08)' : 'transparent';
                    ?>
                        <div style="padding:.15em .5em;border-radius:.25em;background:<?php echo esc_attr($bg); ?>;">
                            <span style="color:#475569;"><?php echo esc_html($entry['time']); ?></span>
                            <span style="color:<?php echo esc_attr($color); ?>;font-weight:700;margin:0 .5em;">[<?php echo esc_html($entry['level']); ?>]</span>
                            <span style="color:#e2e8f0;"><?php echo esc_html($entry['message']); ?></span>
                            <?php if (! empty($entry['context'])) : ?>
                                <span style="color:#64748b;margin-left:.5em;"><?php echo esc_html($entry['context']); ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        (function() {
            // ── Listar modelos ───────────────────────────────────────────────────
            var listBtn = document.getElementById('vtt-list-models');
            var listLoading = document.getElementById('vtt-models-loading');
            var listResult = document.getElementById('vtt-models-result');

            if (listBtn) {
                listBtn.addEventListener('click', function() {
                    listBtn.disabled = true;
                    listLoading.style.display = 'inline';
                    listResult.style.display = 'none';
                    listResult.innerHTML = '';

                    fetch(ajaxurl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded'
                            },
                            body: 'action=vtt_list_models&nonce=<?php echo esc_js($admin_nonce); ?>'
                        })
                        .then(function(r) {
                            return r.json();
                        })
                        .then(function(data) {
                            listBtn.disabled = false;
                            listLoading.style.display = 'none';
                            listResult.style.display = 'block';

                            if (!data.success) {
                                listResult.innerHTML = '<span style="color:#dc2626;">Error: ' + (data.data || 'desconocido') + '</span>';
                                return;
                            }

                            var models = data.data;
                            var html = '<table style="width:100%;border-collapse:collapse;">';
                            html += '<tr style="color:#94a3b8;border-bottom:1px solid #1e293b;">' +
                                '<th style="text-align:left;padding:.2em .5em;">Modelo (name)</th>' +
                                '<th style="text-align:left;padding:.2em .5em;">Display</th>' +
                                '<th style="text-align:left;padding:.2em .5em;">generateContent</th>' +
                                '</tr>';

                            models.forEach(function(m) {
                                var bg = m.image ? 'rgba(34,197,94,.08)' : 'transparent';
                                var check = m.image ? '<span style="color:#22c55e;font-weight:700;">✓</span>' : '<span style="color:#475569;">–</span>';
                                var name = m.name.replace('models/', '');
                                html += '<tr style="border-bottom:1px solid #1e293b;background:' + bg + ';">' +
                                    '<td style="padding:.25em .5em;color:#e2e8f0;">' + name + '</td>' +
                                    '<td style="padding:.25em .5em;color:#94a3b8;">' + m.display + '</td>' +
                                    '<td style="padding:.25em .5em;text-align:center;">' + check + '</td>' +
                                    '</tr>';
                            });
                            html += '</table>';
                            html += '<p style="color:#64748b;margin:.75em 0 0;font-size:.9em;">Los modelos marcados con ✓ soportan <code>generateContent</code>. Usá el <strong>name</strong> (sin "models/") en el código.</p>';
                            listResult.innerHTML = html;
                            listResult.style.background = '#0f172a';
                            listResult.style.borderRadius = '.5em';
                            listResult.style.padding = '.75em';
                        })
                        .catch(function() {
                            listBtn.disabled = false;
                            listLoading.style.display = 'none';
                            listResult.style.display = 'block';
                            listResult.innerHTML = '<span style="color:#dc2626;">Error de red.</span>';
                        });
                });
            }

            // ── Limpiar logs ─────────────────────────────────────────────────────
            var btn = document.getElementById('vtt-clear-logs');
            if (!btn) return;
            btn.addEventListener('click', function() {
                if (!confirm('<?php echo esc_js(__('¿Borrar todos los logs?', 'virtual-tshirt-tryon')); ?>')) return;
                btn.disabled = true;
                fetch(ajaxurl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: 'action=vtt_clear_logs&nonce=<?php echo esc_js($admin_nonce); ?>'
                    })
                    .then(function(r) {
                        return r.json();
                    })
                    .then(function(data) {
                        if (data.success) {
                            document.getElementById('vtt-log-container').innerHTML =
                                '<span style="color:#475569;">// <?php echo esc_js(__('Logs borrados.', 'virtual-tshirt-tryon')); ?></span>';
                            btn.style.display = 'none';
                        }
                    });
            });
        })();
    </script>
<?php
}
