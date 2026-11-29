const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');

async function verifyRichContent(browser) {
    const page = await browser.newPage();
    try {
        await page.route('**/*', route => route.fulfill({contentType: 'text/html', body: '<!doctype html><title>Content policies</title>'}));
        await page.goto('https://admin.example.test/');
        const fixtures = {
            packageSource: fs.readFileSync(require.resolve('dompurify'), 'utf8'),
            policySource: fs.readFileSync(path.join(__dirname, '../runtime/rich-content.cjs'), 'utf8'),
            icons: ['qq', 'weixin', 'weibo', 'alipay'].map(name =>
                fs.readFileSync(path.join(__dirname, '../../../public/plugins/oauth', name, name + '.svg'), 'utf8')
            ),
        };

        const results = await page.evaluate(({packageSource, policySource, icons}) => {
            function load(source) {
                const module = {exports: {}};
                new Function('module', source)(module);
                return module.exports;
            }
            function parse(html) {
                const template = document.createElement('template');
                template.innerHTML = html;
                return template.content;
            }
            const helpers = load(policySource)(load(packageSource), document);
            const email = parse(helpers.$safeHtml('<p data-owner="fixture">Hello <strong>team</strong><br>Next</p>' +
                '<a href="/help" target="_blank">Help</a><a href="file:///fixture-missing">Local file</a>' +
                '<form action="/ignored"><input type="hidden" name="ignored" value="0"></form>'));
            const ticket = parse(helpers.$safeEditorHtml('&lt;p&gt;&lt;strong&gt;Details&lt;/strong&gt;&lt;br&gt;New line&lt;/p&gt;' +
                '&lt;iframe title=&quot;fixture frame&quot;&gt;&lt;/iframe&gt;'));
            const rawTicket = parse(helpers.$safeEditorHtml('<p>Compare &lt; and &gt; <em>normally</em></p>'));
            const iconsKept = icons.map(svg => parse(helpers.$safeIconHtml(svg)).querySelectorAll('svg path').length);
            const svg = parse(helpers.$safeIconHtml('<svg viewBox="0 0 10 10"><path fill="#123456" d="M0 0 L1 1" />' +
                '<path stroke="url(#fixture)" d="M1 1 L2 2" /><use href="#fixture" /></svg>'));
            const payment = helpers.$paymentForm('<form action="https://payment.example.test/order" method="POST">' +
                '<input type="hidden" name="order" value="42&amp;99"><input type="hidden" name="note" value="">' +
                '<input type="text" name="comment" value="demo"><button type="submit">Continue</button></form>');
            return {
                email: {
                    heading: email.querySelector('strong')?.textContent,
                    lineBreak: !!email.querySelector('br'),
                    link: email.querySelector('a')?.getAttribute('href'),
                    rel: email.querySelector('a')?.getAttribute('rel'),
                    localLink: email.querySelectorAll('a')[1]?.hasAttribute('href'),
                    foreignElements: email.querySelectorAll('[data-owner], form, input').length,
                },
                ticket: [ticket.querySelector('strong')?.textContent, !!ticket.querySelector('br'),
                    !!ticket.querySelector('iframe'), rawTicket.textContent],
                iconsKept,
                svg: [svg.querySelector('path')?.getAttribute('fill'), svg.querySelectorAll('path')[1]?.hasAttribute('stroke'), !!svg.querySelector('use')],
                payment,
                invalidForm: helpers.$paymentForm('<form action="file:///fixture-missing"><input type="hidden" name="a" value="1"></form>'),
                safePaymentUrl: helpers.$safePaymentUrl('/gateway/pay'),
                invalidPaymentUrl: helpers.$safePaymentUrl('file:///fixture-missing'),
            };
        }, fixtures);

        assert.deepEqual(results.email, {
            heading: 'team', lineBreak: true, link: '/help', rel: 'noopener noreferrer', localLink: false, foreignElements: 0,
        });
        assert.deepEqual(results.ticket, ['Details', true, false, 'Compare < and > normally']);
        assert.deepEqual(results.iconsKept, [1, 2, 3, 1]);
        assert.deepEqual(results.svg, ['#123456', false, false]);
        assert.deepEqual(results.payment, {
            action: 'https://payment.example.test/order', method: 'post',
            fields: [{name: 'order', value: '42&99'}, {name: 'note', value: ''}], label: 'Continue',
        });
        assert.equal(results.invalidForm, null);
        assert.equal(results.safePaymentUrl, 'https://admin.example.test/gateway/pay');
        assert.equal(results.invalidPaymentUrl, '');
    } finally {
        await page.close();
    }
}

if (require.main === module) {
    (async () => {
        const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
        try {
            await verifyRichContent(browser);
            console.log('Admin rich text, legacy editor, OAuth SVG and payment form policies passed');
        } finally {
            await browser.close();
        }
    })().catch(error => { console.error(error); process.exitCode = 1; });
}

module.exports = {verifyRichContent};
