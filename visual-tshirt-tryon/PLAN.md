# Plan de Implementación — Visual TryOn Plugin

## Resumen de features a desarrollar

1. Configurar colores del popup desde el admin
2. Loader reemplazable por imagen personalizada
3. No scrollear el fondo cuando el popup está activo
4. Botón "Probador Virtual" no fullsize
5. Sistema de Tipos de Probador por categoría (instrucciones + prompt por categoría)
6. Generación de video (Kling / FAL) configurable por tipo
7. Fix "GrupoEon" → "Grupo EON" con UTM en el enlace
8. Corregir tamaño de botones "Subir foto" y "Usar cámara"
9. Botón de compartir con múltiples canales
10. Aclaración de privacidad (no guardamos imágenes)
11. Mostrar cuántas pruebas le quedan al usuario

---

## Fase 1 — Quick Fixes (Visual / UI)

Sin cambios de arquitectura, ediciones directas en archivos existentes.

| # | Tarea | Archivos |
|---|-------|---------|
| 1.1 | **Body no scrollea** cuando el modal está abierto — agregar `overflow: hidden` al `<body>` al abrir el modal y removerlo al cerrar | `assets/js/vtt-frontend.js`, `assets/css/vtt-frontend.css` |
| 1.2 | **Botón "Probador Virtual" no fullsize** — cambiar de `width: 100%` a `width: auto / display: inline-flex` | `assets/css/vtt-frontend.css`, `visual-tshirt-tryon.php` |
| 1.3 | **Corregir tamaño botones** — "Subir foto" más prominente (primary), "Usar cámara" más chico (secondary/ghost) | `assets/css/vtt-frontend.css`, `templates/modal.php` |
| 1.4 | **"GrupoEon" → "Grupo EON"** con UTM en el enlace: `?utm_source=visual-tryon&utm_medium=plugin&utm_campaign=footer` | `templates/modal.php` |
| 1.5 | **Aclaración de privacidad** — agregar texto en el footer del modal: "No almacenamos ninguna imagen. Tus fotos se procesan en tiempo real y no quedan guardadas." | `templates/modal.php` |
| 1.6 | **Contador de pruebas restantes** — mostrar "Te quedan X pruebas hoy" en el modal, calculado en base al rate limit actual del usuario | `assets/js/vtt-frontend.js`, `includes/class-vtt-api.php` |

---

## Fase 2 — Admin: Colores + Loader personalizable

### Qué se agrega al admin

- **Color picker primario** (fondo del modal) — por defecto `#060D2F`
- **Color picker de acento** (botones, bordes, step dots) — por defecto `#0058E6`
- **Upload de imagen de loader** (opcional — si no se sube, se usa el spinner CSS actual)

### Cómo funciona

- Guardar en `wp_options`: `vtt_color_primary`, `vtt_color_accent`, `vtt_loader_image_url`
- En `wp_head` inyectar un `<style>` inline con CSS variables sobreescritas:
  ```css
  :root {
    --vtt-bg: #060D2F;
    --vtt-purple: #0058E6;
  }
  ```
- Si hay imagen de loader → reemplaza el div `.vtt-loader-ring` por `<img>` animado con fade
- Si no hay imagen → spinner CSS existente

### Archivos

| Archivo | Cambio |
|---------|--------|
| `admin/settings-page.php` | Nueva sección "Apariencia" con color pickers y media upload |
| `visual-tshirt-tryon.php` | Hook `wp_head` para inyectar CSS variables |
| `templates/modal.php` | Loader condicional (imagen vs. spinner CSS) |

---

## Fase 3 — Sistema de Tipos de Probador por Categoría

### Concepto

Crear **Tipos de Probador Virtual** desde el admin. Cada tipo es una configuración completa (instrucciones + prompt de IA) que se asigna a productos vía categorías de WooCommerce.

**Ejemplo:**
```
Tipo: Shorts y Pantalones
  → Categoría WC: probador-virtual-short
  → Instrucciones:
      1. Párate de frente con buena iluminación
      2. Asegurate de que se vean tus piernas completas
      3. Fondo claro o neutro
  → Prompt IA: "Generate a photorealistic virtual try-on of shorts/pants.
                Preserve the person's full legs, posture and skin tone..."
  → Video habilitado: ✓

Tipo: Gorras
  → Categoría WC: probador-virtual-gorra
  → Instrucciones:
      1. Foto del cuello para arriba
      2. Mirá directo a la cámara
      3. Sin sombreros ni accesorios
  → Prompt IA: "Generate a photorealistic virtual try-on of a cap.
                Focus on the head area, preserve facial features..."
  → Video habilitado: ✗
```

### Estructura de datos

Opción `vtt_tryon_types` en `wp_options` como array serializado:

