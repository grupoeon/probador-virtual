<?php
if (! defined('ABSPATH')) exit;

class VTT_API
{

    const GEMINI_ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent';

    public static function handle_request()
    {
        VTT_Debug::log('INFO', '─── Nueva solicitud vtt_generate ───');

        // 1. Seguridad: nonce
        VTT_Security::verify_nonce();

        // 2. Rate limit
        VTT_Security::check_rate_limit();

        // 3. Leer inputs
        // Nota: base64 solo contiene A-Za-z0-9+/= — no usar sanitize_text_field que puede alterar el string
        $user_photo_b64  = isset($_POST['user_photo'])     ? wp_unslash($_POST['user_photo'])                            : '';
        $user_photo_mime = isset($_POST['user_photo_mime']) ? sanitize_text_field(wp_unslash($_POST['user_photo_mime'])) : '';
        $product_id      = isset($_POST['product_id'])      ? absint($_POST['product_id'])                                : 0;
        $type_id         = isset($_POST['type_id'])         ? sanitize_text_field(wp_unslash($_POST['type_id']))          : '';

        VTT_Debug::log('INFO', 'Inputs recibidos.', [
            'product_id'      => $product_id,
            'user_photo_mime' => $user_photo_mime,
            'user_photo_b64_length' => strlen($user_photo_b64),
            'user_photo_empty'      => empty($user_photo_b64),
        ]);

        // 4. Validar imagen del usuario
        $validated_mime = VTT_Security::validate_image($user_photo_b64, $user_photo_mime);

        // 5. Validar producto
        VTT_Debug::log('INFO', 'Validando producto.', ['product_id' => $product_id]);
        VTT_Product::validate($product_id);
        VTT_Debug::log('INFO', 'Producto válido.', ['product_id' => $product_id]);

        // 6. Obtener imagen del producto
        VTT_Debug::log('INFO', 'Obteniendo imagen del producto...');
        $product_image = VTT_Product::get_image_base64($product_id);
        if (! $product_image) {
            VTT_Debug::log('ERROR', 'El producto no tiene imagen o no se pudo obtener.', ['product_id' => $product_id]);
            wp_send_json(['success' => false, 'message' => __('El producto no tiene una imagen válida.', 'virtual-tshirt-tryon')], 400);
        }
        VTT_Debug::log('INFO', 'Imagen del producto obtenida.', [
            'mime'       => $product_image['mime'],
            'data_length' => strlen($product_image['data']),
        ]);

        // 7. Obtener prompt personalizado del tipo de probador (server-side, no confiar en el cliente)
        $tryon_type    = VTT_Product::get_tryon_type($product_id);
        $custom_prompt = (! empty($tryon_type['prompt'])) ? $tryon_type['prompt'] : '';
        VTT_Debug::log('INFO', 'Tipo de probador detectado.', [
            'type_id'   => $tryon_type['id']   ?? null,
            'type_name' => $tryon_type['name'] ?? 'ninguno',
            'has_custom_prompt' => ! empty($custom_prompt),
        ]);

        // 8. Llamar a Gemini
        $result = self::call_gemini($user_photo_b64, $validated_mime, $product_image, $custom_prompt);

        if (is_wp_error($result)) {
            VTT_Debug::log('ERROR', 'Gemini devolvió WP_Error.', [
                'code'    => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ]);
            wp_send_json(['success' => false, 'message' => __('Error al procesar la imagen. Intentá de nuevo.', 'virtual-tshirt-tryon')], 500);
        }

        VTT_Debug::log('INFO', '✓ Imagen generada con éxito.', [
            'mime'        => $result['mime'],
            'data_length' => strlen($result['data']),
        ]);

        wp_send_json([
            'success' => true,
            'image'   => $result['data'],
            'mime'    => $result['mime'],
        ]);
    }

