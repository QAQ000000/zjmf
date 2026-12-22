<div class="mb-1 configPanel" id="upgradeProtect" style="display: none;">
    <p class="table-title">防护升级 <span class="backToList"  onclick='backToList()'>&lt; 返回</span></p>
    <div class="upgrade-content mb10">
        <p class="content-label" style="width: 130px;">DDoS原生防护：</p>
        <div class="content-value">
            <span class="protect-no-tip" style="display: none;line-height: calc(1.5em + 0.94rem + 2px);">暂无可升级防护选项</span>
            <ul class="protect-list">
            </ul>
        </div>
    </div>
    <p class="table-title">价格总览</p>
    <div class="price-pannel">
        <div class="f14">
            <p><b>已选配置：</b></p>
            <p>当前防护：<span class="select-protect">-</span></p>
            <p class="f16"><b>费用总计：<span class="required">￥<span id="total_price_protect">0.00</span></span></b></p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light" id="upgradeProtectBuyBtn">立即升级</button>
    </div>
</div>
<script>
    // 进入升级防护
    //#region
    let upgradeProtectParams = {
        id:"",
        config_id:"",
        price:0,
        protect:'',
    }
    let protect_list = []
    $('#upgradeProtectBtn').click(function () {
        $('.configPanel').hide();
        $('#upgradeProtect').fadeIn();
        // 初始化
        protect_list = []
        upgradeProtectParams = {
            id:"",
            config_id:"",
            price:0,
            protect:''
        }
        $('.protect-list').html('')
        $('.protect-list').off('click','li')
        // 获取配置
        getProtectUpgradeConfig()

        $('.protect-list').on('click','li',function(){
            console.log(1111111);

            upgradeProtectParams.protect = $(this).attr('data-value')
            upgradeProtectParams.config_id = $(this).attr('data-config_id')
            upgradeProtectParams.id = $(this).attr('data-id')

            $(this).addClass('active').siblings().removeClass('active')
            $('.select-protect').html(upgradeProtectParams.protect + 'G')
            debounce(getProtectPrice,300)
        })
    });


    function getProtectUpgradeConfig(){
        try {
        let data='id='+ product_id + "&func=upgradeConfig&type=upgrade_protect"
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:data,
            success:function(res){
                if(res.status==200){
                    protect_list = res.data || []
                    //成功
                    protect_list=res.data || [];
                    if(protect_list.length){
                        protect_list.forEach((item,index)=>{
                            let htmlStr=
                            '<li class="cursor '+(index==0?'active':'')+'" data-value="'+item.protect+'" data-config_id="'+item.config_id+'" data-id="'+item.id+'">'+item.protect+'G</li>'
                            $('.protect-list').append(htmlStr)
                        })
                        upgradeProtectParams.config_id = protect_list[0].config_id
                        upgradeProtectParams.id = protect_list[0].id
                        upgradeProtectParams.protect = protect_list[0].protect
                        $('.select-protect').html(upgradeProtectParams.protect + 'G')
                        getProtectPrice()
                    }else{
                        $('#upgradeProtectBuyBtn').attr("disabled",true);
                        $('.protect-no-tip').fadeIn();
                        $('.protect-list').hide();
                        $('.select-protect').html('-')
                    }
                }else{
                    $('.protect-no-tip').fadeIn();
                    $('.protect-list').hide();
                    $('#upgradeProtectBuyBtn').attr("disabled",true);
                    $('.select-protect').html('-')
                    Swal.fire("", res.msg, "error");
                }
            }
        })
      } catch (err) {
      }
    }

    function getProtectPrice(){
        let data='id='+ product_id + "&func=upgradePrice&type=upgrade_protect&config_options["+upgradeProtectParams.config_id+"]="+ upgradeProtectParams.id
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:data,
            success:function(res){
                if  (res.status == 200){
                    upgradeProtectParams.price = res.data.price || 0
                    $('#total_price_protect').html(Number(upgradeProtectParams.price).toFixed(2))
                    $('#upgradeProtectBuyBtn').attr("disabled",false);
                }else{
                    $('#upgradeProtectBuyBtn').attr("disabled",true);
                    Swal.fire('',res.msg||res.message, "info");
                }
            }
        })
    }

    $('#upgradeProtectBuyBtn').on('click',function (){
        let data='id='+ product_id + "&func=upgradeProtectOrder&type=upgrade_protect&config_options["+upgradeProtectParams.config_id+"]="+ upgradeProtectParams.id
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
