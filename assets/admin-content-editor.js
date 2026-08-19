/* global jQuery, wp */
(function ($) {
    'use strict';

    $(function () {
        $('.blueworx-pick-image').on('click', function () {
            const field = $(this).data('field');
            const frame = wp.media({ title: 'Choose image', multiple: false });

            frame.on('select', function () {
                const attachment = frame.state().get('selection').first().toJSON();
                $('#blueworx-field-' + field).val(attachment.id);
                $('#blueworx-preview-' + field).html(
                    $('<img>', { src: attachment.url, alt: '', style: 'max-height:60px;vertical-align:middle' })
                );
            });

            frame.open();
        });

        $('.blueworx-clear-image').on('click', function () {
            const field = $(this).data('field');
            $('#blueworx-field-' + field).val('');
            $('#blueworx-preview-' + field).empty();
        });
    });
})(jQuery);
