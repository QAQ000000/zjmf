var qrUpgradeConfigSubmit = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-upgrade-config-submit"]')).pop()
        .textContent,
);
var UpgradeConfigStepOne = $('#modalUpgradeConfigStepOne form').serialize();
$('#modalUpgradeConfigStepOne .submit').on('click', function () {
    if ($('#modalUpgradeConfigStepOne form').serialize() == UpgradeConfigStepOne) return false;
    if (!$(this).data('submit')) {
        $(this).data('submit', 1);
        $(this).prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>');
        let _this = $(this);
        $.ajax({
            url:
                '/servicedetail?id=' +
                encodeURIComponent(qrUpgradeConfigSubmit.id) +
                '&action=upgrade_config',
            type: 'POST',
            data: $('#modalUpgradeConfigStepOne form').serialize() + '&action=upgrade_config',
            success: function (res) {
                if (res.indexOf('modalUpgradeConfigStepTwo') > -1) {
                    $('#modalUpgradeConfigStepOne').modal('hide');
                    $('.modal-backdrop.fade.show').remove();

                    if ($('#modalUpgradeConfigStepTwoDiv').length == 0) {
                        $('#upgradeConfigDiv').after('<div id="modalUpgradeConfigStepTwoDiv"></div>');
                    }
                    $('#modalUpgradeConfigStepTwoDiv').html(res);

                    //$("#upgradeConfigDiv").html(res);
                    $('#modalUpgradeConfigStepTwo').modal('show');
                } else if (res.includes('data-qruser-config="qruser-upgrade-config-error"') || res.trimStart().startsWith('<script>')) {
                    $('#upgradeConfigDiv').append(res);
                }
                _this.removeData('submit');
                _this.text(qrUpgradeConfigSubmit.upgrade_next_step);
            },
            error: function () {
                _this.removeData('submit');
                _this.text(qrUpgradeConfigSubmit.upgrade_next_step);
            },
        });
    }
});

function numberBlur(min, max, _this) {
    var num = $(_this).val();

    if (num >= min && num <= max) {
        return true;
    }

    if (num < min) {
        $(_this).val(min);
        return true;
    }
    if (num > min) {
        $(_this).val(max);
        return true;
    }
}

//单选
var qrLinkageControls = ".configoption_form input[type='radio'],.configoption_form input[type='checkbox']";
$(document).off('click.qrUpgradeLinkage', qrLinkageControls).on(
    'click.qrUpgradeLinkage',
    qrLinkageControls,
    function () {
        var cid = $(this).data('optionid'),
            sub_id = $(this).data('subid'),
            pid = $('input[name="pid"]').val();
        var data = { cid: cid, sub_id: sub_id, pid: pid };
        if (cid) {
            $.ajax({
                url: '/getLinkAgeList',
                data: data,
                dataType: 'json',
                type: 'get',
                success: function (e) {
                    if (e.status != 200) {
                        toastr.error('配置项错误');
                        return false;
                    }
                    appendLinkAge(data, e);
                },
            });
            // return false;
        }
    },
);

function appendLinkAge(data, response) {
    const target = $('.lingAge-' + $.escapeSelector(String(data.cid)) + '-son').empty();
    for (const option of response.data[0].son) {
        const row = $('<div>').addClass('form-group row configureproduct');
        const title = $('<label>')
            .addClass('col-md-2 col-form-label')
            .attr('for', 'example-search-input')
            .text(option.option_name);
        if (option.notes) {
            title.append(
                $('<span>')
                    .attr({
                        'data-toggle': 'tooltip',
                        'data-placement': 'right',
                        title: option.notes,
                    })
                    .append($('<i>').addClass('bx bxs-help-circle pointer text-primary')),
            );
        }
        const choices = $('<div>')
            .addClass('btn-group btn-group-toggle mt-2 mt-xl-0')
            .attr('data-toggle', 'buttons');
        for (const sub of option.sub) {
            const selected = option.checkSubId == sub.id;
            const input = $('<input>')
                .addClass('form-check-input')
                .attr({
                    id: 'config' + option.id + '_' + sub.id,
                    type: 'radio',
                    'data-optionid': data.cid,
                    'data-subid': sub.id,
                    name: 'configoption[' + option.id + ']',
                    value: sub.id,
                })
                .prop('checked', selected);
            choices.append(
                $('<label>')
                    .addClass('btn btn-primary btn-sm')
                    .toggleClass('active', selected)
                    .append(input, document.createTextNode(sub.option_name)),
            );
        }
        row.append(title, $('<div>').addClass('col-md-10').append(choices));
        target.append(row);
    }
}
