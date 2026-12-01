$(function () {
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
    }

    //企业认证：建立一可存取到file的url
    function getObjectURL(file) {
        if (!file) return null;
        return (window.URL || window.webkitURL).createObjectURL(file);
    }

    $('#corporateIdImg').change(function (e) {
        var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
        if (objUrl) {
            $('#enterprisesFrontImg')
                .empty()
                .append($('<img>').attr({ src: objUrl, width: '100px', height: '50px' })); //将图片路径存入src中，显示出图片
        }
    });
    $('#corporateBackIdImg').change(function (e) {
        var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
        if (objUrl) {
            $('#enterprisesBackImg')
                .empty()
                .append($('<img>').attr({ src: objUrl, width: '100px', height: '50px' })); //将图片路径存入src中，显示出图片
        }
    });
    $('#businessLicenseInput').change(function (e) {
        var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
        if (objUrl) {
            $('#businessLicenseImg')
                .empty()
                .append($('<img>').attr({ src: objUrl, width: '100px', height: '50px' })); //将图片路径存入src中，显示出图片
        }
    });
    // 授权书
    $('#certifiAuthorInput').change(function (e) {
        var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
        if (objUrl) {
            $('#certifiAuthorImg')
                .empty()
                .append($('<img>').attr({ src: objUrl, width: '100px', height: '50px' })); //将图片路径存入src中，显示出图片
        }
    });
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
        $('.submitBtn').prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
    });
});
