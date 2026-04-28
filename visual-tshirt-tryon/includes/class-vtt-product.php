<?php
if (! defined('ABSPATH')) exit;

class VTT_Product
{

    public static function validate($product_id)
    {
        if (empty($product_id) || ! is_numeric($product_id)) {
            VTT_Debug::log('ERROR', 'product_id inválido o vacío.', ['product_id' => $product_id]);
            wp_send_json(['success' => false, 'message' => __('Producto no especificado.', 'virtual-tshirt-tryon')], 400);
        }

        $product = wc_get_product((int) $product_id);
        if (! $product) {
            VTT_Debug::log('ERROR', 'Producto no encontrado en WooCommerce.', ['product_id' => $product_id]);
            wp_send_json(['success' => false, 'message' => __('Producto no encontrado.', 'virtual-tshirt-tryon')], 404);
        }

        // Verificar categoría principal o cualquier tipo de probador
        $is_enabled = false;

        $main_cat = get_option('vtt_category_slug', 'probador-virtual');
        if (has_term($main_cat, 'product_cat', $product->get_id())) {
            $is_enabled = true;
        }

        if (! $is_enabled) {
            $types = get_option('vtt_tryon_types', []);
            foreach ($types as $type) {
                if (! empty($type['category_slug']) && has_term($type['category_slug'], 'product_cat', $product->get_id())) {
                    $is_enabled = true;
                    break;
                }
            }
        }

        VTT_Debug::log('INFO', 'Verificando acceso al probador.', [
            'product_id'   => $product_id,
            'product_name' => $product->get_name(),
            'is_enabled'   => $is_enabled,
        ]);

        if (! $is_enabled) {
            VTT_Debug::log('ERROR', 'Producto no pertenece a ninguna categoría de probador.', ['product_id' => $product_id]);
            wp_send_json(['success' => false, 'message' => __('Este producto no tiene habilitado el probador virtual.', 'virtual-tshirt-tryon')], 403);
        }
    }

    /**
     * Devuelve el tipo de probador que corresponde al producto, o null si no hay.
     */
    public static function get_tryon_type($product_id)
    {
        $types = get_option('vtt_tryon_types', []);
        if (empty($types) || ! is_array($types)) {
            return null;
        }
        foreach ($types as $type) {
            if (empty($type['category_slug'])) {
                continue;
            }
            if (has_term($type['category_slug'], 'product_cat', (int) $product_id)) {
                return $type;
            }
        }
        return null;
    }

    public static function get_image_base64($product_id)
    {
        $product = wc_get_product((int) $product_id);
        if (! $product) {
            VTT_Debug::log('ERROR', 'get_image_base64: producto no encontrado.', ['product_id' => $product_id]);
            return null;
        }

        $image_id = $product->get_image_id();
        VTT_Debug::log('INFO', 'Imagen principal del producto.', [
            'product_id' => $product_id,
            'image_id'   => $image_id,
            'has_image'  => ! empty($image_id),
        ]);

        if (! $image_id) {
            VTT_Debug::log('ERROR', 'El producto no tiene imagen principal asignada.', ['product_id' => $product_id]);
            return null;
        }

        $image_path = get_attached_file($image_id);
        VTT_Debug::log('INFO', 'Ruta del archivo de imagen.', [
            'image_id'   => $image_id,
            'image_path' => $image_path,
            'file_exists' => $image_path ? file_exists($image_path) : false,
        ]);

        if (! $image_path || ! file_exists($image_path)) {
            VTT_Debug::log('ERROR', 'Archivo de imagen no encontrado en disco.', ['image_path' => $image_path]);
            return null;
        }

        $mime    = mime_content_type($image_path);
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];

        VTT_Debug::log('INFO', 'Mime del archivo de imagen del producto.', [
            'mime'    => $mime,
            'allowed' => in_array($mime, $allowed, true),
        ]);

        if (! in_array($mime, $allowed, true)) {
            VTT_Debug::log('ERROR', 'Mime de imagen del producto no permitido.', ['mime' => $mime]);
            return null;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $raw = file_get_contents($image_path);
        if ($raw === false) {
            VTT_Debug::log('ERROR', 'No se pudo leer el archivo de imagen del producto.', ['image_path' => $image_path]);
            return null;
        }

        $size = strlen($raw);
        VTT_Debug::log('INFO', 'Imagen del producto leída y codificada.', [
            'size_bytes' => $size,
            'size_kb'    => round($size / 1024, 1),
            'mime'       => $mime,
        ]);

        return [
            'data' => base64_encode($raw),
            'mime' => $mime,
        ];
    }
}
