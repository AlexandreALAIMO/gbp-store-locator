/**
 * GBP Store Locator — JS Admin
 * Validation AJAX du Place ID, sync manuelle, media picker pour les marqueurs.
 *
 * Les libellés proviennent de wslAdmin.i18n (wp_localize_script) afin de
 * s'adapter à la langue du site. Replis français si l'objet est absent.
 */

(function ($) {
    'use strict';

    // Replis français si l'objet i18n n'est pas localisé.
    const i18n = (window.wslAdmin && wslAdmin.i18n) ? wslAdmin.i18n : {};
    const t = (key, fallback) => i18n[key] || fallback;

    // ── Validation du Place ID ────────────────────────────────────────────────

    $('#wsl-validate-place-id').on('click', function () {
        const placeId = $('#wsl_place_id').val().trim();
        const result  = $('#wsl-place-id-result');

        if (!placeId) {
            result.text(t('enterPlaceId', 'Entrez un Place ID.')).css('color', 'orange');
            return;
        }

        result.text(t('checking', 'Vérification…')).css('color', '#666');

        $.post(wslAdmin.ajaxUrl, {
            action:   'wsl_validate_place_id',
            nonce:    wslAdmin.nonce,
            place_id: placeId,
        })
        .done(function (response) {
            if (response.success) {
                result.text('✅ ' + t('valid', 'Valide :') + ' ' + response.data.name).css('color', 'green');
            } else {
                result.text('❌ ' + (response.data || t('invalid', 'Invalide'))).css('color', 'red');
            }
        })
        .fail(function () {
            result.text('❌ ' + t('networkError', 'Erreur réseau.')).css('color', 'red');
        });
    });

    // ── Sync manuelle depuis la meta box ──────────────────────────────────────

    $('#wsl-sync-now').on('click', function () {
        const btn     = $(this);
        const postId  = btn.data('post-id');
        const result  = $('#wsl-sync-result');

        btn.prop('disabled', true).text(t('syncing', 'Synchronisation…'));
        result.text('').css('color', '');

        $.post(wslAdmin.ajaxUrl, {
            action:  'wsl_sync_post',
            nonce:   wslAdmin.nonce,
            post_id: postId,
        })
        .done(function (response) {
            if (response.success) {
                result.text('✅ ' + response.data.message).css('color', 'green');
                setTimeout(() => location.reload(), 1500);
            } else {
                result.text('❌ ' + (response.data || t('error', 'Erreur'))).css('color', 'red');
            }
        })
        .fail(function () {
            result.text('❌ ' + t('networkError', 'Erreur réseau.')).css('color', 'red');
        })
        .always(function () {
            btn.prop('disabled', false).text('↻ ' + t('syncButton', 'Synchroniser depuis Google Business Profile'));
        });
    });

    // ── Media picker pour les marqueurs ───────────────────────────────────────

    /**
     * Initialise un media picker pour un marqueur.
     * wp.media est fourni par wp_enqueue_media() (côté PHP, page Réglages uniquement).
     *
     * @param {string} btnId       ID du bouton "Choisir"
     * @param {string} removeBtnId ID du bouton "Supprimer"
     * @param {string} inputId     ID du champ hidden qui stocke l'URL
     * @param {string} previewId   ID de la balise <img> de prévisualisation
     */
    function initMarkerPicker(btnId, removeBtnId, inputId, previewId) {
        const $btn    = $('#' + btnId);
        const $remove = $('#' + removeBtnId);
        if (!$btn.length) return; // élément absent (ex : page sync)

        let frame;

        $btn.on('click', function (e) {
            e.preventDefault();

            if (typeof wp === 'undefined' || !wp.media) {
                alert(t('mediaUnavailable', 'La médiathèque WordPress n\'est pas disponible sur cette page.'));
                return;
            }

            if (frame) { frame.open(); return; }

            frame = wp.media({
                title:    t('chooseMarker', 'Choisir un marqueur'),
                button:   { text: t('useThisImage', 'Utiliser cette image') },
                multiple: false,
            });

            frame.on('select', function () {
                const attachment = frame.state().get('selection').first().toJSON();
                $('#' + inputId).val(attachment.url);
                $('#' + previewId).attr('src', attachment.url).show();
                $remove.show();
            });

            frame.open();
        });

        $remove.on('click', function (e) {
            e.preventDefault();
            $('#' + inputId).val('');
            $('#' + previewId).hide().removeAttr('src');
            $remove.hide();
        });

        // Mise à jour de la prévisualisation quand l'URL est saisie manuellement
        $('#' + inputId).on('input', function () {
            const url = $(this).val().trim();
            if (url) {
                $('#' + previewId).attr('src', url).show();
                $remove.show();
            } else {
                $('#' + previewId).hide().removeAttr('src');
                $remove.hide();
            }
        });
    }

    initMarkerPicker('wsl-pick-marker',        'wsl-pick-marker-remove',        'wsl_marker_url',        'wsl-marker-preview');
    initMarkerPicker('wsl-pick-marker-active',  'wsl-pick-marker-active-remove', 'wsl_marker_active_url', 'wsl-marker-active-preview');

}(jQuery));
