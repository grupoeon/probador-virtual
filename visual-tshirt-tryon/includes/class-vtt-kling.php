<?php
if (! defined('ABSPATH')) exit;

class VTT_Kling
{

    const FAL_MODEL  = 'fal-ai/kling-video/v3/standard/image-to-video';
    const FAL_QUEUE  = 'https://queue.fal.run/';

    // ── Headers ───────────────────────────────────────────────────────────────

    private static function post_headers(): array
    {
        return [
            'Authorization' => 'Key ' . get_option('vtt_fal_api_key', ''),
            'Content-Type'  => 'application/json',
        ];
    }

    private static function get_headers(): array
    {
        return [
            'Authorization' => 'Key ' . get_option('vtt_fal_api_key', ''),
        ];
    }

    private static function submit_url(): string
    {
        return self::FAL_QUEUE . self::FAL_MODEL;
    }

    private static function status_url(string $request_id): string
    {
        return self::FAL_QUEUE . self::FAL_MODEL . '/requests/' . rawurlencode($request_id) . '/status';
    }

    private static function result_url(string $request_id): string
    {
        return self::FAL_QUEUE . self::FAL_MODEL . '/requests/' . rawurlencode($request_id) . '/response';
    }

    // ── Enviar tarea de generación de video ───────────────────────────────────

