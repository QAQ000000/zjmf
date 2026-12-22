<style>
    input.form-control{
        display: inline-block;
        width: 200px;
        vertical-align: middle;
    }

    td>p{margin-bottom: 0;}

    /*为空（无数据）*/
    .empty{text-align: center;margin: 75px 0}
    .empty img{margin:0 auto}
    .empty p{line-height: 50px;margin-bottom: 10px;}
    .empty a{width:90px;text-align: center;}
    .empty.empty-sm{margin: 10px 0;}

    /* 文字链接 */
    .text-link{
        color: #49ff;
        cursor: pointer;
    }
    .required{
        color: red;
    }
    #whiteForm>div>*:nth-child(1){
        display: inline-block;
        width: 100px;
        text-align: right;
    }
    #whiteForm>div input,
    #whiteForm>div textarea
    {
        width: 400px;
    }
    /* #whiteForm>div select{
        width: 90px;
        margin-right: 10px;
        display: inline-block;
    } */
    #distpicker{
        width: 400px;
        display: inline-flex;
        justify-content: space-between;
        gap: 8px;
    }
    #distpicker select{
        flex: 1;
    }
    .selectWidth{
        width: 200px;
        display: inline-block;
    }
</style>
<script src="../../../../plugins/servers/kkyunecs/new_distpicker/distpicker.js"></script>
<div>
    <div class="card mb-1">
        <div class="card-body table_mode white-list">
            <form action="" class="card-search mb-3">
                <input class="form-control mb-2" type="text" name="ip" value="" placeholder="请输入IP地址"/>
                <input class="form-control mb-2" type="text" name="domain" value="" placeholder="请输入域名"/>
                <button type="button" class="btn btn-primary mb-2" id="search"><i class="mdi mdi-magnify search-icon text-white"></i> 搜索 </button>
                <button type="button" class="btn btn-primary mb-2" id="addWhite"><i class="bx bx-plus-medical"></i> 添加白名单 </button>
            </form>

            <div class="table-responsive" style="position: relative;">
                <div class="loading-container upgrade-disk-loading" style="display: none;">
                    <div class="loading-icon"></div>
                </div>
                <table class="table mb-0 white-table">
                    <thead class="thead-light">
                    <tr>
                        <th>实例ID/名称</th>
                        <th>IP地址</th>
                        <th>姓名/身份证</th>
                        <th>手机号</th>
                        <th>地址</th>
                        <th>域名</th>
                        <th>审核状态</th>
                        <th>添加时间</th>
                        <th>操作</th>
                    </tr>
                    </thead>
                    <tbody class="J_tbody">
                    </tbody>
                </table>
                <div class="table-pagination J_page">
                </div>
                <!--为空-->
                <div class="empty">
                    <p>您目前还没有白名单记录哦~</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    $(document).ready(function() {
        const currentUrl = new URL(window.location.href);
        $('.nav-item').click(function(){
            let tab=$(this).find('.nav-link span').html()
            if(tab==='域名白名单'){
                const currentUrl = new URL(window.location.href);
                currentUrl.searchParams.set('tab', 'whitelist');
                // 使用pushState更新浏览器历史记录
                history.pushState({}, '', currentUrl.toString());
                getWhiteList()
            }else{
                const currentUrl = new URL(window.location.href);
                currentUrl.searchParams.delete('tab', 'whitelist');
                history.pushState({}, '', currentUrl.toString());
            }
        })
        // if(currentUrl.searchParams.get('tab')==='whitelist'){
        $('.nav-item:nth-child(1)').trigger('click')
        // }
    })

    $('#search').click(function(){
        getWhiteList()
    })

    // 获取列表
    function getWhiteList(page=1){
        $('.upgrade-disk-loading').show()
        let data=''
        if(page){
            data=$(".table_mode").find(".card-search").serialize() + "&func=domainWhiteList" + "&page=" + page
        }else{
            data=$(".table_mode").find(".card-search").serialize() + "&func=domainWhiteList"
        }
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:data,
            success:function(res){
                $('.upgrade-disk-loading').hide()
                if(res.status==200){
                    if(res.data.total<1){
                        $('.J_tbody').html('')
                        $('.J_page').html('')
                        $('.empty').show()
                    }else{
                        $('.empty').hide()
                        var html = "";
                        res.data.data.forEach(function(val, index) {
                            instanceName = val.instance_name ? val.instance_name : "未命名"
                            html += "<tr>"
                            html += "<td><p>" + (val.instance_id || '-') + "</p><p>(" + instanceName + ")</p></td>"
                            html += "<td>" + (val.host_ip || '-') + "</td>"
                            html += "<td><p>" + (val.white_name || '-') + "</p><p>" + (val.white_card || '-') + "</p></td>"
                            html += "<td>" + (val.white_mobile || '-') + "</td>"
                            html += "<td>" + (val.white_address || '-') + "</td>"
                            html += "<td>" + (val.white_domain || '-') + "</td>"
                            html += "<td>" + mapStatus(val.white_audit_status) + "</td>"
                            html += "<td>" + (val.white_addtime || '-') + "</td>"
                            html += "<td><span class='text-link' data-id='" + val.id + "' id='del-white'>删除</span></td>"
                            html += "</tr>"
                        })

                        $('.J_tbody').html(html)
                        let  str = '<span style="margin-right:10px">共' + res.data.total + '条</span>'
                        $('.J_page').html(str + res.data.pager)
                    }
                }else{
                    Swal.fire("列表获取", data.msg, "error");
                }
            }
        })
    }

    $('.white-table').on('click','#del-white',function(){
        let id = $(this).data('id')
        Swal.fire({
            title: "您确定要删除此域名吗？",
            type: 'question',
            showCancelButton: true,
            confirmButtonColor: '#6e9aff',
            confirmButtonText: "确认",
            cancelButtonText: "取消",
            closeOnConfirm: false,
            closeOnCancel: false
        }).then((result) => {
            if (result.value) {
                delDomainWhite(id)
             }
        })
    })

    // 删除操作
    function delDomainWhite(id) {
        $.ajax({
            type:"post",
            url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
            data:"id=" + id + "&func=domainWhiteDel",
            success:function(data){
                if(data.status==200){
                    Swal.fire('删除',data.msg, "success").then((isConfirm) => getWhiteList());
                }else{
                    Swal.fire('删除',data.msg, "error");
                }
            }
        })
    }

    function mapStatus(status){
        if(status === 0){
            return '未提交'
        }else if(status === -1){
            return '待审核'
        }else if(status === 1){
            return '通过'
        }else{
            return '不通过'
        }
    }

    // 分页点击事件
    $('.J_page').on( 'click','.page-item',function() {
        $('.page-item').removeClass('active')
        $(this).addClass('active')
        let page = $(this).find('.page-link').data('page')
        getWhiteList(page)
    })
