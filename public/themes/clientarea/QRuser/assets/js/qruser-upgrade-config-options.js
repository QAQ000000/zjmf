var qrUpgradeConfigOptions = JSON.parse(
    Array.from(document.querySelectorAll('script[data-qruser-config="qruser-upgrade-config-options"]')).pop()
        .textContent,
);
var links = qrUpgradeConfigOptions.links;
$('.selectpicker').selectpicker();
//下拉
$('form[data-class="configoption_form"] select').change(function () {
    configoption_ajax();
});
//单选
$(
    'form[data-class="configoption_form"] input[type="radio"],form[data-class="configoption_form"] input[type="checkbox"]',
).click(function () {
    configoption_ajax();
});
$('.configoption_range').mousedown(function () {
    $(this).data('active', true);
});
$('.configoption_range').mousemove(function () {
    rangeChange($(this));
    $(this).removeData('active');
    configoption_ajax();
});
var range = 0;
var dataSub;
var sectionShow;
function rangeNum(val, min, max, qty_stage) {
    sectionShow = false;
    if (val % qty_stage == 0 || val == min || val == max) {
        dataSub.map((item) => {
            if (val >= item.qty_minimum && val <= item.qty_maximum) {
                sectionShow = true;
            }
        });
        if (sectionShow) {
            range = val;
            return;
        } else {
            val++;
            rangeNum(val, min, max, qty_stage);
        }
    } else {
        val++;
        rangeNum(val, min, max, qty_stage);
    }
}
function rangeChange(_this) {
    let qty_stage = parseInt($(_this).attr('qty_stage'));
    let minNum = parseInt($(_this).attr('min'));
    let maxNum = parseInt($(_this).attr('max'));
    dataSub = JSON.parse($(_this).attr('data-sub'));
    //if($(_this).data("active")){
    range = $(_this).val();
    rangeNum(parseInt(range), parseInt(minNum), parseInt(maxNum), parseInt(qty_stage));
    // if (range_sub($(_this), range)) {
    // $(_this).siblings(".configoption_range_val").val(range);
    // } else {
    // // $(_this).val($(_this).siblings(".configoption_range_val").val());
    // $(_this).val(range);
    // }
    $(_this).siblings('.configoption_range_val').val(range);
    $(_this).val(range);
    $(_this)
        .siblings('.range_none')
        .each(function () {
            if (parseFloat($(this).attr('title')) < parseFloat(range)) {
                $(this).hide();
            } else {
                $(this).show();
            }
        });
    let blNum = ((parseInt(range) - parseInt(minNum)) / (parseInt(maxNum) - parseInt(minNum))) * 100;
    $(_this).css('background', 'linear-gradient(to right, #0064ff, #F1F3F8 ' + blNum + '%, #F1F3F8)');
    //}
}
// 移动端滑动
$('.main-content').off('touchend.qrUpgradeOptions', '.configoption_range').on('touchend.qrUpgradeOptions', '.configoption_range', function (e) {
    rangeChange(this);
});
$('.main-content').off('touchmove.qrUpgradeOptions', '.configoption_range').on('touchmove.qrUpgradeOptions', '.configoption_range', function (e) {
    rangeChange(this);
});

// $(document).on('click',':not(.configoption_range_val)',function(){
// $(".configoption_range_val").each(function (i) {

// if($(this).data("active")){
// $(this).removeData("active");
// numberKeyup2($(this));
// }
// })
// })

