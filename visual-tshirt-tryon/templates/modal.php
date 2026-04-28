<?php
// HTML del modal — solo estructura, sin JS ni CSS embebido
?>
<div id="vtt-modal" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Probador Virtual', 'virtual-tshirt-tryon'); ?>">
  <div class="vtt-container">

    <!-- Header -->
    <div class="vtt-header">
      <div class="vtt-header-title">
        <span class="vtt-header-icon">✦</span>
        <span><?php esc_html_e('Probador Virtual IA', 'virtual-tshirt-tryon'); ?></span>
      </div>
      <button type="button" class="vtt-close" aria-label="<?php esc_attr_e('Cerrar', 'virtual-tshirt-tryon'); ?>">
        <svg width="18" height="18" viewBox="0 0 18 18" fill="none">
          <path d="M1 1l16 16M17 1L1 17" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
        </svg>
      </button>
    </div>

    <!-- Step indicator -->
    <div class="vtt-steps-bar">
      <div class="vtt-step-dot active" data-step="1"></div>
      <div class="vtt-step-line"></div>
      <div class="vtt-step-dot" data-step="2"></div>
      <div class="vtt-step-line"></div>
      <div class="vtt-step-dot" data-step="3"></div>
      <div class="vtt-step-line"></div>
      <div class="vtt-step-dot" data-step="4"></div>
    </div>

    <!-- Paso 1: Instrucciones -->
    <?php
    // $vtt_current_type viene del include context en vtt_show_tryon_button()
    $vtt_type_instructions = (! empty($vtt_current_type['instructions']) && is_array($vtt_current_type['instructions']))
      ? $vtt_current_type['instructions']
      : [];

    $vtt_default_instructions = [
      ['icon' => '📸', 'text' => __('Foto de frente, de la cintura para arriba', 'virtual-tshirt-tryon'), 'neg' => false],
      ['icon' => '💡', 'text' => __('Buena iluminación, sin contraluz', 'virtual-tshirt-tryon'),           'neg' => false],
      ['icon' => '🧍', 'text' => __('Postura recta, mirando a la cámara', 'virtual-tshirt-tryon'),         'neg' => false],
      ['icon' => '✕',  'text' => __('Sin desnudez ni contenido inapropiado', 'virtual-tshirt-tryon'),      'neg' => true],
      ['icon' => '✕',  'text' => __('No uses fotos de otras personas', 'virtual-tshirt-tryon'),            'neg' => true],
    ];
    ?>
    <div id="vtt-step-1" class="vtt-step">
      <h2 class="vtt-title"><?php esc_html_e('Antes de empezar', 'virtual-tshirt-tryon'); ?></h2>
      <p class="vtt-subtitle"><?php esc_html_e('Seguí estas indicaciones para obtener el mejor resultado.', 'virtual-tshirt-tryon'); ?></p>
      <ul class="vtt-checklist">
        <?php if (! empty($vtt_type_instructions)) : ?>
          <?php foreach ($vtt_type_instructions as $instr) : ?>
            <li>
              <span class="vtt-check-icon">✦</span>
              <span><?php echo esc_html($instr); ?></span>
            </li>
          <?php endforeach; ?>
        <?php else : ?>
          <?php foreach ($vtt_default_instructions as $instr) : ?>
            <li>
              <span class="vtt-check-icon<?php echo $instr['neg'] ? ' vtt-check-no' : ''; ?>"><?php echo esc_html($instr['icon']); ?></span>
              <span><?php echo esc_html($instr['text']); ?></span>
            </li>
          <?php endforeach; ?>
        <?php endif; ?>
      </ul>
      <p id="vtt-tries-counter" class="vtt-tries-text"></p>
      <button type="button" class="vtt-btn vtt-btn-primary" id="vtt-step1-next">
        <?php esc_html_e('Continuar', 'virtual-tshirt-tryon'); ?>
        <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
          <path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
      </button>
    </div>

    <!-- Paso 2: Captura o subida -->
    <div id="vtt-step-2" class="vtt-step">
      <h2 class="vtt-title"><?php esc_html_e('Tu foto', 'virtual-tshirt-tryon'); ?></h2>
      <p class="vtt-subtitle"><?php esc_html_e('Usá la cámara o subí una foto desde tu dispositivo.', 'virtual-tshirt-tryon'); ?></p>

      <div class="vtt-photo-options">
        <label class="vtt-option-btn-primary" style="cursor:pointer;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
          <?php esc_html_e('Subir foto', 'virtual-tshirt-tryon'); ?>
          <input type="file" id="vtt-upload-photo" accept="image/jpeg,image/png,image/webp" style="display:none;" />
        </label>
        <div class="vtt-option-divider"><span><?php esc_html_e('o', 'virtual-tshirt-tryon'); ?></span></div>
        <button type="button" class="vtt-option-btn-secondary" id="vtt-use-camera">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
            <circle cx="12" cy="13" r="4" stroke="currentColor" stroke-width="1.5" />
          </svg>
          <?php esc_html_e('Usar cámara', 'virtual-tshirt-tryon'); ?>
        </button>
      </div>

      <div id="vtt-camera-preview" style="display:none;">
        <video id="vtt-video" autoplay playsinline class="vtt-video"></video>
        <button type="button" class="vtt-btn vtt-btn-primary" id="vtt-capture-photo">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="1.5" />
            <circle cx="12" cy="12" r="4" fill="currentColor" />
          </svg>
          <?php esc_html_e('Capturar', 'virtual-tshirt-tryon'); ?>
        </button>
      </div>

      <div id="vtt-photo-preview" style="display:none;">
        <div class="vtt-preview-wrap">
          <img id="vtt-preview-img" src="" alt="Preview" class="vtt-preview-img" />
          <div class="vtt-preview-badge"><?php esc_html_e('Vista previa', 'virtual-tshirt-tryon'); ?></div>
        </div>
        <div class="vtt-btn-row">
          <button type="button" class="vtt-btn vtt-btn-ghost" id="vtt-change-photo"><?php esc_html_e('Cambiar foto', 'virtual-tshirt-tryon'); ?></button>
          <button type="button" class="vtt-btn vtt-btn-primary" id="vtt-step2-next">
            <?php esc_html_e('Generar ', 'virtual-tshirt-tryon'); ?>
            <span class="vtt-sparkle">✦</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Paso 3: Procesando -->
    <?php $vtt_loader_img = get_option('vtt_loader_image_url', ''); ?>
    <div id="vtt-step-3" class="vtt-step vtt-step-loading">
      <div class="vtt-ai-loader">
        <?php if (! empty($vtt_loader_img)) : ?>
          <img src="<?php echo esc_url($vtt_loader_img); ?>" class="vtt-loader-custom-img" alt="" />
        <?php else : ?>
          <div class="vtt-loader-ring"></div>
          <span class="vtt-loader-icon">✦</span>
        <?php endif; ?>
      </div>
      <p class="vtt-loading-title"><?php esc_html_e('Generando tu look...', 'virtual-tshirt-tryon'); ?></p>
      <p class="vtt-loading-sub"><?php esc_html_e('Estamos procesando tu imagen. Puede tardar hasta 30 segundos.', 'virtual-tshirt-tryon'); ?></p>
      <div class="vtt-loading-dots"><span></span><span></span><span></span></div>
    </div>

    <!-- Paso 4: Resultado -->
    <div id="vtt-step-4" class="vtt-step">
      <div class="vtt-result-layout">

        <!-- Columna izquierda: imagen -->
        <div class="vtt-result-col-img">
          <div class="vtt-result-wrap">
            <img id="vtt-result-img" src="" alt="Resultado" class="vtt-result-img" />
            <div class="vtt-result-glow"></div>
          </div>
        </div>

        <!-- Columna derecha: acciones -->
        <div class="vtt-result-col-actions">
          <h2 class="vtt-title"><?php esc_html_e('¡Tu nuevo look!', 'virtual-tshirt-tryon'); ?></h2>
          <p class="vtt-subtitle"><?php esc_html_e('Así te vería con esta prenda.', 'virtual-tshirt-tryon'); ?></p>

          <div class="vtt-result-actions">
            <a id="vtt-download-img" class="vtt-btn vtt-btn-primary" download style="display:none;">
              <svg width="15" height="15" viewBox="0 0 16 16" fill="none">
                <path d="M8 2v8M4 7l4 4 4-4M2 13h12" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
              <?php esc_html_e('Descargar', 'virtual-tshirt-tryon'); ?>
            </a>
            <button type="button" class="vtt-btn vtt-btn-ghost" id="vtt-try-again"><?php esc_html_e('Intentar de nuevo', 'virtual-tshirt-tryon'); ?></button>
          </div>

          <?php if (! empty($vtt_current_type['video_enabled'])) : ?>
          <div id="vtt-video-section">
            <div id="vtt-video-generate-wrap">
              <div style="border-top:1px solid var(--vtt-border);margin-top:.9rem;padding-top:.9rem;">
                <button type="button" id="vtt-generate-video-btn" class="vtt-btn vtt-btn-primary" style="width:100%;">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" style="flex-shrink:0;">
                    <polygon points="5 3 19 12 5 21 5 3" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" fill="currentColor" />
                  </svg>
                  <?php esc_html_e('Generar video', 'virtual-tshirt-tryon'); ?>
                </button>
                <p style="margin:.35rem 0 0;font-size:.68rem;color:var(--vtt-muted);text-align:center;line-height:1.4;">
                  <?php esc_html_e('5 seg: caminás y festejás el gol con la prenda', 'virtual-tshirt-tryon'); ?>
                </p>
              </div>
            </div>
            <div id="vtt-video-loading" style="display:none;text-align:center;padding:.9rem 0;">
              <div class="vtt-loader-ring" style="width:32px;height:32px;position:relative;margin:0 auto;"></div>
              <p style="font-size:.8rem;font-weight:600;color:var(--vtt-text);margin:.6rem 0 .2rem;"><?php esc_html_e('Generando video...', 'virtual-tshirt-tryon'); ?></p>
              <p style="font-size:.68rem;color:var(--vtt-muted);margin:0;"><?php esc_html_e('Hasta 2 min. No cierres el modal.', 'virtual-tshirt-tryon'); ?></p>
              <div class="vtt-loading-dots" style="margin-top:.6rem;"><span></span><span></span><span></span></div>
            </div>
          </div>
          <?php endif; ?>

        </div><!-- .vtt-result-col-actions -->
      </div><!-- .vtt-result-layout -->

      <?php if (! empty($vtt_current_type['video_enabled'])) : ?>
      <!-- Video resultado — ancho completo, debajo del layout de dos columnas -->
      <div id="vtt-video-result" class="vtt-video-fullwidth" style="display:none;">
        <div class="vtt-video-player-wrap">
          <video id="vtt-result-video" controls playsinline></video>
        </div>
        <a id="vtt-download-video" class="vtt-btn vtt-btn-ghost vtt-video-download-btn" download="video-look.mp4">
          <svg width="14" height="14" viewBox="0 0 16 16" fill="none">
            <path d="M8 2v8M4 7l4 4 4-4M2 13h12" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
          <?php esc_html_e('Descargar video', 'virtual-tshirt-tryon'); ?>
        </a>
      </div>
      <p id="vtt-video-error" style="display:none;color:#f87171;font-size:.8rem;text-align:center;margin-top:.75rem;"></p>
      <?php endif; ?>

    </div>

    <!-- Footer -->
    <div class="vtt-footer">
      <span class="vtt-footer-privacy"><?php esc_html_e('No almacenamos ninguna imagen. Tus fotos se procesan en tiempo real.', 'virtual-tshirt-tryon'); ?></span>
      <span class="vtt-footer-sep">·</span>
      <?php esc_html_e('Creado por', 'virtual-tshirt-tryon'); ?>
      <a href="https://grupoeon.com.ar/?utm_source=probador-virtual&utm_medium=plugin&utm_campaign=footer" target="_blank" rel="noopener noreferrer" class="vtt-footer-link">Grupo EON</a>
    </div>

  </div>
</div>