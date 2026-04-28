<?php
/*
Plugin Name: virtual T-Shirt TryOn
Description: Probador virtual de remeras con IA para WooCommerce.
Version: 1.0.0
Author: Tu Nombre
Text Domain: virtual-tshirt-tryon
*/

if (! defined('ABSPATH')) exit; // Exit if accessed directly

// Definir constantes
if (! defined('VTT_PATH')) {
    define('VTT_PATH', plugin_dir_path(__FILE__));
}
if (! defined('VTT_URL')) {
    define('VTT_URL', plugin_dir_url(__FILE__));
}

// Cargar archivos principales
define('VTT_INC', VTT_PATH . 'includes/');
require_once VTT_INC . 'class-vtt-debug.php';
require_once VTT_INC . 'class-vtt-api.php';
require_once VTT_INC . 'class-vtt-security.php';
require_once VTT_INC . 'class-vtt-product.php';
require_once VTT_INC . 'class-vtt-kling.php';
require_once VTT_INC . 'class-vtt-product-images.php';

// Admin settings
require_once VTT_PATH . 'admin/settings-page.php';

// Hooks de activación/desactivación/desinstalación
register_activation_hook(__FILE__, 'vtt_activate');
register_deactivation_hook(__FILE__, 'vtt_deactivate');
register_uninstall_hook(__FILE__, 'vtt_uninstall');

function vtt_activate()
{
    // Opciones por defecto
    add_option('vtt_gemini_api_key', '');
    add_option('vtt_category_slug', 'probador-virtual');
    add_option('vtt_rate_limit', 5);
    add_option('vtt_debug_mode', 0);
    add_option('vtt_color_primary', '#060D2F');
    add_option('vtt_color_accent', '#0058E6');
    add_option('vtt_loader_image_url', '');
    add_option('vtt_tryon_types', []);

    // Crear categoría "probador-virtual" si no existe
    if (! term_exists('probador-virtual', 'product_cat')) {
        wp_insert_term(
            __('Probador virtual', 'virtual-tshirt-tryon'),
            'product_cat',
            [
                'description' => __('Productos con probador virtual de remeras IA', 'virtual-tshirt-tryon'),
                'slug'        => 'probador-virtual',
            ]
        );
    }
}
function vtt_deactivate()
{
    // Nada especial
}
function vtt_uninstall()
{
    delete_option('vtt_gemini_api_key');
    delete_option('vtt_category_slug');
    delete_option('vtt_rate_limit');
    delete_option('vtt_debug_mode');
    delete_option('vtt_color_primary');
    delete_option('vtt_color_accent');
    delete_option('vtt_loader_image_url');
    delete_option('vtt_tryon_types');
    delete_option(VTT_Debug::OPTION_KEY);
}

// ─── Helpers de color ────────────────────────────────────────────────────────
function vtt_hex_to_rgb($hex)
{
    $hex = ltrim($hex, '#');
    return [
        hexdec(substr($hex, 0, 2)),
        hexdec(substr($hex, 2, 2)),
        hexdec(substr($hex, 4, 2)),
    ];
}

