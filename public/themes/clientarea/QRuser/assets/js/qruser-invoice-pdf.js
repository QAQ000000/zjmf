var qrInvoicePdf = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-invoice-pdf"]')).pop()
        .textContent,
);
var _url = '';

$(function () {
    $(document).on('click', '.pdfdownload', function () {
        let targetElement = document.getElementById('pdfCentent');
        let scrollHeight = targetElement.getBoundingClientRect().top + window.scrollY;
        window.scroll({
            top: scrollHeight,
        });
        $(this).hide();
        $('.printicon').hide();
        setTimeout(function () {
            $('.pdfdownload').show();
            $('.printicon').show();
        }, 100);
        toastr.success(qrInvoicePdf.please_wait_while_building + '...');
        html2canvas(document.getElementById('pdfCentent'), {
            allowTaint: true,
        }).then(function (canvas) {
            let contentWidth = canvas.width;
            let contentHeight = canvas.height;
            let pageHeight = (contentWidth / 592.28) * 841.89;
            let leftHeight = contentHeight;
            let position = 0;
            let imgWidth = 595.28;
            let imgHeight = (592.28 / contentWidth) * contentHeight;
            let pageData = canvas.toDataURL('image/jpeg', 1.0);
            let PDF = new jsPDF('', 'pt', 'a4');
            if (leftHeight < pageHeight) {
                PDF.addImage(pageData, 'JPEG', 0, 0, imgWidth, imgHeight);
            } else {
                while (leftHeight > 0) {
                    PDF.addImage(pageData, 'JPEG', 0, position, imgWidth, imgHeight);
                    leftHeight -= pageHeight;
                    position -= 841.89;
                    if (leftHeight > 0) {
                        PDF.addPage();
                    }
                }
            }
            PDF.save(qrInvoicePdf.bill + '#' + qrInvoicePdf.queryId + '_' + new Date().getTime());
        });
    });
});