</script>

<!-- 添加域名白名单 -->
<div style="display: none;" id="whiteAdd">
    <!-- 2024-06-25 -->
    <div>
        <form action="" class="card-search" id="whiteForm">
            <div>
                <span >
                    <span class="required">*</span>
                    <span>ip地址：</span>
                </span>
                <input class="form-control mb-2 " type="text" name="ip" value="{{ $host_ip ?? '' }}" required placeholder="请输入IP地址" readonly/>
            </div>
            <div>
                <span >实例id：</span>
                <input autocomplete="off"  class="form-control mb-2 col-9" type="text" name="instance_id" value="{{ $instance_id ?? '' }}" required placeholder="请输入实例id" readonly/>
            </div>
            <div>
                <span>
                    <span class="required">*</span>
                    <span >姓名：</span>
                </span>
                <input autocomplete="off" class="form-control mb-2 col-9" type="text" name="name" value="" required placeholder="请输入您的姓名"/>
            </div>
            <div>
                <span>
                    <span class="required">*</span>
                    <span>身份证：</span>
                </span>
                <input autocomplete="off" class="form-control mb-2" type="text" name="card" value="" required placeholder="请输入您的身份证号码"/>
            </div>
            <div>
                <span>
                    <span class="required">*</span>
                    <span >手机号：</span>
                </span>
                <input autocomplete="off" class="form-control mb-2" type="text" name="mobile" value="" required placeholder="请输入您的手机号码"/>
            </div>
            <div>
                <span>
                    <span class="required">*</span>
                    <span>住址：</span>
                </span>
                <span id="distpicker">
                    <select class="form-control" name="province" data-province="---- 选择省 ----"></select>
                    <select class="form-control" name="city" data-city="---- 选择市 ----"></select>
                    <select class="form-control" name="district" data-district="---- 选择区 ----"></select>
                </span>
                <div style="margin:8px 0 8px 103px;">
                    <textarea autocomplete="off" class="form-control selectWidth" rows="4"  name="address" value="" required placeholder="地址精确到门牌号"></textarea>
                </div>
            </div>
            <div>
                <span style="vertical-align: top">
                    <span class="required">*</span>
                    <span>域名：</span>
                </span>
                <!-- <input type="textarea" name="domain" class="form-control mb-2"/> -->
                <textarea autocomplete="off" class="form-control selectWidth"  rows="4"  name="domain" value="" required placeholder="可批量添加域名，换行或者空格分割"></textarea>
            </div>
            <div>
                <span>备注：</span>
                <input autocomplete="off" type="textarea" name="remark" class="form-control mb-2"/>
            </div>
        </form>
        <div class="footer-btn" style="padding-left: 103px;">
            <button type="button" class="btn btn-primary mb-2" id="cancel">取消</button>
            <button type="button" class="btn btn-primary mb-2" id="submitAdd">提交</button>
        </div>
    </div>
