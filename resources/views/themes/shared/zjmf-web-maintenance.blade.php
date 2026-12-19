@include('webTheme::common.header', [
    'title' => '抱歉,我们暂时进入了维护模式',
    'keywords' => data_get(get_defined_vars(), 'setting.web_seo_keywords', ''),
    'description' => data_get(get_defined_vars(), 'setting.web_seo_desc', ''),
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
<style>
#notfound{position:relative;background: url('@themeAsset('assets/images/pages/404/bg.jpg')') center/cover no-repeat}
#notfound .zj-empty{background:rgba(255,255,255,.92)}
</style>
<section id="notfound" class="zj-section">
    <div class="zj-wrap">
        <div class="zj-empty" style="max-width:640px;margin:0 auto;padding:64px 32px">
            <span class="zj-eyebrow">MAINTENANCE</span>
            <h1 style="margin:8px 0 4px;color:var(--zj-color-heading);font-size:64px;line-height:1.1">404</h1>
            <h2 class="zj-empty__title" style="font-size:22px">很抱歉，我们暂时进入了维护~</h2>
            <p>原因为{{ $setting['web_close_mode_message'] ?? null }}</p>
        </div>
    </div>
</section>
