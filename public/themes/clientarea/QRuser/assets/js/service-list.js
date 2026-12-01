(function ($) {
    'use strict';

    const config = JSON.parse(document.currentScript.dataset.serviceList);
    const { query, urls } = config;
    const headCheckbox = 'input[name="headCheckbox"]';
    const sortHeaders = '.tablelist > thead th[prop]';
    const loadingIcon = '<i class="bx bx-loader bx-spin font-size-14 text-dark" style="position: relative; top: -1px;"></i>';
    const statusClasses = { on: 'on_color', off: 'off_color', unknown: 'unknown_color', process: 'ing_color' };
    const renewableLabels = ['已激活', '已暂停', '已啟動', '已暫停', 'Active', 'Suspended'];
    let notesHostId;
    let statusTimer;

    function navigate(path, params) {
        window.location.href = path + '?' + params.toString();
    }

    function navigateList(changes) {
        navigate(urls.list, new URLSearchParams({ ...query, ...changes }));
    }

    function selectedRows() {
        return Array.from($('.row-checkbox:checked'));
    }

    function getCheckbox() {
        return selectedRows().map(row => row.id.slice('customCheck'.length));
    }

    function updateSelection() {
        const rows = selectedRows();
        $(headCheckbox).prop('checked', rows.length > 0 && rows.length === $('.row-checkbox').length);

        const labels = rows.map(row => $(row).closest('tr').find('.badge-pill').first().text());
        $('#readBtn').prop('disabled', !rows.length || !labels.every(label => renewableLabels.includes(label)))
            .toggleClass('not-allowed', !rows.length);
        $('#bulkOperation').prop('disabled', !rows.length || !labels.every(label => config.labels.powerAllowed.includes(label)))
            .toggleClass('not-allowed', rows.every(row => row.dataset.status === 'Pending'));
    }

    function provision(ids, func, success) {
        $.ajax({
            type: 'post',
            url: urls.provision,
            data: { id: ids, func, code: '' },
            success
        });
    }

    function statusDot(id) {
        return $(document.getElementById('service' + id));
    }

    function setColor(item, id) {
        const dot = statusDot(id);
        const state = item.data.status;
        if (Object.prototype.hasOwnProperty.call(statusClasses, state)) {
            dot.removeClass().addClass('dots ' + statusClasses[state]).text('');
            if (state === 'process') dot.append(loadingIcon);
        }
    }

    function getStatus(items = config.hostIds) {
        const ids = items.filter(item => item?.status?.data?.status !== 'on').map(item => item?.id ?? item);
        if (!ids.length) return;
        provision(ids, 'status ', response => {
            for (const [id, result] of Object.entries(response.data || {})) {
                if (result?.status !== 200 || !result.data) continue;
                statusDot(id).show().attr('data-original-title', result.data.des);
                setColor(result, id);
            }
        });
    }

    function stopPolling() {
        clearInterval(statusTimer);
    }

    function loopGetStatus(items) {
        stopPolling();
        getStatus(items);
        let elapsed = 0;
        statusTimer = setInterval(() => {
            if (elapsed >= 300) {
                stopPolling();
                return;
            }
            getStatus();
            elapsed += 15;
        }, 15000);
    }

    // These functions are called by the existing inline DOM handlers and theme integrations.
    Object.assign(window, { getCheckbox, getStatus, setColor, loopGetStatus });
    window.handleOperating = function (command) {
        stopPolling();
        const ids = getCheckbox();
        if (!ids.length) return;
        provision(ids, command, response => {
            if (response.status == 200) {
                toastr.success(response.msg, undefined, { escapeHtml: true });
                loopGetStatus();
            }
        });
    };
    window.getSingleStatus = function (id) {
        statusDot(id).removeClass().addClass('dots ing_color').text('').append(loadingIcon);
        getStatus([id]);
    };
    window.editNotesHandleClick = function (id, notes) {
        notesHostId = id;
        $('#modifyNotesModal').modal('show');
        $('#notesInp').val(notes);
    };

    $(function () {
        const status = $('#statusSel');
        status.selectpicker('val', config.statuses.length ? config.statuses : config.defaultStatuses);
        status.on('change', function () {
            const params = new URLSearchParams({ groupid: query.groupid });
            for (const value of status.val() || []) params.append('domain_status[]', value);
            navigate(urls.list, params);
        });

        const search = $('#searchInp').val(query.keywords);
        const submitSearch = () => navigateList({ keywords: search.val() });
        search.on('keydown', event => {
            if (event.key === 'Enter' || event.keyCode === 13) submitSearch();
        });
        $('#searchIcon').on('click', submitSearch);

        $(sortHeaders).on('click', function () {
            navigateList({ orderby: $(this).attr('prop'), sort: query.sort === 'desc' ? 'asc' : 'desc' });
        }).each(function () {
            const header = $(this);
            const sameColumn = header.attr('prop') === query.orderby;
            header.find('.bx-caret-up').css('color', sameColumn && query.sort === 'asc' ? 'rgba(0, 0, 0, 0.8)' : 'rgba(0, 0, 0, 0.1)');
            header.find('.bx-caret-down').css('color', sameColumn && query.sort === 'desc' ? 'rgba(0, 0, 0, 0.8)' : 'rgba(0, 0, 0, 0.1)');
        });
        $('#limitSel').on('change', function () {
            navigateList({ page: '1', limit: $(this).val() });
        });

        $(headCheckbox).on('change', function () {
            $('.row-checkbox').prop('checked', this.checked);
            updateSelection();
        });
        $('.row-checkbox').on('change', updateSelection);
        updateSelection();
        $('#readBtn').on('click', () => {
            const params = new URLSearchParams();
            for (const id of getCheckbox()) params.append('host_ids[]', id);
            navigate(urls.renew, params);
        });

        $('#modifyNotesSubmit').on('click', function () {
            $.ajax({
                type: 'POST',
                url: urls.remark,
                data: { id: notesHostId, remark: $('#notesInp').val() },
                success: response => {
                    toastr.success(response.msg, undefined, { escapeHtml: true });
                    $('#modifyNotesModal').modal('hide');
                    window.location.reload();
                }
            });
        });

        if (document.querySelector('[data-service-ips]') && typeof ClipboardJS === 'function') {
            const clipboard = new ClipboardJS('[data-service-ips], .service-copy-ips', {
                text(trigger) {
                    const popoverId = trigger.closest('.popover')?.id;
                    const source = popoverId
                        ? document.querySelector('[aria-describedby="' + CSS.escape(popoverId) + '"] [data-service-ips]')
                        : trigger;
                    return source?.dataset.serviceIps ? JSON.parse(source.dataset.serviceIps).join('\n') : '';
                }
            });
            clipboard.on('success', () => toastr.success(config.labels.copySucceeded, undefined, { escapeHtml: true }));
        }

        getStatus();
    });
})(jQuery);
