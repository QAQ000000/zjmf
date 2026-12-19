# Native Blade website themes and noVNC (batch 2)

> This record describes its original migration batch. See [the final Blade migration](native-blade-final.md) for the removal of the legacy renderer and frozen fixtures.

> 后续更新：官网主题目前只保留首页单文件，页头/页脚已内联，维护方式见 [zjmf 前台主题样式维护](zjmf-web-styles.md)；本文保留第 2 批迁移时的交付记录。

The website uses the same native theme discovery and inheritance mechanism as clientarea/cart. Runtime templates live exclusively in `resources/views/themes/web/{theme}/`. Public theme directories contain assets, language packs and optional metadata; public HTML files are not installation markers or rendering inputs.

## Website rendering

- `ThemeSelection::installed('web')` discovers view-only themes and metadata-only child themes. `config-parent-theme` creates a child-first lookup chain, with the existing cycle and path checks.
- `ViewController` locates Blade pages via `ThemeSelection`, preserving three-level paths, numeric content/category pagination, the themed 404 page and `/clientarea` redirects. Both suffix-free paths and legacy `.html` links work. Existing explicit routes retain priority (for example `/news` still belongs to clientarea).
- `BladeRenderer::tryRenderWeb()` renders with an independent `webTheme::` namespace. Finder cache/hints are restored even after exceptions. Templates include `webTheme::common.header` with explicit escaped SEO parameters and `webTheme::common.footer`.
- `@themeAsset('assets/...')` resolves child assets first, then parent assets. Original CSS, JS, classes, IDs and inline styles are retained. Asset paths in the original standalone 404/maintenance markup are also retained; this migration is not a redesign or asset-library upgrade.
- `ThemeComposer` applies to physical `themes.web.*` names and `webTheme::*`. Existing controller data (`setting`, `userInfo`, navigation, friendly links, language and depot values) remains available. Language packs load parent first, then child; clientarea/cart keep their existing language precedence when selecting web header metadata.
- The shipped header/standalone pages include the native shared CSRF partial. Independent web pages with a `<head>` receive the same bootstrap automatically unless already present. The redirect-only `clientareaonly` page keeps its original meta refresh.
- Admin theme lists and menu template discovery scan Blade views. Menu labels retain `name.html` compatibility, including nested `solution/name.html` values. Layout/common/include/component directories are excluded from page enumeration.

## Data declarations

`@tagdata('newsCate,newsList[num:5|order:desc]')` is a declarative, zero-output Blade directive. `BladeTagData` scans the selected Blade page and its literal `@include`, `@includeIf` and `@extends` references, following theme inheritance. It deduplicates visited paths, ignores comments/escaped directives, never evaluates template code to discover dependencies, and only accepts names in the controller's existing ViewModel allowlist.

Declarations support the original `firstGroups`, `secondGroups`, `product`, `productGroups`, news/help categories/lists/search/content and list options. Templates can declare dependencies in shared partials. Dynamic include names and arbitrary PHP expressions are deliberately not a declaration format; declare their data explicitly in the page or a literal shared partial.

Rich text uses the existing HTMLPurifier policy through `ThemeOutput::html()`, without a Think View call. Plain values use escaped Blade echoes, inline JS fragments use context encoding, and dynamic URLs pass through the existing safe URL helper. Menu attribute strings are restricted to recognized link attributes.

## noVNC

`resources/views/home/dcim/novnc.blade.php` is rendered directly with Laravel `view()` by the Home/Admin DCIM and upstream-resource controllers. Admin actions now pass URL/password/host-token explicitly instead of depending on Think `assign()`. JavaScript values use `@js`, static imports use JS string encoding, and the decrypted password remains in JS only. Password button visibility, clipboard/key events, RFB connection arguments, standalone layout and admin authorization are covered by the existing real-route/Node VM regression tests.

## Frozen baseline and boundaries

The 47 original website HTML sources are preserved unchanged under `tests/Fixtures/legacy-themes/web/`. `Tests\Support\LegacyWebTheme` is a test-only oracle. The 44 website page tests compare delivered Blade output with this frozen baseline, normalizing only CSRF additions, the theme asset origin and insignificant formatting; scripts and styles remain part of the comparison. Header/footer partials are exercised through those pages.

No runtime code scans the fixture tree. `public/admin/themes/`, `public/plugins/` and `App\Compat\Think\View` are outside this batch. The legacy renderer remains available for those deferred boundaries.

## Validation (2026-12-01)

All PHP checks ran as `www`, PHP 8.4.21, with temporary CLI `PHPRC` (`opcache.enable_cli=0`, `opcache.jit=0`, `memory_limit=512M`). No global PHP/FPM/nginx configuration changed.

- Final full suite: **2,616 passed, 59,796 assertions, 24 skipped**, **0 errors, failures or risky tests**; artisan elapsed time **424.11 seconds** (JUnit: 2,640 total).
- The 24 skips are unchanged environment opt-ins: 23 disposable MySQL cases (billing 7, affiliate 3, checkout 4, DCIM add-on 7, backup recovery 1, installation 1) and 1 independent Redis cache-isolation case.
- Targeted web/native/VNC/admin/cart suite: **95 passed, 4,653 assertions**. Subsequent unchanged-boundary cart/SSR checks: **38 passed, 1,705 assertions**.
- `php artisan view:cache`: successful. `route:list --except-vendor`: **1,664** routes.
- Node client-modal: **15/15**; login-second-verification: **23/23**. Direct Node execution of the rendered native noVNC module returned the expected synthetic RFB URL/password; its real-route safety/button/asset regressions also passed.
- All 47 frozen HTML files match their original Git blobs. Public website page HTML sources: **0**. Native web Blade templates: **47**; all 47 plus noVNC pass `TOKEN_PARSE` and the obsolete-syntax checks.
- `storage/`, `bootstrap/cache/` and `.phpunit.result.cache` remain owned by `www:www` and writable; no unrelated mode changes, plugin/admin template changes or deployment artifacts are included.

Parity checks cover delivered markup/scripts and route behavior. This batch did not perform a new browser screenshot or live VNC infrastructure connection acceptance run.
