/* The suggestion buttons of the alternative texts: the answer goes into the field, saving is up to the editor. */
jQuery(function ($) {
    $('[data-alt-suggest]').each(function () {
        var $box = $(this);

        $box.find('input').each(function () {
            var match = /\[alts\]\[([^\]]+)\]\[alt\]$/.exec(this.name),
                $input = $(this);

            if (!match) {
                return;
            }

            var $button = $('<button type="button" class="btn btn-default"></button>'),
                $error = $('<p class="text-danger" role="alert"></p>').hide(),
                show = function (icon, label) {
                    $button.empty().append($('<i aria-hidden="true"></i>').addClass(icon), ' ', document.createTextNode(label));
                };

            show('fas fa-magic', $box.data('label'));
            // the button stands beside the field
            $input.addClass('form-control').wrap('<div class="input-group"></div>')
                .after($('<span class="input-group-btn"></span>').append($button));
            $input.parent().after($error);
            $button.on('click', function () {
                $button.prop('disabled', true);
                show('fas fa-spinner fa-spin', $box.data('busy'));
                $error.hide();
                $.post($box.data('alt-suggest'), {_token: $box.data('token'), locale: match[1]})
                    .done(function (data) {
                        $input.val(data.alt).trigger('change');
                    })
                    .fail(function (xhr) {
                        $error.text((xhr.responseJSON && xhr.responseJSON.error) || $box.data('failed')).show();
                    })
                    .always(function () {
                        $button.prop('disabled', false);
                        show('fas fa-magic', $box.data('label'));
                    });
            });
        });
    });
});