function numberKeyup(_this) {
    $(_this).data('active', true);

    const min = $(_this).attr('min'),
        max = $(_this).attr('max'),
        val = $(_this).val();

    if (parseFloat(val) > parseFloat(max)) {
        $(_this).val(parseFloat(max));
    }
    if (parseFloat(val) < parseFloat(min)) {
        $(_this).val(parseFloat(min));
    }

    $('.configoption_range_val').each(function (i) {

        if ($(this).data('active')) {
            $(this).removeData('active');
            numberKeyup2($(this));
        }
    });
}
function numberKeyup2(_this) {
    //输入
    _this.val(_this.val().replace(/[^\d]/g, ''));
    var min = _this.attr('min');
    var max = _this.attr('max');
    var val = min != '' ? min : '0';
    if (_this.val() == '') _this.val(val);
    var number = _this.val();
    if (range_sub(_this.siblings('.configoption_range'), number)) {
        _this.siblings('.configoption_range').val(number);
    } else {
        _this.val(_this.siblings('.configoption_range').val());
        number = _this.siblings('.configoption_range').val();
    }
    let blNum = ((parseInt(_this.val()) - parseInt(min)) / (parseInt(max) - parseInt(min))) * 100;
    _this
        .siblings('.configoption_range')
        .css('background', 'linear-gradient(to right, #0064ff, #F1F3F8 ' + blNum + '%, #F1F3F8)');
    if (
        $(_this).val() % $(_this).attr('qty_stage') != 0 &&
        $(_this).val() != $(_this).attr('min') &&
        $(_this).val() != $(_this).attr('max')
    ) {
        toastr.error(`请输入${$(_this).attr('qty_stage')}的倍数`);
        _this.val($(_this).attr('min'));
        _this.siblings('.configoption_range').css('background', '#ebeff4').val($(_this).attr('min'));
    }
    _this.siblings('.range_none').each(function () {
        if (parseFloat($(this).attr('title')) < parseFloat(number)) {
            $(this).hide();
        } else {
            $(this).show();
        }
    });
    configoption_ajax();
}

//滑块
function range_sub(range, val) {
    var sub = range.data('sub');
    var range_v = 0,
        range_i;
    $.each(sub, function (i, v) {
        range_i = i + 1;
        if (v.qty_minimum > val || v.qty_maximum < val) range_v += 1;
    });
    if (range_i == range_v) return false;
    return true;
}
function configoption_ajax() {
    config_options_links(); //对前面匹配的再次匹配，防止无效的条件判断。
    $('.selectpicker').selectpicker('refresh');
}
configoption_ajax();

