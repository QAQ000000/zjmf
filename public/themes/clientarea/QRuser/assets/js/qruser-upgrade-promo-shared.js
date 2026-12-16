window.QrUpgradePromo = (function () {
    function getUrlParam(name) {
        var reg = new RegExp('(^|&)' + name + '=([^&]*)(&|$)');
        var r = window.location.search.substr(1).match(reg);
        if (r != null) return unescape(r[2]);
        return null;
    }

    function bindPromo(options) {
        const $panel = $(options.panelSelector);
        const $container = $(options.containerSelector);
        const modal = () => $panel.find(options.modalSelector);
        const lifecycle = 'show.bs.modal.qrUpgradePromo hidden.bs.modal.qrUpgradePromo';
        $panel.off(lifecycle, options.modalSelector).on(lifecycle, options.modalSelector, function (event) {
            $(this).data('qrUpgradePromoActive', event.type === 'show');
        });
        const showResult = function (res, complete = () => {}) {
            if (res.indexOf(options.modalId) > -1) {
                const $previous = modal();
                const replace = function () {
                    $previous.off('.qrUpgradePromoRefresh').modal('dispose');
                    $panel.html(res);
                    modal().modal('show');
                    complete();
                };
                if ($previous.data('qrUpgradePromoActive') || $previous.is(':visible')) {
                    $previous.one('hidden.bs.modal.qrUpgradePromoRefresh', replace)
                        .one('shown.bs.modal.qrUpgradePromoRefresh', () => $previous.modal('hide'))
                        .modal('hide');
                } else {
                    replace();
                }
                return;
            } else if (res.includes(options.errorMarker) || res.trimStart().startsWith('<script>')) {
                $container.append(res);
            }
            complete();
        };
        const finish = function ($button, label) {
            $button.removeData('submit');
            if (typeof label === 'string') $button.text(label);
        };

        $panel.off('click.qrUpgradePromo', '.use_promo_code').on('click.qrUpgradePromo', '.use_promo_code', function () {
            const $button = $(this);
            if ($button.data('submit')) return;
            $button.data('submit', 1);
            const operation = {};
            $panel.data('qrUpgradePromoOperation', operation);
            const isCurrent = () => $panel.data('qrUpgradePromoOperation') === operation;
            let refreshing = false, failure = null;
            const showFailure = function () {
                if (!isCurrent() || refreshing || !failure) return;
                const $modal = modal();
                $modal.find('.get-input-focus').css({ border: '1px solid #FF0000', color: '#999999' }).blur();
                $modal.find('.use_promo_code').addClass('focus-button').attr('disabled', 'disabled');
                $modal.find('.tips-text').css({ color: '#FF0000' });
                $modal.find('.change-height').css({ height: '60px' });
                $modal.find('.error-text').text(failure.msg).show();
            };
            $.ajax({
                url: '/servicedetail?id=' + encodeURIComponent(options.config.id) + '&action=' + options.useAction,
                type: 'POST',
                data: modal().find('form').serialize(),
                success: function (res) {
                    if (!isCurrent()) return;
                    refreshing = true;
                    showResult(res, function () {
                        refreshing = false;
                        showFailure();
                        finish($button, options.useLabel);
                    });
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
                    pormo_code: modal().find('.get-input-focus').val(),
                    upgrade_type: options.upgradeType,
                },
                success: function (res) {
                    if (res.status != 200) {
                        failure = res;
                        showFailure();
                    }
                },
            });
        });

        $panel.off('click.qrUpgradePromo', '.remove_promo_code').on('click.qrUpgradePromo', '.remove_promo_code', function () {
            const $button = $(this);
            if ($button.data('submit')) return;
            $button.data('submit', 1);
            const operation = {};
            $panel.data('qrUpgradePromoOperation', operation);
            if (options.removeLoader) $button.prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
            $.ajax({
                url: '/servicedetail?id=' + encodeURIComponent(options.config.id) + '&action=' + options.removeAction,
                type: 'POST',
                data: modal().find('form').serialize(),
                success: function (res) {
                    if ($panel.data('qrUpgradePromoOperation') !== operation) return;
                    showResult(res, () => finish($button, options.removeLabel));
                },
                error: function () {
                    finish($button, options.removeLabel);
                },
            });
        });
    }

    return {getUrlParam, bindPromo};
})();
