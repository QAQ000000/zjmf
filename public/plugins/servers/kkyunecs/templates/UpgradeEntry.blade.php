<style>
    input.form-control{
        display: inline-block;
        width: 200px;
        vertical-align: middle;
    }

    td>p{margin-bottom: 0;}

    /*为空（无数据）*/
    .empty{text-align: center;margin: 75px 0;display: none;}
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
    .upgrade-item{
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 1.25rem;
        border-radius: 0.25rem !important;
        margin-bottom: 1.25rem;
        box-shadow: 0 0.75rem 1.5rem rgba(18, 38, 63, 0.03)
    }
    .upgrade-item p{margin-bottom: 0;}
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
    .kky_tip{
        font-size: 14px;
        background: #e0ebff;
        border: 1px solid rgba(0, 82, 217, 0.2);
        border-radius: 3px;
        color: #0052d9;
        margin-top: 1.25rem;
        margin-bottom: 1.25rem;;
        padding: 0.6rem 1.25rem;
    }
    .kky_tip p{
        margin-bottom: 0;
    }
    .upgrade-content{
        display: flex;
    }
    .content-label{
        box-sizing: border-box;
        height: calc(1.5em + 0.94rem + 2px);
        line-height: calc(1.5em + 0.94rem + 2px);
        width: 80px;
        flex-shrink: 0;
        padding-left:1.25rem;
        margin-bottom: 0;
    }
    .content-value{
        width: calc(100% - 80px);
    }
    .form-control{width: 200px;display: inline-block;}

    .price-pannel{
        padding: 0 1.25rem;
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
    }
    .price-pannel p{
        margin-bottom: 0;
        line-height: 2;
    }
    .f16{font-size: 16px;}
    .f14{font-size: 14px;}
    .mb10{margin-bottom: 10px;}

    /* 拖动条 */
    .drag{width:100%;-webkit-user-select: none;-moz-user-select: none;-ms-user-select: none;user-select: none}
    .drag *{vertical-align: top;}
    .drag-item{display:inline-block;width: calc(100% - 115px);background-color: #f1f4fb;height: 36px;position: relative;cursor: pointer;margin-right: 10px;}
    .drag-item .drag-max{position: absolute;right: 0px;bottom: -20px;font-size: 12px;color:#9499a6;line-height: 12px;}
    .drag-item .drag-process{width:20%;height:100%;background-color: #387cfc;position: relative}
    .drag-item .drag-btn{width: 18px;height: 38px;border:1px solid #387cfc;background-color:#fff;position: absolute;top:-1px;right: 0;cursor: pointer}
    .drag-item .drag-btn:before,.drag-item .drag-btn:after{content:'';display:block;width: 1px;height: 30px;position: absolute;top:4px;background-color: #387cfc}
    .drag-item .drag-btn:before{left: 5px}
    .drag-item .drag-btn:after{right: 5px}
    .drag-value{display:inline-block;width: 101px;}
    .drag-value input{width: 60px;border:1px solid #ddd;height: 34px;text-align: center;-webkit-transition: all .3s; -o-transition: all .3s; transition: all .3s}
    .drag-value input:hover,.drag-value input:focus{border:1px solid #387cfc}
    .drag-value .drag-unit{font-size: 12px;line-height: 34px;}
    input[type="number"] {
    -moz-appearance: textfield; /* Firefox */
    appearance: textfield;
    }

    input[type="number"]::-webkit-inner-spin-button,
    input[type="number"]::-webkit-outer-spin-button {
    -webkit-appearance: none; /* Safari */
    margin: 0;
    }

    /*计数器*/
    .number{width: auto;padding: 0 42px;position: relative}
    .number *{-webkit-transition:  all .3s;-o-transition:  all .3s;transition:  all .3s}
    .number>*{vertical-align: top; }
    .number button{background-color: transparent;border:1px solid #ddd;width: 35px;height: 35px;line-height: 35px;color:#a5abb9;cursor: pointer;position: absolute;top:0;outline: none;font-size:20px}
    .number button[disabled]{background-color: #f5f5f5;color:#d8dae0}
    .number .btn-decrease{left: 0}
    .number .btn-increase{right: 0}
    .number input{border:1px solid #ddd;width:100px;height: 33px;text-align: center;}
    .number input[disabled]{background-color: #f5f5f5}
    .number input:focus,.number.active input,.number:hover input{border:1px solid #387cfc;}
    .number input:focus + .number-btn button,.number.active button,.number:hover button{border:1px solid #387cfc;color:#387cfc}
    .number:hover button[disabled],.number input:focus + .number-btn button{border:1px solid #ddd;color: #d8dae0}
    .number:hover input[disabled],.drag-value input[disabled]{border:1px solid #ddd}


    .text-btn{
        color: #0078ff;
        user-select: none;
    }
    .cursor{
        cursor: pointer;
    }
    .gray{color: #999;}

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
</style>
<style>
  #upgradeIns .J_tbody{
        position:absolute;
        height: calc(100vh - 695px);
        width: calc(100% - 150px);
        overflow: auto;
    }
  #upgradeIns .J_tbody>tr{
      display: table;
      width:100%;
  }
</style>
<style>
    #upgradeBandwidth .upgrade-content{
        min-height: 60px;
    }
</style>
<style>
    .protect-list{
        margin-bottom: 0;
    }
    .protect-list li{
        display: inline-block;
        width: 80px;
        height: 35px;
        font-size: 14px;
        line-height: 35px;
        text-align: center;
        border: solid 1px #eaebef;
        box-sizing: border-box;
        padding: 0 5px;
        margin-bottom: 10px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        cursor: pointer;
    }
    .protect-list li:first-child{
        border-top-left-radius: 5px;
        border-bottom-left-radius: 5px;
    }
    .protect-list li:last-of-type{
        border-top-right-radius: 5px;
        border-bottom-right-radius: 5px;
    }
    .protect-list li:hover{
        border-color: #2981ff;
        color: #2981ff
    }
    .protect-list li.active{
        background-color: #2981ff;
        color: #fff;
        border-color: #2981ff;
    }
</style>
<style>
    .add-dataDisk,
    .add-disk-error,
    .del-disk,
    .upgrade-disk-error{
        line-height: calc(1.5em + 0.94rem + 2px);
        margin-bottom: 0;
    }
    .del-disk{
        margin-bottom: 10px;
    }

    .add_icon{
        display: inline-block;
        width: 16px;
        height: 16px;
        border-radius: 50%;
        border: 1px solid #0078ff ;
        text-align: center;
        line-height: 16px;
        margin-right: 5px;
    }

    .disk-one{
        margin-bottom: 10px;
    }

    .disk-tip{
        margin-left: 10px;
        color: #999;
    }
    .del-disk{
        margin-left: 10px;
    }
    #add_disk .disk-content .control-content{
        display: flex;
        align-items: center;
        flex-wrap: wrap;
    }
    .red{
        color: red;
    }
</style>
<div class="mb-1 configPanel" id="configPanelEntry">
    <div class="upgrade-item  bg-light">
        <div>
            <h5>实例升级</h5>
            <p>若您发现实例规格不满足业务需求，您可以通过“实例升级”更改实例规格（包括vCPU和内存）。</p>
            <p>注：若您升级后未生效，可尝试控制台进行重启操作。</p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light float-right" id="upgradeInsBtn">实例升级</button>
    </div>
    <div class="upgrade-item  bg-light">
        <div>
            <h5>带宽升级</h5>
            <p>若您发现实例网络带宽不满足实际业务需要，您可以通过“带宽升级”更改实例带宽峰值（包括固定带宽峰值）。</p>
            <p>注：带宽升级无需重启，升级成功后自动生效</p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light float-right" id="upgradeBandwidthBtn">带宽升级</button>
    </div>
    <div class="upgrade-item  bg-light">
        <div>
            <h5>防护升级</h5>
            <p>若您发现业务可能存在被攻击的风险，建议提升原生防护能力，您可以通过“防护升级”更改实例防护能力（包括原生防护DDoS）</p>
            <p>注：防护升级无需重启，升级成功后自动生效。</p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light float-right" id="upgradeProtectBtn">防护升级</button>
    </div>
    <div class="upgrade-item  bg-light">
        <div>
            <h5>新增磁盘</h5>
            <p>若您需要对该云服务器中新增一块新的数据盘来增加额外的存储空间，您可以通过“新增磁盘”添加一块新的数据盘（包括数据盘）。</p>
            <p>注：新增数据盘添加成功后，需要进云服务器内进行手动分区。</p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light float-right" id="addDiskBtn">新增磁盘</button>
    </div>
    <div class="upgrade-item  bg-light">
        <div>
            <h5>磁盘扩容</h5>
            <p>若您需要对该云服务器现有的系统盘/数据盘扩容，增加额外的存储空间，您可以通过“磁盘扩容”对现有的磁盘进行扩容（包括系统盘/数据盘）。</p>
            <p>注：linux系统系统盘升级后自动分区，其他类别需进云服务器内进行手动分区。</p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light float-right" id="upgradeDiskBtn">磁盘扩容</button>
    </div>
    @if(!($has_intranet_ip ?? false))
     <div class="upgrade-item  bg-light">
        <div>
            <h5>添加内网IP</h5>
            <p>若您需要为该云服务器分配内网IP地址，您可以通过"添加内网IP"来获取内网IP。</p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light float-right" id="addIntranetIpBtn">添加内网IP</button>
    </div>
    @endif
</div>
<script type="text/javascript" src="../../../../plugins/servers/kkyunecs/js/commonent.js"></script>
<script>
    let product_id = "{{ request('id') }}"
    var config_options = {!! json_encode($config_options ?? []) !!};
    $('.nav-item .nav-link').click(function () {
        backToList()
    })
    function backToList(){
        $('.configPanel').hide();
        $('#configPanelEntry').fadeIn();
    }
    // 防抖
    function debounce(fn, wait) {
        if (this.fun !== null) {
            clearTimeout(this.fun);
        }
        this.fun = setTimeout(fn, wait);
    }

    $('#upgradeDiskBtn').click(function () {
        $('.nav-item .nav-link').each(function(){
            if($(this).find('span').html() === '磁盘列表'){
                $(this).trigger('click')
            }
        })
    });

    // 只有在按钮存在时才绑定添加内网IP的事件
    if ($('#addIntranetIpBtn').length > 0) {
        $('#addIntranetIpBtn').click(function () {
            // 直接调用添加内网IP的API
            if(confirm('确定要为该实例添加内网IP吗？')) {
                // 获取当前页面的服务ID
                var serviceId = product_id || "{{ request('id') }}";

                $.ajax({
                    url: '/provision/custom/' + serviceId,
                    type: 'POST',
                    data: {
                        func: 'AddIntranetIp'
                    },
                    dataType: 'json',
                    success: function(response) {
                        if(response.status === 200 || response.status === 'success') {
                            alert('内网IP分配成功！');
                            location.reload();
                        } else {
                            alert('内网IP分配失败：' + (response.msg || '未知错误'));
                        }
                    },
                    error: function() {
                        alert('请求失败，请稍后重试');
                    }
                });
            }
        });
    }
</script>
{!! view()->file(public_path('plugins/servers/kkyunecs/templates/upgradePanel/upgrade_ins.blade.php'), ['MODULE_CUSTOM_API' => $MODULE_CUSTOM_API ?? ''])->render() !!}
{!! view()->file(public_path('plugins/servers/kkyunecs/templates/upgradePanel/upgrade_bandwidth.blade.php'), ['MODULE_CUSTOM_API' => $MODULE_CUSTOM_API ?? ''])->render() !!}
{!! view()->file(public_path('plugins/servers/kkyunecs/templates/upgradePanel/upgrade_protect.blade.php'), ['MODULE_CUSTOM_API' => $MODULE_CUSTOM_API ?? ''])->render() !!}

{!! view()->file(public_path('plugins/servers/kkyunecs/templates/upgradePanel/add_disk.blade.php'), ['MODULE_CUSTOM_API' => $MODULE_CUSTOM_API ?? ''])->render() !!}
