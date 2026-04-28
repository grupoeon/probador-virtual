<?php
if (! defined('ABSPATH')) exit;

class VTT_Security
{

    public static function verify_nonce()
    {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        VTT_Debug::log('INFO', 'Verificando nonce...', ['nonce_present' => ! empty($nonce)]);

        if (! wp_verify_nonce($nonce, 'vtt_generate_nonce')) {
            VTT_Debug::log('ERROR', 'Nonce inválido. Petición rechazada.');
            wp_send_json(['success' => false, 'message' => __('Petición no autorizada.', 'virtual-tshirt-tryon')], 403);
        }

        VTT_Debug::log('INFO', 'Nonce válido.');
    }

    public static function validate_image($b64, $declared_mime)
    {
        $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp'];

        VTT_Debug::log('INFO', 'Validando imagen del usuario.', [
            'declared_mime'  => $declared_mime,
            'b64_length'     => strlen($b64),
        ]);

        if (! in_array($declared_mime, $allowed_mimes, true)) {
            VTT_Debug::log('ERROR', 'Mime declarado no permitido.', ['declared_mime' => $declared_mime]);
            wp_send_json(['success' => false, 'message' => __('Formato de imagen no permitido.', 'virtual-tshirt-tryon')], 400);
        }

        $decoded = base64_decode($b64, true);
        if ($decoded === false || strlen($decoded) === 0) {
            VTT_Debug::log('ERROR', 'Base64 inválido o vacío.');
            wp_send_json(['success' => false, 'message' => __('Imagen inválida.', 'virtual-tshirt-tryon')], 400);
        }

        $size_bytes = strlen($decoded);
        VTT_Debug::log('INFO', 'Base64 decodificado.', ['size_bytes' => $size_bytes, 'size_kb' => round($size_bytes / 1024, 1)]);

        if ($size_bytes > 5 * 1024 * 1024) {
            VTT_Debug::log('ERROR', 'Imagen supera el límite de 5 MB.', ['size_bytes' => $size_bytes]);
            wp_send_json(['success' => false, 'message' => __('La imagen supera el tamaño máximo permitido (5 MB).', 'virtual-tshirt-tryon')], 400);
        }

        $finfo     = new finfo(FILEINFO_MIME_TYPE);
        $real_mime = $finfo->buffer($decoded);

        VTT_Debug::log('INFO', 'Mime real detectado.', ['declared' => $declared_mime, 'real' => $real_mime]);

        if (! in_array($real_mime, $allowed_mimes, true)) {
            VTT_Debug::log('ERROR', 'Mime real no coincide con los permitidos.', ['real_mime' => $real_mime]);
            wp_send_json(['success' => false, 'message' => __('El contenido de la imagen no coincide con el formato declarado.', 'virtual-tshirt-tryon')], 400);
        }

        VTT_Debug::log('INFO', 'Imagen validada correctamente.', ['mime' => $real_mime]);
        return $real_mime;
    }

    public static function check_rate_limit()
    {
        $limit = (int) get_option('vtt_rate_limit', 5);
        $ip    = self::get_client_ip();
        $key   = 'vtt_rl_' . md5($ip);
        $count = (int) get_transient($key);

        VTT_Debug::log('INFO', 'Verificando rate limit.', [
            'ip'    => $ip,
            'count' => $count,
            'limit' => $limit,
        ]);

        if ($count >= $limit) {
            VTT_Debug::log('WARN', 'Rate limit alcanzado. Petición bloqueada.', [
                'ip'    => $ip,
                'count' => $count,
                'limit' => $limit,
            ]);
            wp_send_json([
                'success' => false,
                'message' => __('Has alcanzado el límite de uso por hora. Intentá más tarde.', 'virtual-tshirt-tryon'),
            ], 429);
        }

        set_transient($key, $count + 1, HOUR_IN_SECONDS);
        VTT_Debug::log('INFO', 'Rate limit OK. Contador incrementado.', [
            'ip'        => $ip,
            'new_count' => $count + 1,
            'limit'     => $limit,
        ]);
    }

    public static function get_remaining_tries()
    {
        $limit = absint(get_option('vtt_rate_limit', 5));
        $ip    = self::get_client_ip();
        $key   = 'vtt_rl_' . md5($ip);
        $count = (int) get_transient($key);
        return max(0, $limit - $count);
    }

    private static function get_client_ip()
    {
        return isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '0.0.0.0';
    }
}