    public static function handle_generate_video()
    {
        VTT_Debug::log('INFO', '─── Nueva solicitud vtt_generate_video (fal.ai) ───');

        check_ajax_referer('vtt_generate_nonce', 'nonce');
        VTT_Debug::log('INFO', 'Nonce verificado.');

        $product_id = absint($_POST['product_id'] ?? 0);
        $image_b64  = isset($_POST['image_b64'])  ? wp_unslash($_POST['image_b64'])                       : '';
        $image_mime = isset($_POST['image_mime']) ? sanitize_text_field(wp_unslash($_POST['image_mime'])) : 'image/png';

        VTT_Debug::log('INFO', 'Inputs recibidos.', [
            'product_id'       => $product_id,
            'image_mime'       => $image_mime,
            'image_b64_length' => strlen($image_b64),
            'image_b64_empty'  => empty($image_b64),
        ]);

        if (! $product_id || empty($image_b64)) {
            VTT_Debug::log('ERROR', 'Datos incompletos: product_id o image_b64 vacíos.');
            wp_send_json_error('Datos incompletos.');
        }

        $type = VTT_Product::get_tryon_type($product_id);
        VTT_Debug::log('INFO', 'Tipo de probador resuelto.', [
            'type_id'       => $type['id']           ?? null,
            'type_name'     => $type['name']         ?? 'ninguno',
            'video_enabled' => ! empty($type['video_enabled']),
        ]);

        if (! $type || empty($type['video_enabled'])) {
            VTT_Debug::log('ERROR', 'Video no habilitado para este tipo de prenda.');
            wp_send_json_error('Video no habilitado para este tipo de prenda.');
        }

        $api_key = get_option('vtt_fal_api_key', '');
        VTT_Debug::log('INFO', 'Verificando fal.ai API Key.', ['has_key' => ! empty($api_key)]);

        if (empty($api_key)) {
            VTT_Debug::log('ERROR', 'fal.ai API Key no configurada.');
            wp_send_json_error('fal.ai API Key no configurada. Configurála en Ajustes → Configuración.');
        }

        $prompt    = self::get_video_prompt();
        $image_url = 'data:' . $image_mime . ';base64,' . $image_b64;

        VTT_Debug::log('INFO', 'Preparando request a fal.ai.', [
            'endpoint'         => self::submit_url(),
            'model'            => self::FAL_MODEL,
            'prompt'           => $prompt,
            'image_mime'       => $image_mime,
            'image_url_length' => strlen($image_url),
        ]);

        $body = wp_json_encode([
            'start_image_url' => $image_url,
            'prompt'          => $prompt,
            'duration'        => 5,
            'cfg_scale'       => 0.5,
        ]);

        $response = wp_remote_post(self::submit_url(), [
            'headers' => self::post_headers(),
            'body'    => $body,
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            VTT_Debug::log('ERROR', 'wp_remote_post a fal.ai falló (error de red).', [
                'code'    => $response->get_error_code(),
                'message' => $response->get_error_message(),
            ]);
            wp_send_json_error($response->get_error_message());
        }

        $http_status = wp_remote_retrieve_response_code($response);
        $raw         = wp_remote_retrieve_body($response);
        $json        = json_decode($raw, true);

        VTT_Debug::log('INFO', 'Respuesta de fal.ai (submit).', [
            'http_status'    => $http_status,
            'request_id'     => $json['request_id'] ?? null,
            'status'         => $json['status']     ?? null,
            'json_decode_ok' => is_array($json),
        ]);

        if ($http_status !== 200 || empty($json['request_id'])) {
            $msg = $json['detail'] ?? $json['message'] ?? "HTTP $http_status";
            VTT_Debug::log('ERROR', 'fal.ai rechazó la tarea de video.', [
                'http_status' => $http_status,
                'detail'      => $msg,
                'raw_preview' => substr($raw, 0, 300),
            ]);
            wp_send_json_error("fal.ai: $msg");
        }

        $request_id = $json['request_id'];
        VTT_Debug::log('INFO', '✓ Tarea de video enviada a fal.ai.', [
            'request_id'   => $request_id,
            'status'       => $json['status']       ?? 'IN_QUEUE',
            'status_url'   => $json['status_url']   ?? '(none)',
            'response_url' => $json['response_url'] ?? '(none)',
            'all_keys'     => array_keys($json),
        ]);

        wp_send_json_success([
            'task_id'    => $request_id,
            'status_url' => $json['status_url']   ?? '',
            'result_url' => $json['response_url'] ?? '',
        ]);
    }

    // ── Consultar estado de la tarea ──────────────────────────────────────────

    public static function handle_check_video()
    {
        check_ajax_referer('vtt_generate_nonce', 'nonce');

        $task_id           = sanitize_text_field(wp_unslash($_POST['task_id']    ?? ''));
        $status_url_client = sanitize_text_field(wp_unslash($_POST['status_url'] ?? ''));
        $result_url_client = sanitize_text_field(wp_unslash($_POST['result_url'] ?? ''));

        if (empty($task_id)) {
            VTT_Debug::log('ERROR', 'vtt_check_video: task_id vacío.');
            wp_send_json_error('task_id requerido.');
        }

        $use_status_url = ! empty($status_url_client) ? $status_url_client : self::status_url($task_id);
        $use_result_url = ! empty($result_url_client) ? $result_url_client : self::result_url($task_id);

        VTT_Debug::log('INFO', 'Consultando estado de tarea fal.ai.', [
            'request_id' => $task_id,
            'status_url' => $use_status_url,
        ]);

        $api_key = get_option('vtt_fal_api_key', '');
        if (empty($api_key)) {
            VTT_Debug::log('ERROR', 'fal.ai API Key no configurada (check_video).');
            wp_send_json_error('fal.ai API Key no configurada.');
        }

        // 1. Consultar estado
        $status_resp = wp_remote_get($use_status_url, [
            'headers' => self::get_headers(),
            'timeout' => 15,
        ]);

        if (is_wp_error($status_resp)) {
            VTT_Debug::log('ERROR', 'wp_remote_get a fal.ai falló (status).', [
                'request_id' => $task_id,
                'code'       => $status_resp->get_error_code(),
                'message'    => $status_resp->get_error_message(),
            ]);
            wp_send_json_error($status_resp->get_error_message());
        }

        $status_http = wp_remote_retrieve_response_code($status_resp);
        $status_json = json_decode(wp_remote_retrieve_body($status_resp), true);
        $status      = $status_json['status'] ?? 'UNKNOWN';

        VTT_Debug::log('INFO', 'Estado de la tarea fal.ai.', [
            'request_id'  => $task_id,
            'http_status' => $status_http,
            'fal_status'  => $status,
            'queue_pos'   => $status_json['queue_position'] ?? null,
        ]);

        if ($status === 'FAILED') {
            $fail_msg = $status_json['error'] ?? $status_json['detail'] ?? 'Error desconocido en fal.ai';
            VTT_Debug::log('ERROR', 'La tarea de video falló en fal.ai.', [
                'request_id' => $task_id,
                'error'      => $fail_msg,
            ]);
            wp_send_json_error("fal.ai: $fail_msg");
        }

        if ($status !== 'COMPLETED') {
            VTT_Debug::log('INFO', 'Video aún en procesamiento.', [
                'request_id' => $task_id,
                'fal_status' => $status,
            ]);
            wp_send_json_success(['status' => 'processing']);
        }

        // 2. Estado COMPLETED → obtener resultado
        VTT_Debug::log('INFO', 'Estado COMPLETED. Obteniendo resultado...', [
            'request_id' => $task_id,
            'result_url' => $use_result_url,
        ]);

        $result_resp = wp_remote_get($use_result_url, [
            'headers' => self::get_headers(),
            'timeout' => 15,
        ]);

        if (is_wp_error($result_resp)) {
            VTT_Debug::log('ERROR', 'wp_remote_get a fal.ai falló (result).', [
                'request_id' => $task_id,
                'code'       => $result_resp->get_error_code(),
                'message'    => $result_resp->get_error_message(),
            ]);
            wp_send_json_error($result_resp->get_error_message());
        }

        $result_http = wp_remote_retrieve_response_code($result_resp);
        $raw         = wp_remote_retrieve_body($result_resp);
        $result_json = json_decode($raw, true);

        // Soportar tanto output.video_url como output.video.url
        $video_url = $result_json['output']['video_url']
                  ?? $result_json['output']['video']['url']
                  ?? $result_json['video']['url']
                  ?? $result_json['video_url']
                  ?? '';

        VTT_Debug::log('INFO', 'Resultado de fal.ai (result).', [
            'request_id'     => $task_id,
            'http_status'    => $result_http,
            'video_url'      => $video_url ?: '(vacío)',
            'output_keys'    => array_keys($result_json['output'] ?? $result_json ?? []),
            'json_decode_ok' => is_array($result_json),
        ]);

        if (empty($video_url)) {
            VTT_Debug::log('ERROR', 'fal.ai respondió COMPLETED pero sin video_url.', [
                'request_id'  => $task_id,
                'raw_preview' => substr($raw, 0, 400),
            ]);
            wp_send_json_error('El video fue generado pero no se pudo obtener la URL.');
        }

        VTT_Debug::log('INFO', '✓ Video generado con éxito.', [
            'request_id' => $task_id,
            'video_url'  => $video_url,
        ]);

        wp_send_json_success(['status' => 'done', 'video_url' => $video_url]);
    }

    // ── Prompt de video ───────────────────────────────────────────────────────

    private static function get_video_prompt(): string
    {
        return 'The person walks energetically and confidently toward the camera, '
             . 'then suddenly celebrates a soccer goal by raising both arms high and shouting with joy. '
             . 'Wearing the same outfit as in the reference image. '
             . 'Smooth realistic motion, cinematic quality.';
    }
}

add_action('wp_ajax_vtt_generate_video',        ['VTT_Kling', 'handle_generate_video']);
add_action('wp_ajax_nopriv_vtt_generate_video', ['VTT_Kling', 'handle_generate_video']);
add_action('wp_ajax_vtt_check_video',           ['VTT_Kling', 'handle_check_video']);
add_action('wp_ajax_nopriv_vtt_check_video',    ['VTT_Kling', 'handle_check_video']);
