(function ($) {
  'use strict';

  var productId  = 0;
  var imageUrl   = '';
  var generating = false;

  $(function () {
    var $generator = $('#vtt-img-generator');
    if (! $generator.length) return;
    productId = parseInt($generator.data('product-id'), 10);

    // imagen principal ya cargada
    var $preview = $('#vtt-ig-preview-img');
    if ($preview.length && $preview.attr('src')) {
      imageUrl = $preview.data('full') || $preview.attr('src');
    }

    // ── Selector de imagen (WP Media) ────────────────────────────────────────
    $('#vtt-ig-select-btn, #vtt-ig-preview-empty').on('click', function () {
      var frame = wp.media({
        title:    'Seleccionar imagen de referencia',
        button:   { text: 'Usar esta imagen' },
        multiple: false,
        library:  { type: 'image' },
      });
      frame.on('select', function () {
        var att   = frame.state().get('selection').first().toJSON();
        imageUrl  = att.url;
        var thumb = (att.sizes && att.sizes.medium) ? att.sizes.medium.url : att.url;
        $('#vtt-ig-preview-img').attr('src', thumb).attr('data-full', att.url).show();
        $('#vtt-ig-preview-empty').hide();
      });
      frame.open();
    });

    // ── Generar ──────────────────────────────────────────────────────────────
    $('#vtt-ig-gen-btn').on('click', function () {
      if (generating) return;
      if (! imageUrl) {
        alert('Primero seleccioná una imagen de referencia.');
        return;
      }

      var style = $('input[name="vtt_ig_style"]:checked').val() || 'lifestyle';
      var count = parseInt($('#vtt-ig-count').val(), 10) || 4;

      generating = true;
      setGenBtn(true);
      buildGrid(count);
      $('#vtt-ig-results').show();

      // Lanzar N pedidos independientes, uno por imagen
      var pending = count;
      for (var i = 0; i < count; i++) {
        generateOne(i, style, function () {
          pending--;
          if (pending <= 0) {
            generating = false;
            setGenBtn(false);
          }
        });
      }
    });
  });

  // ── Generar una imagen individual ─────────────────────────────────────────

  function generateOne(index, style, onDone) {
    $.ajax({
      url:      vttImgData.ajaxUrl,
      method:   'POST',
      dataType: 'json',
      timeout:  130000, // 130 s (Gemini puede tardar hasta 2 min)
      data: {
        action:          'vtt_gen_product_img',
        product_id:      productId,
        image_url:       imageUrl,
        style:           style,
        variation_index: index,
        nonce:           vttImgData.nonce,
      },
      success: function (resp) {
        if (resp.success) {
          setCardDone(index, resp.data.image_b64, resp.data.mime);
        } else {
          setCardError(index, resp.data || 'Error al generar.');
        }
        onDone();
      },
      error: function (xhr) {
        var msg = xhr.status === 0 ? 'Tiempo de espera agotado.' : 'Error de red.';
        setCardError(index, msg);
        onDone();
      },
    });
  }

  // ── Grid ──────────────────────────────────────────────────────────────────

  function buildGrid(count) {
    var $grid = $('#vtt-ig-grid').empty();
    for (var i = 0; i < count; i++) {
      $grid.append(
        '<div class="vtt-ig-card" id="vtt-card-' + i + '">' +
          '<div class="vtt-ig-card-img-wrap">' +
            '<div class="vtt-ig-card-loader">' +
              '<div class="vtt-ig-spinner"></div>' +
              '<span>Generando...</span>' +
            '</div>' +
          '</div>' +
          '<div class="vtt-ig-card-footer" style="display:none;"></div>' +
        '</div>'
      );
    }
  }

  function setCardDone(index, b64, mime) {
    var src   = 'data:' + mime + ';base64,' + b64;
    var $card = $('#vtt-card-' + index);
    $card.find('.vtt-ig-card-img-wrap').html('<img src="' + escAttr(src) + '" alt="Generada" />');
    var $footer = $card.find('.vtt-ig-card-footer').show();
    $footer.html(
      '<button class="vtt-ig-card-btn primary" data-b64="' + escAttr(b64) + '" data-mime="' + escAttr(mime) + '" data-action="gallery">' +
        '<svg width="11" height="11" viewBox="0 0 16 16" fill="none"><path d="M8 2v8M4 7l4 4 4-4M2 13h12" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/></svg>' +
        ' Agregar a galería' +
      '</button>' +
      '<button class="vtt-ig-card-btn secondary" data-b64="' + escAttr(b64) + '" data-mime="' + escAttr(mime) + '" data-action="main">' +
        'Imagen principal' +
      '</button>'
    );
    $footer.find('.vtt-ig-card-btn').on('click', function () {
      sideloadImage($(this).data('b64'), $(this).data('mime'), $(this).data('action'), $footer);
    });
  }

  function setCardError(index, msg) {
    var $card = $('#vtt-card-' + index);
    $card.find('.vtt-ig-card-img-wrap').html(
      '<div class="vtt-ig-card-error">⚠ ' + escHtml(msg) + '</div>'
    );
  }

  // ── Guardar imagen en WP ──────────────────────────────────────────────────

  function sideloadImage(b64, mime, action, $footer) {
    $footer.find('.vtt-ig-card-btn').prop('disabled', true).first().text('Guardando...');

    $.ajax({
      url:      vttImgData.ajaxUrl,
      method:   'POST',
      dataType: 'json',
      timeout:  60000,
      data: {
        action:     'vtt_sideload_product_img',
        product_id: productId,
        image_b64:  b64,
        mime:       mime,
        img_action: action,
        nonce:      vttImgData.nonce,
      },
      success: function (resp) {
        if (resp.success) {
          var label = action === 'main' ? '✓ Imagen principal actualizada' : '✓ Agregada a la galería';
          $footer.html('<p style="font-size:.72rem;color:#16a34a;text-align:center;margin:0;padding:.4rem 0;">' + label + '</p>');
        } else {
          $footer.find('.vtt-ig-card-btn').prop('disabled', false);
          alert(resp.data || 'Error al guardar.');
        }
      },
      error: function () {
        $footer.find('.vtt-ig-card-btn').prop('disabled', false);
        alert('Error de red al guardar la imagen.');
      },
    });
  }

  // ── Utils ─────────────────────────────────────────────────────────────────

  function setGenBtn(disabled) {
    var $btn = $('#vtt-ig-gen-btn');
    if (disabled) {
      $btn.prop('disabled', true).html(
        '<span class="vtt-ig-spinner" style="width:15px;height:15px;display:inline-block;vertical-align:middle;border-width:2px;"></span> Generando...'
      );
    } else {
      $btn.prop('disabled', false).html(
        '<svg width="16" height="16" viewBox="0 0 24 24" fill="none">' +
          '<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" fill="currentColor"/>' +
        '</svg> Generar imágenes con IA'
      );
    }
  }

  function escAttr(str) {
    return String(str).replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function escHtml(str) {
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

})(jQuery);
