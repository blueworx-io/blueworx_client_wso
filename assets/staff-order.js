(function ($) {
    'use strict';

    const config = window.blueworxStaffOrder;
    if (!config) {
        return;
    }

    $(function () {
        const list = $('#the-list');

        if (!list.length || typeof list.sortable !== 'function') {
            return;
        }

        const notice = $('<div class="notice notice-info blueworx-staff-order-notice"><p>Drag staff rows to change the website order.</p></div>');
        notice.insertBefore('.wp-list-table');

        function showSaveError() {
            notice
                .removeClass('notice-info notice-success')
                .addClass('notice-error')
                .html('<p>The new staff order could not be saved. Please reload the page and try again.</p>');
        }

        list.sortable({
            axis: 'y',
            cursor: 'move',
            distance: 5,
            helper: 'clone',
            items: 'tr',
            opacity: 0.85,
            update: function () {
                const postIds = list.sortable('toArray').map(function (rowId) {
                    return rowId.replace('post-', '');
                });

                $.post(config.ajaxUrl, {
                    action: 'blueworx_save_staff_order',
                    nonce: config.nonce,
                    menu_order_offset: config.menuOrderOffset,
                    post_ids: postIds
                }).done(function (response) {
                    if (!response || !response.success) {
                        showSaveError();
                    }
                }).fail(function () {
                    showSaveError();
                });
            }
        }).disableSelection();
    });
}(jQuery));
