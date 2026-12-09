const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('../../resources/admin/node_modules/playwright');
const {createApplication} = require('./support/application.cjs');
const {observe} = require('./support/browser-guard.cjs');
function trail(rows, url, prefix = []) {
  for (const row of rows || []) {
    const next = [...prefix, row];
    const child = trail(row.list, url, next); if (child) return child;
    if (row.url === url) return next;
  }
}
(async () => {
  const output = path.resolve('output/playwright/security-settings-menu-' + Date.now()); fs.mkdirSync(output, {recursive: true});
  const app = await createApplication({candidate: process.env.AUTH_E2E_CANDIDATE || path.resolve('public/admin'), output, frontend: true}); let browser;
  try {
    browser = await chromium.launch(); const context = await browser.newContext({viewport:{width:1440,height:1000}});
    const guard = observe(context, app.url); await guard.install();
    await context.addInitScript(() => {if (/^https?:$/.test(location.protocol)) {
      localStorage.setItem('zjmf_lang_type', 'CN'); localStorage.setItem('zjmf_lang_file_name', 'zh');
    }});
    const page = await context.newPage(); await page.goto(app.url+'/admin/#/login');
    await page.locator('input').first().fill('codex-e2e-admin'); await page.locator('input[type=password]').first().fill(app.password);
    await page.getByRole('button',{name:'登录',exact:true}).click(); await page.waitForURL(u=>!u.hash.includes('/login'));
    await page.waitForLoadState('networkidle');
    const menu = await page.evaluate(()=>JSON.parse(localStorage.getItem('menuList')));
    const entry = trail(menu,'/general-settings/safe'); assert.ok(entry?.length >= 3);
    const top=page.locator('.top_navs > ul > li').filter({hasText:entry[0].title});
    if (await top.locator('.el-submenu__title').count()) {
      await top.locator('.el-submenu__title').hover();
      await page.locator('.el-menu--horizontal:visible a.firstlevel').filter({hasText:entry[1].title}).click();
    } else await top.locator('a.firstlevel').click();
    await page.waitForLoadState('networkidle');
    fs.writeFileSync(path.join(output,'navigation.html'),await page.content());
    fs.writeFileSync(path.join(output,'trail.json'),JSON.stringify(entry,null,2));
    await page.screenshot({path:path.join(output,'navigation.png'),fullPage:true});
    const sidebar=page.locator('.aside:visible');
    const link=sidebar.locator('a[href="#/general-settings/safe"]');
    if (!await link.isVisible()) await sidebar.getByText('安全相关',{exact:true}).click();
    await link.click(); await page.waitForURL(u=>u.hash==='#/general-settings/safe');
    for (const label of ['客户邮箱验证码登录','客户 Passkey 登录','管理员邮箱验证码登录','管理员 Passkey 登录']) {
      await page.getByText(label,{exact:true}).waitFor();
    }
    await page.goto(app.url + '/admin/#/general-settings/general');
    await page.getByTestId('login-security-settings').click();
    await page.waitForURL(u => u.hash === '#/general-settings/safe');
    for (const label of ['客户邮箱验证码登录','客户 Passkey 登录','管理员邮箱验证码登录','管理员 Passkey 登录']) await page.getByText(label,{exact:true}).waitFor();
    await page.getByText('客户邮箱验证码登录',{exact:true}).scrollIntoViewIfNeeded();
    await page.screenshot({path:path.join(output,'security-settings-menu.png'),fullPage:true});
    await guard.checkpoint(page); await guard.assertClean(); app.assertRuntimeClean();
    fs.writeFileSync(path.join(output,'ledger.json'),JSON.stringify({state:'Pass',menuTrail:entry.map(r=>({id:r.id,title:r.title,url:r.url})),switches:4},null,2));
    console.log('Pass: real login -> settings menu -> security settings -> four login switches');
  } finally {if(browser)await browser.close();await app.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
