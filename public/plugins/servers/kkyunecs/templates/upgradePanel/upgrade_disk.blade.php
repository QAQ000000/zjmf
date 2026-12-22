<div class="mb-1 configPanel" id="upgrade_disk" style="display: none;">
    <p class="table-title">磁盘扩容 <span class="backToList"  onclick='backToDiskList()'>&lt; 返回</span></p>
    <div class="upgrade-content mb10">
        <p class="content-label" style="width: 100px;">磁盘ID：</p>
        <div class="content-value disk-info">-</div>
    </div>
    <div class="upgrade-content mb10">
        <p class="content-label " style="width: 100px;"><span class="disk_property_txt">-</span>：</p>
        <div class="content-value upgrade-disk">
            <div class="disk-list protect-list">
            </div>
        </div>
    </div>
    <p class="table-title">价格总览</p>
    <div class="price-pannel">
        <div class="f14">
            <p><b>已选配置：</b></p>
            <p>当前磁盘：<span class="select-upgrade-disk">-</span></p>
            <p class="f16"><b>费用总计：<span class="required">￥<span id="total_price_upgrade_disk">0.00</span></span></b></p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light" id="upgradeDiskBuyBtn">立即升级</button>
    </div>
</div>
<script>
    // 进入升级磁盘
    //#region

    let selectDiskInfo = {
        id:'',
        disk_property_txt:'-',
    }
    let upgradeDiskParams = {
        id:"",
        config_id:"",
        price:0,
        size:0
    }
    // let upgrade_disk_config={
    //     min: 1,
    //     max: 2,
    //     step: 1,
    // }
    let upgradeType = 1//type 1-单选 2-阶梯
    let disk_list = []

    $('.disk-table').on('click','#upgrade_disk_btn',function(){
        // 初始化
        upgradeDiskParams = {
            id:"",
            config_id:"",
            price:0,
            size:0
        }
        // upgrade_disk_config={
        //     min: 1,
        //     max: 2,
        //     step: 1,
        // }
        upgradeType = 1
        disk_list = []

        // 磁盘信息
        selectDiskInfo.id = $(this).data('disk_identity')
        selectDiskInfo.disk_property_txt = $(this).data('disk_property_txt')

        $('#upgrade_disk').fadeIn();
        $('.disk-list-page').hide()

        $('.disk-info').html(selectDiskInfo.id)
        $('.disk_property_txt').html(selectDiskInfo.disk_property_txt)

        // 获取配置
        getupgradeDiskConfig()
    })

    function noUpgradeDiskConfig(str){
        $('.upgrade-disk').html("<p class='upgrade-disk-error'>"+str+"</p>")
        $('#upgradeDiskBuyBtn').attr("disabled",true);
        $('.select-upgrade-disk').html('-')
    }

    function getupgradeDiskConfig(){
        try {
        let data='id='+ product_id + "&func=upgradeConfig&type=upgrade_expand_disk&identity=" + selectDiskInfo.id
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:data,
            success:function(res){
                if(res.status==200){
                    upgradeType = res.data.type//保存配置
                    upgradeDiskParams.config_id = res.data.config_id
                    if(upgradeType == 1){
                        disk_list = res.data.list || []

                        let diskHtmlStr = ''
                        if(!disk_list.length){
                            noUpgradeDiskConfig('暂无可升级配置，请联系管理员~')
                            return
                        }
                        disk_list.forEach((item,index)=>{
                            diskHtmlStr +=
                            '<li class="cursor " data-value="'+item.value+'" data-id="'+item.id+'">'+item.value+'G</li>'
                        })
                        $('.disk-list').html(diskHtmlStr)

                        $('#upgrade_disk .disk-list').off('click','li')
                        $('#upgrade_disk .disk-list').on('click','li',function(){
                            upgradeDiskParams.id=$(this).attr('data-id')
                            upgradeDiskParams.size=$(this).attr('data-value')
                            $('.select-upgrade-disk').html(upgradeDiskParams.size + 'G')
                            $(this).addClass('active').siblings().removeClass('active')
                            debounce(getUpgradeDiskPrice,500)
                        })

                        // 默认点击第一个
                        $('#upgrade_disk .disk-list li').eq(0).click()
                    }else{
                        noUpgradeDiskConfig('暂不支持磁盘梯度配置升级，请联系管理员~')
                        // upgrade_disk_config.min = res.data.min
                        // upgrade_disk_config.max = res.data.max
                        // upgrade_disk_config.step = res.data.step
                        // diskHtmlStr = '<div id="upgrade_disk_num" class="number" data-min="'+upgrade_disk_config.min+'" data-max="'+upgrade_disk_config.max+'" data-step="'+upgrade_disk_config.step+'" data-value="'+upgrade_disk_config.min+'" data-multiple="false"></div>'+
                        // ' <span class="disk-tip">容量范围'+upgrade_disk_config.min+'-'+upgrade_disk_config.max+'GB</span>'
                        // upgradeDiskParams.size = upgrade_disk_config.min

                        // if(upgrade_disk_config.min >= upgrade_disk_config.max){
                        //     noUpgradeDiskConfig('您的配置已达最大值')
                        // }else{
                        //     $('.disk-list').html(diskHtmlStr)
                        //     // 初始化计数器
                        //     NumInput.init(`#upgrade_disk_num`,{
                        //         change:function (val) {
                        //             $('.select-upgrade-disk').html(val + 'G')
                        //             upgradeDiskParams.size = val
                        //             debounce(getUpgradeDiskPrice,500)
                        //         }
                        //     })
                        // }
                    }
                }else{
                    noUpgradeDiskConfig('暂无可升级配置，请联系管理员~')
                    Swal.fire("", res.msg, "error");
                }
            }
        })
      } catch (err) {
      }
    }

    function getUpgradeDiskPrice(){
        let data='id='+ product_id + "&func=upgradePrice&type=upgrade_expand_disk&identity=" + selectDiskInfo.id+"&config_options["+upgradeDiskParams.config_id+"]="+ upgradeDiskParams.id
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:data,
            success:function(res){
                if  (res.status == 200){
                    upgradeDiskParams.price = res.data.price || 0
                    $('#total_price_upgrade_disk').html(Number(upgradeDiskParams.price).toFixed(2))
                    $('#upgradeDiskBuyBtn').attr("disabled",false);
                }else{
                    $('#upgradeDiskBuyBtn').attr("disabled",true);
                    Swal.fire('',res.msg||res.message, "info");
                }
            }
        })
    }

    $('#upgradeDiskBuyBtn').on('click',function (){
        let data='id='+ product_id + "&func=upgradeExpandDiskOrder&type=upgrade_expand_disk&identity=" + selectDiskInfo.id+"&config_options["+upgradeDiskParams.config_id+"]="+ upgradeDiskParams.id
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