    private static function call_gemini($user_b64, $user_mime, $product_image, $custom_prompt = '')
    {
        $api_key = get_option('vtt_gemini_api_key', '');

        VTT_Debug::log('INFO', 'Preparando llamada a Gemini.', [
            'api_key_configurada' => ! empty($api_key),
            'user_mime'           => $user_mime,
            'product_mime'        => $product_image['mime'],
        ]);

        if (empty($api_key)) {
            VTT_Debug::log('ERROR', 'API Key de Gemini no configurada.');
            return new WP_Error('no_api_key', 'Gemini API Key no configurada.');
        }

        $url  = add_query_arg('key', $api_key, self::GEMINI_ENDPOINT);
        $safe_url = preg_replace('/key=[^&]+/', 'key=***', $url);

        // Usar prompt personalizado del tipo si existe, sino el prompt base
        if (! empty($custom_prompt)) {
            $prompt = $custom_prompt;
        } else {
            $prompt = self::get_default_prompt();
        }

        VTT_Debug::log('INFO', 'Prompt seleccionado.', ['source' => empty($custom_prompt) ? 'default' : 'custom']);

        $body = wp_json_encode([
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt],
                        ['inline_data' => ['mime_type' => $user_mime,            'data' => $user_b64]],
                        ['inline_data' => ['mime_type' => $product_image['mime'], 'data' => $product_image['data']]],
                    ],
                ],
            ],
            'generationConfig' => [
                'responseModalities' => ['IMAGE'],
            ],
        ]);

        VTT_Debug::log('INFO', 'Enviando request a Gemini.', [
            'endpoint'    => $safe_url,
            'body_length' => strlen($body),
            'timeout_s'   => 90,
        ]);

        $response = wp_remote_post($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => $body,
            'timeout' => 90,
        ]);

        if (is_wp_error($response)) {
            VTT_Debug::log('ERROR', 'wp_remote_post falló (error de red).', [
                'code'    => $response->get_error_code(),
                'message' => $response->get_error_message(),
            ]);
            return $response;
        }

        $status = wp_remote_retrieve_response_code($response);
        $raw    = wp_remote_retrieve_body($response);
        $json   = json_decode($raw, true);

        VTT_Debug::log('INFO', 'Respuesta recibida de Gemini.', [
            'http_status'       => $status,
            'body_length'       => strlen($raw),
            'json_decode_ok'    => is_array($json),
            'candidates_count'  => count($json['candidates'] ?? []),
        ]);

        if ($status !== 200) {
            $msg = isset($json['error']['message']) ? $json['error']['message'] : "HTTP $status";
            VTT_Debug::log('ERROR', 'Gemini respondió con error HTTP.', [
                'status'     => $status,
                'error_msg'  => $msg,
                'error_code' => $json['error']['code']   ?? null,
                'error_status' => $json['error']['status'] ?? null,
            ]);
            return new WP_Error('gemini_error', $msg);
        }

        $parts         = $json['candidates'][0]['content']['parts'] ?? [];
        $finish_reason = $json['candidates'][0]['finishReason']     ?? 'unknown';

        VTT_Debug::log('INFO', 'Procesando parts de la respuesta.', [
            'finish_reason' => $finish_reason,
            'parts_count'   => count($parts),
            'parts_keys'    => array_map(function ($p) {
                return array_keys($p);
            }, $parts),
        ]);

        foreach ($parts as $part) {
            // La API Gemini devuelve camelCase (inlineData/mimeType) o snake_case (inline_data/mime_type)
            $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
            if ($inline && isset($inline['data'])) {
                $mime = $inline['mimeType'] ?? $inline['mime_type'] ?? 'image/png';
                VTT_Debug::log('INFO', 'Imagen encontrada en las parts.', [
                    'mime'        => $mime,
                    'data_length' => strlen($inline['data']),
                ]);
                return [
                    'data' => $inline['data'],
                    'mime' => $mime,
                ];
            }
        }

        $parts_debug = [];
        foreach ($parts as $i => $p) {
            $info = ['keys' => array_keys($p)];
            if (isset($p['text'])) {
                $info['text_preview'] = substr($p['text'], 0, 300);
            }
            if (isset($p['inline_data'])) {
                $info['inline_data_keys']      = array_keys($p['inline_data']);
                $info['inline_data_mime']       = $p['inline_data']['mime_type'] ?? null;
                $info['inline_data_has_data']   = isset($p['inline_data']['data']);
                $info['inline_data_data_length'] = isset($p['inline_data']['data']) ? strlen($p['inline_data']['data']) : 0;
            }
            $parts_debug["part_$i"] = $info;
        }

        VTT_Debug::log('WARN', 'Gemini respondió 200 pero sin imagen.', [
            'finish_reason'    => $finish_reason,
            'parts_count'      => count($parts),
            'candidates_count' => count($json['candidates'] ?? []),
            'safety_ratings'   => $json['candidates'][0]['safetyRatings'] ?? [],
            'prompt_feedback'  => $json['promptFeedback'] ?? null,
            'parts_debug'      => $parts_debug,
            'raw_candidate'    => array_diff_key($json['candidates'][0] ?? [], ['content' => '']),
        ]);

        return new WP_Error('no_image', 'Gemini no devolvió una imagen.');
    }

    private static function get_default_prompt()
    {
        return 'You are a photorealistic virtual try-on AI.

You will receive two images:
1. PERSON photo: the first inline image. This is the customer who wants to try on the clothing item.
2. GARMENT photo: the second inline image. This is the clothing item to be worn (it could be a t-shirt, shirt, pants, jacket, dress, or any other garment).

Your task:
- Generate a single photorealistic image of the PERSON wearing the GARMENT.
- Preserve EXACTLY the person\'s: face, facial features, skin tone, hair, body shape, body proportions, and physique. The person must look identical to the original photo.
- Preserve EXACTLY the garment\'s: colors, print, graphics, text, patterns, cut, and design — do not alter, simplify, or reinterpret them in any way.
- Fit the garment naturally onto the person\'s body according to its type (top, bottom, full-body, etc.), with realistic draping, wrinkles, folds, and shadows.
- Match the lighting and shadows of the garment to the lighting conditions in the person\'s photo.
- Keep the person\'s pose and background identical to the original photo.
- Do NOT alter the person\'s face, body shape, or physique in any way.
- Do NOT add, remove, or modify any clothing item beyond what is shown in the garment photo.
- Output only the final composite image, nothing else.';
    }
}

add_action('wp_ajax_vtt_generate',        ['VTT_API', 'handle_request']);
add_action('wp_ajax_nopriv_vtt_generate', ['VTT_API', 'handle_request']);
