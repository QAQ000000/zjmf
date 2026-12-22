<style>
    #starTime,#endTime{padding-left: 8px;}
    .cpu-box,.cache-box,.disk-monitor-box,.network-box,.network-bandwidth-box{
        position: relative;
    }
    #cpu-unit,#cache-unit,#disk-unit,#network-unit,#network-bandwidth-unit{
        display: none;
        position: absolute;
        top: -2px;
        left: 70px;
        height: 25px;
        line-height: 25px;
        padding: 0 5px;
        border-color: #aaa;
    }

    .monitor-info p, .switch {
        display: inline-block;
    }

    .switch li {
        display: inline-block;
        margin-right: 10px;
        position: relative;
    }

    .switch li a {
        min-width: 75px;
        line-height: 35px;
        padding: 0 18px;
        -webkit-box-sizing: border-box;
        box-sizing: border-box;
        background-color: #f6f7fb;
        color: #646b7f;
        display: block;
        text-align: center;
    }

    .switch li.on a {
        background-color: #0078ff !important;
        color: #fff;
    }
    .empty{
        display: block;
    }
</style>
<div class="main-body">
    <div class="col-space20">
        <div class="col-12 col-full">
            <div class="col-card card-full">
                <div class="card-body-monitor">
                    <div  class="card-search">
                        监控时段：
                        <ul class="switch margin0">
                            <li class="j-submit on">
                                <a href="#" data-type="realtime">实时</a>
                            </li>
                        </ul>
                    </div>
                    <div class="card-content" @if(($product['status'] ?? null) != 'on')style="display:none"@endif>

                        <div class="cpu-box">
                            <div id="cpu" style="width:100%;height:300px;margin-bottom: 50px;"></div>
                            <select id="cpu-unit" value="%" hidden>
                                <option value="%">%</option>
                            </select>
                        </div>
                        <div class="cache-box">
                            <div id="cache" style="width:100%;height:300px;margin-bottom: 50px;"></div>
                            <select id="cache-unit">
                                <option value="KB">KB</option>
                                <option value="MB">MB</option>
                                <option value="GB" selected>GB</option>
                            </select>
                        </div>
                        <div class="disk-monitor-box">
                            <div id="disk" style="width:100%;height:300px;margin-bottom: 50px;"></div>
                            <select id="disk-unit">
                                <option value="KiB">KiB</option>
                                <option value="MiB" selected>MiB</option>
                                <option value="GiB">GiB</option>
                            </select>
                        </div>
                        <div class="network-box">
                            <div id="network" style="width:100%;height:300px;"></div>
                            <select id="network-unit">
                                <option value="KiB">KiB</option>
                                <option value="MiB" selected>MiB</option>
                                <option value="GiB">GiB</option>
                            </select>
                        </div>
                        <div class="network-bandwidth-box">
                            <div id="network-bandwidth" style="width:100%;height:300px;margin-top: 50px;"></div>
                            <select id="network-bandwidth-unit">
                                <option value="Kbps">Kbps</option>
                                <option value="Mbps" selected>Mbps</option>
                                <option value="Gbps">Gbps</option>
                            </select>
                        </div>
                    </div>
                </div>
                @if(($product['status'] ?? null) != 'on')
                    <div class="empty">
                        <img src="./plugins/servers/kkyunecs/img/empty-jigui.svg"/>
                        <p>开机状态下才能正常展示数据~</p>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
<script src="./plugins/servers/kkyunecs/js/jquery.eleresize.js"></script>
{!! view()->file(public_path('plugins/servers/kkyunecs/templates/monitoring-script.blade.php'), ['MODULE_CUSTOM_API' => $MODULE_CUSTOM_API ?? '', 'product' => $product ?? []])->render() !!}
