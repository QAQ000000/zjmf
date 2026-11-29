const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const source = file => fs.readFileSync(path.join(__dirname, '../src', file), 'utf8');

test('rich admin displays use an explicit content policy', () => {
    const files = [
        'views/SupportTicketDetail.vue', 'views/EmailLogDetail1.vue', 'views/SystemMessage.vue',
        'views/SystemUpdata.vue', 'views/PhpMessage.vue', 'views/SmsCreateTemplate.vue',
        'views/StationLetterLog.vue', 'views/CustomerStationLetterList.vue', 'views/EmailPreview.vue',
        'views/ApplicationDetail.vue', 'views/AppDetail.vue', 'views/AppInner.vue',
        'components/CustomerNoticelog~31ecd969/8b1d.vue', 'components/appDetail~appInner~f71cff67/43b4.vue',
        'views/Abstract.vue', 'views/LoginSetting.vue', 'components/appDetail~appInner~f71cff67/9146.vue',
    ];
    for (const file of files) {
        const bindings = [...source(file).matchAll(/\bv-html=(['"])(.*?)\1/g)].map(match => match[2]);
        assert.ok(bindings.length > 0, file);
        assert.ok(bindings.every(value => /^\$safe(?:Editor|Icon|Payment)?Html\(/.test(value)), file);
    }
});

test('plain SMS and client notices render text and the support editor uses safe content', () => {
    const files = [
        'views/Smslog.vue', 'views/SmsLog-SmsLog~31ecd969-063a.vue', 'components/CustomerNoticelog~31ecd969/a951.vue',
    ];
    for (const file of files) {
        assert.doesNotMatch(source(file), /\bv-html\s*=/, file);
        assert.match(source(file), /\{\{\s*\w+\.content\s*\}\}/, file);
    }
    const ticket = source('views/SupportTicketDetail.vue');
    assert.doesNotMatch(ticket, /HTMLDecode|\.innerHTML\s*=/);
    assert.match(ticket, /this\.content = this\.\$safeEditorHtml\(e\)/);
    const payment = source('components/appDetail~appInner~f71cff67/9146.vue');
    assert.doesNotMatch(payment, /<object\b|\bopen\(s\.data\.pay_html\.data\)/);
    assert.match(payment, /<iframe\b[^>]+\bsandbox="allow-forms"/);
});
