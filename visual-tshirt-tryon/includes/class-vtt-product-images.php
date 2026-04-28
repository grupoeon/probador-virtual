<?php
if (! defined('ABSPATH')) exit;

class VTT_Product_Images
{
    const GEMINI_ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent';

    public static function init()
    {
        add_action('add_meta_boxes',        [__CLASS__, 'add_meta_box']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_scripts']);
        add_action('wp_ajax_vtt_gen_product_img',      [__CLASS__, 'handle_generate_single']);
        add_action('wp_ajax_vtt_sideload_product_img', [__CLASS__, 'handle_sideload']);
    }

    // ── Scripts ───────────────────────────────────────────────────────────────

    public static function enqueue_scripts($hook)
    {
        if (! in_array($hook, ['post.php', 'post-new.php'], true)) return;
        $screen = get_current_screen();
        if (! $screen || $screen->post_type !== 'product') return;

        wp_enqueue_media();
        wp_enqueue_script(
            'vtt-admin-images',
            VTT_URL . 'assets/js/vtt-admin-images.js',
            ['jquery'],
            '1.0.1',
            true
        );
        wp_localize_script('vtt-admin-images', 'vttImgData', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('vtt_product_images_nonce'),
        ]);
    }

    // ── Meta box ──────────────────────────────────────────────────────────────

    public static function add_meta_box()
    {
        add_meta_box(
            'vtt-product-images',
            '✦ Generador de Imágenes con IA',
            [__CLASS__, 'render_meta_box'],
            'product',
            'normal',
            'low'
        );
    }