```json
[
  {
    "id": "abc123",
    "name": "Shorts y Pantalones",
    "category_slug": "probador-virtual-short",
    "instructions": [
      "Párate de frente con buena iluminación",
      "Asegurate de que se vean tus piernas completas"
    ],
    "prompt": "Generate a photorealistic try-on of shorts/pants...",
    "video_enabled": true
  },
  {
    "id": "def456",
    "name": "Gorras",
    "category_slug": "probador-virtual-gorra",
    "instructions": [
      "Foto del cuello para arriba",
      "Mirá directo a la cámara"
    ],
    "prompt": "Generate a photorealistic try-on of a cap...",
    "video_enabled": false
  }
]
```

### Flujo completo

1. Admin crea un tipo y le asigna un slug de categoría WooCommerce
2. Admin asigna esa categoría al producto en WooCommerce
3. Al cargar la página del producto, PHP detecta el tipo correspondiente
4. El tipo se pasa al JS via `wp_localize_script` (`vttData.tryonType`)
5. El modal renderiza las instrucciones del tipo en el Step 1
6. Al generar, se envía el `type_id` al backend y se usa el prompt del tipo

### Archivos y cambios

| Archivo | Cambio |
|---------|--------|
| `admin/settings-page.php` | Nueva sección "Tipos de Probador" con CRUD: crear, editar, eliminar tipos. Campos: nombre, slug de categoría, instrucciones (textarea), prompt (textarea), toggle de video |
| `includes/class-vtt-product.php` | Nuevo método `get_tryon_type($product_id)` — itera los tipos y busca cuál coincide con las categorías del producto |
| `visual-tshirt-tryon.php` | Pasar `vttData.tryonType` al JS (instrucciones, prompt, video_enabled, id) |
| `templates/modal.php` | Step 1 con contenedor vacío que JS llena dinámicamente con las instrucciones del tipo |
| `assets/js/vtt-frontend.js` | Renderizar instrucciones del tipo en step 1; enviar `type_id` en el request AJAX |
| `includes/class-vtt-api.php` | Si viene `type_id`, buscar el tipo y usar su prompt; sino usar el prompt base |

---

## Fase 4 — Generación de Video (Kling / FAL)

Solo disponible si el tipo de probador tiene `video_enabled: true`.

### Configuración en admin

- Selector de proveedor: **Kling** o **FAL**
- Campo para API key del proveedor seleccionado
- Configuración opcional de duración (3s / 5s / 10s)

### Flujo de usuario

```
Step 4 (imagen generada)
  → Botón "Generar Video" visible solo si video_enabled = true
  → Click → Step 5: loader de video (~30-60s) con mensaje "Generando tu video..."
  → Step 6: resultado con video player + botón de descarga
```

### Comparativa de providers

| | FAL | Kling |
|--|-----|-------|
| Integración | REST API simple | REST API con polling |
| Costo | Más económico | Mayor costo |
| Calidad | Buena | Muy alta |
| Latencia | ~15-30s | ~30-60s |

**Recomendación**: arrancar con **FAL** por simplicidad, agregar Kling como alternativa configurable.

### Archivos

| Archivo | Cambio |
|---------|--------|
| `admin/settings-page.php` | Sección "Video IA" con provider selector + API key |
| `includes/class-vtt-api.php` | Nuevo método `generate_video()` + acción `wp_ajax_vtt_generate_video` |
| `templates/modal.php` | Steps 5 y 6: loader de video y reproductor de resultado |
| `assets/js/vtt-frontend.js` | Lógica para mostrar botón de video y manejar steps 5-6 |

---

## Fase 5 — Botón Compartir

### Estrategia

Usar **Web Share API nativa** (`navigator.share`) donde esté disponible (móvil principalmente),
con fallback a un **menú dropdown custom** en desktop.

### Canales incluidos

- WhatsApp
- Twitter / X
- Facebook
- Telegram
- Descargar imagen
- Copiar imagen al portapapeles (`navigator.clipboard`)

### UI

- Botón "Compartir" en el Step 4 (resultado)
- Click → dropdown con íconos SVG inline (sin dependencia de FontAwesome)
- La imagen se convierte a Blob URL para compartir

### Archivos

| Archivo | Cambio |
|---------|--------|
| `templates/modal.php` | Botón share + estructura HTML del dropdown |
| `assets/js/vtt-frontend.js` | Lógica share: Web Share API + fallback dropdown custom |
| `assets/css/vtt-frontend.css` | Estilos del dropdown de compartir |

---

## Orden de implementación sugerido

```
Fase 1 — Quick Fixes           (~30 min)
Fase 2 — Colores + Loader      (~45 min)
Fase 3 — Tipos por categoría   (~2-3 horas) ← corazón del plugin
Fase 5 — Botón compartir       (~30 min)
Fase 4 — Video IA              (~2 horas)
```

---

## Estado actual

- [ ] Fase 1 — Quick Fixes
- [ ] Fase 2 — Admin: Colores + Loader
- [ ] Fase 3 — Tipos de Probador por Categoría
- [ ] Fase 4 — Generación de Video
- [ ] Fase 5 — Botón Compartir