//高级配置项
function config_options_links() {
    if (!links) return false;
    clear_disabled();
    var config_result_array = {};
    var key_num = 0;
    $.each(links, function (key, val) {
        //条件
        var configcondition = config_condition(val);


        //结果
        if (configcondition) {
            $.each(val.result, function (result_key, result_val) {
                var val_config = {},
                    sneq = {},
                    seq = {},
                    config_result_json = {};
                if (config_result_array[result_val.config_id] == undefined)
                    config_result_array[result_val.config_id] = {};
                else config_result_json = config_result_array[result_val.config_id];

                val_config['config_id'] = result_val.config_id;
                val_config['sneq'] = config_result_json.sneq;
                val_config['seq'] = config_result_json.seq;
                if (result_val.relation == 'sneq') {
                    if (!config_result_json.hasOwnProperty('sneq')) {
                        sneq = result_val.sub_id;
                    } else {
                        $.each(config_result_json.sneq, function (seq_key, seq_val) {
                            sneq[seq_key] = seq_val;
                        });
                        $.each(result_val.sub_id, function (seq_key, seq_val) {
                            sneq[seq_key] = seq_val;
                        });
                    }
                    val_config['sneq'] = sneq;
                } else if (result_val.relation == 'seq') {
                    if (!config_result_json.hasOwnProperty('seq')) {
                        seq = result_val.sub_id;
                    } else {
                        $.each(config_result_json.seq, function (seq_key, seq_val) {
                            seq[seq_key] = seq_val;
                        });
                        $.each(result_val.sub_id, function (seq_key, seq_val) {
                            seq[seq_key] = seq_val;
                        });
                    }
                    val_config['seq'] = seq;
                }
                config_result_array[result_val.config_id] = val_config;
            });

            //config_result(val.result);
        }
    });
    $.each(config_result_array, function (key, val) {
        var seq_sub_id = {},
            result = {},
            result_v = {};
        if (val.seq && val.sneq) {
            $.each(val.seq, function (seq_key, seq_val) {
                $.each(val.sneq, function (sneq_key, sneq_val) {
                    if (sneq_key != seq_key) {
                        seq_sub_id[seq_key] = seq_val;
                    }
                });
            });
            result_v['config_id'] = val.config_id;
            result_v['relation'] = 'seq';
            result_v['sub_id'] = seq_sub_id;
        } else if (val.seq) {
            result_v['config_id'] = val.config_id;
            result_v['relation'] = 'seq';
            result_v['sub_id'] = val.seq;
        } else if (val.sneq) {
            result_v['config_id'] = val.config_id;
            result_v['relation'] = 'sneq';
            result_v['sub_id'] = val.sneq;
        }
        result[0] = result_v;
        config_result(result);

    });


}
//清除disabled
function clear_disabled() {
    $('.configureproduct input').parent().removeClass('disabled');
    $('.configureproduct input').removeAttr('disabled');
    $('.configureproduct select option').removeAttr('disabled');
    $('.configureproduct select').removeClass('disabled');
}
//判断条件是否成立
function config_condition(condition) {
    var _condition = false,
        _condition2 = true;
    if (condition.relation == 'seq') {
        $.each(condition.sub_id, function (sub_key, sub_val) {
            if ($('#config' + condition.config_id).length > 0) {
                conditionTagName = $('#config' + condition.config_id)[0].tagName.toLowerCase();
                if (conditionTagName == 'select' && $('#config' + condition.config_id).val() == sub_key) {
                    _condition = true;
                } else if (
                    conditionTagName == 'input' &&
                    $('#config' + condition.config_id).val() >= sub_val.qty_minimum &&
                    $('#config' + condition.config_id).val() <= sub_val.qty_maximum
                ) {
                    _condition = true;
                }
            } else if ($('#config' + condition.config_id + '_' + sub_key).length > 0) {
                if ($('#config' + condition.config_id + '_' + sub_key + ':checked').val() == sub_key) {
                    _condition = true;
                }
            }
        });
    } else if (condition.relation == 'sneq') {
        $.each(condition.sub_id, function (sub_key, sub_val) {
            if ($('#config' + condition.config_id).length > 0) {
                conditionTagName = $('#config' + condition.config_id)[0].tagName.toLowerCase();
                if (conditionTagName == 'select') {
                    if ($('#config' + condition.config_id).val() != sub_key) {
                        _condition = true;
                    } else {
                        _condition2 = false;
                    }
                } else if (conditionTagName == 'input') {
                    if (
                        $('#config' + condition.config_id).val() <= sub_val.qty_minimum ||
                        $('#config' + condition.config_id).val() >= sub_val.qty_maximum
                    ) {
                        _condition = true;
                    } else {
                        _condition2 = false;
                    }
                }
            } else if ($('#config' + condition.config_id + '_' + sub_key).length > 0) {
                if ($('#config' + condition.config_id + '_' + sub_key + ':checked').val() != sub_key) {
                    _condition = true;
                } else {
                    _condition2 = false;
                }
            }


        });
        //_condition=false;
    }
    if (_condition2 == false) return _condition2;
    return _condition;
}
//结果
function config_result(result) {
    $.each(result, function (result_key, result_val) {
        var configoption = $("input[name='configoption[" + result_val.config_id + "]']"); //匹配的数据绑定的标签


        var conditionConfig = '#config' + result_val.config_id;
        if ($(conditionConfig).length > 0) {

            conditionTagName = $(conditionConfig)[0].tagName.toLowerCase();
            if (result_val.relation == 'seq') {
                if (conditionTagName == 'select') {
                    var selected_val = $(conditionConfig).val();
                    $(conditionConfig).find('option').attr('disabled', 'disabled');
                } else if (conditionTagName == 'input') {
                    $(conditionConfig).attr('disabled', 'disabled');
                    $(conditionConfig).parent().addClass('disabled');
                }
            } else {
                if (conditionTagName == 'select') {
                    var selected_val = $(conditionConfig).val();
                    $(conditionConfig).find('option').removeAttr('disabled');
                } else if (conditionTagName == 'input') {
                    $(conditionConfig).removeAttr('disabled');
                    $(conditionConfig).parent().removeClass('disabled');
                }
            }
        } else {
            if (result_val.relation == 'seq') {
                configoption.attr('disabled', 'disabled');
                configoption.parent().addClass('disabled');
            } else if (result_val.relation == 'sneq') {
                configoption.removeAttr('disabled');
                configoption.parent().removeClass('disabled');
            }
        }
        var subSeq = [],
            subSeqChecked = false,
            subSneq = [],
            subSneqChecked = false,
            subSeqNumber = [],
            subSeqNum = false,
            subSeqQtyMin;
        var count = Object.keys(result_val.sub_id).length,
            num = 0;
        $.each(result_val.sub_id, function (key, val) {
            var conditionConfigId = conditionConfig + '_' + key;

            if ($(conditionConfig).length > 0) {
                //配置项ID
                condition_subid = Number($(conditionConfig).val());

                if (result_val.relation == 'seq') {
                    //匹配的数据相等 除了相等的值，其它禁选择

                    if ($(conditionConfig).data('type') == 'number') {
                        //数字类型
                        $(conditionConfig).removeAttr('disabled');
                        $(conditionConfig).parent().removeClass('disabled');
                        if (!subSeqQtyMin) subSeqQtyMin = val.qty_minimum;
                        if (condition_subid < val.qty_minimum || condition_subid > val.qty_maximum) {
                            num++;
                            if (count == num) {
                                number = subSeqQtyMin;
                                $(conditionConfig).val(number);
                                $(conditionConfig).siblings('.configoption_range').val(number);
                            }


                        }
                    } else {
                        $(conditionConfig)
                            .find('#sub' + key)
                            .removeAttr('disabled');
                        //$(conditionConfig).find("#sub" + key).prop("selected", false);
                        //if ($(conditionConfig).is(":selected")) subSneqChecked = true;
                        if (selected_val == $('#sub' + key).val()) subSeqChecked = true;
                        subSeq[key] = conditionConfig;
                    }
                } else if (result_val.relation == 'sneq') {
                    //匹配的数据不相等 相等的值禁选择
                    if ($(conditionConfig).data('type') == 'number') {
                        //数字类型
                    } else {
                        $(conditionConfig)
                            .find('#sub' + key)
                            .attr('disabled', 'disabled');
                        //$(conditionConfig).find("#sub" + key).prop("selected", false);
                        //if ($(conditionConfig).is(":selected")) subSeqChecked = true;
                        if (selected_val == $('#sub' + key).val()) subSneqChecked = true;
                        subSneq[key] = conditionConfig;
                    }
                }
            } else if ($(conditionConfigId).length > 0) {
                //配置项配置ID
                if (result_val.relation == 'seq') {
                    //匹配的数据相等
                    subSeq[key] = conditionConfigId;
                    if ($(conditionConfigId).is(':checked')) subSeqChecked = true;
                    $(conditionConfigId).removeAttr('disabled');
                    $(conditionConfigId).parent().removeClass('disabled');
                } else if (result_val.relation == 'sneq') {
                    subSneq[key] = conditionConfigId;
                    if ($(conditionConfigId).is(':checked')) subSneqChecked = true;
                    //匹配的数据不相等 相等的值禁选择
                    $(conditionConfigId).attr('disabled', 'disabled');
                    $(conditionConfigId).parent().addClass('disabled');
                    $(conditionConfigId).prop('checked', false);
                    $(conditionConfigId).parent().removeClass('active');
                }
            }
        });
        var checkedSubSeq = false,
            checkedSnubSeq = false;
        if ($(conditionConfig).length > 0) {
            //conditionConfig 类型结果判断
            $.each($(conditionConfig).find('option'), function () {
                if (subSeq.length > 0) {

                    if ($(this).attr('disabled')) {
                        $(this).prop('selected', false);
                    } else if (!checkedSubSeq && subSeq[$(this).val()] && !subSeqChecked) {
                        $(this).prop('selected', true);
                        checkedSubSeq = true;
                    }
                } else if (subSneq.length > 0) {
                    if ($(this).attr('disabled')) {
                        $(this).prop('selected', false);
                    } else if (!checkedSnubSeq && subSneqChecked) {
                        $(this).prop('selected', true);
                        checkedSnubSeq = true;
                    }
                }
            });
        } else {
            //conditionConfigId 类型结果判断
            $.each(configoption, function (i, v) {
                if (subSeq.length > 0) {

                    if ($(this).attr('disabled')) {

                        $(this).prop('checked', false);
                        $(this).parent().removeClass('active');
                    } else if (!checkedSubSeq && subSeq[$(this).val()] && !subSeqChecked) {
                        $(this).prop('checked', true);
                        $(this).parent().addClass('active');
                        checkedSubSeq = true;
                    }
                } else if (subSneq.length > 0) {
                    if ($(this).attr('disabled')) {
                        $(this).prop('checked', false);
                        $(this).parent().removeClass('active');
                    } else if (!checkedSnubSeq && subSneqChecked) {
                        $(this).prop('checked', true);
                        $(this).parent().addClass('active');
                        checkedSnubSeq = true;
                    }
                }
            });
        }
    });
}
