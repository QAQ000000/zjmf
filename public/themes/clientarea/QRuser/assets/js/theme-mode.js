document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-theme-toggle]');
    if (!toggle) return;

    const mode = document.body.dataset.theme === 'dark' ? 'light' : 'dark';
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `zjmf_theme_mode=${mode}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;

    const currentUrl = window.location.href;
    if (window.location.hash) {
        // A replace to the same URL with a fragment can skip the server request.
        const temporaryUrl = new URL(currentUrl);
        temporaryUrl.searchParams.append('theme_refresh', '1');
        window.history.replaceState(window.history.state, '', temporaryUrl);
    }
    window.location.replace(currentUrl);
});
