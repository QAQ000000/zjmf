(() => {
  'use strict';
  const loads = new Map();
  const load = src => {
    if (!loads.has(src)) loads.set(src, new Promise((resolve, reject) => {
      const script = document.createElement('script'); script.src = src;
      script.onload = resolve; script.onerror = () => {loads.delete(src); reject(new Error('组件加载失败'));};
      document.head.append(script);
    }));
    return loads.get(src);
  };
  async function request(path, method = 'GET', data) {
    const cookie = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    const headers = {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'};
    if (cookie) headers['X-XSRF-TOKEN'] = decodeURIComponent(cookie[1]);
    else headers['X-CSRF-TOKEN'] = document.querySelector('meta[name=csrf-token]')?.content || '';
    const response = await fetch(path, {method, headers, credentials: 'same-origin', ...(data ? {body: JSON.stringify(data)} : {})});
    const result = await response.json();
    if (!response.ok || Number(result.status) !== 200) {
      const error = new Error(result.msg || '请求失败'); error.result = result; throw error;
    }
    return result;
  }
  function mount(root, options = {}) {
    const scope = options.scope || 'client', mode = options.mode || 'login';
    const adminPrefix = options.adminPrefix || '/admin';
    const base = scope === 'admin' ? adminPrefix + '/auth/' : '/auth/';
    const manage = scope === 'admin' ? adminPrefix + '/me/passkeys' : '/security/passkeys';
    let disposed = false, busy = false, pending = null, challenge = '', secondChallenge = '', credentials = [];
    const timers = new Set();
    const node = (tag, text, className) => {
      const n = document.createElement(tag); if (text) n.textContent = text; if (className) n.className = className; return n;
    };
    const error = node('p', '', 'text-danger'); error.setAttribute('role', 'alert'); error.style.margin = '8px 0';
    const body = node('div'); if (mode === 'manage') body.style.maxWidth = '640px'; root.append(error, body);
    const supported = () => !!window.PublicKeyCredential && window.isSecureContext;
    const input = (label, type = 'text') => {
      const container = node('label', label); container.style.cssText = 'display:block;margin:8px 0';
      const field = document.createElement('input'); field.type = type; field.placeholder = label;
      field.setAttribute('aria-label', label); field.className = 'form-control el-input__inner';
      field.autocomplete = type === 'password' ? 'current-password' : 'off'; container.append(field); body.append(container); return field;
    };
    const button = (label, run) => {
      const b = node('button', label, 'btn btn-outline-primary btn-sm el-button el-button--small');
      b.style.margin = '6px 6px 6px 0'; b.type = 'button'; b.addEventListener('click', () => action(run)); body.append(b); return b;
    };
    const action = async run => {
      if (disposed || busy) return;
      busy = true; error.textContent = ''; root.querySelectorAll('button').forEach(b => {b.disabled = true;});
      try {await run();} catch (e) {if (!disposed) error.textContent = e.name === 'NotAllowedError' ? '操作已取消' : e.message;
        options.captchaAfter?.(e.result);
      } finally {busy = false; if (!disposed) root.querySelectorAll('button').forEach(b => {b.disabled = !!b.dataset.cooldown;});}
    };
    const cooldown = (b, seconds = 60) => {
      const label = b.textContent; let remaining = seconds;
      b.dataset.cooldown = '1'; b.disabled = true; b.textContent = String(remaining) + ' 秒';
      const timer = setInterval(() => {
        if (disposed || !b.isConnected || --remaining <= 0) {
          clearInterval(timer); timers.delete(timer); delete b.dataset.cooldown; b.textContent = label; b.disabled = busy; return;
        }
        b.textContent = String(remaining) + ' 秒';
      }, 1000); timers.add(timer);
    };
    async function result(response) {
      if (disposed) return;
      if (response.data?.second_required) {pending = response.data; second(); return;}
      if (options.authenticated) options.authenticated(response);
      else location.assign('/clientarea');
    }
    function second() {
      body.replaceChildren();
      const label = node('label', '二次验证'); const select = document.createElement('select');
      select.className = 'form-control el-input__inner'; select.setAttribute('aria-label', '二次验证方式');
      for (const channel of pending.channels) {const o = node('option', channel === 'email' ? '邮箱' : '手机'); o.value = channel; select.append(o);}
      label.append(select); body.append(label);
      const code = input('二次验证码'); code.autocomplete = 'one-time-code';
      const send = button('发送二次验证码', async () => {
        const response = await request(base + 'second-send', 'POST', {pending: pending.pending, channel: select.value});
        secondChallenge = response.data.challenge; cooldown(send, response.data.retry_after);
      });
      button('确认登录', async () => result(await request(base + 'second-verify', 'POST',
        {pending: pending.pending, challenge: secondChallenge, code: code.value})));
      button('返回', () => {pending = null; secondChallenge = ''; return login();});
    }
    async function login() {
      body.replaceChildren();
      const {data: methods} = await request(base + 'methods');
      if (disposed) return;
      root.hidden = !methods.email_code && !methods.passkey;
      if (methods.email_code) {
        const email = input('登录邮箱', 'email'); email.autocomplete = 'email'; email.name = 'email';
        const code = input('邮箱登录验证码'); code.autocomplete = 'one-time-code';
        const send = button('发送登录验证码', async () => {
          const response = await request(base + 'email-send', 'POST', {email: email.value, ...(scope === 'admin' ? {username: email.value} : {}), ...(options.captcha?.() || {})});
          challenge = response.data.challenge; cooldown(send, response.data.retry_after);
          options.captchaAfter?.(response);
        });
        button('邮箱验证码登录', async () => result(await request(base + 'email-verify', 'POST', {challenge, code: code.value})));
      }
      if (methods.passkey && supported()) button('Passkey 登录', async () => {
        await load('/vendor/simplewebauthn/browser.min.js?v=13.3.0');
        const response = await request(base + 'passkey-options', 'POST');
        const credential = await SimpleWebAuthnBrowser.startAuthentication({optionsJSON: response.data.publicKey});
        await result(await request(base + 'passkey-verify', 'POST', {challenge: response.data.challenge, credential}));
      });
    }
    async function management() {
      const response = await request(manage); if (disposed) return;
      body.replaceChildren(); credentials = response.data.credentials;
      root.hidden = !response.data.enabled && !credentials.length;
      body.append(node('h3', 'Passkey'));
      for (const credential of credentials) {
        const row = node('div'); row.style.cssText = 'display:flex;align-items:center;gap:12px'; row.append(node('span', credential.name)); body.append(row);
        const renameButton = node('button', '重命名', 'btn btn-link el-button el-button--text'); renameButton.type = 'button';
        renameButton.addEventListener('click', () => action(async () => {
          const name = window.prompt('Passkey 名称', credential.name); if (!name?.trim()) return;
          await request(manage + '/' + credential.id, 'PUT', {name, password: password.value}); await management();
        })); row.append(renameButton);
        const remove = node('button', '删除', 'btn btn-link el-button el-button--text'); remove.type = 'button';
        remove.addEventListener('click', () => action(async () => {
          if (!window.confirm('删除此 Passkey？')) return;
          await request(manage + '/' + credential.id, 'DELETE', {password: password.value}); await management();
        })); row.append(remove);
      }
      const password = input('当前密码', 'password');
      if (response.data.enabled && supported()) {
        const name = input('Passkey 名称'); name.value = '我的 Passkey';
        button('添加 Passkey', async () => {
          if (!password.value) throw new Error('请输入当前密码');
          await load('/vendor/simplewebauthn/browser.min.js?v=13.3.0');
          const response = await request(manage + '/options', 'POST', {password: password.value});
          const credential = await SimpleWebAuthnBrowser.startRegistration({optionsJSON: response.data.publicKey});
          await request(manage, 'POST', {challenge: response.data.challenge, credential, name: name.value, password: password.value});
          password.value = ''; await management();
        });
      }
    }
    action(mode === 'manage' ? management : login);
    return {destroy() {disposed = true; timers.forEach(clearInterval); root.replaceChildren();}};
  }
  window.ZjmfAlternativeAuth = {mount, load, request};
  document.querySelectorAll('[data-alternative-auth]').forEach(root => {
    mount(root, {mode: root.dataset.alternativeAuth, captcha: () => window.ZjmfCaptcha?.values('allow_login_email_captcha', root.parentElement),
      captchaAfter: response => window.ZjmfCaptcha?.after('allow_login_email_captcha', root.parentElement, response)});
  });
})();
