<div class="mb-1 configPanel" id="upgradeBandwidth" style="display: none;">
    <p class="table-title">带宽升级 <span class="backToList"  onclick='backToList()'>&lt; 返回</span></p>
    <div class="upgrade-content mb10">
        <p class="content-label" style="width: 100px;">独享带宽：</p>
        <div class="content-value">
            <div style="display: inline-block;" id="drag" title="1Mbps" class="drag"  data-min="1" data-limit="1" data-max="2"
                data-step="1" data-unit="Mbps"
                data-value="1"  data-multiple="false"></div>
            <span class="bandwidth-max-tip" style="display: none;line-height: calc(1.5em + 0.94rem + 2px);">当前带宽已达到最大值</span>
        </div>
    </div>
    <div class="kky_tip mt-1">
        <p>升级须知</p>
        <p>支付完成后带宽大小会立即生效，无需重启服务。</p>
    </div>
    <p class="table-title">价格总览</p>
    <div class="price-pannel">
        <div class="f14">
            <p><b>已选配置：</b></p>
            <p>当前带宽：<span class="select-bandW">-</span></p>
            <p class="f16"><b>费用总计：<span class="required">￥<span id="total_price_bandwidth">0.00</span></span></b></p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light" id="upgradeBandwidthBuyBtn">立即升级</button>
    </div>
</div>
<script>
    // 进入升级带宽
    //#region
    let upgradeBandwidthParams = {
        config_id:"",
        price:0,
        min: 1,
        max: 2,
        step: 1
    }
    $('#upgradeBandwidthBtn').click(function () {
        $('.configPanel').hide();
        $('#upgradeBandwidth').fadeIn();
        // 初始化
        upgradeBandwidthParams = {
            config_id:"",
            price:0,
            min: 1,
            max: 2,
            step: 1
        }
        // 获取配置
        getBandwUpgradeConfig()
    });


     // 初始化组件
    function initComponent(){
        Drag.init('#drag,drag-input',{
            change:function (val) {
                $('.select-bandW').text(val+'Mbps')
                $('#drag').attr('title', val+'Mbps');
                debounce(getBandwidthPrice,200)
            }
        });
        $('.select-bandW').text($('.drag-input').val()+'Mbps')
        $('#drag').attr('title', $('.drag-input').val()+'Mbps');
        getBandwidthPrice();
    }
    function getBandwUpgradeConfig(){
        try {
        let data='id='+ product_id + "&func=upgradeConfig&type=upgrade_bandwidth"
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:data,
            success:function(res){
                if(res.status==200){
                    //成功
                    if(!res.data && !res.data.length) return

                    if(upgradeBandwidthParams.min>=upgradeBandwidthParams.max){
                        $('#upgradeBandwidthBuyBtn').attr("disabled",true);
                        $('.bandwidth-max-tip').fadeIn();
                        $('#drag').hide();
                    }else{
                        $('#upgradeBandwidthBuyBtn').attr("disabled",false);
                        $('.bandwidth-max-tip').hide();
                        $('#drag').fadeIn();
                    }

                    upgradeBandwidthParams.min = res.data.min
                    upgradeBandwidthParams.max = res.data.max
                    upgradeBandwidthParams.step = res.data.step
                    upgradeBandwidthParams.config_id = res.data.config_id
                    $('#drag').attr('data-min',0)
                    $('#drag').attr('data-limit',upgradeBandwidthParams.min)
                    $('#drag').attr('data-value',upgradeBandwidthParams.min)
                    $('#drag').attr('data-max',upgradeBandwidthParams.max)
                    $('#drag').attr('data-step',upgradeBandwidthParams.step)
                    initComponent()

                }else{
                    upgradeBandwidthParams.min = 1
                    upgradeBandwidthParams.max = 2
                    upgradeBandwidthParams.step = 1
                    Swal.fire("", res.msg, "error");
                    $('#upgradeBandwidthBuyBtn').attr("disabled",true);
                }
            }
        })
      } catch (err) {
      }
    }

    function getBandwidthPrice(){
        if($('.drag-input').val() == upgradeBandwidthParams.min){
            $('#upgradeBandwidthBuyBtn').attr("disabled",true);
        }else{
            $('#upgradeBandwidthBuyBtn').attr("disabled",false);
        }
        let data='id='+ product_id + "&func=upgradePrice&type=upgrade_bandwidth&config_options["+upgradeBandwidthParams.config_id+"]="+ $('.drag-input').val()
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:data,
            success:function(res){
                if  (res.status == 200){
                    upgradeBandwidthParams.price = res.data.price || 0
                    $('#total_price_bandwidth').html(Number(upgradeBandwidthParams.price).toFixed(2))
                    $('#upgradeBandwidthBuyBtn').attr("disabled",false);
                }else{
                    $('#upgradeBandwidthBuyBtn').attr("disabled",true);
                    Swal.fire('',res.msg||res.message, "info");
                }
            }
        })
    }

    $('#upgradeBandwidthBuyBtn').on('click',function (){
        let data='id='+ product_id + "&func=upgradeBandwidthOrder&type=upgrade_bandwidth&config_options["+upgradeBandwidthParams.config_id+"]="+ $('.drag-input').val()
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:data,
            success: function (res) {
                if (res.status == 200) {
                    Swal.fire('',res.msg, "success").then((isConfirm) => {
                        window.location.href="/viewbilling?id="+res.data.invoiceid
                    });
                } else {
                    Swal.fire('',res.msg||res.message, "info");
                }
            },
            error: function (res) {
                Swal.fire('',res.msg||res.message, "info");
            }
        });
    })
    //#endregion

</script>
