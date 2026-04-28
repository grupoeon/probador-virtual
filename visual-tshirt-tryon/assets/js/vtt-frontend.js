// JS para el modal del probador virtual

(function($){
let currentStep = 1;
let userPhoto = null;
let userPhotoMime = null;
let stream = null;
let generatedImageB64  = null;
let generatedImageMime = null;
let videoTaskId        = null;
let videoStatusUrl     = null;
let videoResultUrl     = null;
let videoCheckInterval = null;

function showStep(step) {
  currentStep = step;
  $('.vtt-step').hide();
  $('#vtt-step-' + step).show();
  $('.vtt-step-dot').each(function(){
    var s = parseInt($(this).data('step'));
    $(this).removeClass('active done');
    if (s === step) $(this).addClass('active');
    if (s < step)   $(this).addClass('done');
  });
}

function resetModal() {
  userPhoto          = null;
  userPhotoMime      = null;
  generatedImageB64  = null;
  generatedImageMime = null;
  videoTaskId        = null;
  videoStatusUrl     = null;
  videoResultUrl     = null;
  stopVideoPolling();

  if (stream) {
    stream.getTracks().forEach(t => t.stop());
    stream = null;
  }
  $('#vtt-camera-preview').hide();
  $('#vtt-photo-preview').hide();
  $('#vtt-preview-img').attr('src', '');
  $('#vtt-result-img').attr('src', '');
  $('#vtt-download-img').attr('href', '').hide();
  resetVideoSection();
}

// ── Video helpers ────────────────────────────────────────────────────────────

function resetVideoSection() {
  $('#vtt-video-generate-wrap').show();
  $('#vtt-video-loading').hide();
  $('#vtt-video-result').hide();
  $('#vtt-video-error').hide().text('');
  var vid = document.getElementById('vtt-result-video');
  if (vid) { vid.pause(); vid.src = ''; }
  $('#vtt-generate-video-btn').prop('disabled', false);
}

function stopVideoPolling() {
  if (videoCheckInterval) {
    clearInterval(videoCheckInterval);
    videoCheckInterval = null;
  }
}

function startVideoPolling(taskId) {
  var polls = 0;
  var MAX   = 40; // 40 × 5 s = ~3 min
  stopVideoPolling();
  videoCheckInterval = setInterval(function() {
    polls++;
    if (polls > MAX) {
      stopVideoPolling();
      $('#vtt-video-loading').hide();
      $('#vtt-video-error').text('El video tardó demasiado. Intentá de nuevo.').show();
      $('#vtt-video-generate-wrap').show();
      return;
    }
    $.ajax({
      url: vttData.ajaxUrl,
      method: 'POST',
      dataType: 'json',
      data: { action: 'vtt_check_video', task_id: taskId, status_url: videoStatusUrl || '', result_url: videoResultUrl || '', nonce: vttData.nonce },
      success: function(resp) {
        if (!resp.success) {
          stopVideoPolling();
          $('#vtt-video-loading').hide();
          $('#vtt-video-error').text(resp.data || 'Error al generar el video.').show();
          $('#vtt-video-generate-wrap').show();
          return;
        }
        if (resp.data.status === 'done') {
          stopVideoPolling();
          $('#vtt-video-loading').hide();
          var url = resp.data.video_url;
          $('#vtt-result-video').attr('src', url);
          $('#vtt-download-video').attr('href', url);
          $('#vtt-video-result').show();
        }
        // 'processing' → seguir esperando
      },
      error: function() {
        // error de red: no detenemos, reintentamos en el próximo tick
      }
    });
  }, 5000);
}

// ── Abrir / cerrar modal ─────────────────────────────────────────────────────

$(document).on('click', '#vtt-open-btn', function(e){
  e.preventDefault();
  $('#vtt-modal').addClass('active');
  document.body.style.overflow = 'hidden';
  resetModal();
  showStep(1);
  if (typeof vttData !== 'undefined' && vttData.remainingTries !== undefined) {
    var tries = parseInt(vttData.remainingTries, 10);
    var text  = tries <= 0
      ? 'No te quedan pruebas por hoy. Volvé en 1 hora.'
      : (tries === 1 ? 'Te queda 1 prueba hoy.' : 'Te quedan ' + tries + ' pruebas hoy.');
    $('#vtt-tries-counter').text(text);
  }
});

$(document).on('click', '.vtt-close', function(){
  $('#vtt-modal').removeClass('active');
  document.body.style.overflow = '';
  resetModal();
});

// ── Paso 1 → 2 ──────────────────────────────────────────────────────────────

$(document).on('click', '#vtt-step1-next', function(){
  showStep(2);
});

// ── Cámara ───────────────────────────────────────────────────────────────────

$(document).on('click', '#vtt-use-camera', function(e){
  e.preventDefault();
  if (stream) { $('#vtt-camera-preview').show(); return; }
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    showCameraError('Tu navegador no soporta la cámara, o la página no está bajo HTTPS.');
    return;
  }
  navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' } })
    .then(function(s) {
      stream = s;
      var v = document.getElementById('vtt-video');
      v.srcObject = stream;
      v.play();
      $('#vtt-camera-error').remove();
      $('#vtt-camera-preview').show();
    })
    .catch(function(err) {
      var msg = err.name === 'NotAllowedError'
        ? 'Permiso de cámara denegado. Habilitalo en la configuración del navegador.'
        : 'No se pudo acceder a la cámara: ' + err.message;
      showCameraError(msg);
    });
});

function showCameraError(msg) {
  $('#vtt-camera-error').remove();
  $('<p id="vtt-camera-error" style="color:#dc2626;margin-top:.75em;font-size:.9em;"></p>')
    .text(msg).insertAfter('#vtt-use-camera');
}

$(document).on('click', '#vtt-capture-photo', function(e){
  e.preventDefault();
  var v  = document.getElementById('vtt-video');
  var c  = document.createElement('canvas');
  c.width  = v.videoWidth  || 320;
  c.height = v.videoHeight || 240;
  c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
  var dataUrl   = c.toDataURL('image/jpeg', 0.85);
  userPhoto     = dataUrl.split(',')[1];
  userPhotoMime = 'image/jpeg';
  $('#vtt-preview-img').attr('src', dataUrl);
  $('#vtt-photo-preview').show();
  $('#vtt-camera-preview').hide();
});

// ── Subir foto ───────────────────────────────────────────────────────────────

$(document).on('change', '#vtt-upload-photo', function(){
  var file = this.files[0];
  if (!file) return;
  if (!['image/jpeg','image/png','image/webp'].includes(file.type)) {
    alert('Formato no permitido. Solo JPG, PNG o WEBP.');
    return;
  }
  if (file.size > 5*1024*1024) { alert('La imagen no puede superar los 5 MB.'); return; }
  var reader = new FileReader();
  reader.onload = function(ev) {
    var dataUrl   = ev.target.result;
    userPhoto     = dataUrl.split(',')[1];
    userPhotoMime = file.type;
    $('#vtt-preview-img').attr('src', dataUrl);
    $('#vtt-photo-preview').show();
    $('#vtt-camera-preview').hide();
  };
  reader.readAsDataURL(file);
});

$(document).on('click', '#vtt-change-photo', function(){
  userPhoto = null; userPhotoMime = null;
  $('#vtt-photo-preview').hide();
  $('#vtt-camera-preview').hide();
});

// ── Paso 2 → Paso 3 → Paso 4 ────────────────────────────────────────────────

$(document).on('click', '#vtt-step2-next', function(){
  if (!userPhoto || !userPhotoMime) { alert('Primero subí o sacá una foto.'); return; }
  showStep(3);

  $.ajax({
    url: vttData.ajaxUrl,
    method: 'POST',
    dataType: 'json',
    data: {
      action:          'vtt_generate',
      user_photo:      userPhoto,
      user_photo_mime: userPhotoMime,
      product_id:      vttData.productId,
      nonce:           vttData.nonce
    },
    timeout: 120000,
    success: function(resp) {
      if (resp.success && resp.image) {
        generatedImageB64  = resp.image;
        generatedImageMime = resp.mime || 'image/png';
        var imgSrc = 'data:' + generatedImageMime + ';base64,' + generatedImageB64;
        $('#vtt-result-img').attr('src', imgSrc);
        $('#vtt-download-img').attr('href', imgSrc).show();
        resetVideoSection();
        showStep(4);
      } else {
        alert(resp.message || 'Error inesperado.');
        showStep(2);
      }
    },
    error: function(xhr) {
      var msg = (xhr.responseJSON && xhr.responseJSON.message)
        ? xhr.responseJSON.message
        : 'Error de red o timeout. Intentalo de nuevo.';
      alert(msg);
      showStep(2);
    }
  });
});

// ── Generar video ────────────────────────────────────────────────────────────

$(document).on('click', '#vtt-generate-video-btn', function(){
  if (!generatedImageB64) { alert('Primero generá la imagen.'); return; }

  $(this).prop('disabled', true);
  $('#vtt-video-generate-wrap').hide();
  $('#vtt-video-error').hide().text('');
  $('#vtt-video-loading').show();

  $.ajax({
    url: vttData.ajaxUrl,
    method: 'POST',
    dataType: 'json',
    data: {
      action:     'vtt_generate_video',
      product_id: vttData.productId,
      image_b64:  generatedImageB64,
      image_mime: generatedImageMime,
      nonce:      vttData.nonce
    },
    timeout: 40000,
    success: function(resp) {
      if (resp.success && resp.data.task_id) {
        videoTaskId    = resp.data.task_id;
        videoStatusUrl = resp.data.status_url || null;
        videoResultUrl = resp.data.result_url || null;
        startVideoPolling(videoTaskId);
      } else {
        $('#vtt-video-loading').hide();
        $('#vtt-video-error').text(resp.data || 'Error al iniciar la generación de video.').show();
        $('#vtt-video-generate-wrap').show();
        $('#vtt-generate-video-btn').prop('disabled', false);
      }
    },
    error: function() {
      $('#vtt-video-loading').hide();
      $('#vtt-video-error').text('Error de red al generar el video.').show();
      $('#vtt-video-generate-wrap').show();
      $('#vtt-generate-video-btn').prop('disabled', false);
    }
  });
});

// ── Intentar de nuevo ────────────────────────────────────────────────────────

$(document).on('click', '#vtt-try-again', function(){
  resetModal();
  showStep(2);
});

})(jQuery);
