// ================================================================
//  Admin Bénévolat — actions de base + modale "Infos complémentaires"
// ================================================================
jQuery(document).ready(function($) {

  // ------------------------------------------------------------
  // 1) Actions : delete / toggle / duplicate 
  // ------------------------------------------------------------
  $('.benevolat-action').on('click', function(e) {
    e.preventDefault();

    const $btn = $(this);
    const actionType = $btn.data('action');
    const eventId = $btn.data('id');

    if (actionType === 'describe') {
      openDescModal(eventId);
      return;
    }

    $.post(ajaxurl, {
      action: 'benevolat_manage_event',
      event_id: eventId,
      action_type: actionType
    }, function(response) {
      alert(response.data);
      if (response.success) location.reload();
    });
  });


  // ------------------------------------------------------------
  // 2) Modale "Infos complémentaires"
  // ------------------------------------------------------------
  const $modal    = $('#modalDescription');
  const $form     = $('#eventDescriptionForm');
  const $feedback = $('#descFeedback');

  const $closeBtn = $('#closeModalDescription');
  const $cancel   = $('#cancelDescBtn');

  function openDescModal(eventId) {
    // Reset visuel
    $form[0].reset();
    $feedback.text('').css('color','');
    $('#desc_event_id').val(eventId);
    $('#desc_photo_preview').attr('src', '');
    $('#desc_photo_preview_wrapper').hide();

    // Pré-remplissage (nom + infos complémentaires si existantes)
    $.get(ajaxurl, { action: 'get_event_description', event_id: eventId }, function(resp){
    if (resp && resp.success && resp.data) {
      $('#desc_event_name').val(resp.data.event_name || '');
      $('#desc_url').val(resp.data.url || '');
      $('#desc_description').val(resp.data.description || '');
      $('#desc_photo').val(resp.data.photo || '');
      $('#desc_musique').val(resp.data.musique || '');
      $('#desc_referent').val(resp.data.user_id || '');

      // Gestion de la prévisualisation
      if (resp.data.photo) {
        $('#desc_photo_preview').attr('src', resp.data.photo);
        $('#desc_photo_preview_wrapper').show();
      } else {
        $('#desc_photo_preview').attr('src', '');
        $('#desc_photo_preview_wrapper').hide();
      }
    } else {
      // si pas de data, on cache la preview
      $('#desc_photo_preview').attr('src', '');
      $('#desc_photo_preview_wrapper').hide();
    }
    $modal.css('display','flex');
    initTinyMCEFor('#desc_description');
    }).fail(function(){
      // Fallback : ouvrir quand même
      $modal.css('display','flex');
      initTinyMCEFor('#desc_description');
    });
  }

  function closeDescModal() { 
    destroyTinyMCEFor('#desc_description');
    $modal.css('display','none'); 
    $form[0].reset();
    $('#desc_photo_preview').attr('src', '');
    $('#desc_photo_preview_wrapper').hide();
  }

  $closeBtn.on('click', closeDescModal);
  $cancel.on('click', closeDescModal);
  $(window).on('click', function(e) {
    if (e.target === $modal.get(0)) closeDescModal();
  });
  $(document).on('keydown', function(e) {
    if (e.key === 'Escape') closeDescModal();
  });

  // Enregistrement
  $form.on('submit', function(e) {
    e.preventDefault();

    if (window.tinymce) {
    const ed = tinymce.get('desc_description');
    if (ed) {
      ed.save(); // met à jour la valeur du textarea
    }
    }

    const payload = {
      action: 'save_event_description',
      event_id: $('#desc_event_id').val(),
      event_name: $('#desc_event_name').val(),
      url: $('#desc_url').val(),
      description: $('#desc_description').val(),
      photo: $('#desc_photo').val(),
      musique: $('#desc_musique').val(),
      referent: $('#desc_referent').val()

    };

    $.post(ajaxurl, payload, function(resp){
      if (resp && resp.success) {
        $feedback.text(resp.data || 'Informations enregistrées.').css('color','#1a7f37');
        // Optionnel : rafraîchir le tableau pour voir le nouveau nom
        setTimeout(function(){
          closeDescModal();
          location.reload();
        }, 700);
      } else {
        $feedback.text((resp && resp.data) || 'Une erreur est survenue.').css('color','#a42828');
      }
    }).fail(function(){
      $feedback.text('Erreur réseau AJAX.').css('color','#a42828');
    });
  });

  // ---------- TinyMCE helpers ----------
function initTinyMCEFor(selector) {
  // Évite les ré-initialisations multiples si la modale est ré-ouverte
  if (window.tinymce && !tinymce.get(selector.replace('#', ''))) {
    tinymce.init({
      selector: selector,
      placeholder: 'Type here...',
      menubar: false,
      branding: false,
      height: 220,
      plugins: 'link lists paste',
      toolbar: 'undo redo | bold italic underline | bullist numlist | link | removeformat',
      paste_as_text: false,              // autorise le collage avec la mise en forme
      convert_urls: false,               // ne pas réécrire les URLs
      relative_urls: false,
      remove_script_host: false,
      // Accessibilité / i18n
      language: 'fr',
      // Conserve le contenu même si le textarea est masqué dans la modale
      inline: false,
      setup: function (editor) {
        // Optionnel : synchroniser immédiatement la valeur du textarea avec TinyMCE sur changements
        editor.on('change keyup', function () {
          editor.save(); // met à jour le textarea original pour le POST
        });
      }
    });
  }
}

function destroyTinyMCEFor(selector) {
  if (window.tinymce) {
    const id = selector.replace('#','');
    const inst = tinymce.get(id);
    if (inst) inst.remove();
  }
}


// ------------------------------------------------------------
// Sélecteur d'image (médiathèque WordPress)
// ------------------------------------------------------------
let photoFrame;

  $('#select_desc_photo').on('click', function(e) {
    e.preventDefault();

    // Réutilise la même frame si déjà créée
    if (photoFrame) {
      photoFrame.open();
      return;
    }

    photoFrame = wp.media({
      title: 'Sélectionner une image',
      button: { text: 'Utiliser cette image' },
      multiple: false
    });

    photoFrame.on('select', function() {
      const attachment = photoFrame.state().get('selection').first().toJSON();
      $('#desc_photo').val(attachment.url);

      // Met à jour la prévisualisation
      $('#desc_photo_preview').attr('src', attachment.url);
      $('#desc_photo_preview_wrapper').show();
    });

    photoFrame.open();
  });


});