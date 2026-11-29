(() => {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const sameOrigin = url => new URL(url, document.baseURI).origin === location.origin;
    const isWrite = method => !/^(GET|HEAD|OPTIONS)$/i.test(method);
    const requests = new WeakMap();
    const open = XMLHttpRequest.prototype.open;
    const send = XMLHttpRequest.prototype.send;
    const setHeader = XMLHttpRequest.prototype.setRequestHeader;

    XMLHttpRequest.prototype.open = function (method, url, ...options) {
        if (isWrite(method) && sameOrigin(url)) {
            requests.set(this, {hasToken: false});
        } else {
            requests.delete(this);
        }
        return open.call(this, method, url, ...options);
    };

    XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
        const request = requests.get(this);
        if (request && /^X-(?:XSRF|CSRF)-TOKEN$/i.test(name)) {
            request.hasToken = true;
        }
        return setHeader.call(this, name, value);
    };

    XMLHttpRequest.prototype.send = function (body) {
        const request = requests.get(this);
        if (request && !request.hasToken) {
            const cookie = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
            if (cookie) {
                this.setRequestHeader('X-XSRF-TOKEN', decodeURIComponent(cookie[1]));
            } else {
                this.setRequestHeader('X-CSRF-TOKEN', token);
            }
        }
        return send.call(this, body);
    };

    function addFormToken(form, button) {
        const method = button?.getAttribute('formmethod') || form.method;
        const action = button?.getAttribute('formaction') || form.action;
        const existing = form.querySelector('input[data-csrf-token]');
        if (!isWrite(method) || !sameOrigin(action)) {
            existing?.remove();
            return;
        }
        if (!form.elements.namedItem('_token')) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = '_token';
            input.value = token;
            input.setAttribute('data-csrf-token', '');
            form.appendChild(input);
        }
    }

    document.addEventListener('submit', event => addFormToken(event.target, event.submitter), true);
    const submit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
        addFormToken(this);
        return submit.call(this);
    };
})();
