
<div class="mb-1 configPanel" id="add_disk" style="display: none;">
    <p class="table-title">新增磁盘 <span class="backToList"  onclick='backToList()'>&lt; 返回</span></p>
    <div class="upgrade-content mb10">
        <p class="content-label" style="width: 100px;">新增数据盘：</p>
        <div class="content-value add-disk">
            <span class="text-btn cursor add-dataDisk"><span class="add_icon">+</span>增加一块数据盘</span>
            <div class="disk-box">
            </div>
        </div>
    </div>
    <div class="kky_tip mt-1">
        <p>升级须知</p>
        <p>1台实例最多可挂载<span class="max-disk red">-</span>块数据盘</p>
    </div>
    <p class="table-title">价格总览</p>
    <div class="price-pannel">
        <div class="f14">
            <p><b>已选配置：</b></p>
            <p>新增磁盘：<span class="select-add-disk">-</span></p>
            <p class="f16"><b>费用总计：<span class="required">￥<span id="total_price_add_disk">0.00</span></span></b></p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light" id="addDiskBuyBtn">立即升级</button>
    </div>
</div>
<script>
    // 进入新增磁盘
    //#region
    let addDiskParams = {
        config_id:"",
        id:"",
        disk_count:0,
        max_count:0,
        price:0,
        disks:[]
    }
    let addtype = 1
    let add_disk_list = []

    $('#addDiskBtn').click(function () {
        $('.configPanel').hide();
        $('#add_disk').fadeIn();
        // 初始化
        addDiskParams = {
            config_id:"",
            id:"",
            disk_count:0,
            max_count:0,
            price:0,
            disks:[]
        }
        addtype = 1
        add_disk_list = []
        $('#add_disk .disk-box').html(' ')
        $('.add-dataDisk').off('click')
        $('.disk-box').off('click','.del-disk')

        // 获取配置
        getAddDiskConfig()
        $('.add-dataDisk').click(function(){
            let diskNum=$('#add_disk .disk-box').find('.disk-one').length
            if(addDiskParams.max_count-addDiskParams.disk_count-diskNum<1) return

            $('.disk-box').append(addDiskHtml(diskNum))

            $('#add_disk .protect-list').on('click','li',function(){
                let index = $(this).parents('.disk-one').data('index')
                addDiskParams.disks[index-1] = {
                    size: $(this).attr('data-value'),
                    id: $(this).attr('data-id')
                }
                $(this).addClass('active').siblings().removeClass('active')
                debounce(getAddDiskPrice,500)
            })
            // 默认点击第一个
            $('#add_disk .disk-box .disk-one').eq(diskNum).find('li').eq(0).click()
            showDelBtn()
            calcRestDisk()
            debounce(getAddDiskPrice,500)
            canAdd()
        })

        // 删除数据盘
        $('.disk-box').on('click','.del-disk',function(){
            $(this).parents('.disk-one').remove()
            let diskIndex=$('#add_disk .disk-box').find('.disk-one').length
            for (let i = 0; i < diskIndex; i++) {
                let disk = $('.disk-box .disk-one').eq(i)
                disk.attr('data-index',i+1)
                disk.find('.control-content').children('.number').attr('id',`num${i+1}`)
            }
            showDelBtn()
            calcRestDisk()
            debounce(getAddDiskPrice,500)
            canAdd()
        })
    });

    // 是否可以新增
    function canAdd(){
        if(addDiskParams.max_count-addDiskParams.disk_count-$('#add_disk .disk-box').find('.disk-one').length<1){
            $('.add-dataDisk').hide()
        }else{
            $('.add-dataDisk').fadeIn()
        }
    }

    // 是否可以删除
    function showDelBtn(){
        let diskIndex=$('#add_disk .disk-box').find('.disk-one').length

        if(diskIndex===1){
            $('#add_disk .disk-box').find('.disk-one').eq(0).find('.del-disk').addClass('hide')
        }else{
            $('#add_disk .disk-box').find('.disk-one').eq(0).find('.del-disk').removeClass('hide')
        }
    }

    function noAddDiskConfig(str){
        $('.max-disk').html(0)
        $('.rest-disk').html(0)
        $('.add-disk').html("<p class='add-disk-error'>"+str+"</p>")
        $('#addDiskBuyBtn').attr("disabled",true);
        $('.select-add-disk').html('-')
    }

    function getAddDiskConfig(){
        try {
        let data='id='+ product_id + "&func=upgradeConfig&type=upgrade_add_disk"
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:data,
            success:function(res){
                if(res.status==200){
                    addtype = res.data.type
                    addDiskParams.config_id = res.data.config_id
                    addDiskParams.disk_count = res.data.disk_count
                    addDiskParams.max_count = res.data.max_count
                    $('.max-disk').html(addDiskParams.max_count)
                    let rest_num = addDiskParams.max_count - res.data.disk_count < 0 ? 0 : addDiskParams.max_count - res.data.disk_count
                    $('.rest-disk').html(rest_num)
                    if(addtype == 1){
                        add_disk_list = res.data.list || []
                        if(!add_disk_list.length){
                            noAddDiskConfig('暂无可升级配置，请联系管理员~')
                        }
                        if(rest_num<1){
                            noAddDiskConfig('磁盘已达上限，请联系管理员~')
                        }else{
                            $('.add-dataDisk').trigger('click')
                        }
                    }else{
                        noAddDiskConfig('暂不支持磁盘梯度配置升级，请联系管理员~')
                    }
                }else{
                    noAddDiskConfig('暂无可新增磁盘，请联系管理员~')
                    Swal.fire("", res.msg, "error");
                }
            }
        })
      } catch (err) {
      }
    }

    function calcRestDisk(){
        let diskIndex=$('#add_disk .disk-box').find('.disk-one').length
        let rest_num = addDiskParams.max_count - addDiskParams.disk_count - diskIndex < 0 ? 0 : addDiskParams.max_count - addDiskParams.disk_count - diskIndex
        $('.rest-disk').html(rest_num)
    }

    function calcDiskInfo(){
        let str=''
        addDiskParams.disks.forEach((disk,index) => {
            if(index==0){
                str+=disk.size
            }else{
                str+='/'+disk.size
            }
        });
        $('.select-add-disk').html(str)
    }

    // 新增磁盘html
    function addDiskHtml(diskNum){
        let diskHtmlStr = ''
            add_disk_list.forEach((item,index)=>{
                diskHtmlStr +=
                '<li class="cursor" data-value="'+item.value+'" data-id="'+item.id+'">'+item.value+'</li>'
            })
        let str='<div class="disk-one" data-index="'+(diskNum+1)+'">' +
                '<div class="disk-content">' +
                    '<div class="control-content protect-list" style="line-height: 1;">'+
                    diskHtmlStr +
                    '<span class="text-btn del-disk cursor">删除</span>'+
                    '</div>'+
                '</div>'
        return str
    }

    function getAddDiskPrice(){
        calcDiskInfo()
        let query =''
        addDiskParams.disks.forEach(function (item,index) {
            query += '&config_options['+addDiskParams.config_id+']='+item.id
        })
        let data='id='+ product_id + "&func=upgradePrice&type=upgrade_add_disk" + query
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:data,
            success:function(res){
                if  (res.status == 200){
                    addDiskParams.price = res.data.price || 0
                    $('#total_price_add_disk').html(Number(addDiskParams.price).toFixed(2))
                    $('#addDiskBuyBtn').attr("disabled",false);
                }else{
                    $('#addDiskBuyBtn').attr("disabled",true);
                    Swal.fire('',res.msg||res.message, "info");
                }
            }
        })
    }

    $('#addDiskBuyBtn').on('click',function (){
        let query =''
        addDiskParams.disks.forEach(function (item,index) {
            query += '&config_options['+addDiskParams.config_id+']='+item.id
        })
        let data='id='+ product_id + "&func=addDiskOrder&type=upgrade_add_disk"+query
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
