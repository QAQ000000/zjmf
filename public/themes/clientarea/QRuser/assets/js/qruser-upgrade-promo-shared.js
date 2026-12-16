window.QrUpgradePromo = (function () {
    function getUrlParam(name) {
        var reg = new RegExp('(^|&)' + name + '=([^&]*)(&|$)');
        var r = window.location.search.substr(1).match(reg);
        if (r != null) return unescape(r[2]);
        return null;
    }

    function bindPromo(options) {
        const $modal = $(options.modalSelector);
        const $panel = $(options.panelSelector);
        const $container = $(options.containerSelector);
        const showResult = function (res) {
            if (res.indexOf(options.modalId) > -1) {
                $modal.modal('hide');
                $('.modal-backdrop.fade.show').remove();
                $panel.html(res);
                $modal.modal('show');
            } else if (res.includes(options.errorMarker) || res.trimStart().startsWith('<script>')) {
                $container.append(res);
            }
        };
        const finish = function ($button, label) {
            $button.removeData('submit');
            if (typeof label === 'string') $button.text(label);
        };

        $modal.find('.use_promo_code').off('click').on('click', function () {
            const $button = $(this);
            if ($button.data('submit')) return;
            $button.data('submit', 1);
            $.ajax({
                url: '/servicedetail?id=' + encodeURIComponent(options.config.id) + '&action=' + options.useAction,
                type: 'POST',
                data: $modal.find('form').serialize(),
                success: function (res) {
                    showResult(res);
                    finish($button, options.useLabel);
                },
                error: function () {
                    finish($button, options.useLabel);
                },
            });
            $.ajax({
                url: options.addUrl,
                type: 'POST',
                data: {
                    hid: getUrlParam('id'),
                    pormo_code: $modal.find('.get-input-focus').val(),
                    upgrade_type: options.upgradeType,
                },
                success: function (res) {
                    if (res.status != 200) {
                        $modal.find('.get-input-focus').css({ border: '1px solid #FF0000', color: '#999999' }).blur();
                        $modal.find('.use_promo_code').addClass('focus-button').attr('disabled', 'disabled');
                        $modal.find('.tips-text').css({ color: '#FF0000' });
                        $modal.find('.change-height').css({ height: '60px' });
                        $modal.find('.error-text').text(res.msg).show();
                    }
                },
            });
        });

        $modal.find('.remove_promo_code').off('click').on('click', function () {
            const $button = $(this);
            if ($button.data('submit')) return;
            $button.data('submit', 1);
            if (options.removeLoader) $button.prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
            $.ajax({
                url: '/servicedetail?id=' + encodeURIComponent(options.config.id) + '&action=' + options.removeAction,
                type: 'POST',
                data: $modal.find('form').serialize(),
                success: function (res) {
                    showResult(res);
                    finish($button, options.removeLabel);
                },
                error: function () {
                    finish($button, options.removeLabel);
                },
            });
        });
    }

    return {getUrlParam, bindPromo};
})();
