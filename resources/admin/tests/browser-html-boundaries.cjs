const assert = require('node:assert/strict');

const plainLabel = 'Fixture <mark data-h2-text>customer</mark> & "partners"';

async function exercise({site, pageFor}) {
    const log = await pageFor('html-log', true, {fixtures: {
        'GET log_record/systemlog': () => ({status: 200, data: {
            user_list: [], count: 1, log_list: [{
                id: 1, description: plainLabel, new_desc: plainLabel, create_time: 1700000000, user: 'Fixture logger',
                description_parts: [
                    {text: plainLabel + ' '},
                    {text: 'Invoice ID:17', to: {path: '/bill-detail', query: {id: 17}}},
                ],
            }],
        }}),
    }});
    await log.goto(site.url + '#/system-log');
    const logRow = log.locator('.el-table__body tr').filter({hasText: 'Fixture logger'});
    await logRow.waitFor();
    assert.equal(await logRow.locator('[data-h2-text]').count(), 0, 'log text must stay text');
    assert.ok((await logRow.textContent()).includes(plainLabel));
    assert.equal(await logRow.getByRole('link', {name: 'Invoice ID:17', exact: true}).getAttribute('href'), '#/bill-detail?id=17');

    const withdrawal = await pageFor('html-withdrawal', true, {fixtures: {
        'POST aff/affiwithdraw_record': () => ({status: 200, total: 1, data: [
            {id: 7, uid: 27, username: plainLabel, user_nickname: 'Fixture cashier', num: '23.50', status: 2,
                username_label: {text: plainLabel, to: {path: '/customer-view/promotion_plan', query: {id: 27}}}},
        ]}),
    }});
    await withdrawal.goto(site.url + '#/customer-withdrawal');
    const withdrawalRow = withdrawal.locator('#pane-promotion .el-table__body tr').filter({hasText: 'Fixture cashier'});
    await withdrawalRow.waitFor();
    assert.equal(await withdrawalRow.locator('[data-h2-text]').count(), 0, 'affiliate names must stay text');
    assert.ok((await withdrawalRow.textContent()).includes(plainLabel));
    assert.equal(await withdrawalRow.getByRole('link', {name: plainLabel, exact: true}).getAttribute('href'),
        '#/customer-view/promotion_plan?id=27');

    const email = await pageFor('html-email', true, {fixtures: {
        'GET log_record/emaildetail/14': () => ({status: 200, detail: {
            username: 'Fixture reader', subject: 'Fixture mail',
            message: '<p>First line<br><strong>Fixture emphasis</strong> <a href="#fixture-section">Reference</a></p>' +
                '<form data-h2-form><button type="button">Fixture form</button></form>' +
                '<a href="file:///fixture/document">Unsupported link</a>',
        }}),
    }});
    await email.goto(site.url + '#/email-log-detail1?id=14');
    await email.locator('strong').filter({hasText: /^Fixture emphasis$/}).waitFor();
    assert.equal(await email.getByRole('link', {name: 'Reference', exact: true}).getAttribute('href'), '#fixture-section');
    assert.equal(await email.locator('[data-h2-form]').count(), 0, 'a rich text preview must not render forms');
    assert.equal(await email.getByText('Unsupported link', {exact: true}).getAttribute('href'), null);

    const ticket = await pageFor('html-ticket', true, {fixtures: {
        'GET list_ticket_status': () => ({status: 200, data: []}),
        'POST list_ticket/14': () => ({status: 200, data: {
            ticket: {id: 14, uid: 27, hostid: 0, title: 'Fixture ticket', dpt_name: 'Fixture department', status: 4, host: []},
            user: {signature: ''}, customfields: [],
            list: [{id: 2, type: 'r', uid: 27, admin_id: 1, user: 'Fixture author', user_type: '管理员',
                time: 1700000000, attachment: [], content: '&lt;strong&gt;Fixture reply&lt;/strong&gt;&lt;br&gt;' +
                    '&lt;form data-h2-form&gt;&lt;button type=&quot;button&quot;&gt;Fixture form&lt;/button&gt;&lt;/form&gt;'}],
        }}),
    }});
    await ticket.goto(site.url + '#/support-ticket-detail?id=14&tid=9876');
    const reply = ticket.locator('.dialogue_info_second');
    await reply.locator('strong').filter({hasText: /^Fixture reply$/}).waitFor();
    assert.equal(await reply.locator('br').count(), 1);
    assert.equal(await reply.locator('[data-h2-form]').count(), 0, 'ticket replies must not render forms');
}

module.exports = {exercise};