    public static function render_meta_box($post)
    {
        $api_key    = get_option('vtt_gemini_api_key', '');
        $thumb_id   = get_post_thumbnail_id($post->ID);
        $thumb_url  = $thumb_id ? wp_get_attachment_image_url($thumb_id, 'medium') : '';
        $thumb_full = $thumb_id ? wp_get_attachment_image_url($thumb_id, 'full')   : '';
        ?>
        <style>
        #vtt-img-generator{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:#1e293b}
        .vtt-ig-row{display:flex;gap:1.5rem;align-items:flex-start;flex-wrap:wrap}
        .vtt-ig-left{flex:0 0 200px}
        .vtt-ig-right{flex:1;min-width:240px}
        .vtt-ig-preview{width:200px;height:200px;object-fit:cover;border-radius:10px;border:2px dashed #cbd5e1;display:block;background:#f8fafc}
        .vtt-ig-preview-empty{width:200px;height:200px;display:flex;flex-direction:column;align-items:center;justify-content:center;border-radius:10px;border:2px dashed #cbd5e1;background:#f8fafc;color:#94a3b8;font-size:.85rem;gap:.5rem;cursor:pointer}
        .vtt-ig-preview-empty svg{opacity:.4}
        .vtt-ig-btn-select{margin-top:.6rem;width:200px;background:#0f172a;color:#fff;border:none;border-radius:8px;padding:.55rem 1rem;font-size:.82rem;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:.4rem;transition:background .2s}
        .vtt-ig-btn-select:hover{background:#1e293b}
        .vtt-ig-label{font-size:.8rem;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.5rem;display:block}
        .vtt-ig-styles{display:flex;flex-direction:column;gap:.4rem;margin-bottom:1rem}
        .vtt-ig-style-opt{display:flex;align-items:flex-start;gap:.6rem;padding:.55rem .75rem;border-radius:8px;border:1.5px solid #e2e8f0;cursor:pointer;transition:border-color .15s,background .15s}
        .vtt-ig-style-opt:hover{border-color:#6366f1;background:#f5f3ff}
        .vtt-ig-style-opt input{margin-top:2px;accent-color:#6366f1}
        .vtt-ig-style-opt .vtt-ig-opt-title{font-weight:600;font-size:.82rem;color:#1e293b;line-height:1.2}
        .vtt-ig-style-opt .vtt-ig-opt-sub{font-size:.73rem;color:#64748b;margin-top:.1rem}
        .vtt-ig-count{display:flex;align-items:center;gap:.75rem;margin-bottom:1.25rem}
        .vtt-ig-count select{border:1.5px solid #e2e8f0;border-radius:6px;padding:.35rem .65rem;font-size:.82rem;color:#1e293b;background:#fff}
        .vtt-ig-btn-gen{background:linear-gradient(135deg,#6366f1,#818cf8);color:#fff;border:none;border-radius:10px;padding:.7rem 1.5rem;font-size:.9rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:.5rem;box-shadow:0 4px 14px rgba(99,102,241,.35);transition:all .2s}
        .vtt-ig-btn-gen:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(99,102,241,.5)}
        .vtt-ig-btn-gen:disabled{opacity:.5;cursor:not-allowed;transform:none}
        .vtt-ig-notice{padding:.65rem .9rem;border-radius:8px;font-size:.82rem;margin-bottom:1rem}
        .vtt-ig-notice.warn{background:#fef3c7;border:1px solid #fcd34d;color:#92400e}
        .vtt-ig-results{margin-top:1.5rem;border-top:1px solid #e2e8f0;padding-top:1.25rem;display:none}
        .vtt-ig-results-title{font-size:.85rem;font-weight:700;color:#1e293b;margin:0 0 .9rem}
        .vtt-ig-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:.75rem}
        @media(max-width:900px){.vtt-ig-grid{grid-template-columns:repeat(2,1fr)}}
        .vtt-ig-card{border:1.5px solid #e2e8f0;border-radius:10px;overflow:hidden;background:#f8fafc;transition:border-color .2s}
        .vtt-ig-card:hover{border-color:#6366f1}
        .vtt-ig-card-img-wrap{position:relative;aspect-ratio:3/4;background:#e2e8f0;display:flex;align-items:center;justify-content:center;overflow:hidden}
        .vtt-ig-card-img-wrap img{width:100%;height:100%;object-fit:cover;display:block}
        .vtt-ig-card-loader{display:flex;flex-direction:column;align-items:center;gap:.5rem;color:#94a3b8;font-size:.72rem}
        .vtt-ig-spinner{width:28px;height:28px;border:3px solid #e2e8f0;border-top-color:#6366f1;border-radius:50%;animation:vttSpin .9s linear infinite}
        @keyframes vttSpin{to{transform:rotate(360deg)}}
        .vtt-ig-card-footer{padding:.5rem;display:flex;gap:.35rem;flex-direction:column}
        .vtt-ig-card-btn{border:none;border-radius:6px;padding:.4rem .5rem;font-size:.72rem;font-weight:600;cursor:pointer;width:100%;display:flex;align-items:center;justify-content:center;gap:.3rem;transition:all .15s}
        .vtt-ig-card-btn.primary{background:#6366f1;color:#fff}
        .vtt-ig-card-btn.primary:hover{background:#4f46e5}
        .vtt-ig-card-btn.secondary{background:#f1f5f9;color:#475569;border:1px solid #e2e8f0}
        .vtt-ig-card-btn.secondary:hover{background:#e2e8f0}
        .vtt-ig-card-btn:disabled{opacity:.4;cursor:not-allowed}
        .vtt-ig-card-error{font-size:.7rem;color:#ef4444;text-align:center;padding:.5rem;line-height:1.4}
        </style>

        <?php if (empty($api_key)) : ?>
        <div class="vtt-ig-notice warn">
            ⚠️ No hay una Gemini API Key configurada. Ingresá tu clave en
            <a href="<?php echo esc_url(admin_url('admin.php?page=vtt-settings')); ?>">Ajustes → Visual TryOn</a>.
        </div>
        <?php endif; ?>

        <div id="vtt-img-generator" data-product-id="<?php echo esc_attr($post->ID); ?>">
          <div class="vtt-ig-row">

            <div class="vtt-ig-left">
              <span class="vtt-ig-label">Imagen de referencia</span>
              <?php if ($thumb_url) : ?>
                <img id="vtt-ig-preview-img" class="vtt-ig-preview"
                     src="<?php echo esc_url($thumb_url); ?>"
                     data-full="<?php echo esc_url($thumb_full); ?>" />
              <?php else : ?>
                <div class="vtt-ig-preview-empty" id="vtt-ig-preview-empty">
                  <svg width="32" height="32" viewBox="0 0 24 24" fill="none">
                    <rect x="3" y="3" width="18" height="18" rx="3" stroke="#94a3b8" stroke-width="1.5"/>
                    <circle cx="8.5" cy="8.5" r="1.5" stroke="#94a3b8" stroke-width="1.5"/>
                    <path d="M21 15l-5-5L5 21" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round"/>
                  </svg>
                  <span>Sin imagen</span>
                </div>
                <img id="vtt-ig-preview-img" class="vtt-ig-preview" src="" data-full="" style="display:none;" />
              <?php endif; ?>
              <button type="button" class="vtt-ig-btn-select" id="vtt-ig-select-btn">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none">
                  <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"
                        stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                Seleccionar imagen
              </button>
            </div>

            <div class="vtt-ig-right">
              <span class="vtt-ig-label">Estilo de generación</span>
              <div class="vtt-ig-styles">
                <label class="vtt-ig-style-opt">
                  <input type="radio" name="vtt_ig_style" value="lifestyle" checked />
                  <div>
                    <div class="vtt-ig-opt-title">👤 Personas usando la prenda</div>
                    <div class="vtt-ig-opt-sub">Modelos con la ropa puesta en distintos ambientes</div>
                  </div>
                </label>
                <label class="vtt-ig-style-opt">
                  <input type="radio" name="vtt_ig_style" value="studio" />
                  <div>
                    <div class="vtt-ig-opt-title">📸 Fotografía de estudio</div>
                    <div class="vtt-ig-opt-sub">Fondo neutro, iluminación profesional, detalle del producto</div>
                  </div>
                </label>
                <label class="vtt-ig-style-opt">
                  <input type="radio" name="vtt_ig_style" value="outdoor" />
                  <div>
                    <div class="vtt-ig-opt-title">🌿 Ambientes exteriores</div>
                    <div class="vtt-ig-opt-sub">Naturaleza, ciudad, playa — distintos contextos</div>
                  </div>
                </label>
              </div>

              <div class="vtt-ig-count">
                <span class="vtt-ig-label" style="margin:0">Cantidad de imágenes</span>
                <select id="vtt-ig-count">
                  <option value="3">3</option>
                  <option value="4" selected>4</option>
                  <option value="5">5</option>
                </select>
              </div>

              <button type="button" class="vtt-ig-btn-gen" id="vtt-ig-gen-btn"
                      <?php echo empty($api_key) ? 'disabled' : ''; ?>>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
                  <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" fill="currentColor"/>
                </svg>
                Generar imágenes con IA
              </button>
            </div>
          </div>

          <div class="vtt-ig-results" id="vtt-ig-results">
            <p class="vtt-ig-results-title">Imágenes generadas — cada una aparece al terminar</p>
            <div class="vtt-ig-grid" id="vtt-ig-grid"></div>
          </div>
        </div>
        <?php
    }

    // ── AJAX: generar una imagen con Gemini ───────────────────────────────────

    public static function handle_generate_single()
    {
        check_ajax_referer('vtt_product_images_nonce', 'nonce');
        if (! current_user_can('edit_products')) wp_send_json_error('Sin permisos.');

        $product_id = absint($_POST['product_id']        ?? 0);
        $image_url  = esc_url_raw(wp_unslash($_POST['image_url']  ?? ''));
        $style      = sanitize_text_field(wp_unslash($_POST['style'] ?? 'lifestyle'));
        $index      = absint($_POST['variation_index']   ?? 0);

        if (! $product_id || empty($image_url)) wp_send_json_error('Datos incompletos.');

        $api_key = get_option('vtt_gemini_api_key', '');
        if (empty($api_key)) wp_send_json_error('Gemini API Key no configurada.');

        // Descargar imagen de referencia y convertir a base64
        $img_data = self::url_to_base64($image_url);
        if (! $img_data) wp_send_json_error('No se pudo descargar la imagen de referencia.');

        // Obtener nombre del producto para el prompt
        $product = wc_get_product($product_id);
        $name    = $product ? $product->get_name() : 'prenda';

        $prompt = self::get_prompt($name, $style, $index);
        $result = self::call_gemini($img_data, $prompt, $api_key);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        wp_send_json_success([
            'image_b64' => $result['data'],
            'mime'      => $result['mime'],
        ]);
    }

    // ── AJAX: guardar imagen en la galería del producto ───────────────────────

    public static function handle_sideload()
    {
        check_ajax_referer('vtt_product_images_nonce', 'nonce');
        if (! current_user_can('edit_products')) wp_send_json_error('Sin permisos.');

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $product_id = absint($_POST['product_id']  ?? 0);
        $image_b64  = isset($_POST['image_b64'])  ? wp_unslash($_POST['image_b64'])                       : '';
        $mime       = isset($_POST['mime'])        ? sanitize_text_field(wp_unslash($_POST['mime']))       : 'image/png';
        $action     = sanitize_text_field(wp_unslash($_POST['img_action'] ?? 'gallery'));

        if (! $product_id || empty($image_b64)) wp_send_json_error('Datos incompletos.');

        // Guardar en archivo temporal y subir a WP media
        $ext      = ($mime === 'image/jpeg') ? 'jpg' : 'png';
        $tmp_file = wp_tempnam("vtt_gen_.$ext");
        file_put_contents($tmp_file, base64_decode($image_b64)); // phpcs:ignore

        $file = [
            'name'     => 'vtt-generated-' . time() . '.' . $ext,
            'type'     => $mime,
            'tmp_name' => $tmp_file,
            'error'    => 0,
            'size'     => filesize($tmp_file),
        ];

        $upload = wp_handle_sideload($file, ['test_form' => false]);
        @unlink($tmp_file); // phpcs:ignore

        if (isset($upload['error'])) wp_send_json_error($upload['error']);

        $attachment_id = wp_insert_attachment([
            'post_mime_type' => $mime,
            'post_title'     => 'Imagen generada con IA — ' . get_the_title($product_id),
            'post_status'    => 'inherit',
        ], $upload['file'], $product_id);

        if (is_wp_error($attachment_id)) wp_send_json_error($attachment_id->get_error_message());

        require_once ABSPATH . 'wp-admin/includes/image.php';
        wp_update_attachment_metadata($attachment_id, wp_generate_attachment_metadata($attachment_id, $upload['file']));

        if ($action === 'main') {
            set_post_thumbnail($product_id, $attachment_id);
        } else {
            $existing = get_post_meta($product_id, '_product_image_gallery', true);
            $ids      = array_filter(array_map('absint', explode(',', $existing)));
            $ids[]    = $attachment_id;
            update_post_meta($product_id, '_product_image_gallery', implode(',', $ids));
        }

        wp_send_json_success(['attachment_id' => $attachment_id]);
    }

    // ── Gemini ────────────────────────────────────────────────────────────────

    private static function call_gemini(array $img_data, string $prompt, string $api_key)
    {
        $url  = add_query_arg('key', $api_key, self::GEMINI_ENDPOINT);

        $body = wp_json_encode([
            'contents' => [[
                'parts' => [
                    ['text' => $prompt],
                    ['inline_data' => [
                        'mime_type' => $img_data['mime'],
                        'data'      => $img_data['data'],
                    ]],
                ],
            ]],
            'generationConfig' => [
                'responseModalities' => ['IMAGE'],
            ],
        ]);

        $response = wp_remote_post($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => $body,
            'timeout' => 120,
        ]);

        if (is_wp_error($response)) return $response;

        $status = wp_remote_retrieve_response_code($response);
        $json   = json_decode(wp_remote_retrieve_body($response), true);

        if ($status !== 200) {
            $msg = $json['error']['message'] ?? "HTTP $status";
            return new WP_Error('gemini_error', $msg);
        }

        $parts = $json['candidates'][0]['content']['parts'] ?? [];
        foreach ($parts as $part) {
            $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
            if ($inline && isset($inline['data'])) {
                return [
                    'data' => $inline['data'],
                    'mime' => $inline['mimeType'] ?? $inline['mime_type'] ?? 'image/png',
                ];
            }
        }

        return new WP_Error('no_image', 'Gemini no devolvió una imagen. ' . ($json['candidates'][0]['finishReason'] ?? ''));
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private static function url_to_base64(string $url): ?array
    {
        $response = wp_remote_get($url, ['timeout' => 30]);
        if (is_wp_error($response)) return null;

        $body = wp_remote_retrieve_body($response);
        if (empty($body)) return null;

        $mime = wp_remote_retrieve_header($response, 'content-type') ?: 'image/jpeg';
        $mime = strtok($mime, ';'); // quitar parámetros como charset

        return [
            'data' => base64_encode($body),
            'mime' => $mime,
        ];
    }

    private static function get_prompt(string $name, string $style, int $index): string
    {
        $sets = [
            'lifestyle' => [
                "You are a professional fashion photographer. Using the product image provided as reference, generate a high-quality photorealistic marketing photo showing a young person confidently wearing this '{name}' in a modern city street. Natural light, casual fashion photography style. Preserve the exact colors, design and details of the garment.",
                "You are a professional fashion photographer. Using the product image provided as reference, generate a high-quality photorealistic photo showing a model wearing this '{name}' in a warm, cozy coffee shop setting. Lifestyle photography, editorial style. Preserve the exact colors, design and details of the garment.",
                "You are a professional fashion photographer. Using the product image provided as reference, generate a high-quality photorealistic photo showing an athletic person wearing this '{name}' outdoors in a park, golden hour light, dynamic and authentic lifestyle pose. Preserve the exact colors, design and details of the garment.",
                "You are a professional fashion photographer. Using the product image provided as reference, generate a high-quality photorealistic photo showing a stylish person wearing this '{name}' against a minimalist urban wall. Street fashion photography, sharp detail. Preserve the exact colors, design and details of the garment.",
                "You are a professional fashion photographer. Using the product image provided as reference, generate a high-quality photorealistic photo showing a person wearing this '{name}' at a casual social gathering, vibrant atmosphere, candid photography. Preserve the exact colors, design and details of the garment.",
            ],
            'studio' => [
                "You are a professional product photographer. Using the product image provided, generate a clean, high-quality e-commerce photo of '{name}' on a pure white background. Sharp details, soft diffused studio lighting, professional product photography.",
                "You are a professional product photographer. Using the product image provided, generate a premium product photo of '{name}' on a light gray seamless background. Commercial photography, crisp and polished, perfect for online store.",
                "You are a professional product photographer. Using the product image provided, generate a stylish flat lay photo of '{name}' on a white surface, overhead perspective, minimal clean aesthetic, fashion editorial style.",
                "You are a professional product photographer. Using the product image provided, generate a close-up detail shot of '{name}' showing fabric texture and design details, macro photography, soft studio lighting.",
                "You are a professional product photographer. Using the product image provided, generate a photo of '{name}' displayed neatly on a clothes hanger against a warm neutral background, product display photography.",
            ],
            'outdoor' => [
                "You are a professional lifestyle photographer. Using the product image provided as reference, generate a high-quality photo showing a person wearing this '{name}' on a sunny beach, relaxed summer vibes, golden natural light. Preserve the exact garment design.",
                "You are a professional lifestyle photographer. Using the product image provided as reference, generate a high-quality photo showing a person wearing this '{name}' in a lush green park or forest, dappled natural light, fresh and vibrant atmosphere. Preserve the exact garment design.",
                "You are a professional lifestyle photographer. Using the product image provided as reference, generate a high-quality photo showing a person wearing this '{name}' in a vibrant urban street market, energetic street photography aesthetic. Preserve the exact garment design.",
                "You are a professional lifestyle photographer. Using the product image provided as reference, generate a high-quality photo showing an active person wearing this '{name}' on a mountain hiking trail, adventure lifestyle photography, epic natural scenery. Preserve the exact garment design.",
                "You are a professional lifestyle photographer. Using the product image provided as reference, generate a high-quality photo showing a person wearing this '{name}' in a European city plaza, travel lifestyle photography, warm golden tones. Preserve the exact garment design.",
            ],
        ];

        $pool = $sets[$style] ?? $sets['lifestyle'];
        $idx  = $index % count($pool);

        return str_replace('{name}', $name, $pool[$idx]);
    }
}

VTT_Product_Images::init();
