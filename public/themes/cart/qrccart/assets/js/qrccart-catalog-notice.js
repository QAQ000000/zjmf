(function () {
    const config = JSON.parse(document.querySelector('[data-qrccart-config="catalog-notice"]').textContent);
    const color = /^[a-z-]+$/i.test(config.color) ? config.color : 'default';
    if (typeof $.confirm !== 'function') return;
    $.confirm({
        title: $('<span>').text(config.title).html(),
        content: $('<div>').append($('<b>').text(config.notice)).html(),
        type: color,
        buttons: {omg: {text: '确定', btnClass: 'btn-' + color}},
    });
})();
