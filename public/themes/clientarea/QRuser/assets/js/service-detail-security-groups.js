(() => {
    const root = document.getElementById('local-security-groups');
    const part = key => root.querySelector(`[data-sg="${key}"]`);
    const form = part('editor');
    const rows = part('rules');
    const url = `/hosts/${encodeURIComponent(qrServiceDetail.hostId)}/security-groups`;
    let panel, selected, busy = false, dirty = false;

    function message(text, error = false) {
        part('message').textContent = text;
        part('message').classList.toggle('text-danger', error);
    }

    function updateButtons() {
        part('apply').hidden = !selected || !panel.can_manage;
        part('delete').hidden = !selected || !panel.can_manage;
        part('unlink').disabled = dirty;
        part('delete').disabled = dirty || (selected && selected.id === panel.current?.group_id);
        part('apply').disabled = dirty || panel.blocked || !rows.childElementCount ||
            (selected && selected.id === panel.current?.group_id && selected.revision === panel.current.revision);
        part('add').disabled = rows.childElementCount >= 50;
    }

    function markDirty() {
        dirty = true;
        updateButtons();
    }

    function addRule(rule = {}) {
        const row = part('row').content.firstElementChild.cloneNode(true);
        for (const field of row.querySelectorAll('[name]')) {
            if (rule[field.name] !== undefined) field.value = rule[field.name];
        }
        const protocol = row.querySelector('[name=protocol]');
        const port = row.querySelector('[name=port]');
        function fixedPort() {
            const fixed = ['all', 'icmp'].includes(protocol.value);
            if (fixed) port.value = '1-65535';
            else if (port.readOnly) port.value = '';
            port.readOnly = fixed;
        }
        fixedPort();
        protocol.addEventListener('change', fixedPort);
        row.querySelector('button').onclick = () => { row.remove(); markDirty(); };
        rows.appendChild(row);
    }

    function edit(group) {
        selected = group;
        dirty = false;
        form.hidden = !group && !panel.can_manage;
        form.querySelector('fieldset').disabled = !panel.can_manage;
        part('actions').hidden = !panel.can_manage;
        form.querySelector('[name=name]').value = group?.name || '';
        form.querySelector('[name=description]').value = group?.description || '';
        rows.replaceChildren();
        (group?.rules || []).forEach(addRule);
        for (const item of part('groups').children) item.classList.toggle('active', item.dataset.id === String(group?.id));
        updateButtons();
    }

    function confirmAction(text, callback) {
        getModalConfirm(text, () => {
            $('#confirmModal').modal('hide');
            if (!busy) callback();
        });
    }

    function discard(callback) {
        if (dirty) confirmAction('放弃尚未保存的更改？', callback);
        else callback();
    }

    function render(id) {
        const current = panel.current;
        const linked = panel.groups.find(group => group.id === current?.group_id);
        const caption = linked ? `${linked.name} (#${linked.id})` : '';
        part('current').textContent = linked ? `上次应用到本机：${caption}` +
            (current.revision === linked.revision ? '' : '（有未应用的更改）') : '本机未在本站关联安全组，上游原有配置保持不变';
        part('unlink').hidden = !linked || panel.blocked || !panel.can_manage;
        part('unlink').onclick = () => confirmAction('解除本机关联可能改变网络访问权限，确认继续？', () => run('unlink', linked));
        part('snapshot').hidden = !linked;
        const list = part('snapshot').querySelector('ul');
        list.replaceChildren();
        for (const rule of current?.rules || []) {
            const item = document.createElement('li');
            item.textContent = [rule.direction === 'in' ? '入站' : '出站', rule.protocol.toUpperCase(), rule.port, rule.ip, rule.description].join(' · ');
            list.appendChild(item);
        }
        const groups = part('groups');
        groups.replaceChildren();
        for (const group of panel.groups) {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'list-group-item list-group-item-action text-break';
            item.dataset.id = group.id;
            item.textContent = `${group.name} (#${group.id})`;
            item.onclick = () => discard(() => edit(group));
            groups.appendChild(item);
        }
        if (!panel.groups.length) groups.textContent = '暂无安全组';
        part('new').hidden = !panel.can_manage;
        part('content').hidden = false;
        edit(panel.groups.find(group => group.id === id) || linked || panel.groups[0]);
    }

    function values() {
        const rules = Array.from(rows.children, row => Object.fromEntries(
            Array.from(row.querySelectorAll('[name]'), field => [field.name, field.value.trim()])
        ));
        return { name: form.querySelector('[name=name]').value.trim(), description: form.querySelector('[name=description]').value.trim(), rules };
    }

    async function run(action, group) {
        if (busy) return;
        busy = true;
        root.inert = true;
        root.setAttribute('aria-busy', 'true');
        let id = group?.id;
        let result = '';
        try {
            if (action) {
                const body = { group_id: id, revision: group?.revision, context: panel.context };
                if (action === 'save' || action === 'create') Object.assign(body, values());
                const limit = action === 'apply' ? group.rules.length + 2 : 1;
                for (let step = 1; step <= limit; step++) {
                    message(action === 'apply' ? `正在同步安全组（${step}/${limit}）` : '正在处理…');
                    const response = await $.ajax({ url: `${url}/${action}`, type: 'POST', contentType: 'application/json',
                        dataType: 'json', timeout: 45000, data: JSON.stringify({ ...body, step }) });
                    if (response.status === 202 && step < limit) continue;
                    if (response.status !== 200) {
                        message(response.msg || '操作未确认，请刷新核对', true);
                        return;
                    }
                    id = response.data.id;
                    result = { create: '已保存到安全组库', save: '已保存到安全组库', delete: '已删除', apply: '已应用到本机', unlink: '已解除关联' }[action];
                    dirty = false;
                    break;
                }
            }
            message('正在读取安全组…');
            const response = await $.ajax({ url, cache: false, dataType: 'json', timeout: 15000 });
            if (response.status !== 200) {
                part('content').hidden = part('new').hidden = true;
                message(response.msg || '读取失败，请刷新重试', true);
                return;
            }
            panel = response.data;
            render(id);
            message(panel.blocked ? '同步尚未确认，若长时间未恢复请联系管理员核对。' : result, panel.blocked);
        } catch {
            message(result ? `${result}，请刷新查看最新状态` : action ? '请求结果未确认，请刷新核对后再操作' : '读取失败，请刷新重试', true);
        } finally {
            root.inert = false;
            busy = false;
            root.removeAttribute('aria-busy');
        }
    }

    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);
    form.onsubmit = event => { event.preventDefault(); run(selected ? 'save' : 'create', selected); };
    part('add').onclick = () => { addRule(); markDirty(); };
    part('new').onclick = () => discard(() => { edit(); form.querySelector('[name=name]').focus(); });
    part('refresh').onclick = () => discard(() => run(null, selected));
    part('apply').onclick = () => confirmAction('将替换本机现有安全组。请确认已放行远程登录和业务所需端口，否则可能无法连接。确认应用？', () => run('apply', selected));
    part('delete').onclick = () => confirmAction('确认从本站安全组库删除此组及全部规则？', () => run('delete', selected));
    $('a[href="#local-security-groups"]').on('shown.bs.tab', () => { if (!panel) run(); });
})();
