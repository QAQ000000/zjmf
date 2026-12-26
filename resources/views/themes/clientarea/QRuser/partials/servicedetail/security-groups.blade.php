<style>
    #local-security-groups { container-type: inline-size; overflow-wrap: anywhere; color: var(--qr-color-text); }
    #local-security-groups .sg-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    #local-security-groups [data-sg=content] > :is(.sg-status,table,[data-sg=pager],[data-sg=publish]) { margin-top: 16px; }
    #local-security-groups .sg-search { margin-left: auto; flex: 0 1 240px; min-width: 0; }
    #local-security-groups .sg-status { padding: 12px; background: var(--qr-color-surface-muted); border-radius: var(--qr-radius-control); }
    #local-security-groups .sg-status summary { cursor: pointer; color: var(--qr-color-link); }
    #local-security-groups .sg-status ul { padding-left: 20px; }
    #local-security-groups [data-sg=message]:not(:empty) { margin-top: 12px; }
    #local-security-groups [data-sg=title] { flex: 1; min-width: 0; margin: 0; }
    #local-security-groups .sg-directions { gap: 20px; margin-top: 8px; border-bottom: 1px solid var(--qr-color-border); }
    #local-security-groups .sg-directions button { background: none; border: 0; border-bottom: 2px solid transparent; color: var(--qr-color-muted); padding: 10px 0; }
    #local-security-groups .sg-directions [aria-pressed=true] { color: var(--qr-color-link); border-color: currentColor; font-weight: 600; }
    #local-security-groups .sg-empty { text-align: center; padding: 44px 0; color: var(--qr-color-muted); }
    #local-security-groups .sg-empty svg { display: block; margin: 0 auto 12px; color: var(--qr-color-link); }
    #local-security-groups th { white-space: nowrap; }
    #local-security-groups td { vertical-align: middle; white-space: normal; }
    #local-security-groups td:first-child { font-weight: 600; }
    #local-security-groups :is(th,td):last-child { text-align: right; }
    #local-security-groups .sg-actions { justify-content: flex-end; gap: 4px 14px; }
    #local-security-groups .sg-link { padding: 6px 0; color: var(--qr-color-link); background: none; border: 0; white-space: nowrap; }
    #local-security-groups button[aria-busy=true], #sg-dialog button[aria-busy=true] { opacity: 1; cursor: wait; }
    #local-security-groups .sg-link:hover { text-decoration: underline; }
    #local-security-groups .sg-link:disabled:not([aria-busy]) { opacity: .55; cursor: not-allowed; text-decoration: none; }
    #local-security-groups .sg-danger { color: var(--qr-color-danger); }
    #toast-container > .sg-progress { background-color: var(--qr-color-primary) !important; border-color: var(--qr-color-primary) !important; color: var(--qr-color-on-primary); opacity: 1; pointer-events: none; }
    #sg-dialog label { display: block; margin: 0 0 14px; }
    #sg-dialog label:has([required])::before { content: '* '; color: var(--qr-color-danger); }
    #sg-dialog .qr-field { margin-top: 6px; }
    #sg-dialog .sg-presets { display: grid; grid-template-columns: repeat(auto-fit, minmax(125px, 1fr)); gap: 8px; margin: 6px 0 14px; }
    #sg-dialog .sg-presets label { display: flex; align-items: center; gap: 6px; margin: 0; padding: 9px; border: 1px solid var(--qr-color-border); border-radius: var(--qr-radius-control); cursor: pointer; }
    @container (min-width: 681px) {
        #local-security-groups .sg-actions { flex-wrap: nowrap; }
    }
    @container (max-width: 680px) {
        #local-security-groups .sg-search { flex-basis: 100%; }
        #local-security-groups :is(table,tbody,tr) { display: block; }
        #local-security-groups thead { display: none; }
        #local-security-groups tr { padding: 12px 0; border-top: 1px solid var(--qr-color-border); }
        #local-security-groups td { display: flex; gap: 12px; padding: 4px 0; border: none; }
        #local-security-groups td[data-label]::before { content: attr(data-label); flex: 0 0 4em; color: var(--qr-color-muted); }
        #local-security-groups .sg-actions { justify-content: flex-start; }
        #local-security-groups td:first-child[data-label] { font-weight: 400; }
        #local-security-groups .sg-link { min-height: 40px; }
        #local-security-groups .sg-bar > .btn { padding-inline: 10px; }
    }