function vtt_hex_lighten($hex, $pct)
{
    [$r, $g, $b] = vtt_hex_to_rgb($hex);
    $r = min(255, (int) ($r + (255 - $r) * ($pct / 100)));
    $g = min(255, (int) ($g + (255 - $g) * ($pct / 100)));
    $b = min(255, (int) ($b + (255 - $b) * ($pct / 100)));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

function vtt_hex_darken($hex, $pct)
{
    [$r, $g, $b] = vtt_hex_to_rgb($hex);
    $r = max(0, (int) ($r * (1 - $pct / 100)));
    $g = max(0, (int) ($g * (1 - $pct / 100)));
    $b = max(0, (int) ($b * (1 - $pct / 100)));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

// ─── Inyectar CSS variables personalizadas ───────────────────────────────────
add_action('wp_head', 'vtt_inject_css_vars');
function vtt_inject_css_vars()
{
    if (! is_product()) return;

    $primary = get_option('vtt_color_primary', '#060D2F');
    $accent  = get_option('vtt_color_accent',  '#0058E6');

    if (! preg_match('/^#[0-9a-fA-F]{6}$/', $primary)) $primary = '#060D2F';
    if (! preg_match('/^#[0-9a-fA-F]{6}$/', $accent))  $accent  = '#0058E6';

    $surface   = vtt_hex_lighten($primary, 6);
    $surface2  = vtt_hex_lighten($primary, 12);
    $accent_lt = vtt_hex_lighten($accent, 22);
    $accent_dk = vtt_hex_darken($accent, 25);
    [$ar, $ag, $ab] = vtt_hex_to_rgb($accent);

    echo '<style id="vtt-custom-vars">:root{'
        . '--vtt-bg:'       . esc_attr($primary)   . ';'
        . '--vtt-surface:'  . esc_attr($surface)   . ';'
        . '--vtt-surface2:' . esc_attr($surface2)  . ';'
        . '--vtt-border:rgba(' . $ar . ',' . $ag . ',' . $ab . ',0.3);'
        . '--vtt-purple:'    . esc_attr($accent)    . ';'
        . '--vtt-purple-lt:' . esc_attr($accent_lt) . ';'
        . '--vtt-purple-dk:' . esc_attr($accent_dk) . ';'
        . '--vtt-glow:rgba(' . $ar . ',' . $ag . ',' . $ab . ',0.35);'
        . '}</style>' . "\n";
}

// ─── Media library en la página de ajustes ───────────────────────────────────
add_action('admin_enqueue_scripts', 'vtt_enqueue_admin_assets');
function vtt_enqueue_admin_assets($hook)
{
    if (strpos($hook, 'vtt-settings') === false) return;
    wp_enqueue_media();
}

// Cargar scripts y estilos frontend
add_action('wp_enqueue_scripts', 'vtt_enqueue_assets');
function vtt_enqueue_assets()
{
    if (is_product()) {
        wp_enqueue_style('vtt-frontend', VTT_URL . 'assets/css/vtt-frontend.css', [], '1.0.0');
        wp_enqueue_script('vtt-frontend', VTT_URL . 'assets/js/vtt-frontend.js', ['jquery'], '1.0.0', true);
        // Localizar datos para JS
        $product_id  = get_queried_object_id();
        $tryon_type  = VTT_Product::get_tryon_type($product_id);

        wp_localize_script('vtt-frontend', 'vttData', [
            'ajaxUrl'        => admin_url('admin-ajax.php'),
            'nonce'          => wp_create_nonce('vtt_generate_nonce'),
            'productId'      => $product_id,
            'remainingTries' => VTT_Security::get_remaining_tries(),
            'rateLimit'      => absint(get_option('vtt_rate_limit', 5)),
            'tryonType'      => $tryon_type ? [
                'id'           => $tryon_type['id']           ?? '',
                'name'         => $tryon_type['name']         ?? '',
                'videoEnabled' => ! empty($tryon_type['video_enabled']),
            ] : null,
        ]);
    }
}

// Mostrar botón en productos de la categoría (principal o cualquier tipo)
add_action('woocommerce_after_add_to_cart_button', 'vtt_show_tryon_button');
function vtt_show_tryon_button()
{
    global $product;

    $pid = $product->get_id();

    // Verificar categoría principal
    $main_cat   = get_option('vtt_category_slug', 'probador-virtual');
    $has_main   = has_term($main_cat, 'product_cat', $pid);

    // Verificar si pertenece a algún tipo de probador
    $vtt_current_type = VTT_Product::get_tryon_type($pid);

    if (! $has_main && ! $vtt_current_type) {
        return;
    }

    include VTT_PATH . 'templates/modal.php';
    echo '<div class="vtt-open-wrapper"><button id="vtt-open-btn" class="vtt-btn" type="button" data-product-id="' . esc_attr($pid) . '">✦ ' . esc_html__('Probador Virtual IA', 'virtual-tshirt-tryon') . '</button></div>';
}
