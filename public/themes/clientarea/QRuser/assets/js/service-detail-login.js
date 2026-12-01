(function () {
    const modal = $('#popModal');
    const copyNotice = () =>
        toastr.success(serviceDetailLabel('copy_succeeded'), undefined, { escapeHtml: true });
    const container = document.getElementById('popModal');

    if (document.currentScript.hasAttribute('data-show-ips')) {
        $(document).on('click', '#copyIPContent', function () {
            modal.modal('show');
            $('#popTitle').text('IP地址');
            const content = $('#popContent').empty();
            Object.values(qrServiceDetail.assignedIps).forEach((address, index) => {
                const target = '.copyIPContent' + index;
                $('<div>')
                    .append(
                        $('<span>')
                            .addClass('copyIPContent' + index)
                            .text(address),
                        $('<i>')
                            .addClass('bx bx-copy pointer text-primary ml-1 btn-copy btnCopyIP' + index)
                            .attr({ 'data-clipboard-action': 'copy', 'data-clipboard-target': target }),
                    )
                    .appendTo(content);
            });
        });

        const ipClipboard = new ClipboardJS('#popContent i[class*="btnCopyIP"]', { container });
        ipClipboard.on('success', copyNotice);
    }

    $(document).on('click', '#logininfo', function () {
        modal.modal('show');
        $('#popTitle').text('登录信息');
        const information = document.getElementById('serviceDetailLoginInformation');
        $('#popContent').empty().append(information.content.cloneNode(true));
    });

    const passwordClipboard = new ClipboardJS('#poppwdcopy', { container });
    passwordClipboard.on('success', copyNotice);
})();
