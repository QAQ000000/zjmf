<div class="tab-pane" id="local-security-groups" role="tabpanel">
    <div class="d-flex align-items-center flex-wrap mb-2">
        <h5 class="mr-auto mb-2">安全组库</h5>
        <button class="btn btn-light mb-2" type="button" data-sg="refresh">刷新</button>
        <button class="btn btn-primary ml-2 mb-2" type="button" data-sg="new" hidden>新建安全组</button>
    </div>
    <div data-sg="message" role="status" class="mb-3"></div>
    <div data-sg="content" hidden>
        <div class="bg-light rounded p-3 mb-3">
            <div class="d-flex align-items-center flex-wrap">
                <strong data-sg="current" class="mr-auto"></strong>
                <button type="button" class="btn btn-link text-danger" data-sg="unlink" hidden>解除关联</button>
            </div>
            <details data-sg="snapshot" hidden>
                <summary>查看上次应用的规则</summary>
                <ul class="mb-0 mt-2"></ul>
            </details>
        </div>
        <div class="row">
            <div class="col-lg-3 mb-3">
                <div class="list-group" data-sg="groups"></div>
            </div>
            <div class="col-lg-9">
                <form data-sg="editor" hidden>
                    <fieldset>
                        <div class="form-row">
                            <label class="col-sm-5">安全组名称<input class="form-control mt-1" name="name" required maxlength="60"></label>
                            <label class="col-sm-7">备注<input class="form-control mt-1" name="description" maxlength="250"></label>
                        </div>
                        <div class="d-flex align-items-center mt-3 mb-2">
                            <strong class="mr-auto">放行规则</strong>
                            <button type="button" class="btn btn-sm btn-outline-primary" data-sg="add">添加规则</button>
                        </div>
                        <div data-sg="rules"></div>
                        <p class="small">支持单个 IPv4 地址、/16 至 /32 网段。0.0.0.0/0 代表所有地址。</p>
                    </fieldset>
                    <div data-sg="actions" hidden>
                        <p>保存只更新安全组库。应用到本机后，新规则才会生效。</p>
                        <div class="d-flex flex-wrap">
                            <button type="submit" class="btn btn-primary mr-2 mb-2">保存</button>
                            <button type="button" class="btn btn-outline-primary mr-2 mb-2" data-sg="apply">应用到本机</button>
                            <button type="button" class="btn btn-link text-danger ml-auto mb-2" data-sg="delete">删除安全组</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <template data-sg="row">
        <div class="form-row mb-2 border-bottom pb-2">
            <label class="col-6 col-md-2">方向<select class="form-control mt-1" name="direction"><option value="in">入站</option><option value="out">出站</option></select></label>
            <label class="col-6 col-md-2">协议<select class="form-control mt-1" name="protocol"><option value="tcp">TCP</option><option value="udp">UDP</option><option value="icmp">ICMP</option><option value="all">全部</option></select></label>
            <label class="col-5 col-md-3">端口<input class="form-control mt-1" name="port" placeholder="443 或 80-90" maxlength="11" required></label>
            <label class="col-7 col-md-5">来源或目标地址<input class="form-control mt-1" name="ip" placeholder="192.0.2.0/24" maxlength="18" required></label>
            <div class="col-9"><input class="form-control" name="description" aria-label="规则备注" placeholder="规则备注（选填）" maxlength="250"></div>
            <div class="col-3 text-right"><button type="button" class="btn btn-link text-danger" data-sg="remove">移除</button></div>
        </div>
    </template>
</div>
@include('theme::partials.servicedetail.script', ['script' => 'security-groups'])
