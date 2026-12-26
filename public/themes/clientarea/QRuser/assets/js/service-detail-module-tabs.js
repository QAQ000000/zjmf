$(function () {
    // Only take over known legacy fragments. Other modules own their markup and scripts.
    const markers = new Map([
        ['nat_acl', '.dcimcloud-nat-confirm-btn, #addModalnatacl #namenatacl'],
        ['nat_web', '.dcimcloud-nat-web-confirm-btn, #servers-nat-web-name'],
        ['snapshot', '#snap_table, #backup_table, .create.snapshot, .mountsnapshot'],
        ['backups', '.create.backups, .mountbackups'],
        ['setting', '#mountingISOBtn, #startupItemBtn, .iso_item_uniBtn'],
        ['cd_rom', '.mountcdrom, .uninstallcdrom'],
        ['security_groups', '#securityGroupAddModal .createSecurityRule'],
        ['security_group', '#outer #confirm_btn, .applysecurity_group'],
    ]);
    const forms = {
        '.dcimcloud-nat-confirm-btn, .confirm-btnnatacl': 'addNatAcl',
        '.dcimcloud-nat-web-confirm-btn, .servers-nat-web-confirm-btn': 'addNatWeb',
        '.createSnap': 'createSnap',
        '.createBackup': 'createBackup',
        '.createSecurityGroup': 'createSecurityGroup',
        '.createSecurityRule': 'createSecurityRule',
        '#confirm_btn': 'CreateSecurityGroupAcl',
        '#confirm_btn3': 'CreateSecurityGroup',
    };
    // NoKVM's allowlist is case-sensitive.
    const confirmations = {
        '.deleteNAT, .deleteNATnatacl': ['delNatAcl', '删除此转发规则'],
        '.deleteShared': ['delNatWeb', '删除此建站规则'],
        '.restore': ['restoreSnap', '从此快照恢复并覆盖当前数据'],
        '.restoreBackup': ['restoreBackup', '从此备份恢复并覆盖当前数据'],
        '.deleteSnapshot': ['deleteSnap', '删除此快照'],
        '.deleteBackup': ['deleteBackup', '删除此备份'],
        '#mountingISOBtn': ['mountIso', '挂载所选 ISO', '#iso'],
        '#startupItemBtn': ['setBootOrder', '修改启动项', '#drive'],
        '.iso_item_uniBtn': ['unmountIso', '卸载此 ISO'],
        '.apply:not(.applysecurity_group)': ['linkSecurityGroup', '应用此安全组'],
        '.deleteGroup': ['delSecurityGroup', '删除此安全组'],
        '.deleteStrategy': ['delSecurityRule', '删除此策略'],
        '.create.snapshot': ['CreateSnap', '创建快照', null],
        '.mountsnapshot': ['RestoreSnap', '从此快照恢复并覆盖当前数据'],
        '.uninstallsnapshot': ['DeleteSnap', '删除此快照'],
        '.create.backups': ['CreateBackup', '创建备份', null],
        '.mountbackups': ['RestoreBackup', '从此备份恢复并覆盖当前数据'],
        '.uninstallbackups': ['DeleteBackup', '删除此备份'],
        '.mountcdrom': ['MountCdRom', '挂载此光盘'],
        '.uninstallcdrom': ['UnmountCdRom', '卸载此光盘'],
        '.applysecurity_group': ['ApplySecurityGroup', '应用此安全组'],
        '.delsecurity_group': ['DeleteSecurityGroup', '删除此安全组'],
        '.del2security_group': ['DeleteSecurityGroupAcl', '删除此策略'],
    };

    function notify(type, message) {
        if (window.toastr) window.toastr[type](message, '', { escapeHtml: true });
        else window.alert(message);
    }

    function legacyFragment(key, markup) {
        if (!markers.has(key)) return null;
        const template = document.createElement('template');
        template.innerHTML = markup;
        const fragment = template.content;
        if (!fragment.querySelector(markers.get(key))) return null;

        // Import only layout and form controls, never the old global handlers, assets or API URL.
        fragment.querySelectorAll('#loading-circle, .filter-text').forEach(node => node.remove());
        const tags = /^(DIV|SPAN|P|BR|B|STRONG|I|SMALL|H[1-6]|TABLE|THEAD|TBODY|TR|TH|TD|FORM|LABEL|BUTTON|INPUT|SELECT|OPTION|TEXTAREA)$/;
        const fieldNames = /^(name|id|ext_port|int_port|select-protocol|type|interior_port|exterior_port|interior_type|exterior_type|domain|action|direction|protocol|port|ip|start_port|end_port|start_ip|end_ip|priority|description|orientation|tactics|port_start|port_end|ip_start|ip_end|level|desc|filter)$/;
        const attrs = /^(class|id|for|colspan|rowspan|name|value|type|placeholder|maxlength|min|max|rows|required|selected|readonly|disabled|data-id|data-port|data-target|data-dismiss)$/;
        for (const node of fragment.querySelectorAll('*')) {
            if (!tags.test(node.tagName)) {
                node.remove();
                continue;
            }
            for (const attr of node.getAttributeNames()) {
                if (!attrs.test(attr)) node.removeAttribute(attr);
            }
            if (!fieldNames.test(node.getAttribute('name'))) node.removeAttribute('name');
            if (node.tagName === 'BUTTON') node.type = 'button';
        }
        return fragment;
    }

    function setPorts() {
        const form = $(this.form);
        const port = this.selectedOptions[0]?.dataset.port || '';
        const [start, end = start] = port.split('-');
        form.find('[name=port]').val(port);
        form.find('[name=start_port]').val(start);
        form.find('[name=end_port]').val(end);
        form.find('[name=port], [name=start_port], [name=end_port]').prop('readOnly', !!port);
    }

    function ipv4(value) {
        const parts = String(value).split('.');
        if (parts.length !== 4 || parts.some(n => !/^(0|[1-9]\d{0,2})$/.test(n) || +n > 255)) return NaN;
        return parts.reduce((address, n) => address * 256 + Number(n), 0);
    }

    function ruleError(data) {
        const validPort = n => /^\d+$/.test(n) && +n >= 1 && +n <= 65535;
        const validRange = (a, b = a) => validPort(a) && validPort(b) && +a <= +b;
        if (data.port !== undefined) {
            if (!data.port.split(',').every(part => /^\d+(-\d+)?$/.test(part) && validRange(...part.split('-')))) {
                return '请填写有效端口或范围，例如 22,80-443';
            }
        } else if (!(data.port_start === '-1' && data.port_end === '-1') &&
            !validRange(data.start_port ?? data.port_start, data.end_port ?? data.port_end)) {
            return '端口必须在 1 至 65535 之间，起始端口不能大于结束端口';
        }
        if (data.ip !== undefined) {
            const [ip, mask = '32', ...extra] = data.ip.split('/');
            if (!Number.isFinite(ipv4(ip)) || extra.length || !/^\d{1,2}$/.test(mask) || +mask > 32) {
                return '请输入有效的 IPv4 地址或网段';
            }
        } else {
            if (!(ipv4(data.start_ip ?? data.ip_start) <= ipv4(data.end_ip ?? data.ip_end))) return '请检查起止 IP 地址';
            const priority = data.priority ?? data.level;
            if (!/^\d+$/.test(priority) || +priority < 1 || +priority > 1000) return '优先级应为 1 至 1000 的整数';
        }
    }

    function renderRules(button, list) {
        const row = button.closest('tr');
        const table = $('<table class="table table-sm mb-0">');
        const header = $('<tr>').appendTo($('<thead>').appendTo(table));
        for (const title of ['方向', '策略', '协议', '端口', 'IP', '优先级', '备注', '操作']) {
            $('<th>').text(title).appendTo(header);
        }
        const body = $('<tbody>').appendTo(table);
        const range = (start, end) => start === end ? start : `${start}-${end}`;
        if (!list.length) body.append('<tr><td colspan="8">暂无策略</td></tr>');
        for (const rule of list) {
            const tr = $('<tr>').appendTo(body);
            const values = [
                rule.orientation ?? (rule.direction === 'in' ? '入' : '出'),
                rule.tactics ?? ({ accept: '允许', drop: '拒绝' }[rule.action]), rule.protocol ?? rule.type,
                rule.port ?? range(rule.start_port ?? rule.port_start, rule.end_port ?? rule.port_end),
                rule.ip ?? range(rule.start_ip ?? rule.ip_start, rule.end_ip ?? rule.ip_end),
                rule.priority ?? rule.level, rule.description ?? rule.desc,
            ];
            for (const value of values) $('<td>').text(value ?? '—').appendTo(tr);
            $('<button type="button" class="btn btn-link text-danger">删除</button>')
                .addClass(button.is('.trView') ? 'deleteStrategy' : 'del2security_group')
                .attr({ 'data-id': rule.id, 'data-group': button.attr('data-id') }).appendTo($('<td>').appendTo(tr));
        }
        row.after($('<tr class="module-rules">').append($('<td>').attr('colspan', row.children().length).append(table)));
    }

    function bindPanel(panel, refresh) {
        let busy = false;
        const host = qrServiceDetail.hostId;
        const update = () => {
            panel.find('.modal.show').modal('hide');
            refresh();
        };
        function send(button, data, viewing = false) {
            if (busy || !button[0].isConnected) return;
            if (!/^[1-9]\d*$/.test(host)) return notify('error', '服务信息异常，请刷新页面');
            busy = true;
            const original = button.text();
            button.prop('disabled', true).attr('aria-busy', 'true').text('处理中…');
            const uncertain = () => {
                if (viewing) return notify('error', '策略加载失败，请重试');
                notify('warning', '操作结果未确认，请核对最新状态，避免重复提交');
                update();
            };
            $.ajax({
                type: 'POST', url: '/provision/custom/' + host, data, dataType: 'json', timeout: 45000,
                complete() {
                    busy = false;
                    button.prop('disabled', false).removeAttr('aria-busy').text(original);
                },
                error(xhr) {
                    if ([401, 419].includes(xhr.status)) return notify('error', '登录或验证已失效，请刷新页面');
                    if (xhr.status === 403) return notify('error', '无权执行该操作');
                    uncertain();
                },
                success(result) {
                    if (!result || result.uncertain || !['number', 'string'].includes(typeof result.status) ||
                        !/^\d{3}$/.test(result.status) || Number(result.status) >= 500) return uncertain();
                    if (Number(result.status) !== 200) {
                        const message = typeof result.msg === 'string' ? result.msg : '';
                        return notify('error', message || '操作失败，请检查输入或稍后重试');
                    }
                    if (viewing) {
                        if (!Array.isArray(result.list) || result.list.some(rule => !rule || !rule.id)) return uncertain();
                        return renderRules(button, result.list);
                    }
                    notify('success', '操作成功');
                    update();
                },
            });
        }

        panel.find('select').addClass('form-control').prop('required', true);
        panel.find('select[name=protocol]').on('change', setPorts).each(setPorts);
        panel.find('form').on('submit', event => event.preventDefault());
        panel.find('.createSecurityGroup').removeAttr('data-dismiss');
        panel.find('.modal').removeClass('fade').on('hidden.bs.modal', function () {
            $(this).find('form').each(function () { this.reset(); });
            $(this).find('select[name=protocol]').each(setPorts);
        });
        panel.find('[data-target]').each(function () {
            const id = this.getAttribute('data-target').slice(1);
            const modal = panel.find('.modal').filter(function () { return this.id === id; });
            $(this).removeAttr('data-target').addClass('btn btn-primary').on('click', function () {
                if (busy) return;
                modal.find('input[name=id]').val(this.dataset.id || '');
                modal.modal('show');
            });
        });
        // The payment dialog already uses myModal on service detail pages.
        panel.find('.modal').removeAttr('id');
        panel.find('#mountingISOBtn, #startupItemBtn, .iso_item_uniBtn').addClass('btn btn-primary my-2');
        panel.find('.table-main').addClass('table');
        panel.find('#outer, #outer3').hide().addClass('border rounded p-3 mb-3');
        panel.find('#outer input, #outer textarea, #outer3 input').addClass('form-control mb-2');
        panel.find('#outer .model_main').css({ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '8px' });
        panel.find('.security_group, .addsecurity_group').addClass('btn btn-primary').on('click', function () {
            panel.find('#outer, #outer3').hide();
            const section = panel.find($(this).is('.security_group') ? '#outer3' : '#outer').show();
            section.find('form')[0].reset();
            section.find('[name=id]').val(this.dataset.id || '');
        });
        panel.find('#model_title_icon, #model_title_icon3, #cancel_btn, #cancel_btn3').addClass('btn btn-link').on('click', function () {
            $(this).closest('#outer, #outer3').hide();
        });
        for (const [selector, func] of Object.entries(forms)) {
            panel.find(selector).addClass('btn btn-primary').on('click', function () {
                const form = $(this).closest('.modal, #outer, #outer3').find('form')[0];
                if (!form || !form.reportValidity()) return;
                const data = Object.fromEntries(new FormData(form));
                if ('id' in data && !data.id) return notify('error', '请选择操作对象');
                if (func === 'createSecurityRule' || func === 'CreateSecurityGroupAcl') {
                    const error = ruleError(data);
                    if (error) return notify('error', error);
                }
                send($(this), { ...data, func });
            });
        }
        for (const [selector, [func, label, source]] of Object.entries(confirmations)) {
            panel.find(selector).not('.btn').addClass('btn btn-link');
            panel.on('click', selector, function () {
                if (busy) return;
                const button = $(this);
                const data = { func };
                if (source !== null) {
                    data.id = source ? panel.find(source).val() : this.dataset.id;
                    if (!data.id) return notify('error', '请选择操作对象');
                }
                if (func === 'delSecurityRule') data.group = this.dataset.group;
                const question = `确定要${label}吗？`;
                if (typeof getModalConfirm !== 'function' || !$('#confirmModal').length) {
                    if (window.confirm(question)) send(button, data);
                    return;
                }
                getModalConfirm(question, () => {
                    if (!$('#confirmModal').hasClass('show')) return;
                    $('#confirmModal').modal('hide');
                    send(button, data);
                });
            });
        }
        panel.find('.trView, .viewsecurity_group').addClass('btn btn-link').on('click', function () {
            const row = $(this).closest('tr').next('.module-rules');
            if (row.length) return row.remove();
            send($(this), { func: $(this).is('.trView') ? 'showSecurityRules' : 'ShowSecurityGroupAcl', id: this.dataset.id }, true);
        });
        return () => busy || panel.find('.modal.show').length || $('#confirmModal.show').length;
    }

    $('[data-service-detail-module]').each(function () {
        const target = $(this);
        const key = this.dataset.serviceDetailModule;
        const params = new URLSearchParams({ id: qrServiceDetail.id, key });
        let timer;
        function failed() {
            target.text('面板加载失败，请刷新重试。').append($('<button type="button" class="btn btn-link">重新加载</button>').one('click', refresh));
        }
        function refresh() {
            clearTimeout(timer);
            params.set('date', Date.now());
            target.text('正在刷新…');
            load();
        }
        function load() {
            $.ajax({
                url: '/provision/custom/content?' + params, type: 'get', dataType: 'html', timeout: 45000,
                error: failed,
                success(markup) {
                    if (!markup?.trim() || /^\s*(?:<!doctype|<html\b|\{|\[|null\s*$)/i.test(markup)) return failed();
                    const fragment = legacyFragment(key, markup);
                    if (!fragment) return target.html(markup);
                    const panel = $('<div>').append(fragment);
                    target.empty().append(panel);
                    const pending = bindPanel(panel, refresh);
                    if (key === 'snapshot' && panel.find('#snap_table, #backup_table').text().includes('创建中')) {
                        timer = setTimeout(function poll() {
                            if (!panel[0].isConnected) return;
                            if (pending()) timer = setTimeout(poll, 60000);
                            else refresh();
                        }, 60000);
                    }
                },
            });
        }
        if (this.hasAttribute('data-service-detail-module-uncached')) params.set('date', Date.now());
        load();
    });
});
