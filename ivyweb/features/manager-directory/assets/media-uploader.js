jQuery(document).ready(function($) {
    let mediaUploader;
    $('.ivy-photo-upload-button').on('click', function(e) {
        e.preventDefault();
        const button = $(this);
        const parent = button.closest('.ivy-photo-wrapper');
        const hiddenInput = parent.find('.ivy-photo-id-field');

        if (mediaUploader) {
            mediaUploader.open();
            return;
        }

        mediaUploader = wp.media({
            title: 'Select a Profile Photo',
            button: { text: 'Use this photo' },
            multiple: false
        });

        mediaUploader.on('select', function() {
            const attachment = mediaUploader.state().get('selection').first().toJSON();
            hiddenInput.val(attachment.id);
            parent.find('img').remove();
            parent.prepend('<img src="' + attachment.sizes.thumbnail.url + '" style="max-width:150px;display:block;margin-bottom:10px;" />');
            parent.find('.ivy-photo-remove-button').removeClass('hidden').show();
        });

        mediaUploader.open();
    });

    $('.ivy-photo-remove-button').on('click', function(e) {
        e.preventDefault();
        const parent = $(this).closest('.ivy-photo-wrapper');
        parent.find('img').remove();
        parent.find('.ivy-photo-id-field').val('');
        $(this).hide();
    });
});