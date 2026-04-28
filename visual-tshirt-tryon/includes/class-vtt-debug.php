<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class VTT_Debug {

    const OPTION_KEY = 'vtt_debug_logs';
    const MAX_LOGS   = 100;

    /**
     * Registra un mensaje si el modo debug está activo.
     *
     * @param string $level   'INFO' | 'ERROR' | 'WARN'
     * @param string $message Mensaje descriptivo.
     * @param array  $context Datos extra opcionales (se serializa como JSON).
     */
    public static function log( $level, $message, $context = [] ) {
        if ( ! self::is_enabled() ) {
            return;
        }

        $logs = get_option( self::OPTION_KEY, [] );

        array_unshift( $logs, [
            'time'    => current_time( 'Y-m-d H:i:s' ),
            'level'   => strtoupper( $level ),
            'message' => $message,
            'context' => ! empty( $context ) ? wp_json_encode( $context ) : '',
        ] );

        // Mantener solo los últimos N registros
        $logs = array_slice( $logs, 0, self::MAX_LOGS );

        update_option( self::OPTION_KEY, $logs, false );
    }

    /**
     * Devuelve true si el modo debug está activado en ajustes.
     */
    public static function is_enabled() {
        return (bool) get_option( 'vtt_debug_mode', 0 );
    }

    /**
     * Borra todos los logs almacenados.
     */
    public static function clear() {
        update_option( self::OPTION_KEY, [], false );
    }
}

// AJAX: borrar logs desde el admin
add_action( 'wp_ajax_vtt_clear_logs', function () {
    check_ajax_referer( 'vtt_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Sin permisos.' );
    }
    VTT_Debug::clear();
    wp_send_json_success();
} );

// AJAX: activar/desactivar modo debug
add_action( 'wp_ajax_vtt_toggle_debug', function () {
    check_ajax_referer( 'vtt_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Sin permisos.' );
    }
    $enabled = isset( $_POST['enabled'] ) ? absint( $_POST['enabled'] ) : 0;
    update_option( 'vtt_debug_mode', $enabled ? 1 : 0 );
    wp_send_json_success( [ 'enabled' => (bool) get_option( 'vtt_debug_mode' ) ] );
} );
