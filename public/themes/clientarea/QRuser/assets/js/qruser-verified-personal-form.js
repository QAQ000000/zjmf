var qrVerifiedPersonalForm = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-verified-personal-form"]')).pop()
        .textContent,
);
$(function () {
    var certifi_is_upload = qrVerifiedPersonalForm.canUpload;
    $('#bankForm').hide();
    $('#phoneForm').hide();
    sieldsShow($('#verifiType').find('option:selected').data('key'));

    $('#verifiType').on('change', function () {

        //setFieldsShow()
        var id = $(this).find('option:selected').data('key');
        sieldsShow(id);
    });
    function sieldsShow(id) {
        $('.certifi_select').find('input').attr('disabled', 'disabled');
        $('.certifi_select').hide();
        $('#certifi_select' + id)
            .find('input')
            .removeAttr('disabled');
        $('#certifi_select' + id).show();
        if (
            $('#certifi_select' + id)
                .find("select[name='cert_type']")
                .val()
        ) {
            $('.cert_type').hide();
            $('#mainland,#otherarea').prop('checked', false);
            $('#mainland').prop('checked', true);
            if (certifi_is_upload !== 1) {
                $('.idcardImg').hide();
                $('.idcardImg').find('input').attr('disabled', 'disabled');
            }
        } else {
            $('.cert_type').show();
            if (certifi_is_upload !== 1) {
                $('.idcardImg').find('input').removeAttr('disabled');
            }
        }
    }

    // ======= 身份证上传 start
    // 上传图片 获取图片的宽高 文件大小
    $('#personIdFrontCardInp').change(function (e) {
        var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
        // 没有上传时, 才允许上传
        if ($('.personFrontimg').length > 0) {
            //return
            $('.personFrontimg').attr('src', objUrl);
            return;
        }
        if (objUrl) {
            $('#personFrontImg').append(
                $('<img>').addClass('personFrontimg').attr({ src: objUrl, width: '100px', height: '50px' }),
            ); //将图片路径存入src中，显示出图片
        }
    });
    $('#personIdBackCardInp').change(function (e) {
        var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
        if ($('.personBackimg').length > 0) {
            $('.personBackimg').attr('src', objUrl);
            return;
        }
        if (objUrl) {
            $('#personBackImg').append(
                $('<img>').addClass('personBackimg').attr({ src: objUrl, width: '100px', height: '50px' }),
            ); //将图片路径存入src中，显示出图片
        }
    });
    // ======= 身份证上传 end

    $('input[type="file"][id^="customfieldsImg"]').on('change', function () {
        const suffix = this.id.slice('customfieldsImg'.length);
        const target = document.getElementById('customfieldsImgArea' + suffix);
        const url = getObjectURL(this.files[0]);
        if (!target || !url) return;
        const box = $(target);
        const preview = box.find('img');
        if (preview.length) preview.attr('src', url);
        else
            box.append(
                $('<img>')
                    .addClass('customfieldsimgArea' + suffix)
                    .attr({ src: url, width: '100px', height: '50px' }),
            );
    });

    // 提交加载中
    $('.submitBtn').on('click', function () {
        if ($('.personFrontimg').length > 1) {
            toastr.error('' + qrVerifiedPersonalForm.card_allowed_front, undefined, { escapeHtml: true });
            return;
        }
        if ($('.personBackimg').length > 1) {
            toastr.error('' + qrVerifiedPersonalForm.card_allowed_back, undefined, { escapeHtml: true });
            return;
        }
        $('.submitBtn').prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
    });

    $('input:radio[name="card_type"]').on('change', function () {


        location.replace(
            '/verified?action=' +
                encodeURIComponent(qrVerifiedPersonalForm.action) +
                '&step=info&type=' +
                ($(this).val() == '0' ? 'other' : ''),
        );
    });
});

// ======= 身份证上传 start
//建立一可存取到file的url
function getObjectURL(file) {
    if (!file) return null;
    return (window.URL || window.webkitURL).createObjectURL(file);
}

// ======= 身份证上传 end
