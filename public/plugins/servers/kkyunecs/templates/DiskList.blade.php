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
</style>
<style>
    .card-body{position: relative;}
    /* 定义一个容器，用来放置加载图标 */
    .loading-container {
        position: absolute;
        display: flex;
        justify-content: center;
        align-items: center;
        height: 100%; /* 根据实际需求调整高度 */
        width: 100%;
        background-color: rgba(0, 0, 0, 0.05);
        z-index: 999;
        pointer-events: auto;
    }

    /* 加载图标的基本样式 */
    .loading-icon {
        border: 4px solid rgba(0, 0, 0, 0.1);
        border-left-color: #007BFF; /* 左边框颜色 */
        border-radius: 50%;
        width: 24px;
        height: 24px;
        animation: spin 1s linear infinite; /* 使用spin动画 */
    }

    /* 定义旋转动画 */
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
    /* 新增扩容磁盘公共样式 */
    .config-item{margin-bottom: 20px;color:#4e5771}
    .config-from{position: relative;border: 1px solid #ebecf0;font-size: 14px}
    .config-from:before{content:'';display:block;position: absolute;top:0;width: 36px;height: 100%;background-color: #f2f3f7;}
    .config-title{width: 36px;text-align: center;position:absolute;top:50%;margin-top:-34px;z-index:9;writing-mode: vertical-lr;-webkit-writing-mode: vertical-lr;-ms-writing-mode: vertical-lr;letter-spacing: 5px;color:#222f3f;padding: 0 8px;-webkit-box-sizing: border-box;box-sizing: border-box;font-size: 14px;}
    .config-from:hover{border:1px solid #387cfc}
    .config-from:hover:before{background-color: #387cfc}
    .config-from:hover .config-title{color:#fff;}

    .config-body{padding: 20px 0 20px 65px;}
    .config-body>span{margin-left: 0;line-height: 40px;}
    .control-name{display: inline-block;line-height: 40px;color: #333;}

    .config-footer{padding:0 20px 0 0;line-height: 45px;}
    .config-footer:first-child:after{content:'';display:block;width:100%;height:1px;border-bottom: 1px dashed #ebecf0;margin: 20px 0}
    .config-footer .control-name{line-height: 45px;}
    .config-footer li{display: inline-block;margin-right: 50px;line-height: 30px;}

    .tip{display: flex;margin:20px 0;padding:5px 10px;}
    .tip p{display: inline-block;padding: 5px 0;vertical-align: middle;margin-bottom: 0;color: #333;}
    .tip p span{display: inline-block;vertical-align: top;}
    .tip p a{vertical-align: top;}
    .tip-blue{border:1px solid #0078ff;background-color: #e5f1ff;}
    .tip-blue a{cursor:pointer}

    .text-btn{color: #0078ff; }
    .cursor{ cursor: pointer;}
    .red{color: #fb385a;}
    .font20{font-size: 20px;}
    .fl{float: left;}
    .fr{float: right;}
    .clear:after {
        content: '';
        display: block;
        width: 100%;
        height: 0;
        clear: both;
        visibility: hidden;
    }

     /*计数器*/
    .number{width: 184px;padding: 0 42px;position: relative}
    .number *{-webkit-transition:  all .3s;-o-transition:  all .3s;transition:  all .3s}
    .number>*{vertical-align: top; }
    .number button{background-color: transparent;border:1px solid #ddd;width: 35px;height: 35px;line-height: 35px;text-align: center;color:#a5abb9;cursor: pointer;position: absolute;top:0;outline: none}
    .number button[disabled]{background-color: #f5f5f5;color:#d8dae0}
    .number button i{font-size: 18px;}
    .number .btn-decrease{left: 0}
    .number .btn-increase{right: 0}
    .number input{border:1px solid #ddd;width:100px;height: 35px;text-align: center;}
    .number input[disabled]{background-color: #f5f5f5}
    .number input:focus,.number.active input,.number:hover input{border:1px solid #387cfc;}
    .number input:focus + .number-btn button,.number.active button,.number:hover button{border:1px solid #387cfc;color:#387cfc}
    .number:hover button[disabled],.number input:focus + .number-btn button{border:1px solid #ddd;color: #d8dae0}
    .number:hover input[disabled],.drag-value input[disabled]{border:1px solid #ddd}
    input[type="number"]::-webkit-outer-spin-button,
    input[type="number"]::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    input[type="number"] {
        -moz-appearance: textfield;
    }

    .submit-btn {
        width: 140px;
        line-height: 40px;
        color: #fff;
        font-size: 12px;
        background-color: #0078ff;
        border-radius: 2px;
        text-align: center;
        display: inline-block;
        vertical-align: top;
        border: 0;
        cursor: pointer;
    }
    .submit-btn:hover:not(.no-hover):not([disabled]) {
        -webkit-box-shadow: 1px 2px 10px rgba(0, 120, 255, 0.5);
        box-shadow: 1px 2px 10px rgba(0, 120, 255, 0.5);
    }
    .submit-btn:hover{color: #fff;}
    .submit-btn[disabled]:hover {
        -webkit-box-shadow: none;
        box-shadow: none;
    }
    .submit-btn[disabled] {
        background-color: #bfc3cf;
        color: #fff;
        cursor: no-drop;
        background-image: none;
    }

    .disk-one{
        display: flex;
        align-items: center;
        margin-bottom: 10px;
    }

    .disk-tip{ margin-left: 10px;color: #999; }
    .table-title {
        width: 100%;
        height: 40px;
        line-height: 40px;
        margin: 10px 0 20px;
        padding: 0 10px;
        background-color: #dfdfdf;
        font-size: 14px;
    }
    .backToList{
        padding-left: 20px;
        font-size: 14px;
        color: #646464;
        cursor: pointer;
    }
    .backToList:hover{
        color: #2981ff;
    }
</style>
<style>
    #upgrade_disk .disk-info{
        line-height: calc(1.5em + 0.94rem + 2px);
    }
</style>
<script type="text/javascript" src="../../../../plugins/servers/kkyunecs/js/commonent.js"></script>
<div class="disk-list-page">
    <div class="card mb-1">
        <div class="card-body disk-list-table">
            <form action="" class="card-search mb-3">
                <input class="form-control mb-2" type="text" name="disk_identity" value="" placeholder="磁盘ID"/>
                <button type="button" class="btn btn-primary mb-2" id="diskSearch"><i class="mdi mdi-magnify search-icon"></i> 搜索 </button>
                <button type="button" class="btn btn-primary mb-2" id="addDisk"><i class="bx bx-plus-medical"></i> 新增磁盘 </button>
            </form>
            <div class="table-responsive" style="position: relative;">
                <div class="loading-container upgrade-disk-loading" style="display: none;">
                    <div class="loading-icon"></div>
                </div>
                <table class="table mb-0 disk-table">
                    <thead class="thead-light">
                    <tr>
                        <th>磁盘ID</th>
                        <th>状态</th>
                        <th>磁盘属性</th>
                        <th>磁盘类型</th>
                        <th>磁盘大小</th>
                        <th>操作</th>
                    </tr>
                    </thead>
                    <tbody class="J_tbody">
                    </tbody>
                </table>
                <div class="table-pagination disk_page">
                </div>
                <!--为空-->
                <div class="empty">
                    <p>您目前还没有磁盘哦~</p>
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
            if(tab==='磁盘列表'){
                backToDiskList()
            }else{
                backToDiskList(false)
            }
        })
    })

    $('#diskSearch').click(function(){
        getDiskList()
    })

    let tag = ''

    // 获取列表
    function getDiskList(page=1){
        $('.upgrade-disk-loading').show()
        $('.table-pagination').html('')
        $('.J_tbody').html('')
        $('.empty').show()
        let data=''
        if(page){
            data=$(".disk-list-table").find(".card-search").serialize() + "&func=diskList" + "&page=" + page
        }else{
            data=$(".disk-list-table").find(".card-search").serialize() + "&func=diskList"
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
                        $('.disk_page').html('')
                        $('.empty').show()
                    }else{
                        $('.empty').hide()
                        var html = "";
                        res.data.list.forEach(function(val, index) {
                            html += "<tr>"
                            html += "<td>" + (val.disk_identity || '-') + "</td>"
                            html += "<td>" + (val.disk_status_txt || '-') + "</td>"
                            html += "<td>" + (val.disk_property_txt || '未知') + "</td>"
                            html += "<td>" + (val.disk_type || '未知') + "</td>"
                            html += "<td>" + (val.disk_size || '0') + "G</td>"
                            if(val.can_operate){
                                html += "<td><span class='text-link' data-disk_identity='" + val.disk_identity + "' data-disk_property_txt='" + val.disk_property_txt + "' id='upgrade_disk_btn'>磁盘扩容</span></td>"
                            }else{
                                html += "<td>-</td>"
                            }
                            html += "</tr>"
                        })

                        $('.J_tbody').html(html)
                        let  str = '<span style="margin-right:10px">共' + (res.data.total || 0) + '条</span>'
                        $('.disk_page').html(str + (res.data.pager || ''))
                    }
                }else{
                    Swal.fire("列表获取", data.msg, "error");
                }
            }
        })
    }

    function backToDiskList(refresh=true){
        $('#upgrade_disk').hide();
        $('.disk-list-page').fadeIn()
        if(refresh){
            this.getDiskList()
        }
    }

    // 分页点击事件
    $('.disk_page').on( 'click','.page-item',function() {
        $('.page-item').removeClass('active')
        $(this).addClass('active')
        let page = $(this).find('.page-link').data('page')
        getDiskList(page)
    })

    $('#addDisk').click(function(){
        $('.nav-item .nav-link').each(function(){
            if($(this).find('span').html() === '实例升配'){
                $(this).trigger('click')
                setTimeout(() => {
                    $('#addDiskBtn').trigger('click')
                }, 0);
            }
        })
    })
</script>
{!! view()->file(public_path('plugins/servers/kkyunecs/templates/upgradePanel/upgrade_disk.blade.php'), ['MODULE_CUSTOM_API' => $MODULE_CUSTOM_API ?? ''])->render() !!}
