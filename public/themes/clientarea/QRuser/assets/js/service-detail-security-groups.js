(() => {
    const root = document.getElementById('local-security-groups');
    const ui = Object.fromEntries(Array.from(root.querySelectorAll('[data-sg]'), node => [node.dataset.sg, node]));
    const dialog = $('#sg-dialog').appendTo(document.body);
    const form = ui.editor;
    const fields = form.elements;
    const url = `/hosts/${encodeURIComponent(qrServiceDetail.hostId)}/security-groups`;
    const pageSize = 10;
    let panel, selected, editor, busy = false;
    let direction = 'in', groupPage = 1, rulePage = 1;

    function message(text = '', error = false) {
        ui.message.textContent = text;
        ui.message.classList.toggle('text-danger', error);
    }

    function notify(type, text) {
        if (type !== 'success' || !window.toastr) message(text, type !== 'success');
        window.toastr?.[type](text, '', { escapeHtml: true });
    }

    function pendingButton(button, label) {
        const original = button.textContent;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.textContent = label;
        const spinner = document.createElement('span');
        spinner.className = 'spinner-border spinner-border-sm mr-1';
        spinner.setAttribute('aria-hidden', 'true');
        button.prepend(spinner);
        return () => {
            button.removeAttribute('aria-busy');
            // A fresh render may already have replaced the label and disabled state.
            if (button.contains(spinner)) {
                button.textContent = original;
                button.disabled = false;
            }
        };
    }

    function confirmAction(text, callback) {
        if (busy) return;
        getModalConfirm(text, () => {
            if (busy || !$('#confirmModal').hasClass('show')) return;
            $('#confirmModal').modal('hide');
            callback();
        });
    }

    function element(tag, text, parent, className = '') {
        const node = document.createElement(tag);
        node.textContent = text;
        node.className = className;
        parent.appendChild(node);
        return node;
    }

    function action(parent, label, handler, danger = false) {
        const button = element('button', label, parent, danger ? 'btn btn-link sg-link sg-danger' : 'btn btn-link sg-link');
        button.type = 'button';
        button.onclick = handler;
        return button;
    }

    function isLinked(group) {
        return group.id === panel.current?.group_id;
    }

    function apply(group, button) {
        confirmAction('将替换本机现有安全组。请确认已放行远程登录和业务所需端口，否则可能无法连接。确认应用？', () => run('apply', group, null, button));
    }

    function applyButton(button, group) {
        const applied = isLinked(group) && group.revision === panel.current.revision;
        button.disabled = panel.blocked || applied || !group.rules.length;
        button.textContent = applied ? '已应用' : '应用到本机';
        button.onclick = () => apply(group, button);
    }

    function association() {
        const linked = panel.groups.find(isLinked);
        ui.association.hidden = !panel.groups.length;
        ui.current.textContent = linked ? `本机已关联：${linked.name} (#${linked.id})` +
            (panel.current.revision === linked.revision ? '' : ' · 有更改待应用') : '本机未关联安全组，上游配置保持不变';
        ui.unlink.hidden = !linked || panel.blocked || !panel.can_manage;
        ui.unlink.onclick = () => confirmAction('解除本机关联可能改变网络访问权限，确认继续？', () => run('unlink', linked, null, ui.unlink));
        ui.snapshot.hidden = !linked;
        const list = ui.snapshot.querySelector('ul');
        list.replaceChildren();
        for (const rule of panel.current?.rules || []) {
            element('li', [rule.direction === 'in' ? '入站' : '出站', rule.protocol.toUpperCase(), rule.port, rule.ip, rule.description].filter(Boolean).join(' · '), list);
        }
    }

    function groupActions(bar, group) {
        action(bar, '查看规则', () => {
            direction = 'in';
            rulePage = 1;
            render(group);
        });
        if (!panel.can_manage) return;
        applyButton(action(bar, '应用到本机'), group);
        action(bar, '编辑', () => openEditor('group', group));
        const remove = action(bar, '删除', () => confirmAction('确认从本站安全组库删除此组及全部规则？', () => run('delete', group, null, remove)), true);
        remove.disabled = isLinked(group);
    }

    function ruleActions(bar, index) {
        action(bar, '编辑', () => openEditor('rule', selected, index));
        const remove = action(bar, '删除', () => confirmAction('确认从安全组库删除此规则？本机已应用的规则不会立即改变。', () => {
            saveRules(selected, selected.rules.filter((_, i) => i !== index), remove);
        }), true);
    }

    function table() {
        const query = ui.search.value.trim().toLowerCase();
        const rows = selected ? selected.rules.map((rule, index) => ({ ...rule, index })).filter(rule => rule.direction === direction)
            : panel.groups.filter(group => [group.name, group.description].some(value => value.toLowerCase().includes(query)));
        const headers = selected ? ['协议', '端口', direction === 'in' ? '来源 IP' : '目标 IP', '备注'] : ['安全组名称', '备注', '规则数'];
        const pages = Math.max(1, Math.ceil(rows.length / pageSize));
        if (selected) rulePage = Math.min(rulePage, pages);
        else groupPage = Math.min(groupPage, pages);
        const page = selected ? rulePage : groupPage;
        ui.pager.hidden = pages <= 1;
        ui.page.textContent = `${page} / ${pages}`;
        ui.prev.disabled = page === 1;
        ui.next.disabled = page === pages;
        ui.empty.hidden = !!rows.length;
        ui['empty-text'].textContent = selected ? `暂无${direction === 'in' ? '入站' : '出站'}规则` : query ? '未找到匹配的安全组' : '暂无安全组';
        ui.table.hidden = !rows.length;
        const head = ui.table.tHead.rows[0];
        const body = ui.table.tBodies[0];
        head.replaceChildren();
        body.replaceChildren();
        const showActions = !selected || panel.can_manage;
        ui.table.setAttribute('aria-label', selected ? '放行规则' : '安全组库');
        for (const label of headers) element('th', label, head).scope = 'col';
        if (showActions) element('th', '操作', head).scope = 'col';
        for (const item of rows.slice((page - 1) * pageSize, page * pageSize)) {
            const row = body.insertRow();
            const values = selected ? [item.protocol.toUpperCase(), item.port, item.ip, item.description || '—']
                : [`${item.name} (#${item.id})`, item.description || '—', item.rules.length];
            values.forEach((value, i) => {
                const cell = row.insertCell();
                cell.textContent = value;
                if (selected || i) cell.dataset.label = headers[i];
            });
            if (showActions) {
                const bar = element('div', '', row.insertCell(), 'sg-bar sg-actions');
                if (selected) ruleActions(bar, item.index);
                else groupActions(bar, item);
            }
        }
    }

    function render(group) {
        selected = group;
        const manage = panel.can_manage;
        ui.content.hidden = false;
        ui.heading.hidden = ui.directions.hidden = !group;
        ui.title.textContent = group ? `${group.name} (#${group.id})` : '';
        ui.new.hidden = !manage || !!group;
        ui.new.disabled = panel.groups.length >= 50;
        ui.search.hidden = !!group || !panel.groups.length;
        ui.add.hidden = ui.batch.hidden = !manage || !group;
        ui.add.disabled = ui.batch.disabled = group?.rules.length >= 50;
        ui.publish.hidden = !manage || !group?.rules.length;
        if (group) {
            applyButton(ui.apply, group);
            for (const key of ['in', 'out']) {
                ui[key].setAttribute('aria-pressed', direction === key);
                ui[key].textContent = `${key === 'in' ? '入站' : '出站'}规则 (${group.rules.filter(rule => rule.direction === key).length})`;
            }
        }
        association();
        table();
        message(panel.blocked ? '同步尚未确认，若长时间未恢复请联系管理员核对。' : '', panel.blocked);
    }

    const presets = { SSH: 22, HTTP: 80, HTTPS: 443, RDP: 3389, MySQL: 3306, Redis: 6379 };
    for (const [name, port] of Object.entries(presets)) {
        const label = element('label', '', ui.presets.firstElementChild);
        const box = element('input', '', label);
        box.type = 'checkbox';
        box.value = port;
        label.append(`${name} ${port}`);
    }

    function fixedPort() {
        const fixed = ['all', 'icmp'].includes(fields.protocol.value);
        if (fixed) fields.port.value = '1-65535';
        else if (fields.port.readOnly) fields.port.value = '';
        fields.port.readOnly = fixed;
    }

    function addressLabel() {
        ui['ip-label'].textContent = fields.direction.value === 'in' ? '来源 IP' : '目标 IP';
    }

    function openEditor(mode, group, index) {
        editor = { mode, group, index };
        form.reset();
        ui.error.hidden = true;
        const metadata = mode === 'group';
        const rule = group?.rules[index];
        fields.name.disabled = fields.name.parentElement.hidden = !metadata;
        ui['rule-fields'].disabled = ui['rule-fields'].hidden = metadata;
        ui.single.disabled = ui.single.hidden = mode === 'batch';
        ui.presets.hidden = mode !== 'batch';
        fields.name.value = group?.name || '';
        fields.description.value = (metadata ? group : rule)?.description || '';
        fields.direction.value = rule?.direction || direction;
        fields.protocol.value = rule?.protocol || 'tcp';
        fields.port.readOnly = false;
        fields.port.value = rule?.port || '';
        fields.ip.value = rule?.ip || '';
        fixedPort();
        addressLabel();
        dialog.find('.modal-title').text(metadata ? (group ? '编辑安全组' : '创建安全组') :
            mode === 'batch' ? '批量添加规则' : rule ? '编辑规则' : '添加规则');
        const trigger = document.activeElement;
        dialog.one('hidden.bs.modal', () => { editor = null; trigger.focus(); });
        dialog.modal('show');
        if (metadata) fields.name.focus();
    }

    function editorError(text) {
        ui.error.textContent = text;
        ui.error.hidden = false;
        ui.error.scrollIntoView({ block: 'nearest' });
    }

    function saveRules(group, rules, button) {
        run('save', group, { name: group.name, description: group.description, rules }, button);
    }

    form.onsubmit = event => {
        event.preventDefault();
        if (busy || !editor) return;
        const { mode, group, index } = editor;
        const description = fields.description.value.trim();
        if (mode === 'group') {
            const name = fields.name.value.trim();
            if (!name) return editorError('请输入安全组名称');
            return run(group ? 'save' : 'create', group, { name, description, rules: group?.rules || [] });
        }
        const batch = mode === 'batch';
        const ports = batch ? Array.from(ui.presets.querySelectorAll(':checked'), box => box.value) : [fields.port.value.trim()];
        if (!ports.length) return editorError('请选择至少一个端口');
        const rules = group.rules.slice();
        const additions = ports.map(port => ({ direction: fields.direction.value, protocol: batch ? 'tcp' : fields.protocol.value,
            port, ip: fields.ip.value.trim(), description }));
        if (index === undefined) rules.push(...additions);
        else rules[index] = additions[0];
        if (rules.length > 50) return editorError('每个安全组最多添加 50 条规则');
        saveRules(group, rules);
    };

    async function run(action, group, changes, button) {
        if (busy) return;
        busy = root.inert = form.inert = true;
        root.setAttribute('aria-busy', 'true');
        ui.error.hidden = true;
        const trigger = button || (editor ? form.querySelector('[type=submit]') : ui.refresh);
        const labels = { apply: '应用中…', unlink: '解除中…', delete: '删除中…', refresh: '刷新中…' };
        // Removing one rule saves the remaining rules as a new revision.
        const operation = action === 'save' && button ? 'delete' : action;
        const restore = pendingButton(trigger, editor ? '保存中…' : labels[operation || 'refresh']);
        let progress;
        function report(text) {
            if (!window.toastr || !['apply', 'unlink'].includes(action)) return message(text);
            if (!progress) {
                progress = window.toastr.info(text, '', { escapeHtml: true, timeOut: 0, extendedTimeOut: 0,
                    tapToDismiss: false, closeButton: false, showDuration: 0 });
                progress?.addClass('sg-progress').attr('role', 'status');
            } else {
                progress.find('.toast-message').text(text);
            }
        }
        let id = selected?.id;
        let result = '';
        try {
            if (action) {
                const body = { group_id: group?.id, revision: group?.revision, context: panel.context, ...changes };
                const limit = action === 'apply' ? group.rules.length + 2 : 1;
                for (let step = 1; step <= limit; step++) {
                    if (action === 'apply') report(`正在应用安全组 · 第 ${step} 步`);
                    if (action === 'unlink') report('正在解除安全组关联…');
                    const response = await $.ajax({ url: `${url}/${action}`, type: 'POST', contentType: 'application/json',
                        dataType: 'json', timeout: 45000, data: JSON.stringify({ ...body, step }) });
                    if (response.status === 202 && step < limit) continue;
                    if (response.status !== 200) {
                        const error = typeof response.msg === 'string' && response.msg || '操作未确认，请刷新核对';
                        if (editor) editorError(error);
                        else notify('error', error);
                        return;
                    }
                    if (action === 'create') {
                        id = response.data.id;
                        ui.search.value = '';
                        direction = 'in';
                        rulePage = 1;
                    } else if (editor && editor.mode !== 'group') {
                        direction = fields.direction.value;
                        const index = editor.index ?? changes.rules.length - 1;
                        rulePage = Math.ceil(changes.rules.slice(0, index + 1).filter(rule => rule.direction === direction).length / pageSize);
                    }
                    result = { create: '已创建安全组', save: '已保存到安全组库', delete: '已删除', apply: '已应用到本机', unlink: '已解除关联' }[action];
                    closeEditor();
                    break;
                }
            }
            report(action ? '正在刷新安全组…' : '正在读取安全组…');
            const response = await $.ajax({ url, cache: false, dataType: 'json', timeout: 15000 });
            if (response.status !== 200) {
                panel = null;
                const error = typeof response.msg === 'string' && response.msg || '读取失败，请刷新重试';
                notify('warning', result ? `${result}，请刷新查看最新状态` : error);
                return;
            }
            panel = response.data;
            if (!panel.groups.length) ui.search.value = '';
            render(panel.groups.find(item => item.id === id));
            if (panel.blocked) notify('warning', ui.message.textContent);
            else if (result) notify('success', result);
        } catch (xhr) {
            panel = null;
            closeEditor();
            if (result) notify('warning', `${result}，请刷新查看最新状态`);
            else if ([401, 419].includes(xhr?.status)) notify('error', '登录或验证已失效，请刷新页面');
            else if (xhr?.status === 403) notify('error', '无权执行该操作');
            else notify('warning', action ? '操作结果未确认，请刷新核对，避免重复提交' : '读取失败，请刷新重试');
        } finally {
            if (!panel) {
                ui.content.hidden = ui.heading.hidden = ui.new.hidden = ui.add.hidden = ui.batch.hidden = ui.search.hidden = true;
            }
            progress?.remove();
            restore();
            busy = root.inert = form.inert = false;
            root.removeAttribute('aria-busy');
        }
    }

    function closeEditor() {
        if (!editor) return;
        form.inert = false;
        dialog.modal('hide');
    }

    dialog.on('hide.bs.modal', event => { if (form.inert) event.preventDefault(); });
    fields.protocol.onchange = fixedPort;
    fields.direction.onchange = addressLabel;
    ui.new.onclick = () => openEditor('group');
    ui.add.onclick = () => openEditor('rule', selected);
    ui.batch.onclick = () => openEditor('batch', selected);
    ui.back.onclick = () => render();
    ui.search.oninput = () => { groupPage = 1; table(); };
    for (const key of ['in', 'out']) ui[key].onclick = () => { direction = key; rulePage = 1; render(selected); };
    function changePage(delta) {
        if (selected) rulePage += delta;
        else groupPage += delta;
        table();
    }
    ui.prev.onclick = () => changePage(-1);
    ui.next.onclick = () => changePage(1);
    ui.refresh.onclick = () => run();
    $('a[href="#local-security-groups"]').on('shown.bs.tab', () => { if (!panel) run(); });
})();
