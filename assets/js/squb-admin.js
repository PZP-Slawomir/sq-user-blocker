/**
 * SQ User Blocker – Admin JavaScript
 *
 * @author Sławomir Zieliński
 */
(function ($) {
    'use strict';

    $(function () {

        /* -------------------------------------------------------
         * Select2 – user search via AJAX
         * ------------------------------------------------------- */
        var $search = $('#squb-user-search');

        if ($search.length && $.fn.selectWoo) {
            $search.selectWoo({
                ajax: {
                    url:      squb.ajax_url,
                    dataType: 'json',
                    delay:    300,
                    data: function (params) {
                        return {
                            action: 'squb_search_users',
                            term:   params.term,
                            nonce:  squb.nonce
                        };
                    },
                    processResults: function (data) {
                        return { results: data.results || [] };
                    },
                    cache: true
                },
                minimumInputLength: 2,
                placeholder: squb.i18n.search_placeholder,
                allowClear:  true,
                language: {
                    noResults: function () {
                        return squb.i18n.no_results;
                    },
                    inputTooShort: function () {
                        return squb.i18n.input_too_short;
                    }
                }
            });

            // When a user is selected, fill hidden fields.
            $search.on('select2:select', function (e) {
                var data = e.params.data;
                $('#squb-email').val(data.email);
                $('#squb-user-id').val(data.id);
            });

            // When cleared, reset hidden fields.
            $search.on('select2:clear', function () {
                $('#squb-email').val('');
                $('#squb-user-id').val('');
            });
        }

        /* -------------------------------------------------------
         * Form validation
         * ------------------------------------------------------- */
        $('#squb-block-form').on('submit', function (e) {
            var email   = $('#squb-email').val();
            var message = $('#squb-message').val().trim();
            var from    = $('#squb-blocked-from').val();
            var until   = $('#squb-blocked-until').val();

            if (!email) {
                alert(squb.i18n.select_user);
                e.preventDefault();
                return;
            }

            if (!message) {
                alert(squb.i18n.enter_message);
                e.preventDefault();
                return;
            }

            if (until && from && until < from) {
                alert(squb.i18n.date_error);
                e.preventDefault();
                return;
            }
        });

        /* -------------------------------------------------------
         * Confirm before deleting a block
         * ------------------------------------------------------- */
        $(document).on('click', '.squb-delete-link', function (e) {
            if (!confirm(squb.i18n.confirm_delete)) {
                e.preventDefault();
            }
        });

    });

})(jQuery);
