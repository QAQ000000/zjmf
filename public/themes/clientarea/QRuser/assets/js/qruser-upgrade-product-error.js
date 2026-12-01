var qrUpgradeProductError = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-upgrade-product-error"]')).pop()
        .textContent,
);
$(function () {
    toastr.error(qrUpgradeProductError.error, undefined, { escapeHtml: true });
});