</div>
<script>
    $("#distpicker").distpicker('reset', true, {
        province: "北京市",
        city: "北京市市辖区",
        district: "东城区"
    });
    $('#addWhite').click(function(){
        $('.white-list').hide()
        $('#whiteAdd').show()
    })
    $('#resetForm').click(function(){
        $('.white-list').show()
        $('#whiteAdd').hide()
        getWhiteList()
    })

    function back(){
        $('.white-list').show();
        $('#whiteAdd').hide();
        document.getElementById("whiteForm").reset();
        getWhiteList();
    }
    /* 添加白名单取消 */
    $('#cancel').click(back);

    /* 添加白名单确认 */
    $('#submitAdd').on('click',function(){
        const submitParams = {
            ip:undefined,
            instance_id:undefined,
            name:undefined,
            card:undefined,
            mobile:undefined,
            province:undefined,
            city:undefined,
            district:undefined,
            address:undefined,
            domain:'',
            remark:undefined,
        }
        let value = $('#whiteForm').serializeArray();
        $.each(value, function (index, item) {
            submitParams[item.name] = item.value;
        });

        let isComplete = true;
        const validateKeys = ['ip','name','card','mobile','province','city','address','domain'];
        const validateKeys2Name = ['ip地址','姓名','身份证','手机号','省份','城市','详细地址','域名'];

        for(let i=0;i<validateKeys.length;i++){
            if($.trim(submitParams[validateKeys[i]])===''){
                Swal.fire({
                    text:"请填写"+validateKeys2Name[i],
                    showConfirmButton:false,
                    timer: 800
                });
                isComplete = false;
                return;
            }
        }
        if(isComplete){
            $("#submitAdd").attr("disabled",true);
            $.ajax({
                type:"post",
                url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
                data: $("#whiteForm").serialize() + "&func=domainWhiteAdd",
                success:function(data){
                    if(data.status==200){
                        Swal.fire('',data.msg, "success").then((isConfirm) => {
                            back();
                        });
                    }else{
                        Swal.fire('',data.msg||data.message, "info");
                    }
                },
                complete:function(){
                    $("#submitAdd").attr("disabled",false);
                }
            })
        }

    })
</script>