</style>
<div class="tab-pane" id="local-security-groups" role="tabpanel">
    <div class="sg-bar mb-3" data-sg="heading" hidden>
        <button class="sg-link" type="button" data-sg="back">← 返回列表</button>
        <h5 data-sg="title"></h5>
    </div>
    <div class="sg-bar">
        <button type="button" class="btn qr-button btn-primary" data-sg="new" hidden>创建安全组</button>
        <button type="button" class="btn qr-button btn-primary" data-sg="add" hidden>添加规则</button>
        <button type="button" class="btn qr-button btn-outline-primary" data-sg="batch" hidden>批量添加</button>
        <button type="button" class="btn qr-button btn-outline-secondary" data-sg="refresh">刷新</button>
        <input type="search" class="form-control qr-field w-100 sg-search" data-sg="search" aria-label="搜索安全组" placeholder="搜索名称或备注" hidden>
    </div>
    <div data-sg="message" role="status"></div>
    <div data-sg="content" hidden>
        <div class="sg-status" data-sg="association" hidden>
            <div class="sg-bar">
                <span data-sg="current" class="mr-auto"></span>
                <button type="button" class="btn btn-link sg-link sg-danger" data-sg="unlink" hidden>解除关联</button>
            </div>
            <details data-sg="snapshot" hidden>
                <summary>查看上次应用的规则</summary>
                <ul class="mb-0 mt-2"></ul>
            </details>
        </div>
        <div class="sg-bar sg-directions" data-sg="directions" role="group" aria-label="规则方向" hidden>
            <button type="button" data-sg="in">入站规则</button>
            <button type="button" data-sg="out">出站规则</button>
        </div>
        <table class="table mb-0" data-sg="table"><thead class="thead-light"><tr></tr></thead><tbody></tbody></table>
        <div class="sg-empty" data-sg="empty" hidden>
            <svg aria-hidden="true" width="42" height="46" viewBox="0 0 42 46" fill="var(--qr-color-accent)" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
                <path d="M21 2 39 9v11c0 11-8 19-18 24C11 39 3 31 3 20V9Z"/><path d="m13 22 6 6 11-12" fill="none"/>
            </svg>
            <span data-sg="empty-text"></span>
        </div>
        <div class="sg-bar justify-content-end" data-sg="pager" hidden>
            <button type="button" class="sg-link" data-sg="prev">上一页</button>
            <span data-sg="page"></span>
            <button type="button" class="sg-link" data-sg="next">下一页</button>
        </div>
        <div class="sg-bar" data-sg="publish" hidden>
            <span class="mr-auto">保存只更新安全组库，应用后才会更改本机规则。</span>
            <button type="button" class="btn qr-button btn-primary" data-sg="apply">应用到本机</button>
        </div>
    </div>
    <div class="modal" id="sg-dialog" tabindex="-1" role="dialog" aria-labelledby="sg-dialog-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" role="document">
            <form class="modal-content" data-sg="editor">
                <div class="modal-header">
                    <h5 class="modal-title" id="sg-dialog-title"></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="关闭">×</button>
                </div>
                <div class="modal-body">
                    <label>安全组名称<input class="form-control qr-field w-100" name="name" required maxlength="60" placeholder="请输入安全组名称"></label>
                    <fieldset data-sg="rule-fields">
                        <label>方向<select class="form-control qr-field w-100" name="direction"><option value="in">入站</option><option value="out">出站</option></select></label>
                        <fieldset data-sg="single">
                            <label>协议<select class="form-control qr-field w-100" name="protocol"><option value="tcp">TCP</option><option value="udp">UDP</option><option value="icmp">ICMP</option><option value="all">全部</option></select></label>
                            <label>端口<input class="form-control qr-field w-100" name="port" placeholder="443 或 80-90" maxlength="11" required></label>
                        </fieldset>
                        <div data-sg="presets">常用端口（TCP）<div class="sg-presets"></div></div>
                        <label><span data-sg="ip-label"></span><input class="form-control qr-field w-100" name="ip" placeholder="192.0.2.1 或 192.0.2.0/24" maxlength="18" required>
                            <small class="d-block mt-1">支持 IPv4、/16 至 /32 网段。填写 0.0.0.0/0 将放行所有地址。</small>
                        </label>
                    </fieldset>
                    <label class="mb-0">备注<input class="form-control qr-field w-100" name="description" placeholder="选填" maxlength="250"></label>
                    <div data-sg="error" class="text-danger mt-2" role="alert" hidden></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn qr-button btn-outline-secondary" data-dismiss="modal">取消</button>
                    <button type="submit" class="btn qr-button btn-primary">保存</button>
                </div>
            </form>
        </div>
    </div>
</div>
@include('theme::partials.servicedetail.script', ['script' => 'security-groups'])
