(() => {
    const root = document.getElementById('hwLoginDivId');
    if (!root || !window.ZjmfAlternativeAuth) return;
    const {request, load} = window.ZjmfAlternativeAuth;
    const email = document.getElementById('emailCodeForm');
    const password = document.getElementById('emailPasswordForm');
    const toggle = document.getElementById('emailCodeSwitch');
    const passkey = root.querySelector('[data-passkey-login]');
    const second = document.getElementById('alternativeSecondForm');
    const secondError = second.querySelector('[data-second-error]');
    const modal = $('#alternativeSecondModal');
    const purpose = 'allow_login_email_captcha';
    let challenge = '', pending = '', secondChallenge = '', busy = false;
    let errorToast = null;

    function clearError() {
        errorToast?.remove();
        errorToast = null;
    }

    function showError(message = '') {
        clearError();
        if (message) errorToast = toastr.error(message, undefined, {escapeHtml: true});
    }

    async function action(callback, target = null) {
        if (busy) return;
        busy = true;
        if (target) {
            target.textContent = '';
            target.hidden = true;
        } else {
            clearError();
        }
        try {
            await callback();
        } catch (failure) {
            const message = failure.name === 'NotAllowedError' ? '操作已取消' : failure.message;
            if (target) {
                target.textContent = message;
                target.hidden = !message;
            } else {
                showError(message);
            }
        } finally {
            busy = false;
        }
    }

    function countdown(button, seconds) {
        const label = button.textContent;
        button.disabled = true;
        const tick = () => {
            if (seconds <= 0) {
                button.textContent = label;
                button.disabled = false;
                return;
            }
            button.textContent = `${seconds--}s后重试`;
            setTimeout(tick, 1000);
        };
        tick();
    }

    function complete(response) {
        if (!response.data?.second_required) {
            location.assign('/clientarea');
            return;
        }
        pending = response.data.pending;
        secondChallenge = '';
        second.reset();
        second.elements.channel.replaceChildren(...response.data.channels.map(channel =>
            new Option(channel === 'email' ? '邮箱' : '手机', channel)));
        secondError.hidden = true;
        modal.modal('show');
    }

    if (email) {
        const account = email.elements.email;
        const send = email.querySelector('[data-email-send]');
        account.addEventListener('input', () => {challenge = '';});
        send.addEventListener('click', () => action(async () => {
            if (!account.reportValidity()) return;
            try {
                const response = await request('/auth/email-send', 'POST', {
                    email: account.value, ...window.ZjmfCaptcha?.values(purpose, email),
                });
                challenge = response.data.challenge;
                countdown(send, response.data.retry_after);
                window.ZjmfCaptcha?.after(purpose, email, response);
                toastr.success(response.msg, undefined, {escapeHtml: true});
            } catch (failure) {
                window.ZjmfCaptcha?.after(purpose, email, failure.result);
                throw failure;
            }
        }));
        email.addEventListener('submit', event => {
            event.preventDefault();
            action(async () => {
                if (!challenge) throw new Error('请先获取验证码');
                complete(await request('/auth/email-verify', 'POST', {challenge, code: email.elements.code.value}));
            });
        });
        if (toggle) {
            const link = toggle.querySelector('[data-email-mode]');
            const syncToggle = () => {
                toggle.hidden = !document.getElementById('email').getClientRects().length;
                link.textContent = (email.hidden ? link.dataset.codeLabel : link.dataset.passwordLabel) + ' 》';
            };
            const changeMode = () => {
                if (email.hidden) {
                    const value = password.elements.email.value;
                    if (value.includes('@') && account.value !== value) {
                        account.value = value;
                        challenge = '';
                    }
                } else if (account.value) password.elements.email.value = account.value;
                email.hidden = !email.hidden;
                password.hidden = !email.hidden;
                clearError();
                syncToggle();
            };
            link.addEventListener('click', changeMode);
            link.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    changeMode();
                }
            });
            document.querySelectorAll('.accountLogin, #IAMLinkDiv').forEach(tab => tab.addEventListener('click', syncToggle));
            syncToggle();
        }
    }
    if (passkey && window.PublicKeyCredential && window.isSecureContext) {
        passkey.closest('[data-passkey-item]').hidden = false;
        passkey.addEventListener('click', () => action(async () => {
            await load('/vendor/simplewebauthn/browser.min.js?v=13.3.0');
            const response = await request('/auth/passkey-options', 'POST');
            const credential = await SimpleWebAuthnBrowser.startAuthentication({optionsJSON: response.data.publicKey});
            complete(await request('/auth/passkey-verify', 'POST', {challenge: response.data.challenge, credential}));
        }));
    }
    second.querySelector('[data-second-send]').addEventListener('click', event => {
        const button = event.currentTarget;
        action(async () => {
            const response = await request('/auth/second-send', 'POST', {pending, channel: second.elements.channel.value});
            secondChallenge = response.data.challenge;
            countdown(button, response.data.retry_after);
        }, secondError);
    });
    second.addEventListener('submit', event => {
        event.preventDefault();
        action(async () => {
            if (!secondChallenge) throw new Error('请先获取验证码');
            complete(await request('/auth/second-verify', 'POST', {pending, challenge: secondChallenge, code: second.elements.code.value}));
        }, secondError);
    });
})();
