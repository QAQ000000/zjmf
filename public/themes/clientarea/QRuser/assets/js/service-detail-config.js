const qrServiceDetail = JSON.parse(document.currentScript.dataset.serviceDetail);

function serviceDetailLabel(key) {
    return qrServiceDetail.labels[key] ?? '';
}

function serviceDetailEscape(value) {
    return $('<span>')
        .text(value ?? '')
        .html();
}
