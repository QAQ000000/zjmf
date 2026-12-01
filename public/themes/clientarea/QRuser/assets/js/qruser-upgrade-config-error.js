var qrUpgradeConfigError = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-upgrade-config-error"]')).pop()
        .textContent,
);
$(function () {
    toastr.error(qrUpgradeConfigError.error, undefined, { escapeHtml: true });
});
